<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\JMAP;

use JmapClient\Enums\Quota\QuotaResource;
use OCA\Mail\Account;
use OCA\Mail\Attachment;
use OCA\Mail\Contracts\IMessageConnector;
use OCA\Mail\Db\Mailbox;
use OCA\Mail\Db\MailboxMapper;
use OCA\Mail\Db\Message;
use OCA\Mail\Db\MessageMapper as DatabaseMessageMapper;
use OCA\Mail\Db\Tag;
use OCA\Mail\Events\MailboxCacheClearedEvent;
use OCA\Mail\Events\SynchronizationEvent;
use OCA\Mail\Exception\MailboxLockedException;
use OCA\Mail\Exception\ServiceException;
use OCA\Mail\Protocol\SyncResult;
use OCA\Mail\Service\JMAP\JmapOperationsService;
use OCA\Mail\Service\Quota;
use OCA\Mail\Service\Search\SearchQuery;
use OCP\AppFramework\Db\TTransactional;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * @psalm-import-type JmapEntityListFilter from JmapOperationsService
 */
class JmapMessageConnector implements IMessageConnector {
	use TTransactional;

	public function __construct(
		private readonly JmapOperationsService $jmapOperationsService,
		private readonly JmapMessageAdapter $jmapMessageAdapter,
		private readonly DatabaseMessageMapper $dbMessageMapper,
		private readonly MailboxMapper $mailboxMapper,
		private readonly IEventDispatcher $eventDispatcher,
		private readonly LoggerInterface $logger,
		private readonly IDBConnection $db,
	) {
	}

	#[\Override]
	public function syncAll(Account $account, bool $force = false): void {
		$rebuildThreads = false;
		foreach ($this->mailboxMapper->findAll($account) as $mailbox) {
			$syncSent = $account->getMailAccount()->getSentMailboxId() === $mailbox->getId() || $mailbox->isSpecialUse('sent');
			if (!$mailbox->isInbox() && !$mailbox->getSyncInBackground() && !$syncSent) {
				$this->logger->debug('Skipping mailbox sync for ' . $mailbox->getId());
				continue;
			}

			$this->logger->debug('Syncing ' . $mailbox->getId());
			try {
				$this->syncMailbox($account, $mailbox, $this->logger, 0, null, $force);
			} catch (MailboxLockedException $e) {
				$this->logger->info("Skipping mailbox {$mailbox->getId()}, another process is syncing it", [
					'exception' => $e,
				]);
			}
			$rebuildThreads = true;
		}

		$this->eventDispatcher->dispatchTyped(new SynchronizationEvent($account, $this->logger, $rebuildThreads));
	}

	#[\Override]
	public function syncMailbox(Account $account, Mailbox $mailbox, LoggerInterface $logger, int $criteria, ?array $knownUids = null, bool $force = false): SyncResult {
		$this->lockMailbox($mailbox);
		try {
			return $this->runSync($account, $mailbox);
		} finally {
			$this->unlockMailbox($mailbox);
		}
	}

