<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2020 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Service\Sync;

use OCA\Mail\Account;
use OCA\Mail\Contracts\IMailSearch;
use OCA\Mail\Db\Mailbox;
use OCA\Mail\Db\MessageMapper;
use OCA\Mail\Db\MessageTagChangeMapper;
use OCA\Mail\Exception\ClientException;
use OCA\Mail\Exception\MailboxLockedException;
use OCA\Mail\Exception\MailboxNotCachedException;
use OCA\Mail\Exception\ServiceException;
use OCA\Mail\IMAP\MailboxSync;
use OCA\Mail\IMAP\PreviewEnhancer;
use OCA\Mail\IMAP\Sync\Response;
use OCA\Mail\Protocol\ProtocolFactory;
use OCA\Mail\Service\Search\FilterStringParser;
use OCA\Mail\Service\Search\SearchQuery;
use OCP\AppFramework\Utility\ITimeFactory;
use Psr\Log\LoggerInterface;
use function array_map;

/**
 * @psalm-import-type MessageSyncState from MessageMapper
 */
class SyncService {
	// Matches PAGE_SIZE in src/store/constants.js, so a sync returns as many messages as a page of the list
	public const FIRST_PAGE_SIZE = 20;

	// Covers writers without a mailbox lock that commit after reading the clock, and clock drift between web and cron nodes
	public const CHANGE_MARGIN = 300;

	public function __construct(
		private ProtocolFactory $protocolFactory,
		private ImapToDbSynchronizer $synchronizer,
		private FilterStringParser $filterStringParser,
		private MessageMapper $messageMapper,
		private PreviewEnhancer $previewEnhancer,
		private LoggerInterface $logger,
		private MailboxSync $mailboxSync,
		private ITimeFactory $timeFactory,
		private IMailSearch $mailSearch,
		private MessageTagChangeMapper $messageTagChangeMapper,
	) {
	}

	/**
	 * @param Account $account
	 * @param Mailbox $mailbox
	 *
	 * @throws MailboxLockedException
	 * @throws ServiceException
	 */
	public function clearCache(Account $account, Mailbox $mailbox): void {
		$this->protocolFactory->messageConnector($account)->clearCache($account, $mailbox);
	}

	/**
	 * Run a (rather costly) sync to delete cached messages which are not present on IMAP anymore.
	 *
	 * @throws MailboxLockedException
	 * @throws ServiceException
	 */
	public function repairSync(Account $account, Mailbox $mailbox): void {
		$this->protocolFactory->messageConnector($account)->repairSync($account, $mailbox);
	}

	/**
	 * @param Account $account
	 * @param Mailbox $mailbox
	 * @param int $criteria
	 * @param bool $partialOnly
	 * @param string|null $filter
	 *
	 * @param int[] $knownIds
	 * @param int|null $changedSince syncedAt of the previous sync, to only return the known messages that changed since
	 * @param int[] $refreshIds known messages to return even if they didn't change
	 *
	 * @return Response
	 * @throws ClientException
	 * @throws MailboxLockedException
	 * @throws MailboxNotCachedException
	 * @throws ServiceException
	 */
	public function syncMailbox(Account $account,
		Mailbox $mailbox,
		int $criteria,
		bool $partialOnly,
		?int $lastMessageTimestamp,
		?array $knownIds = null,
		string $sortOrder = IMailSearch::ORDER_NEWEST_FIRST,
		?string $filter = null,
		bool $threaded = false,
		?int $changedSince = null,
		array $refreshIds = [],
	): Response {
		if ($partialOnly && !$mailbox->isCached()) {
			throw MailboxNotCachedException::from($mailbox);
		}
		$now = $this->timeFactory->getTime();
		// Web syncs need all three locks, which the synchronizer only tries to take after logging in to the mail server
		if ($mailbox->hasLocks($now)) {
			throw MailboxLockedException::from($mailbox);
		}

		$this->protocolFactory
			->mailboxConnector($account)
			->syncOne($account, $mailbox);

		$this->protocolFactory
			->messageConnector($account)
			->syncMailbox(
				$account,
				$mailbox,
				$this->logger,
				$criteria,
				$knownIds === null ? null : $this->messageMapper->findUidsForIds($mailbox, $knownIds),
				!$partialOnly,
			);

		if (!$partialOnly) {
			// The initial sync fills the cache of a mailbox the client has not
			// loaded yet; the client loads the first page from the message list
			// right after. Returning the cache as new messages here would send
			// every message of the mailbox through the preview enhancer.
			return new Response([], [], [], $mailbox->getStats());
		}

		$syncedAt = $now - self::CHANGE_MARGIN;
		$knownIds ??= [];
		$knownMessages = $this->messageMapper->findSyncStateByIds($mailbox, $knownIds);
		if ($knownMessages === []) {
			// Without a known message to anchor on, the client gets the first page and loads further pages itself
			return new Response(
				$this->mailSearch->findMessages(
					$account,
					$mailbox,
					$sortOrder,
					$filter,
					null,
					self::FIRST_PAGE_SIZE,
					$account->getUserId(),
					$threaded ? IMailSearch::VIEW_THREADED : IMailSearch::VIEW_SINGLETON,
					true,
				),
				[],
				$knownIds,
				$mailbox->getStats(),
				$syncedAt,
			);
		}

		$query = $filter === null ? null : $this->filterStringParser->parse($filter);
		return $this->getDatabaseSyncChanges(
			$account,
			$mailbox,
			$knownIds,
			$knownMessages,
			$lastMessageTimestamp,
			$sortOrder,
			$query,
			$threaded,
			$changedSince,
			$refreshIds,
			$syncedAt,
		);
	}

