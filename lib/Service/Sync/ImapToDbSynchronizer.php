<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2020 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Service\Sync;

use Horde_Imap_Client;
use Horde_Imap_Client_Base;
use Horde_Imap_Client_Exception;
use Horde_Imap_Client_Ids;
use OCA\Mail\Account;
use OCA\Mail\Cache\HordeSyncTokenParser;
use OCA\Mail\Db\Mailbox;
use OCA\Mail\Db\MailboxMapper;
use OCA\Mail\Db\Message;
use OCA\Mail\Db\MessageMapper as DatabaseMessageMapper;
use OCA\Mail\Db\Tag;
use OCA\Mail\Db\TagMapper;
use OCA\Mail\Events\MailboxCacheClearedEvent;
use OCA\Mail\Events\NewMessagesSynchronized;
use OCA\Mail\Events\SynchronizationEvent;
use OCA\Mail\Exception\ClientException;
use OCA\Mail\Exception\CouldNotConnectException;
use OCA\Mail\Exception\IncompleteSyncException;
use OCA\Mail\Exception\MailboxDoesNotSupportModSequencesException;
use OCA\Mail\Exception\MailboxLockedException;
use OCA\Mail\Exception\MailboxNotCachedException;
use OCA\Mail\Exception\ServiceException;
use OCA\Mail\Exception\UidValidityChangedException;
use OCA\Mail\IMAP\MessageMapper as ImapMessageMapper;
use OCA\Mail\IMAP\Sync\Request;
use OCA\Mail\IMAP\Sync\Synchronizer;
use OCA\Mail\Model\IMAPMessage;
use OCA\Mail\Protocol\ProtocolFactory;
use OCA\Mail\Service\Classification\NewMessagesClassifier;
use OCA\Mail\Service\MailManager;
use OCA\Mail\Support\PerformanceLogger;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\TTransactional;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;
use Throwable;
use function array_chunk;
use function array_diff;
use function array_keys;
use function array_map;
use function register_shutdown_function;
use function sort;
use function sprintf;

class ImapToDbSynchronizer {
	use TTransactional;

	/** @var int */
	public const MAX_NEW_MESSAGES = 5000;
	public const SYNC_CHUNK_SIZE = 500;
	public const RETRY_CHUNK_SIZE = 50;
	public const REFUSAL_SAMPLE_SIZE = 30;
	/** Longer than Horde's read timeout of two minutes, so that one hanging FETCH does not end the sample */
	public const REFUSAL_SAMPLE_SECONDS = 180;
	public const WEB_INITIAL_SYNC_SECONDS = 10;

	/** @var IEventDispatcher */
	private $dispatcher;

	public function __construct(
		private DatabaseMessageMapper $dbMapper,
		private ProtocolFactory $protocolFactory,
		private ImapMessageMapper $imapMapper,
		private MailboxMapper $mailboxMapper,
		DatabaseMessageMapper $messageMapper,
		private Synchronizer $synchronizer,
		IEventDispatcher $dispatcher,
		private PerformanceLogger $performanceLogger,
		private LoggerInterface $logger,
		private MailManager $mailManager,
		private TagMapper $tagMapper,
		private NewMessagesClassifier $newMessagesClassifier,
		private IDBConnection $db,
		private ITimeFactory $timeFactory,
		private HordeSyncTokenParser $syncTokenParser,
	) {
		$this->dispatcher = $dispatcher;
	}