	/**
	 * Warning: the caller has to ensure the mailbox is locked
	 *
	 * @throws MailboxLockedException if another process took over the locks
	 * @throws ServiceException
	 */
	private function runSync(Account $account, Mailbox $mailbox): SyncResult {
		if ($mailbox->getRemoteId() === null || $mailbox->getSelectable() === false) {
			return new SyncResult(state: $mailbox->getState());
		}

		// fetch delta from remote store
		$this->jmapOperationsService->connect($account);
		$delta = $this->jmapOperationsService->entityDelta($mailbox->getRemoteId(), $mailbox->getState() ?? '');
		if ($delta['state'] === $mailbox->getState()) {
			return new SyncResult(state: $mailbox->getState());
		}

		$addedUids = [];
		$modifiedUids = [];
		$deletedUids = [];

		// update local store - deletions
		if (isset($delta['deletions']) && $delta['deletions'] !== []) {
			$deletedMessages = $this->dbMessageMapper->findByRemoteIds($mailbox, $delta['deletions']);
			foreach ($deletedMessages as $key => $message) {
				$deletedUids[] = $message->getUid();
				unset($deletedMessages[$key]);
			}
			$this->refreshLocks($mailbox);
			$this->dbMessageMapper->deleteByRemoteIds($mailbox, ...$delta['deletions']);
		}

		$deltaIds = array_values(array_unique(array_merge($delta['additions'] ?? [], $delta['modifications'] ?? [])));
		$pages = $deltaIds === [] ? [] : $this->jmapOperationsService->entityFetchMessagePages(...$deltaIds);

		$nextUid = ($this->dbMessageMapper->findHighestUid($mailbox) ?? 0) + 1;

		foreach ($pages as $remoteMessages) {
			$this->refreshLocks($mailbox);
			$remoteIds = array_map(static fn (int|string $remoteId): string => (string)$remoteId, array_keys($remoteMessages));
			$localMessages = $this->dbMessageMapper->findByRemoteIds($mailbox, $remoteIds);
			$localMessages = $this->mapMessagesByRemoteId(...$localMessages);
			$addedMessages = [];
			$modifiedMessages = [];

			foreach ($remoteMessages as $remoteId => $remoteMessage) {
				$localMessage = $localMessages[$remoteId] ?? null;
				$uid = $localMessage?->getUid() ?? $nextUid++;
				if ($localMessage !== null) {
					$modifiedUids[] = $uid;
					$modifiedMessages[] = $this->mergeMessage($localMessage, $remoteMessage);
				} else {
					$remoteMessage->setMailboxId($mailbox->getId());
					$remoteMessage->setUid($uid);
					$addedUids[] = $uid;
					$addedMessages[] = $remoteMessage;
				}
			}

			if ($addedMessages !== []) {
				$this->dbMessageMapper->insertBulk($account, ...$addedMessages);
			}
			if ($modifiedMessages !== []) {
				$this->dbMessageMapper->updateBulk($account, true, ...$modifiedMessages);
			}
		}

		$this->refreshLocks($mailbox);
		$mailbox->setState($delta['state']);
		$this->mailboxMapper->update($mailbox);

		return new SyncResult(
			new: $addedUids,
			modified: $modifiedUids,
			deleted: $deletedUids,
			state: $mailbox->getState(),
			stats: ['rebuildThreads' => true],
		);
	}

	#[\Override]
	public function fetchMessages(Account $account, Mailbox $mailbox, bool $loadBody = false, Message ...$messages): array {
		$messages = $this->mapMessagesByRemoteId(...$messages);
		// retrieve message details from remote store
		$this->jmapOperationsService->connect($account);
		$remoteMessages = $this->jmapOperationsService->entityFetchNative(...array_keys($messages));
		// convert to model messages and preserve UIDs from local store
		$modelMessages = [];
		foreach ($remoteMessages as $remoteId => $remoteMessage) {
			$modelMessages[$remoteId] = $this->jmapMessageAdapter->convertToModelMessage($remoteMessage, $messages[$remoteId]->getUid(), $loadBody);
		}
		return $modelMessages;
	}

	#[\Override]
	public function findMessages(Account $account, Mailbox $mailbox, SearchQuery $searchQuery): array {
		if ($mailbox->getRemoteId() === null) {
			return [];
		}

		$this->jmapOperationsService->connect($account);
		$results = $this->jmapOperationsService->entityIdentifiers(
			$mailbox->getRemoteId(),
			$this->convertSearchQueryToFilters($searchQuery),
		);
		$messages = $this->dbMessageMapper->findByRemoteIds($mailbox, $results['list']);

		return array_map(
			static fn (Message $message): int => $message->getUid(),
			$messages,
		);
	}

	#[\Override]
	public function fetchMessageRaw(Account $account, Mailbox $mailbox, Message $message, bool $decrypt = false): ?string {
		$remoteId = $message->getRemoteId();
		if ($remoteId === null) {
			throw new ServiceException("Message {$message->getId()} does not have a remote id");
		}
		// retrieve from remote store
		$this->jmapOperationsService->connect($account);
		return $this->jmapOperationsService->entityFetchRaw($remoteId);
	}

	/**
	 * @return Attachment[]
	 */
	#[\Override]
	public function fetchAttachments(Account $account, Mailbox $mailbox, Message $message): array {
		$remoteId = $message->getRemoteId();
		if ($remoteId === null) {
			throw new ServiceException("Message {$message->getId()} does not have a remote id");
		}
		// retrieve from remote store
		$this->jmapOperationsService->connect($account);
		return $this->jmapOperationsService->attachmentFetch($remoteId);
	}

