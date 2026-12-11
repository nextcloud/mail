<?php

declare(strict_types=1);

/*
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Service;

use NCU\Governance\Exception\GovernanceException;
use NCU\Governance\Exception\GovernanceUnavailableException;
use NCU\Governance\ILabelManager;
use NCU\Governance\LabelModification;
use NCU\Governance\LabelType;
use NCU\Governance\ResourceLabel;
use NCU\Resource\ResourceReference;
use OCA\Mail\Db\LocalMessage;
use OCA\Mail\Db\Message;
use OCA\Mail\Exception\ServiceException;
use OCA\Mail\Resource\MessageResourceType;
use OCP\Actor\Actor;
use OCP\Actor\Principal;
use OCP\Security\ICrypto;
use OCP\Security\ISecureRandom;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use function array_values;
use function bin2hex;
use function hash_equals;
use function interface_exists;
use function ltrim;
use function preg_match;
use function rawurldecode;
use function rawurlencode;
use function sprintf;

/**
 * Sensitivity labels of the governance app on mails.
 *
 * Every copy of a sent mail is the same `mail:message` resource. Its ID is a reference the sender's
 * instance creates and signs into the mail, so the label is assigned once by the sender.
 *
 * @psalm-type MailGovernanceLabel = array{id: string, name: string, description: ?string, color: ?string, priority: int, reasonRequired: bool}
 * @psalm-type MailAssignedGovernanceLabel = array{id: string, name: string, description: ?string, color: ?string}
 */
class GovernanceLabelService {
	public const HEADER = 'X-NC-Governance-Resource';
	public const REF_LENGTH = 32;

	public function __construct(
		private ContainerInterface $container,
		private ICrypto $crypto,
		private ISecureRandom $secureRandom,
		private LoggerInterface $logger,
	) {
	}

	public function isGovernanceAvailable(): bool {
		return $this->getLabelManager() !== null;
	}

	/**
	 * Sensitivity labels the user may assign to a new mail.
	 *
	 * @return list<MailGovernanceLabel>
	 */
	public function getAssignableLabels(string $userId): array {
		$labelManager = $this->getLabelManager();
		if ($labelManager === null) {
			return [];
		}

		$labels = [];
		$resourceLabels = $labelManager->getAssignableLabelsForResourceType(
			Actor::of(Principal::user($userId)),
			MessageResourceType::ID,
			null,
			LabelType::Sensitivity,
		);
		foreach ($resourceLabels as $label) {
			if ($label->canAssign !== LabelModification::Yes && $label->canAssign !== LabelModification::WithReason) {
				continue;
			}
			$labels[] = [
				...$this->serializeLabel($label),
				'priority' => $label->priority,
				'reasonRequired' => $label->canAssign === LabelModification::WithReason,
			];
		}

		return $labels;
	}

	/**
	 * Set the label of an outgoing mail. A labelled mail keeps its reference across edits.
	 */
	public function setLabel(LocalMessage $message, ?string $labelId, ?string $reason): void {
		if ($labelId === null || $labelId === '') {
			$message->setGovernanceLabelId(null);
			$message->setGovernanceLabelReason(null);
			$message->setGovernanceRef(null);
			return;
		}

		$message->setGovernanceLabelId($labelId);
		$message->setGovernanceLabelReason($reason === '' ? null : $reason);
		if ($message->getGovernanceRef() === null) {
			$message->setGovernanceRef($this->secureRandom->generate(self::REF_LENGTH, ISecureRandom::CHAR_ALPHANUMERIC));
		}
	}

	/**
	 * Assign the label of an outgoing mail as the sender.
	 *
	 * @throws ServiceException if the label cannot be assigned
	 */
	public function assignLabel(string $userId, LocalMessage $message): void {
		$labelId = $message->getGovernanceLabelId();
		$ref = $message->getGovernanceRef();
		if ($labelId === null || $labelId === '' || $ref === null || $ref === '') {
			return;
		}

		$labelManager = $this->getLabelManager();
		if ($labelManager === null) {
			throw new ServiceException('The mail has a governance label but governance is not available');
		}

		try {
			$labelManager->assignLabel(
				Actor::of(Principal::user($userId)),
				new ResourceReference(MessageResourceType::ID, $ref),
				$labelId,
				$message->getGovernanceLabelReason(),
			);
		} catch (GovernanceException $e) {
			throw new ServiceException('Could not assign the governance label: ' . $e->getMessage(), 0, $e);
		}
	}

	public function buildHeaderValue(string $ref, string $senderUserId): string {
		return sprintf(
			'ref=%s; by=%s; sig=%s',
			$ref,
			rawurlencode($senderUserId),
			$this->sign($ref, $senderUserId),
		);
	}

	/**
	 * Read the reference and the sender from a header this instance signed.
	 *
	 * @return array{ref: string, sender: string}|null null if the header is missing, malformed or not signed by this instance
	 */
	public function parseHeader(?string $headerValue): ?array {
		if ($headerValue === null
			|| preg_match('/^\s*ref=([A-Za-z0-9]{' . self::REF_LENGTH . '})\s*;\s*by=([^;\s]+)\s*;\s*sig=([0-9a-f]+)\s*$/', $headerValue, $matches) !== 1) {
			return null;
		}
		[, $ref, $encodedSender, $signature] = $matches;

		$sender = rawurldecode($encodedSender);
		if (!hash_equals($this->sign($ref, $sender), $signature)) {
			return null;
		}

		return ['ref' => $ref, 'sender' => $sender];
	}

	/**
	 * Attach the sensitivity label the user sees on each mail.
	 *
	 * @param Message[] $messages
	 */
	public function applyAssignedLabels(string $userId, array $messages): void {
		$resources = [];
		foreach ($messages as $message) {
			$ref = $message->getGovernanceRef();
			if ($ref !== null && $ref !== '') {
				$resources[$ref] = new ResourceReference(MessageResourceType::ID, $ref);
			}
		}

		$labelManager = $this->getLabelManager();
		if ($resources === [] || $labelManager === null) {
			return;
		}

		try {
			$assigned = $labelManager->getAssignedLabelsForResources(Actor::of(Principal::user($userId)), array_values($resources));
		} catch (GovernanceUnavailableException $e) {
			$this->logger->info('Governance became unavailable while reading mail labels', ['exception' => $e]);
			return;
		}

		foreach ($messages as $message) {
			$ref = $message->getGovernanceRef();
			if ($ref === null || !isset($resources[$ref])) {
				continue;
			}
			foreach ($assigned[$resources[$ref]->key()] ?? [] as $label) {
				if ($label->type === LabelType::Sensitivity) {
					$message->setGovernanceLabel($this->serializeLabel($label));
					break;
				}
			}
		}
	}

	private function sign(string $ref, string $senderUserId): string {
		return bin2hex($this->crypto->calculateHMAC(self::HEADER . "\n" . $ref . "\n" . $senderUserId));
	}

	private function getLabelManager(): ?ILabelManager {
		if (!interface_exists(ILabelManager::class)) {
			return null;
		}

		$labelManager = $this->container->get(ILabelManager::class);
		return $labelManager->isAvailable() ? $labelManager : null;
	}

	/**
	 * @return MailAssignedGovernanceLabel
	 */
	private function serializeLabel(ResourceLabel $label): array {
		return [
			'id' => $label->id,
			'name' => $label->displayName,
			'description' => $label->description,
			// Governance stores hex colors without the leading '#'
			'color' => $label->color === null ? null : '#' . ltrim($label->color, '#'),
		];
	}
}