	/**
	 * @throws ClientException
	 * @throws ServiceException
	 */
	public function syncAccount(Account $account,
		LoggerInterface $logger,
		bool $force = false,
		int $criteria = Horde_Imap_Client::SYNC_NEWMSGSUIDS | Horde_Imap_Client::SYNC_FLAGSUIDS | Horde_Imap_Client::SYNC_VANISHEDUIDS): void {
		$rebuildThreads = false;
		$failure = null;
		$trashMailboxId = $account->getMailAccount()->getTrashMailboxId();
		$snoozeMailboxId = $account->getMailAccount()->getSnoozeMailboxId();
		$sentMailboxId = $account->getMailAccount()->getSentMailboxId();
		$trashRetentionDays = $account->getMailAccount()->getTrashRetentionDays();

		foreach ($this->mailboxMapper->findAll($account) as $mailbox) {
			$syncTrash = $trashMailboxId === $mailbox->getId() && $trashRetentionDays !== null;
			$syncSnooze = $snoozeMailboxId === $mailbox->getId();
			$syncSent = $sentMailboxId === $mailbox->getId() || $mailbox->isSpecialUse('sent');

			if (!$syncTrash && !$mailbox->isInbox() && !$syncSnooze && !$mailbox->getSyncInBackground() && !$syncSent) {
				$logger->debug("Skipping mailbox sync for {$mailbox->getId()}");
				continue;
			}
			$logger->debug("Syncing {$mailbox->getId()}");
			$client = $this->protocolFactory->imapClient($account);
			try {
				if ($this->sync(
					$account,
					$client,
					$mailbox,
					$logger,
					$criteria,
					null,
					$force,
					true
				)) {
					$rebuildThreads = true;
				}
			} catch (MailboxLockedException $e) {
				$logger->info("Skipping mailbox {$mailbox->getId()}, another process is syncing it", [
					'exception' => $e,
				]);
			} catch (IncompleteSyncException $e) {
				// occ mail:account:sync then runs the sync again
				throw $e;
			} catch (CouldNotConnectException $e) {
				// Without a login, all other mailboxes would fail as well
				$failure = $e;
				break;
			} catch (ServiceException $e) {
				$logger->error("Could not sync mailbox {$mailbox->getId()}, continuing with the next one", [
					'exception' => $e,
				]);
				$failure ??= $e;
				// Horde doesn't enable QRESYNC again when it reconnects, and the server then refuses to open a mailbox
				$this->protocolFactory->releaseClients($account);
			}
		}

		$this->dispatcher->dispatchTyped(
			new SynchronizationEvent(
				$account,
				$logger,
				$rebuildThreads,
			)
		);

		if ($failure !== null) {
			throw $failure;
		}
	}

	/**
	 * Clear all cached data of a mailbox
	 *
	 * @param Account $account
	 * @param Mailbox $mailbox
	 *
	 * @throws MailboxLockedException
	 * @throws ServiceException
	 */
	public function clearCache(Account $account,
		Mailbox $mailbox): void {
		$id = $account->getId() . ':' . $mailbox->getName();
		try {
			$this->mailboxMapper->lockForNewSync($mailbox);
			$this->mailboxMapper->lockForChangeSync($mailbox);
			$this->mailboxMapper->lockForVanishedSync($mailbox);
			// The reset only saves tokens that differ from the loaded ones
			$this->mailboxMapper->reloadSyncTokens($mailbox);

			$this->resetCache($account, $mailbox);
		} catch (Throwable $e) {
			throw new ServiceException("Could not clear mailbox cache for $id: " . $e->getMessage(), 0, $e);
		} finally {
			$this->mailboxMapper->unlockFromNewSync($mailbox);
			$this->mailboxMapper->unlockFromChangedSync($mailbox);
			$this->mailboxMapper->unlockFromVanishedSync($mailbox);
		}
	}

	/**
	 * Wipe all cached messages of a mailbox from the database
	 *
	 * Warning: the caller has to ensure the mailbox is locked
	 *
	 * @param Account $account
	 * @param Mailbox $mailbox
	 */
	private function resetCache(Account $account, Mailbox $mailbox): void {
		$id = $account->getId() . ':' . $mailbox->getName();
		$this->atomicRetry(function () use ($account, $mailbox): void {
			$this->dbMapper->deleteAll($mailbox);
			$mailbox->setSyncNewToken(null);
			$mailbox->setSyncChangedToken(null);
			$mailbox->setSyncVanishedToken(null);
			$this->mailboxMapper->update($mailbox);
			$this->dispatcher->dispatchTyped(new MailboxCacheClearedEvent($account, $mailbox));
		}, $this->db);
		$this->logger->debug("All messages of $id cleared");
	}