	#[\Override]
	public function fetchAttachment(Account $account, Mailbox $mailbox, Message $message, string $attachmentId): Attachment {
		$remoteId = $message->getRemoteId();
		if ($remoteId === null) {
			throw new ServiceException("Message {$message->getId()} does not have a remote id");
		}
		// retrieve from remote store
		$this->jmapOperationsService->connect($account);
		$attachment = $this->jmapOperationsService->attachmentFetch($remoteId, $attachmentId)[0] ?? null;

		if ($attachment === null) {
			throw new ServiceException("Attachment $attachmentId for message {$message->getId()} could not be retrieved from server");
		}
		return $attachment;
	}

	#[\Override]
	public function moveMessages(Account $account, Mailbox $targetMailbox, Mailbox $sourceMailbox, Message ...$messages): array {
		$targetRemoteId = $targetMailbox->getRemoteId();
		if ($targetRemoteId === null) {
			throw new ServiceException("Destination mailbox {$targetMailbox->getId()} does not have a remote id");
		}
		$messages = $this->mapMessagesByRemoteId(...$messages);
		// update remote store
		$this->jmapOperationsService->connect($account);
		$results = $this->jmapOperationsService->entityMove($targetRemoteId, ...array_keys($messages));
		// compute mutated messages with new mailbox id and uid if move was successful
		$mutatedMessages = [];
		$nextUid = ($this->dbMessageMapper->findHighestUid($targetMailbox) ?? 0) + 1;
		foreach ($results as $remoteId => $status) {
			if (!isset($messages[$remoteId]) || $status !== true) {
				continue;
			}
			$messages[$remoteId]->setMailboxId($targetMailbox->getId());
			$messages[$remoteId]->setUid($nextUid++);
			$mutatedMessages[] = $messages[$remoteId];
		}

		return $mutatedMessages;
	}

	#[\Override]
	public function deleteMessages(Account $account, Mailbox $mailbox, Message ...$messages): array {
		if ($messages === []) {
			return [];
		}
		$messages = $this->mapMessagesByRemoteId(...$messages);
		// update remote store
		$this->jmapOperationsService->connect($account);
		$results = $this->jmapOperationsService->entityDelete(...array_keys($messages));
		// collect the messages that were successfully deleted on the remote
		$mutatedMessages = [];
		foreach ($results as $remoteId => $status) {
			if (!isset($messages[$remoteId]) || $status !== true) {
				continue;
			}
			$mutatedMessages[] = $messages[$remoteId];
		}

		return $mutatedMessages;
	}

	#[\Override]
	public function flagMessages(Account $account, Mailbox $mailbox, string $flag, bool $value, Message ...$messages): array {
		if ($messages === []) {
			return [];
		}
		$messages = $this->mapMessagesByRemoteId(...$messages);
		$flag = $this->normalizeFlagForRemote($flag);
		// update remote store
		$this->jmapOperationsService->connect($account);
		$results = $this->jmapOperationsService->entityModifyFlags([$flag => $value], ...array_keys($messages));

		$mutatedMessages = [];
		foreach ($messages as $remoteId => $message) {
			$result = $results[$remoteId] ?? false;
			// a message that no longer exists on the remote is removed by the next sync
			if ($result === 'notFound') {
				continue;
			}
			if ($result !== true) {
				throw new ServiceException("Message {$message->getUid()} could not be flagged on remote");
			}
			$this->applyFlagValue($message, $flag, $value);
			$mutatedMessages[] = $message;
		}

		return $mutatedMessages;
	}

	#[\Override]
	public function tagMessages(Account $account, Mailbox $mailbox, Tag $tag, bool $value, Message ...$messages): array {
		return $this->flagMessages($account, $mailbox, $tag->getImapLabel(), $value, ...$messages);
	}

	#[\Override]
	public function markFolderRead(Account $account, Mailbox $mailbox): void {
		if ($mailbox->getRemoteId() === null) {
			return;
		}
		$flag = $this->normalizeFlagForRemote('seen');

		$this->jmapOperationsService->connect($account);
		$unread = $this->jmapOperationsService->entityIdentifiers(
			$mailbox->getRemoteId(),
			[['attribute' => 'tagAbsent', 'value' => $flag]],
		);
		if ($unread['list'] === []) {
			return;
		}
		$results = $this->jmapOperationsService->entityModifyFlags([$flag => true], ...$unread['list']);

		foreach ($unread['list'] as $remoteId) {
			$result = $results[$remoteId] ?? false;
			// a message deleted since the query is removed by the next sync
			if ($result === 'notFound') {
				continue;
			}
			if ($result !== true) {
				throw new ServiceException("Message $remoteId could not be marked as read on remote");
			}
		}
	}

