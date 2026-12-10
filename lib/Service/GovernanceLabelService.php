<?php

declare(strict_types=1);

/*
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Service;

use NCU\Governance\ILabelManager;
use NCU\Governance\LabelModification;
use NCU\Governance\LabelType;
use NCU\Governance\ResourceLabel;
use OCA\Mail\Resource\MessageResourceType;
use OCP\Actor\Actor;
use OCP\Actor\Principal;
use OCP\IConfig;
use Psr\Container\ContainerInterface;
use function interface_exists;

/**
 * @psalm-type MailGovernanceLabel = array{id: string, name: string, description: ?string, color: ?string, priority: int, assignable: bool}
 */
class GovernanceLabelService {
	public const HEADER = 'X-NC-Governance-Label';

	/** @var array<string, array<array-key, MailGovernanceLabel>> */
	private array $labelsCache = [];

	public function __construct(
		private ContainerInterface $container,
		private IConfig $config,
	) {
	}

	public function isGovernanceAvailable(): bool {
		return $this->getLabelManager()?->isAvailable() ?? false;
	}

	/**
	 * List the sensitivity labels the user may see for mails.
	 *
	 * @return array<array-key, MailGovernanceLabel> indexed by label ID
	 */
	public function getLabels(string $userId): array {
		if (isset($this->labelsCache[$userId])) {
			return $this->labelsCache[$userId];
		}

		$labelManager = $this->getLabelManager();
		if ($labelManager === null) {
			return [];
		}

		$labels = [];
		$resourceLabels = $labelManager->getAssignableLabelsForResourceType(
			Actor::of(Principal::user($userId)),
			MessageResourceType::ID,
			LabelType::Sensitivity,
		);
		foreach ($resourceLabels as $label) {
			$labels[$label->id] = $this->serializeLabel($label);
		}

		return $this->labelsCache[$userId] = $labels;
	}

	/**
	 * Whether the user may mark an outgoing message with the label.
	 */
	public function canAssign(string $userId, string $labelId): bool {
		return $this->getLabels($userId)[$labelId]['assignable'] ?? false;
	}

	/**
	 * Build the mail header value marking a message with a governance label.
	 */
	public function buildHeaderValue(string $labelId): string {
		return sprintf(
			'id=%s; origin=%s',
			$labelId,
			$this->config->getSystemValueString('instanceid'),
		);
	}

	/**
	 * Parse a X-NC-Governance-Label header value and return the label ID if
	 * it originates from this instance.
	 */
	public function parseHeaderLabelId(?string $headerValue): ?string {
		if ($headerValue === null || $headerValue === '') {
			return null;
		}

		if (preg_match('/^\s*id=([^;\s]+)\s*;\s*origin=(\S+)\s*$/', $headerValue, $matches) !== 1) {
			return null;
		}
		[, $labelId, $origin] = $matches;

		if ($origin !== $this->config->getSystemValueString('instanceid')) {
			return null;
		}

		return $labelId;
	}

	private function getLabelManager(): ?ILabelManager {
		if (!interface_exists(ILabelManager::class)) {
			return null;
		}

		return $this->container->get(ILabelManager::class);
	}

	/**
	 * @return MailGovernanceLabel
	 */
	private function serializeLabel(ResourceLabel $label): array {
		return [
			'id' => $label->id,
			'name' => $label->displayName,
			'description' => $label->description,
			// Governance stores hex colors without the leading '#'
			'color' => $label->color === null ? null : '#' . ltrim($label->color, '#'),
			'priority' => $label->priority,
			// A reason cannot be recorded for a label that only travels in a mail header
			'assignable' => $label->canAssign === LabelModification::Yes,
		];
	}
}