	/**
	 * @throws ClientException
	 * @throws MailboxNotCachedException
	 * @throws ServiceException
	 * @return bool whether to rebuild threads or not
	 */
	public function sync(Account $account,
		Horde_Imap_Client_Base $client,
		Mailbox $mailbox,
		LoggerInterface $logger,
		int $criteria = Horde_Imap_Client::SYNC_NEWMSGSUIDS | Horde_Imap_Client::SYNC_FLAGSUIDS | Horde_Imap_Client::SYNC_VANISHEDUIDS,
		?array $knownUids = null,
		bool $force = false,
		bool $batchSync = false): bool {

		// Slow mail servers would let web requests run into the timeout of a proxy. The browser continues with the next request.
		$deadline = $batchSync ? null : $this->timeFactory->getTime() + self::WEB_INITIAL_SYNC_SECONDS;
		$rebuildThreads = true;
		try {
			// Also for folders that can't be selected, so that a successful sync proves the login.
			// Fetching capabilities needs it as well.
			$client->login();
		} catch (Horde_Imap_Client_Exception $e) {
			$mailAccount = $account->getMailAccount();
			throw new CouldNotConnectException($e, 'IMAP', $mailAccount->getInboundHost(), $mailAccount->getInboundPort());
		}

		if ($mailbox->getSelectable() === false) {
			return $rebuildThreads;
		}

		// There is no partial sync when using QRESYNC. As per RFC the client will always pull
		// all changes. This is a cheap operation when using QRESYNC as the server keeps track
		// of a client's state through the sync token. We could just update the sync tokens and
		// call it a day because Horde caches unrelated/unrequested changes until the next
		// operation. However, our cache is not reliable as some instance might use APCu which
		// isn't shared between cron and web requests.
		$hasQresync = false;
		if ($client->capability->isEnabled('QRESYNC')) {
			$this->logger->debug('Forcing full sync due to QRESYNC');
			$hasQresync = true;
			$criteria |= Horde_Imap_Client::SYNC_NEWMSGSUIDS
				| Horde_Imap_Client::SYNC_FLAGSUIDS
				| Horde_Imap_Client::SYNC_VANISHEDUIDS;
		}
		if ($force) {
			$criteria |= Horde_Imap_Client::SYNC_NEWMSGSUIDS
				| Horde_Imap_Client::SYNC_FLAGSUIDS
				| Horde_Imap_Client::SYNC_VANISHEDUIDS;
		}

		if ($criteria & Horde_Imap_Client::SYNC_NEWMSGSUIDS) {
			$logger->debug("Locking mailbox {$mailbox->getId()} for new messages sync");
			$this->mailboxMapper->lockForNewSync($mailbox);
		}
		if ($criteria & Horde_Imap_Client::SYNC_FLAGSUIDS) {
			$logger->debug("Locking mailbox {$mailbox->getId()} for changed messages sync");
			$this->mailboxMapper->lockForChangeSync($mailbox);
		}
		if ($criteria & Horde_Imap_Client::SYNC_VANISHEDUIDS) {
			$logger->debug("Locking mailbox {$mailbox->getId()} for vanished messages sync");
			$this->mailboxMapper->lockForVanishedSync($mailbox);
		}

		register_shutdown_function(function () use ($criteria, $logger, $mailbox) {
			$this->unlockMailbox($criteria, $logger, $mailbox);
		});

		try {
			$this->mailboxMapper->reloadSyncTokens($mailbox);
			if ($force
				|| $mailbox->getSyncNewToken() === null
				|| $mailbox->getSyncChangedToken() === null
				|| $mailbox->getSyncVanishedToken() === null) {
				$logger->debug("Running initial sync for {$mailbox->getId()}");
				$this->runInitialSync($client, $account, $mailbox, $logger, $criteria, $deadline);
			} else {
				try {
					$logger->debug("Running partial sync for {$mailbox->getId()} with criteria $criteria");
					// Only rebuild threads if there were new or vanished messages
					$rebuildThreads = $this->runPartialSync($client, $account, $mailbox, $logger, $hasQresync, $criteria, $knownUids);
				} catch (UidValidityChangedException $e) {
					$logger->warning("Mailbox UID validity changed. Wiping cache and performing full sync for {$mailbox->getId()}");
					$this->refreshLocks($criteria, $mailbox);
					$this->resetCache($account, $mailbox);
					$logger->debug("Running initial sync for {$mailbox->getId()} after cache reset");
					$this->runInitialSync($client, $account, $mailbox, $logger, $criteria, $deadline);
				} catch (MailboxDoesNotSupportModSequencesException $e) {
					$logger->warning("Mailbox does not support mod-sequences error occurred. Wiping cache and performing full sync for {$mailbox->getId()}", [
						'exception' => $e,
					]);
					$this->refreshLocks($criteria, $mailbox);
					$this->resetCache($account, $mailbox);
					$logger->debug("Running initial sync for {$mailbox->getId()} after cache reset - no mod-sequences error");
					$this->runInitialSync($client, $account, $mailbox, $logger, $criteria, $deadline);
				}
			}
		} catch (ServiceException|MailboxLockedException $e) {
			// Just rethrow, don't wrap into another exception
			throw $e;
		} catch (Throwable $e) {
			throw new ServiceException("Sync failed for {$account->getId()}:{$mailbox->getName()}: {$e->getMessage()}", 0, $e);
		} finally {
			$this->unlockMailbox($criteria, $logger, $mailbox);
		}

		if (!$batchSync) {
			$this->dispatcher->dispatchTyped(
				new SynchronizationEvent(
					$account,
					$this->logger,
					$rebuildThreads,
				)
			);
		}

		return $rebuildThreads;
	}

