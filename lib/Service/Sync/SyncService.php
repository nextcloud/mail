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
use OCA\Mail\Exception\ClientException;
use OCA\Mail\Exception\CouldNotConnectException;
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

class SyncService {
	// Matches PAGE_SIZE in src/store/constants.js, so a sync returns as many messages as a page of the list
	public const FIRST_PAGE_SIZE = 20;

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
		private RecentSync $recentSync,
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
	 * @param bool $acceptRecent answer from the database if another poll synchronized the mailbox a moment ago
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
		bool $acceptRecent = false,
	): Response {
		$isCached = $mailbox->isCached();
		if ($partialOnly && !$isCached) {
			throw MailboxNotCachedException::from($mailbox);
		}
		// Web syncs need all three locks, which the synchronizer only tries to take after logging in to the mail server
		if ($mailbox->hasLocks($this->timeFactory->getTime())) {
			throw MailboxLockedException::from($mailbox);
		}

		if (!$acceptRecent || !$isCached || !$this->recentSync->isRecent($mailbox)) {
			$startedAt = $this->timeFactory->getTime();
			try {
				$this->protocolFactory
					->mailboxConnector($account)
					->syncOne($account, $mailbox);

				$result = $this->protocolFactory
					->messageConnector($account)
					->syncMailbox(
						$account,
						$mailbox,
						$this->logger,
						$criteria,
						$knownIds === null ? null : $this->messageMapper->findUidsForIds($mailbox, $knownIds),
					);
			} catch (CouldNotConnectException $e) {
				$this->recentSync->forget($mailbox);
				throw $e;
			}
			if ($acceptRecent && $result->complete) {
				$this->recentSync->remember($mailbox, $startedAt);
			}
		}

		if (!$isCached) {
			// The initial sync fills the cache of a mailbox the client has not
			// loaded yet; the client loads the first page from the message list
			// right after. Returning the cache as new messages here would send
			// every message of the mailbox through the preview enhancer.
			return new Response([], [], [], $mailbox->getStats());
		}

		$knownIds ??= [];
		if ($knownIds === [] || $this->messageMapper->findUidsForIds($mailbox, $knownIds) === []) {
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
			);
		}

		$query = $filter === null ? null : $this->filterStringParser->parse($filter);
		$query?->setThreaded($threaded);
		return $this->getDatabaseSyncChanges(
			$account,
			$mailbox,
			$knownIds,
			$lastMessageTimestamp,
			$sortOrder,
			$query,
			$threaded
		);
	}

	/**
	 * @param Account $account
	 * @param Mailbox $mailbox
	 * @param int[] $knownIds
	 * @param SearchQuery $query
	 *
	 * @return Response
	 * @todo does not work with text token search queries
	 *
	 */
	private function getDatabaseSyncChanges(Account $account,
		Mailbox $mailbox,
		array $knownIds,
		?int $lastMessageTimestamp,
		string $sortOrder,
		?SearchQuery $query,
		bool $threaded): Response {
		$newIds = $this->messageMapper->findNewIds($mailbox, $knownIds, $lastMessageTimestamp, $sortOrder, $threaded);
		$order = $sortOrder === 'oldest' ? IMailSearch::ORDER_OLDEST_FIRST : IMailSearch::ORDER_NEWEST_FIRST;
		if ($query !== null) {
			$newIds = $this->messageMapper->findIdsByQuery($mailbox, $query, $order, null, null, $newIds, $threaded);
		}
		$new = $this->messageMapper->findByMailboxAndIds($mailbox, $account->getUserId(), $newIds, true);

		// TODO: $changed = $this->messageMapper->findChanged($account, $mailbox, $uids);
		if ($query !== null) {
			$changedIds = $this->messageMapper->findIdsByQuery($mailbox, $query, $order, null, null, $knownIds, $threaded);
		} else {
			$changedIds = $knownIds;
		}
		$changed = $this->messageMapper->findByMailboxAndIds($mailbox, $account->getUserId(), $changedIds, true);
		if (!$mailbox->isSpecialUse(Horde_Imap_Client::SPECIALUSE_TRASH)) {
			$new = $this->withoutDeleted($new);
			$changed = $this->withoutDeleted($changed);
		}
		if ($threaded) {
			$new = $this->messageMapper->findThreadUnreadState($new);
			$changed = $this->messageMapper->findThreadUnreadState($changed);
		}

		$stillKnownIds = array_map(static fn (Message $msg) => $msg->getId(), $changed);
		$vanished = array_values(array_diff($knownIds, $stillKnownIds));

		$new = $this->previewEnhancer->process($account, $mailbox, $new);
		$this->governanceLabelService->applyAssignedLabels($account->getUserId(), [...$new, ...$changed]);

		return new Response(
			$new,
			$changed,
			$vanished,
			$mailbox->getStats()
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