	#[\Override]
	public function getQuota(Account $account): ?Quota {
		$this->jmapOperationsService->connect($account);

		// the storage quota closest to its limit is the one constraining the account
		$selected = null;
		foreach ($this->jmapOperationsService->quotaFetch() as $quota) {
			$used = $quota->used();
			$limit = $quota->hardLimit();
			if ($quota->resource() !== QuotaResource::Octets
				|| !in_array('Email', $quota->types() ?? [], true)
				|| $used === null
				|| $limit === null
				|| $limit <= 0) {
				continue;
			}
			if ($selected === null || $used / $limit > $selected->getUsage() / $selected->getLimit()) {
				$selected = new Quota($used, $limit);
			}
		}

		return $selected;
	}

	#[\Override]
	public function clearCache(Account $account, Mailbox $mailbox): void {
		$this->lockMailbox($mailbox);
		try {
			$this->resetCache($account, $mailbox);
		} finally {
			$this->unlockMailbox($mailbox);
		}
	}

	/**
	 * Warning: the caller has to ensure the mailbox is locked
	 *
	 * @throws ServiceException
	 */
	private function resetCache(Account $account, Mailbox $mailbox): void {
		try {
			$this->atomicRetry(function () use ($account, $mailbox): void {
				$this->dbMessageMapper->deleteAll($mailbox);
				$mailbox->setState(null);
				$this->mailboxMapper->update($mailbox);
				$this->eventDispatcher->dispatchTyped(new MailboxCacheClearedEvent($account, $mailbox));
			}, $this->db);
		} catch (Throwable $e) {
			// Releasing the locks saves all changed fields, so it would store the cleared state despite the rollback
			$mailbox->resetUpdatedFields();
			throw new ServiceException("Could not clear the cache of mailbox {$mailbox->getId()}: " . $e->getMessage(), 0, $e);
		}
	}

	#[\Override]
	public function repairSync(Account $account, Mailbox $mailbox): void {
		$this->lockMailbox($mailbox);
		try {
			$this->resetCache($account, $mailbox);
			$this->logger->debug('Repairing JMAP mailbox cache for ' . $mailbox->getId());
			$this->runSync($account, $mailbox);
		} finally {
			$this->unlockMailbox($mailbox);
		}
	}

	/**
	 * @throws MailboxLockedException if another process is syncing the mailbox
	 */
	private function lockMailbox(Mailbox $mailbox): void {
		$this->mailboxMapper->lockForNewSync($mailbox);
		$this->mailboxMapper->lockForChangeSync($mailbox);
		$this->mailboxMapper->lockForVanishedSync($mailbox);

		// Fatal errors, like running out of memory, skip the finally blocks
		register_shutdown_function($this->unlockMailbox(...), $mailbox);
	}

	/**
	 * @throws MailboxLockedException if another process took over the locks
	 */
	private function refreshLocks(Mailbox $mailbox): void {
		$this->mailboxMapper->refreshSyncLocks($mailbox, new: true, changed: true, vanished: true);
	}

	private function unlockMailbox(Mailbox $mailbox): void {
		if ($mailbox->getSyncVanishedLock() !== null) {
			$this->mailboxMapper->unlockFromVanishedSync($mailbox);
		}
		if ($mailbox->getSyncChangedLock() !== null) {
			$this->mailboxMapper->unlockFromChangedSync($mailbox);
		}
		if ($mailbox->getSyncNewLock() !== null) {
			$this->mailboxMapper->unlockFromNewSync($mailbox);
		}
	}

	#[\Override]
	public function isPermflagsEnabled(Account $account, Mailbox $mailbox): bool {
		return true;
	}

	/**
	 * @return list<JmapEntityListFilter>
	 */
	private function convertSearchQueryToFilters(SearchQuery $searchQuery): array {
		$filters = [];
		foreach ($searchQuery->getBodies() as $textToken) {
			$filters[] = [
				'attribute' => 'body',
				'value' => $textToken,
			];
		}

		return $filters;
	}