	/**
	 * @throws MailboxLockedException if another process took over a lock of this sync
	 */
	private function refreshLocks(int $criteria, Mailbox $mailbox): void {
		$this->mailboxMapper->refreshSyncLocks(
			$mailbox,
			($criteria & Horde_Imap_Client::SYNC_NEWMSGSUIDS) !== 0,
			($criteria & Horde_Imap_Client::SYNC_FLAGSUIDS) !== 0,
			($criteria & Horde_Imap_Client::SYNC_VANISHEDUIDS) !== 0,
		);
	}

	private function unlockMailbox(int $criteria, LoggerInterface $logger, Mailbox $mailbox): void {
		if (($criteria & Horde_Imap_Client::SYNC_VANISHEDUIDS)
			&& $mailbox->getSyncVanishedLock() !== null) {
			$logger->debug("Unlocking mailbox {$mailbox->getId()} from vanished messages sync");
			$this->mailboxMapper->unlockFromVanishedSync($mailbox);
		}
		if (($criteria & Horde_Imap_Client::SYNC_FLAGSUIDS)
			&& $mailbox->getSyncChangedLock() !== null) {
			$logger->debug("Unlocking mailbox {$mailbox->getId()} from changed messages sync");
			$this->mailboxMapper->unlockFromChangedSync($mailbox);
		}
		if (($criteria & Horde_Imap_Client::SYNC_NEWMSGSUIDS)
			&& $mailbox->getSyncNewLock() !== null) {
			$logger->debug("Unlocking mailbox {$mailbox->getId()} from new messages sync");
			$this->mailboxMapper->unlockFromNewSync($mailbox);
		}
	}

