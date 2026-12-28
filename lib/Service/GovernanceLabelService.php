<?php

declare(strict_types=1);

/*
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Service;

use InvalidArgumentException;
use NCU\Governance\Exception\GovernanceException;
use NCU\Governance\Exception\GovernanceUnavailableException;
use NCU\Governance\ILabelManager;
use NCU\Governance\LabelModification;
use NCU\Governance\LabelType;
use NCU\Governance\ResourceLabel;
use NCU\Resource\ResourceReference;
use OCA\Mail\Account;
use OCA\Mail\Db\LocalMessage;
use OCA\Mail\Db\Message;
use OCA\Mail\Db\MessageMapper;
use OCA\Mail\Exception\ClientException;
use OCA\Mail\Exception\GovernanceLabelNotAssignableException;
use OCA\Mail\Exception\GovernanceLabelNotInheritableException;
use OCA\Mail\Exception\ServiceException;
use OCA\Mail\Exception\SmimeDecryptException;
use OCA\Mail\Resource\MessageResourceType;
use OCP\Actor\Actor;
use OCP\Actor\Principal;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IL10N;
use OCP\Security\ICrypto;
use OCP\Security\ISecureRandom;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use function array_column;
use function array_filter;
use function array_key_first;
use function array_keys;
use function array_unique;
use function array_values;
use function bin2hex;
use function count;
use function explode;
use function hash_equals;
use function implode;
use function in_array;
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
 * @psalm-type MailGovernanceDraftLabel = array{labelId: string, labelReason: ?string, sourceRefs: list<non-empty-string>}
 */
class GovernanceLabelService {
	public const HEADER = 'X-NC-Governance-Resource';
	public const DRAFT_HEADER = 'X-NC-Governance-Draft';
	public const REF_LENGTH = 32;

	public function __construct(
		private ContainerInterface $container,
		private ICrypto $crypto,
		private ISecureRandom $secureRandom,
		private LoggerInterface $logger,
		private MessageMapper $messageMapper,
		private MailManager $mailManager,
		private IL10N $l10n,
		private MessagePermissionService $messagePermissionService,
	) {
	}

	public function isGovernanceAvailable(): bool {
		return $this->getLabelManager() !== null;
	}

	/**
	 * Sensitivity labels the user may assign to a new mail, empty while governance is unavailable.
	 *
	 * @return list<MailGovernanceLabel>
	 */
	public function getAssignableLabels(string $userId): array {
		return $this->findAssignableLabels($userId) ?? [];
	}

