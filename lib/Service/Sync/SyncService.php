<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2020 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Service\Sync;

use Horde_Imap_Client;
use OCA\Mail\Account;
use OCA\Mail\Contracts\IMailSearch;
use OCA\Mail\Db\Mailbox;
use OCA\Mail\Db\Message;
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
use OCA\Mail\Service\GovernanceLabelService;
use OCA\Mail\Service\Search\FilterStringParser;
use OCA\Mail\Service\Search\SearchQuery;
use OCP\AppFramework\Utility\ITimeFactory;
use Psr\Log\LoggerInterface;
use function array_diff;
use function array_filter;
use function array_map;
use function array_values;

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
		private GovernanceLabelService $governanceLabelService,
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
	): Response {
		$isCached = $mailbox->isCached();
		if ($partialOnly && !$isCached) {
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
			);

		if (!$isCached) {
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
		$query?->setThreaded($threaded);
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
			$syncedAt,
		);
	}

	/**
	 * @param int[] $knownIds
	 * @param non-empty-array<int, MessageSyncState> $knownMessages the known messages that are still in the mailbox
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
		int $syncedAt): Response {
		$newIds = $this->messageMapper->findNewIds($mailbox, $knownIds, $lastMessageTimestamp, $sortOrder, $threaded);
		$order = $sortOrder === 'oldest' ? IMailSearch::ORDER_OLDEST_FIRST : IMailSearch::ORDER_NEWEST_FIRST;
		$isTrash = $mailbox->isSpecialUse(Horde_Imap_Client::SPECIALUSE_TRASH);
		$matchingIds = array_keys(array_filter($knownMessages, static fn (array $message): bool => $isTrash || !$message['deleted']));
		if ($query !== null) {
			$newIds = $this->messageMapper->findIdsByQuery($mailbox, $query, $order, null, null, $newIds, $threaded);
			$matchingIds = $this->messageMapper->findIdsByQuery($mailbox, $query, $order, null, null, $matchingIds, $threaded);
		}
		$new = $this->messageMapper->findByMailboxAndIds($mailbox, $account->getUserId(), $newIds, true);

		$changedIds = $matchingIds;
		// Half the retention, so the cleanup can't have deleted tag changes after the marker, even with clock drift or a slow sync
		if ($changedSince !== null && $changedSince >= $syncedAt - intdiv(MessageTagChangeMapper::RETENTION, 2)) {
			$retagged = array_flip($this->messageTagChangeMapper->findMessageIdsChangedSince($account->getUserId(), $changedSince));
			$changedIds = array_filter($matchingIds, static fn (int $id): bool => $knownMessages[$id]['updatedAt'] >= $changedSince
				|| isset($retagged[$knownMessages[$id]['messageId'] ?? '']));
		}
		$changed = $this->messageMapper->findByMailboxAndIds($mailbox, $account->getUserId(), $changedIds, true);
		if (!$isTrash) {
			$new = $this->withoutDeleted($new);
		}
		$idsInUnreadThreads = null;
		if ($threaded) {
			$new = $this->messageMapper->findThreadUnreadState($new);
			$idsInUnreadThreads = $this->messageMapper->findIdsInUnreadThreads($mailbox, array_map(static fn (array $message): ?string => $message['threadRootId'], $knownMessages));
			$inUnreadThread = array_flip($idsInUnreadThreads);
			// Browser tabs with JavaScript from before idsInUnreadThreads read the state from the changed messages
			foreach ($changed as $message) {
				$message->setThreadHasUnread(isset($inUnreadThread[$message->getId()]));
			}
		}

		$new = $this->previewEnhancer->process($account, $mailbox, $new);
		$this->governanceLabelService->applyAssignedLabels($account->getUserId(), [...$new, ...$changed]);

		return new Response(
			$new,
			$changed,
			array_values(array_diff($knownIds, $matchingIds)),
			$mailbox->getStats(),
			$syncedAt,
			$idsInUnreadThreads,
		);
	}

	/**
	 * @param Message[] $messages
	 * @return Message[]
	 */
	private function withoutDeleted(array $messages): array {
		return array_values(array_filter(
			$messages,
			static fn (Message $message): bool => $message->getFlagDeleted() !== true,
		));
	}
}