	/**
	 * @throws ServiceException
	 * @throws IncompleteSyncException
	 * @throws MailboxLockedException
	 */
	private function runInitialSync(
		Horde_Imap_Client_Base $client,
		Account $account,
		Mailbox $mailbox,
		LoggerInterface $logger,
		int $criteria,
		?int $deadline): void {
		$perf = $this->performanceLogger->startWithLogger(
			"Initial sync {$account->getId()}:{$mailbox->getName()}",
			$logger
		);

		// Cache-enabled client for HIGHESTMODSEQ (commit 7980d9e40), read before fetching for mail arriving meanwhile
		$syncToken = $mailbox->getInitialSyncToken() ?? $client->getSyncToken($mailbox->getName());
		// Messages from this UID on arrived or were moved here after the first run started. The first partial sync fetches them.
		$nextUid = $this->syncTokenParser->parseSyncToken($syncToken)->getNextUid();

		// Use a no-cache client to fetch the messages. Horde accumulates cache
		// state with every chunk, causing a memory leak on large mailboxes
		// (commit e50c214ff).
		$noCacheClient = $this->protocolFactory->imapClient($account, false);
		$hasStoredMessages = false;
		try {
			if ($mailbox->getSyncChangedToken() === null) {
				if ($this->hasGapBelowCachedMessages($noCacheClient, $mailbox)) {
					$this->refreshLocks($criteria, $mailbox);
					$this->resetCache($account, $mailbox);
				}
				// Later runs of an incomplete sync need the token of the first one to not skip the changes since then.
				$mailbox->setSyncChangedToken($syncToken);
				$mailbox->setSyncVanishedToken($syncToken);
				$this->mailboxMapper->update($mailbox);
			}

			$highestKnownUid = $this->dbMapper->findHighestUid($mailbox, $nextUid) ?? 0;
			do {
				$page = $this->imapMapper->findNextUids(
					$noCacheClient,
					$mailbox->getName(),
					self::MAX_NEW_MESSAGES,
					$highestKnownUid,
					$logger,
					$perf,
					$nextUid,
				);

				$complete = $page['all'];
				foreach (array_chunk($page['uids'], self::SYNC_CHUNK_SIZE) as $chunk) {
					if ($hasStoredMessages && $deadline !== null && $this->timeFactory->getTime() >= $deadline) {
						$complete = false;
						break;
					}

					$highestKnownUid = max($chunk);
					$dbMessages = $this->fetchDbMessages($noCacheClient, $account, $mailbox, $chunk, $criteria);
					if ($dbMessages === []) {
						continue;
					}

					$this->dbMapper->insertBulk($account, ...$dbMessages);
					$hasStoredMessages = true;
					$perf->step(sprintf('fetch and persist %d messages', count($dbMessages)));
				}
				// The next run would start at the same page if the server can't read any message of this one
			} while (!$hasStoredMessages && !$complete);
		} catch (Horde_Imap_Client_Exception $e) {
			throw new ServiceException('Can not get messages from mailbox ' . $mailbox->getName() . ': ' . $e->getMessage(), 0, $e);
		}

		if (!$complete) {
			// We might need more attempts to fill the cache
			$loggingMailboxId = $account->getId() . ':' . $mailbox->getName();
			$total = $page['total'];
			$cached = $this->dbMapper->countByMailbox($mailbox);
			$perf->step('find number of cached messages');

			$perf->end();
			throw new IncompleteSyncException("Initial sync is not complete for $loggingMailboxId ($cached of $total messages cached).");
		}

		$this->refreshLocks($criteria, $mailbox);
		$mailbox->setSyncNewToken($syncToken);
		$mailbox->setSyncChangedToken($syncToken);
		$mailbox->setSyncVanishedToken($syncToken);
		$this->mailboxMapper->update($mailbox);

		$perf->end();
	}

	/**
	 * Without QRESYNC a move caches its message right away. An initial sync resumes after the highest cached UID and would skip those below.
	 *
	 * @throws Horde_Imap_Client_Exception
	 */
	private function hasGapBelowCachedMessages(Horde_Imap_Client_Base $client, Mailbox $mailbox): bool {
		$cachedUids = $this->dbMapper->findAllUids($mailbox);
		if ($cachedUids === []) {
			return false;
		}

		$upToHighest = new Horde_Imap_Client_Ids('1:' . max($cachedUids));
		// Not all cached messages have to exist on the server anymore
		return $this->imapMapper->countByIds($client, $mailbox->getName(), $upToHighest)
			> $this->imapMapper->countByIds($client, $mailbox->getName(), $cachedUids);
	}