	/**
	 * @return array<string, Message>
	 */
	private function mapMessagesByRemoteId(Message ...$messages): array {
		$mapped = [];
		foreach ($messages as $message) {
			$rid = $message->getRemoteId();
			if ($rid === null) {
				throw new ServiceException("Message {$message->getId()} does not have a remote id");
			}
			$mapped[$rid] = $message;
		}
		return $mapped;
	}

	private function mergeMessage(Message $target, Message $source): Message {
		$target->setRemoteId($source->getRemoteId());
		$target->setMessageId($source->getMessageId());
		$target->setInReplyTo($source->getInReplyTo());
		$target->setReferences($source->getReferences());
		$target->setThreadRootId($source->getThreadRootId());
		$target->setSubject($source->getSubject());
		$target->setSentAt($source->getSentAt());
		$target->setFlagAnswered($source->getFlagAnswered() === true);
		$target->setFlagDeleted($source->getFlagDeleted() === true);
		$target->setFlagDraft($source->getFlagDraft() === true);
		$target->setFlagFlagged($source->getFlagFlagged() === true);
		$target->setFlagSeen($source->getFlagSeen() === true);
		$target->setFlagForwarded($source->getFlagForwarded() === true);
		$target->setFlagJunk($source->getFlagJunk() === true);
		$target->setFlagNotjunk($source->getFlagNotjunk() === true);
		$target->setFlagImportant($source->getFlagImportant() === true);
		$target->setFlagMdnsent($source->getFlagMdnsent() === true);
		$target->setPreviewText($source->getPreviewText());
		$target->setFlagAttachments($source->getFlagAttachments());
		$target->setStructureAnalyzed($source->getStructureAnalyzed() === true);
		$target->setGovernanceRef($source->getGovernanceRef());
		$target->setGovernanceSender($source->getGovernanceSender());
		$target->setUpdatedAt($source->getUpdatedAt());
		$target->setFrom($source->getFrom());
		$target->setTo($source->getTo());
		$target->setCc($source->getCc());
		$target->setBcc($source->getBcc());
		$target->setTags($source->getTags());

		return $target;
	}

	private function findLocalMessageByUid(Mailbox $mailbox, int $uid): Message {
		$messages = $this->dbMessageMapper->findByUids($mailbox, [$uid]);
		if ($messages === []) {
			throw new ServiceException("Message $uid does not exist locally");
		}

		return $messages[0];
	}

	private function normalizeFlagForRemote(string $flag): string {
		return match ($flag) {
			'seen' => '$seen',
			'flagged' => '$flagged',
			'deleted' => '$deleted',
			'draft' => '$draft',
			'answered' => '$answered',
			'forwarded' => '$forwarded',
			'junk' => '$junk',
			'notjunk' => '$notjunk',
			'mdnsent' => '$mdnsent',
			'important' => Tag::LABEL_IMPORTANT,
			default => $flag,
		};
	}

	private function applyFlagValue(Message $message, string $flag, bool $value): void {
		switch ($flag) {
			case '$seen':
			case '$flagged':
			case '$deleted':
			case '$draft':
			case '$answered':
			case '$forwarded':
				$message->setFlag(ltrim($flag, '$'), $value);
				break;
			case '$junk':
			case '$notjunk':
			case '$phishing':
			case '$mdnsent':
			case Tag::LABEL_IMPORTANT:
				$message->setFlag($flag, $value);
				break;
			default:
				$this->applyTagValue($message, $flag, $value);
				break;
		}
	}

	private function applyTagValue(Message $message, string $flag, bool $value): void {
		$tags = $message->getTags();

		if ($value) {
			foreach ($tags as $tag) {
				if ($tag->getImapLabel() === $flag) {
					return;
				}
			}

			$tag = new Tag();
			$tag->setImapLabel($flag);
			$tag->setDisplayName($flag);
			$tag->setColor('');
			$tag->setIsDefaultTag(false);
			$tags[] = $tag;
		} else {
			$tags = array_values(array_filter(
				$tags,
				static fn (Tag $tag): bool => $tag->getImapLabel() !== $flag,
			));
		}

		$message->setTags($tags);
	}

}