	/**
	 * @return list<MailGovernanceLabel>|null null while governance is unavailable
	 */
	private function findAssignableLabels(string $userId): ?array {
		$labelManager = $this->getLabelManager();
		if ($labelManager === null) {
			return null;
		}

		$actor = $this->getActor($userId);
		try {
			$resourceLabels = $labelManager->getAssignableLabelsForResourceType(
				$actor,
				MessageResourceType::ID,
				null,
				LabelType::Sensitivity,
			);
		} catch (GovernanceUnavailableException $e) {
			$this->logger->info('Governance became unavailable while reading assignable mail labels', ['exception' => $e]);
			return null;
		} catch (InvalidArgumentException $e) {
			$this->logger->warning('Mail messages are not registered as a governance resource type', ['exception' => $e]);
			return null;
		}

		$labels = [];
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
	 * Set the label of an outgoing mail that may forward other mails.
	 *
	 * A forward is a new resource with its own reference, but its sensitivity label is fixed to the
	 * label of the forwarded mails and the user cannot change it. The forwarder assigns that label as
	 * the sender of the new resource when the mail is sent.
	 *
	 * The forward is rejected if:
	 * - a forwarded mail does not belong to the user
	 * - the user may not forward a forwarded mail, e.g. because its label restricts sharing
	 * - the forwarded mails carry different sensitivity labels
	 * - the inherited label is not published to the user by a governance policy, so they could not assign it
	 * - a forwarded mail has a governance reference but the user sees no sensitivity label on it: governance
	 *   hides labels from users outside their policy, so the mail is treated as carrying a label the user
	 *   cannot assign, even if the sender removed the label since
	 * - governance is unavailable, so the labels of the forwarded mails cannot be read
	 *
	 * Mails attached as messages are forwarded mails as well, whether the client lists them or not.
	 *
	 * Only labelled mails carry a governance reference. Without such forwarded mails the user picks the
	 * label like for a new mail, and a newly picked label must be assignable by the user.
	 *
	 * The user is the owner of the account the mail is sent from, also when a delegate composes it. A
	 * delegate gets the labels of the owner, never their own, so they can do exactly what the owner can.
	 *
	 * @param list<int>|null $forwardedMessageIds database IDs of the forwarded mails, null to keep the mails the label was inherited from before
	 * @param array $attachments attachments of the request
	 *
	 * @throws GovernanceLabelNotInheritableException
	 * @throws GovernanceLabelNotAssignableException
	 */
	public function setRequestedLabel(string $userId, LocalMessage $message, ?string $labelId, ?string $reason, ?array $forwardedMessageIds, array $attachments): void {
		$sourceRefs = $forwardedMessageIds === null || $forwardedMessageIds === []
			? $this->getSourceRefs($message)
			: $this->findForwardedRefs($userId, $forwardedMessageIds);
		$attachedMessageIds = $this->getAttachedMessageIds($attachments);
		if ($attachedMessageIds !== []) {
			$sourceRefs = array_values(array_unique([...$sourceRefs, ...$this->findForwardedRefs($userId, $attachedMessageIds)]));
		}

		if ($sourceRefs === []) {
			$message->setGovernanceSourceRefs(null);
			$this->assertLabelAssignable($userId, $message, $labelId);
			$this->setLabel($message, $labelId, $reason);
			return;
		}

		$inheritedLabelId = $this->resolveInheritedLabelId($userId, $sourceRefs);
		$message->setGovernanceSourceRefs(implode(',', $sourceRefs));
		$this->setLabel($message, $inheritedLabelId, $reason);
	}

	/**
	 * Check before sending that a forward still carries the label of the forwarded mails.
	 *
	 * Between composing and sending, the label of a forwarded mail may change or stop allowing the user
	 * to forward it, or the label may be unpublished for the user or become unavailable together with governance.
	 *
	 * @throws ServiceException if the label of the forward is no longer the one of the forwarded mails
	 */
	public function verifyInheritedLabel(string $userId, LocalMessage $message): void {
		$sourceRefs = $this->getSourceRefs($message);
		if ($sourceRefs === []) {
			return;
		}

		try {
			$inheritedLabelId = $this->resolveInheritedLabelId($userId, $sourceRefs);
		} catch (GovernanceLabelNotInheritableException $e) {
			throw new ServiceException('The governance label of the forwarded mails cannot be inherited: ' . $e->getMessage(), 0, $e);
		}
		if ($inheritedLabelId !== $message->getGovernanceLabelId()) {
			throw new ServiceException('The governance label of the forwarded mails changed');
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
				$this->getActor($userId),
				new ResourceReference(MessageResourceType::ID, $ref),
				$labelId,
				$message->getGovernanceLabelReason(),
			);
		} catch (GovernanceException $e) {
			/** @psalm-suppress InvalidArgument GovernanceException is unknown to psalm on servers without governance */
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
	 * Header that keeps the label of a draft saved to the drafts mailbox, null if the draft has no label.
	 */
	public function buildDraftHeaderValue(LocalMessage $message, string $userId): ?string {
		$labelId = $message->getGovernanceLabelId();
		if ($labelId === null || $labelId === '') {
			return null;
		}

		$reason = $message->getGovernanceLabelReason() ?? '';
		$sourceRefs = implode(',', $this->getSourceRefs($message));
		return sprintf(
			'label=%s; reason=%s; sources=%s; by=%s; sig=%s',
			rawurlencode($labelId),
			rawurlencode($reason),
			$sourceRefs,
			rawurlencode($userId),
			$this->signDraft($labelId, $reason, $sourceRefs, $userId),
		);
	}

	/**
	 * Read the label of a draft from a header this instance signed for the user.
	 *
	 * @return MailGovernanceDraftLabel|null null if the header is missing, malformed or not signed for the user
	 */
	public function parseDraftHeader(?string $headerValue, string $userId): ?array {
		if ($headerValue === null
			|| preg_match('/^\s*label=([^;\s]+)\s*;\s*reason=([^;\s]*)\s*;\s*sources=([A-Za-z0-9,]*)\s*;\s*by=([^;\s]+)\s*;\s*sig=([0-9a-f]+)\s*$/', $headerValue, $matches) !== 1) {
			return null;
		}
		[, $encodedLabelId, $encodedReason, $sourceRefs, $encodedSender, $signature] = $matches;

		$labelId = rawurldecode($encodedLabelId);
		$reason = rawurldecode($encodedReason);
		if (rawurldecode($encodedSender) !== $userId
			|| !hash_equals($this->signDraft($labelId, $reason, $sourceRefs, $userId), $signature)) {
			return null;
		}

		return [
			'labelId' => $labelId,
			'labelReason' => $reason === '' ? null : $reason,
			'sourceRefs' => array_values(array_filter(explode(',', $sourceRefs))),
		];
	}

	/**
	 * Restore the label of a draft from the drafts mailbox and the forwarded mails it inherited the label from.
	 *
	 * @throws ClientException
	 * @throws DoesNotExistException
	 * @throws ServiceException
	 * @throws SmimeDecryptException
	 */
	public function restoreDraftLabel(Account $account, LocalMessage $message, int $draftId): void {
		if (!$this->isGovernanceAvailable()) {
			return;
		}

		$userId = $account->getUserId();
		$draft = $this->mailManager->getMessage($userId, $draftId);
		$mailbox = $this->mailManager->getMailbox($userId, $draft->getMailboxId());
		$draftLabel = $this->parseDraftHeader(
			$this->mailManager->getImapMessage($account, $mailbox, $draft)->getGovernanceDraftHeader(),
			$userId,
		);
		$message->setGovernanceLabelId($draftLabel['labelId'] ?? null);
		$message->setGovernanceSourceRefs($draftLabel === null || $draftLabel['sourceRefs'] === [] ? null : implode(',', $draftLabel['sourceRefs']));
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
			$assigned = $labelManager->getAssignedLabelsForResources($this->getActor($userId), array_values($resources));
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

	/**
	 * A label kept from an earlier save or from the draft in the drafts mailbox is not checked again, so a draft
	 * whose label was unpublished since can still be saved. Neither is a label while governance is unavailable.
	 * Both are checked when the mail is sent.
	 *
	 * @throws GovernanceLabelNotAssignableException
	 */
	private function assertLabelAssignable(string $userId, LocalMessage $message, ?string $labelId): void {
		if ($labelId === null || $labelId === '' || $labelId === $message->getGovernanceLabelId()) {
			return;
		}

		$assignableLabels = $this->findAssignableLabels($userId);
		if ($assignableLabels !== null && !in_array($labelId, array_column($assignableLabels, 'id'), true)) {
			throw new GovernanceLabelNotAssignableException($this->l10n->t('This sensitivity label cannot be used for messages sent from this account.'));
		}
	}

	/**
	 * @return list<non-empty-string>
	 */
	private function getSourceRefs(LocalMessage $message): array {
		$sourceRefs = $message->getGovernanceSourceRefs();
		return $sourceRefs === null || $sourceRefs === '' ? [] : array_values(array_filter(explode(',', $sourceRefs)));
	}

	/**
	 * @return list<int> database IDs of the mails attached as messages
	 */
	private function getAttachedMessageIds(array $attachments): array {
		$messageIds = [];
		foreach ($attachments as $attachment) {
			if (isset($attachment['id']) && in_array($attachment['type'] ?? null, ['message', 'message/rfc822'], true)) {
				$messageIds[] = (int)$attachment['id'];
			}
		}
		return $messageIds;
	}

	/**
	 * @param list<int> $messageIds
	 * @return list<non-empty-string> governance references of the labelled forwarded mails
	 *
	 * @throws GovernanceLabelNotInheritableException if a mail does not belong to the user
	 */
	private function findForwardedRefs(string $userId, array $messageIds): array {
		$refs = [];
		foreach ($messageIds as $messageId) {
			try {
				$ref = $this->messageMapper->findByUserId($userId, $messageId)->getGovernanceRef();
			} catch (DoesNotExistException $e) {
				throw new GovernanceLabelNotInheritableException($this->l10n->t('A forwarded message could not be found.'), 0, $e);
			}
			if ($ref !== null && $ref !== '') {
				$refs[$ref] = true;
			}
		}

		return array_keys($refs);
	}

	/**
	 * @param non-empty-list<non-empty-string> $refs
	 * @return string the sensitivity label shared by the forwarded mails
	 *
	 * @throws GovernanceLabelNotInheritableException
	 */
	private function resolveInheritedLabelId(string $userId, array $refs): string {
		if (!$this->messagePermissionService->canForward($userId, $refs)) {
			throw new GovernanceLabelNotInheritableException($this->l10n->t('The sensitivity label of the message does not allow you to forward it.'));
		}

		$labelManager = $this->getLabelManager();
		if ($labelManager === null) {
			throw new GovernanceLabelNotInheritableException($this->l10n->t('The sensitivity label of the forwarded message cannot be read right now. Please try again later.'));
		}

		$actor = $this->getActor($userId);
		$resources = [];
		foreach ($refs as $ref) {
			$resources[] = new ResourceReference(MessageResourceType::ID, $ref);
		}
		try {
			$assigned = $labelManager->getAssignedLabelsForResources($actor, $resources);
		} catch (GovernanceException $e) {
			/** @psalm-suppress InvalidArgument GovernanceException is unknown to psalm on servers without governance */
			throw new GovernanceLabelNotInheritableException($this->l10n->t('The sensitivity label of the forwarded message cannot be read right now. Please try again later.'), 0, $e);
		}

		$labelIds = [];
		foreach ($assigned as $labels) {
			$labelId = null;
			foreach ($labels as $label) {
				if ($label->type === LabelType::Sensitivity) {
					$labelId = $label->id;
					break;
				}
			}
			// A referenced mail was labelled when sent, a missing label is one governance hides from the user
			if ($labelId === null) {
				throw new GovernanceLabelNotInheritableException($this->l10n->t('The sensitivity label of the forwarded message is not available to you, so it cannot be forwarded.'));
			}
			$labelIds[$labelId] = true;
		}
		if (count($labelIds) > 1) {
			throw new GovernanceLabelNotInheritableException($this->l10n->t('The messages have different sensitivity labels and cannot be forwarded together.'));
		}

		// The forwarder assigns the label as the sender of the forward, which governance only allows for published labels
		$labelId = (string)array_key_first($labelIds);
		if (!in_array($labelId, array_column($this->getAssignableLabels($userId), 'id'), true)) {
			throw new GovernanceLabelNotInheritableException($this->l10n->t('The sensitivity label of the forwarded message is not available to you, so it cannot be forwarded.'));
		}

		return $labelId;
	}

	private function getActor(string $userId): Actor {
		if ($userId === '') {
			throw new InvalidArgumentException('Governance labels need a user');
		}
		return Actor::of(Principal::user($userId));
	}

	private function sign(string $ref, string $senderUserId): string {
		return bin2hex($this->crypto->calculateHMAC(self::HEADER . "\n" . $ref . "\n" . $senderUserId));
	}

	private function signDraft(string $labelId, string $reason, string $sourceRefs, string $userId): string {
		return bin2hex($this->crypto->calculateHMAC(self::DRAFT_HEADER . "\n" . $labelId . "\n" . $reason . "\n" . $sourceRefs . "\n" . $userId));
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