	/**
	 * @param int[] $knownUids
	 *
	 * @throws ServiceException
	 * @throws UidValidityChangedException
	 * @throws MailboxLockedException
	 * @return bool whether there are new or vanished messages
	 */
	private function runPartialSync(
		Horde_Imap_Client_Base $client,
		Account $account,
		Mailbox $mailbox,
		LoggerInterface $logger,
		bool $hasQresync,
		int $criteria,
		?array $knownUids = null): bool {
		$newOrVanished = false;
		$perf = $this->performanceLogger->startWithLogger(
			"partial sync {$account->getId()}:{$mailbox->getName()}",
			$logger
		);

		$uids = $knownUids ?? $this->dbMapper->findAllUids($mailbox);
		$perf->step('get all known UIDs');

		$requestId = base64_encode(random_bytes(16));
		$syncsChanges = ($criteria & Horde_Imap_Client::SYNC_FLAGSUIDS) !== 0;
		$permflagsEnabled = $syncsChanges && $this->mailManager->isPermflagsEnabled($account, $mailbox);

		// Read from the selected mailbox before asking IMAP for changes, for mail arriving during the run
		$client->openMailbox($mailbox->getName());
		$syncToken = $client->getSyncToken($mailbox->getName());

		$fetchClient = $client;
		$newUids = [];
		if ($criteria & Horde_Imap_Client::SYNC_NEWMSGSUIDS) {
			[$newUids] = $this->synchronizer->sync(
				$client,
				new Request(
					$requestId,
					$mailbox->getName(),
					$mailbox->getSyncNewToken(),
					$uids
				),
				$hasQresync,
				$logger,
				Horde_Imap_Client::SYNC_NEWMSGSUIDS,
			);
			$perf->step('get new message UIDs via Horde');
			// Also true for messages that a failed run already stored, so their threads are built
			$newOrVanished = $newUids !== [];

			// Already stored: mail that arrived while the previous run read its token, chunks of a failed run, or moved messages
			$newUids = array_diff($newUids, $this->dbMapper->findStoredUids($mailbox, $newUids));
			// Ascending: if a later chunk fails, a forced sync resumes after the highest cached UID and would skip a gap below it
			sort($newUids);

			$importantTag = null;
			try {
				$importantTag = $this->tagMapper->getTagByImapLabel(Tag::LABEL_IMPORTANT, $account->getUserId());
			} catch (DoesNotExistException $e) {
				$this->logger->error('Could not find important tag for ' . $account->getUserId() . ' ' . $e->getMessage(), [
					'exception' => $e,
				]);
			}

			foreach (array_chunk($newUids, self::SYNC_CHUNK_SIZE) as $chunk) {
				$dbMessages = $this->fetchDbMessages($fetchClient, $account, $mailbox, $chunk, $criteria);
				if ($dbMessages === []) {
					continue;
				}

				$this->dbMapper->insertBulk($account, ...$dbMessages);
				if ($hasQresync && $syncsChanges) {
					// Removes tags that another copy with the same Message-ID left behind
					$this->dbMapper->updateBulk($account, $permflagsEnabled, ...$dbMessages);
				}

				if ($importantTag) {
					$classified = $this->newMessagesClassifier->classifyNewMessages(
						$dbMessages,
						$mailbox,
						$account,
						$importantTag,
					);
					if ($classified) {
						$perf->step('classified a chunk of new messages');
					} else {
						$perf->step('skipped classification');
					}
				}

				$this->dispatcher->dispatch(
					NewMessagesSynchronized::class,
					new NewMessagesSynchronized($account, $mailbox, $dbMessages)
				);
				$perf->step('emitted NewMessagesSynchronized event');
			}
			$perf->step('persist new messages');
		}
		if ($criteria & Horde_Imap_Client::SYNC_FLAGSUIDS) {
			[, $changedUids] = $this->synchronizer->sync(
				$client,
				new Request(
					$requestId,
					$mailbox->getName(),
					$mailbox->getSyncChangedToken(),
					$uids
				),
				$hasQresync,
				$logger,
				Horde_Imap_Client::SYNC_FLAGSUIDS,
			);
			$perf->step('get changed message UIDs via Horde');
			// QRESYNC can report new messages as changed too. They were just stored with their current flags.
			$changedUids = array_diff($changedUids, $newUids);

			foreach (array_chunk($changedUids, self::SYNC_CHUNK_SIZE) as $chunk) {
				$dbMessages = $this->fetchDbMessages($fetchClient, $account, $mailbox, $chunk, $criteria);
				if ($dbMessages === []) {
					continue;
				}
				$this->dbMapper->updateBulk($account, $permflagsEnabled, ...$dbMessages);
			}
			$perf->step('persist changed messages');
		}
		if ($criteria & Horde_Imap_Client::SYNC_VANISHEDUIDS) {
			[, , $vanishedUids] = $this->synchronizer->sync(
				$client,
				new Request(
					$requestId,
					$mailbox->getName(),
					$mailbox->getSyncVanishedToken(),
					$uids
				),
				$hasQresync,
				$logger,
				Horde_Imap_Client::SYNC_VANISHEDUIDS,
			);
			$perf->step('get vanished message UIDs via Horde');

			foreach (array_chunk($vanishedUids, self::SYNC_CHUNK_SIZE) as $chunk) {
				$this->refreshLocks($criteria, $mailbox);
				$this->dbMapper->deleteByUid($mailbox, ...$chunk);
			}
			$perf->step('delete vanished messages');

			$newOrVanished = $newOrVanished || $vanishedUids !== [];
		}

		$this->refreshLocks($criteria, $mailbox);
		// Unlocking saves the mailbox, so a failed run must not have advanced any token
		if ($criteria & Horde_Imap_Client::SYNC_NEWMSGSUIDS) {
			$mailbox->setSyncNewToken($syncToken);
		}
		// A provided list of UIDs may hide changes, so the change and vanish tokens wait for a full sync
		if ($knownUids === null && $syncsChanges) {
			$mailbox->setSyncChangedToken($syncToken);
		}
		if ($knownUids === null && ($criteria & Horde_Imap_Client::SYNC_VANISHEDUIDS)) {
			$mailbox->setSyncVanishedToken($syncToken);
		}
		$this->mailboxMapper->update($mailbox);
		$perf->end();

		return $newOrVanished;
	}