	/**
	 * @param int[] $knownIds
	 * @param non-empty-array<int, MessageSyncState> $knownMessages the known messages that are still in the mailbox
	 * @param int[] $refreshIds
	 *
	 * @todo does not work with text token search queries
	 */
	private function getDatabaseSyncChanges(Account $account,
		Mailbox $mailbox,
		array $knownIds,
		array $knownMessages,
		?int $lastMessageTimestamp,
		string $sortOrder,
		?SearchQuery $query,
		bool $threaded,
		?int $changedSince,
		array $refreshIds,
		int $syncedAt): Response {
		$newIds = $this->messageMapper->findNewIds(
			$mailbox,
			array_map(static fn (array $message): int => $message['sentAt'], $knownMessages),
			$lastMessageTimestamp,
			$sortOrder,
		);
		$matchingIds = array_keys($knownMessages);
		if ($query !== null) {
			$newIds = $this->messageMapper->findIdsByQuery($mailbox, $query, $sortOrder, null, null, $newIds, $threaded);
			$matchingIds = $this->messageMapper->findIdsByQuery($mailbox, $query, $sortOrder, null, null, $matchingIds, $threaded);
		}

		$changedIds = $matchingIds;
		// The cleanup may already have deleted tag changes after an older marker
		if ($changedSince !== null && $changedSince >= $this->timeFactory->getTime() + self::CHANGE_MARGIN - MessageTagChangeMapper::RETENTION) {
			$retagged = array_flip($this->messageTagChangeMapper->findMessageIdsChangedSince($account->getUserId(), $changedSince));
			$refresh = array_flip($refreshIds);
			$changedIds = array_values(array_filter($matchingIds, static function (int $id) use ($knownMessages, $changedSince, $retagged, $refresh): bool {
				['updatedAt' => $updatedAt, 'messageId' => $messageId] = $knownMessages[$id];
				return ($updatedAt !== null && $updatedAt >= $changedSince)
					|| ($messageId !== null && isset($retagged[$messageId]))
					|| isset($refresh[$id]);
			}));
		}

		$isNew = array_flip($newIds);
		$new = [];
		$changed = [];
		foreach ($this->messageMapper->findByMailboxAndIds($mailbox, $account->getUserId(), [...$newIds, ...$changedIds]) as $message) {
			if (isset($isNew[$message->getId()])) {
				$new[] = $message;
			} else {
				$changed[] = $message;
			}
		}

		$isMatching = array_flip($matchingIds);
		$unreadThreadIds = null;
		if ($threaded) {
			$threadRootIds = array_map(static fn (array $message): ?string => $message['threadRootId'], array_intersect_key($knownMessages, $isMatching));
			foreach ($new as $message) {
				$threadRootIds[$message->getId()] = $message->getThreadRootId();
			}
			$unreadThreadIds = $this->messageMapper->findIdsInUnreadThreads($mailbox, $threadRootIds);
			$inUnreadThread = array_flip($unreadThreadIds);
			// Browser tabs with JavaScript from before unreadThreadIds read the state from the changed messages
			foreach ([...$new, ...$changed] as $message) {
				$message->setThreadHasUnread(isset($inUnreadThread[$message->getId()]));
			}
		}

		return new Response(
			$this->previewEnhancer->process($account, $mailbox, $new),
			$changed,
			array_values(array_filter($knownIds, static fn (int $id): bool => !isset($isMatching[$id]) && !isset($isNew[$id]))),
			$mailbox->getStats(),
			$syncedAt,
			$unreadThreadIds,
		);
	}
}