	/**
	 * @param Horde_Imap_Client_Base $client replaced by one without cache when a FETCH fails
	 * @param int[] $uids
	 * @return Message[]
	 * @throws Horde_Imap_Client_Exception
	 * @throws MailboxLockedException
	 * @throws ServiceException if the server seems to refuse all messages
	 */
	private function fetchDbMessages(Horde_Imap_Client_Base &$client, Account $account, Mailbox $mailbox, array $uids, int $criteria): array {
		$imapMessages = [];
		$remainingUids = $uids;
		// A single message that the server can't read makes the whole FETCH fail, so smaller groups find the others
		foreach ([self::SYNC_CHUNK_SIZE, self::RETRY_CHUNK_SIZE, 1] as $groupSize) {
			$missingUids = [];
			foreach (array_chunk($remainingUids, $groupSize) as $group) {
				$found = $this->imapMapper->findByIds($client, $mailbox->getName(), $group, $account->getUserId());
				$this->refreshLocks($criteria, $mailbox);
				if ($found !== []) {
					array_push($imapMessages, ...$found);
					continue;
				}

				// Horde returns nothing when a FETCH fails. After a lost connection it can't open a QRESYNC mailbox with its cache.
				$client = $this->protocolFactory->imapClient($account, false);
				if ($this->imapMapper->countByIds($client, $mailbox->getName(), new Horde_Imap_Client_Ids($group)) === 0) {
					continue;
				}

				array_push($missingUids, ...$group);
			}
			$remainingUids = $missingUids;

			if ($remainingUids !== [] && !$this->canFetchAnyMessage($client, $account, $mailbox, $criteria)) {
				// The server seems to refuse all messages, not only broken ones. Skipping them would hide them for good.
				throw new ServiceException("Mail server lists messages of mailbox {$mailbox->getId()}, but does not return them");
			}
		}

		if ($remainingUids !== []) {
			$this->logger->warning("Skipping messages of mailbox {$mailbox->getId()} that the mail server lists but does not return", [
				'uids' => $remainingUids,
			]);
		}

		return array_map(
			static fn (IMAPMessage $imapMessage) => $imapMessage->toDbMessage($mailbox->getId(), $account->getMailAccount()),
			$imapMessages,
		);
	}

	/**
	 * Try some random messages of the mailbox, because broken ones are often next to each other
	 *
	 * @throws Horde_Imap_Client_Exception
	 * @throws MailboxLockedException
	 * @throws ServiceException
	 */
	private function canFetchAnyMessage(Horde_Imap_Client_Base $client, Account $account, Mailbox $mailbox, int $criteria): bool {
		$total = $this->imapMapper->countByIds($client, $mailbox->getName(), new Horde_Imap_Client_Ids(Horde_Imap_Client_Ids::ALL));
		$sample = [];
		while (count($sample) < min(self::REFUSAL_SAMPLE_SIZE, $total)) {
			$sample[random_int(1, $total)] = true;
		}
		$deadline = $this->timeFactory->getTime() + self::REFUSAL_SAMPLE_SECONDS;
		foreach (array_keys($sample) as $sequenceNumber) {
			$id = new Horde_Imap_Client_Ids($sequenceNumber, true);
			$found = $this->imapMapper->findByIds($client, $mailbox->getName(), $id, $account->getUserId());
			$this->refreshLocks($criteria, $mailbox);
			if ($found !== []) {
				return true;
			}
			if ($this->timeFactory->getTime() >= $deadline) {
				return false;
			}
		}
		return false;
	}

	/**
	 * Run a (rather costly) sync to delete cached messages which are not present on IMAP anymore.
	 *
	 * @throws CouldNotConnectException if the login fails
	 * @throws MailboxLockedException
	 * @throws ServiceException
	 */
	public function repairSync(
		Account $account,
		Mailbox $mailbox,
		LoggerInterface $logger,
	): void {
		$this->mailboxMapper->lockForVanishedSync($mailbox);

		$perf = $this->performanceLogger->startWithLogger(
			"Repair sync for {$account->getId()}:{$mailbox->getName()}",
			$logger,
		);

		// Need to use a client without a cache here (to disable QRESYNC entirely)
		$client = $this->protocolFactory->imapClient($account, false);
		try {
			try {
				$client->login();
			} catch (Horde_Imap_Client_Exception $e) {
				$mailAccount = $account->getMailAccount();
				throw new CouldNotConnectException($e, 'IMAP', $mailAccount->getInboundHost(), $mailAccount->getInboundPort());
			}
			// The pooled connection may still have the mailbox selected with a stale view
			$client->noop();
			$knownUids = $this->dbMapper->findAllUids($mailbox);
			$hordeMailbox = new \Horde_Imap_Client_Mailbox($mailbox->getName());
			$phantomVanishedUids = $client->vanished($hordeMailbox, 0, [
				'ids' => new Horde_Imap_Client_Ids($knownUids),
			])->ids;
			if (count($phantomVanishedUids) > 0) {
				$this->mailboxMapper->refreshSyncLocks($mailbox, new: false, changed: false, vanished: true);
				$this->dbMapper->deleteByUid($mailbox, ...$phantomVanishedUids);
			}
		} catch (ServiceException|MailboxLockedException $e) {
			throw $e;
		} catch (Throwable $e) {
			$message = sprintf(
				'Repair sync failed for %d:%s: %s',
				$account->getId(),
				$mailbox->getName(),
				$e->getMessage(),
			);
			throw new ServiceException($message, 0, $e);
		} finally {
			// A lock taken over by another process was dropped by the refresh
			if ($mailbox->getSyncVanishedLock() !== null) {
				$this->mailboxMapper->unlockFromVanishedSync($mailbox);
			}
		}

		$perf->end();
	}
}
