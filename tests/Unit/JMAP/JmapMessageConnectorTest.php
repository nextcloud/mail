<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\JMAP;

use ChristophWurst\Nextcloud\Testing\TestCase;
use Generator;
use JmapClient\Responses\Quota\QuotaParameters;
use OCA\Mail\Account;
use OCA\Mail\Db\MailAccount;
use OCA\Mail\Db\Mailbox;
use OCA\Mail\Db\MailboxMapper;
use OCA\Mail\Db\Message;
use OCA\Mail\Db\MessageMapper;
use OCA\Mail\Events\MailboxCacheClearedEvent;
use OCA\Mail\Events\SynchronizationEvent;
use OCA\Mail\Exception\MailboxLockedException;
use OCA\Mail\Exception\ServiceException;
use OCA\Mail\JMAP\JmapMessageAdapter;
use OCA\Mail\JMAP\JmapMessageConnector;
use OCA\Mail\Service\JMAP\JmapOperationsService;
use OCA\Mail\Service\Search\SearchQuery;
use OCP\DB\Exception as DBException;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

final class JmapMessageConnectorTest extends TestCase {
	private const NOW = 1000;

	private JmapOperationsService&MockObject $jmapOperationsService;
	private MessageMapper&MockObject $dbMessageMapper;
	private MailboxMapper&MockObject $mailboxMapper;
	private IEventDispatcher&MockObject $eventDispatcher;
	private IDBConnection&MockObject $db;
	private JmapMessageConnector $connector;
	private Account&MockObject $account;
	private Mailbox $mailbox;

	protected function setUp(): void {
		parent::setUp();

		$this->jmapOperationsService = $this->createMock(JmapOperationsService::class);
		$this->dbMessageMapper = $this->createMock(MessageMapper::class);
		$this->mailboxMapper = $this->createMock(MailboxMapper::class);
		$this->eventDispatcher = $this->createMock(IEventDispatcher::class);
		$this->db = $this->createMock(IDBConnection::class);
		$this->account = $this->createMock(Account::class);
		$this->mailbox = new Mailbox();
		$this->mailbox->setId(7);
		$this->mailbox->setRemoteId('mailbox-1');
		$this->mailbox->setSelectable(true);

		$this->connector = new JmapMessageConnector(
			$this->jmapOperationsService,
			$this->createMock(JmapMessageAdapter::class),
			$this->dbMessageMapper,
			$this->mailboxMapper,
			$this->eventDispatcher,
			$this->createMock(LoggerInterface::class),
			$this->db,
		);
	}

	/**
	 * Makes the mailbox mapper set and clear the locks of the mailbox, like the real one does
	 */
	private function trackLocks(): void {
		$this->mailboxMapper->method('lockForNewSync')->willReturnCallback(static function (Mailbox $mailbox): void {
			$mailbox->setSyncNewLock(self::NOW);
		});
		$this->mailboxMapper->method('lockForChangeSync')->willReturnCallback(static function (Mailbox $mailbox): void {
			$mailbox->setSyncChangedLock(self::NOW);
		});
		$this->mailboxMapper->method('lockForVanishedSync')->willReturnCallback(static function (Mailbox $mailbox): void {
			$mailbox->setSyncVanishedLock(self::NOW);
		});
		$this->mailboxMapper->method('unlockFromNewSync')->willReturnCallback(static function (Mailbox $mailbox): void {
			$mailbox->setSyncNewLock(null);
		});
		$this->mailboxMapper->method('unlockFromChangedSync')->willReturnCallback(static function (Mailbox $mailbox): void {
			$mailbox->setSyncChangedLock(null);
		});
		$this->mailboxMapper->method('unlockFromVanishedSync')->willReturnCallback(static function (Mailbox $mailbox): void {
			$mailbox->setSyncVanishedLock(null);
		});
	}

	private function isFullyLocked(): bool {
		return $this->mailbox->hasNewLock(self::NOW) && $this->mailbox->hasChangedLock(self::NOW) && $this->mailbox->hasVanishedLock(self::NOW);
	}

	private static function quota(array $properties): QuotaParameters {
		return new QuotaParameters(array_merge([
			'id' => 'quota',
			'resourceType' => 'octets',
			'used' => 100,
			'hardLimit' => 1000,
			'scope' => 'account',
			'name' => 'Storage',
			'types' => ['Email'],
		], $properties));
	}

	public function testGetQuotaWithoutQuotas(): void {
		$this->jmapOperationsService->expects(self::once())
			->method('connect')
			->with($this->account)
			->willReturn(true);
		$this->jmapOperationsService->expects(self::once())
			->method('quotaFetch')
			->willReturn([]);

		$quota = $this->connector->getQuota($this->account);

		self::assertNull($quota);
	}

	public function testGetQuotaReturnsEmailStorageQuota(): void {
		$this->jmapOperationsService->method('quotaFetch')
			->willReturn([self::quota(['used' => 2048, 'hardLimit' => 4096])]);

		$quota = $this->connector->getQuota($this->account);

		self::assertNotNull($quota);
		self::assertSame(2048, $quota->getUsage());
		self::assertSame(4096, $quota->getLimit());
	}

	public function testGetQuotaIgnoresUnrelatedQuotas(): void {
		$this->jmapOperationsService->method('quotaFetch')
			->willReturn([
				self::quota(['resourceType' => 'count', 'used' => 999, 'hardLimit' => 1000]),
				self::quota(['types' => ['Calendar'], 'used' => 999, 'hardLimit' => 1000]),
				self::quota(['types' => null]),
				self::quota(['hardLimit' => 0]),
				self::quota(['hardLimit' => null]),
				self::quota(['used' => null]),
			]);

		$quota = $this->connector->getQuota($this->account);

		self::assertNull($quota);
	}

	public function testGetQuotaSelectsQuotaClosestToLimit(): void {
		$this->jmapOperationsService->method('quotaFetch')
			->willReturn([
				self::quota(['scope' => 'account', 'used' => 100, 'hardLimit' => 1000]),
				self::quota(['scope' => 'domain', 'used' => 900, 'hardLimit' => 1000]),
				self::quota(['scope' => 'global', 'used' => 5000, 'hardLimit' => 100000]),
			]);

		$quota = $this->connector->getQuota($this->account);

		self::assertNotNull($quota);
		self::assertSame(900, $quota->getUsage());
		self::assertSame(1000, $quota->getLimit());
	}

	public function testGetQuotaPropagatesServiceException(): void {
		$this->jmapOperationsService->method('quotaFetch')
			->willThrowException(new ServiceException('request failed'));

		$this->expectException(ServiceException::class);

		$this->connector->getQuota($this->account);
	}

	public function testSyncMailboxStoresEveryPage(): void {
		$local = $this->message('m3');
		$local->setUid(5);
		$this->jmapOperationsService->method('entityDelta')
			->with('mailbox-1', '')
			->willReturn(['state' => 'query-state', 'additions' => ['m1', 'm2', 'm3'], 'modifications' => [], 'deletions' => []]);
		$this->jmapOperationsService->method('entityFetchMessagePages')
			->with('m1', 'm2', 'm3')
			->willReturn($this->pages(
				['m1' => $this->message('m1'), 'm2' => $this->message('m2')],
				['m3' => $this->message('m3')],
			));
		$this->dbMessageMapper->method('findHighestUid')->willReturn(10);
		$this->dbMessageMapper->method('findByRemoteIds')
			->willReturnCallback(fn (Mailbox $mailbox, array $ids): array => match ($ids) {
				['m1', 'm2'] => [],
				['m3'] => [$local],
			});
		$inserted = [];
		$this->dbMessageMapper->expects(self::once())
			->method('insertBulk')
			->willReturnCallback(function (Account $account, Message ...$messages) use (&$inserted): void {
				$inserted = $messages;
			});
		$this->dbMessageMapper->expects(self::once())
			->method('updateBulk')
			->with($this->account, true, $local)
			->willReturn([]);
		$this->mailboxMapper->expects(self::once())->method('update')->with($this->mailbox);

		$result = $this->connector->syncMailbox($this->account, $this->mailbox, $this->createMock(LoggerInterface::class), 0);

		$this->assertSame([11, 12], $result->new);
		$this->assertSame([5], $result->modified);
		$this->assertSame('query-state', $result->state);
		$this->assertSame([11, 12], array_map(static fn (Message $message): int => $message->getUid(), $inserted));
		$this->assertSame(7, $inserted[0]->getMailboxId());
	}

	public function testSyncMailboxStoresEachPageBeforeFetchingTheNext(): void {
		$events = [];
		$this->jmapOperationsService->method('entityDelta')
			->willReturn(['state' => 'query-state', 'additions' => ['m1', 'm2'], 'modifications' => [], 'deletions' => []]);
		$this->jmapOperationsService->method('entityFetchMessagePages')
			->willReturnCallback(function () use (&$events): Generator {
				$events[] = 'fetch m1';
				yield ['m1' => $this->message('m1')];
				$events[] = 'fetch m2';
				yield ['m2' => $this->message('m2')];
			});
		$this->dbMessageMapper->method('findByRemoteIds')->willReturn([]);
		$this->dbMessageMapper->expects(self::exactly(2))
			->method('insertBulk')
			->willReturnCallback(function (Account $account, Message ...$messages) use (&$events): void {
				$events[] = 'insert ' . $messages[0]->getRemoteId();
			});

		$this->connector->syncMailbox($this->account, $this->mailbox, $this->createMock(LoggerInterface::class), 0);

		$this->assertSame(['fetch m1', 'insert m1', 'fetch m2', 'insert m2'], $events);
	}

	public function testSyncMailboxWithoutChangesFetchesNothing(): void {
		$this->mailbox->setState('query-state');
		$this->jmapOperationsService->method('entityDelta')
			->willReturn(['state' => 'query-state', 'additions' => [], 'modifications' => [], 'deletions' => []]);
		$this->jmapOperationsService->expects(self::never())->method('entityFetchMessagePages');
		$this->mailboxMapper->expects(self::never())->method('update');

		$result = $this->connector->syncMailbox($this->account, $this->mailbox, $this->createMock(LoggerInterface::class), 0);

		$this->assertSame('query-state', $result->state);
	}

	public function testSyncMailboxWithOnlyDeletionsFetchesNothingAndSavesState(): void {
		$this->mailbox->setState('query-state');
		$deleted = $this->message('m1');
		$deleted->setUid(3);
		$this->jmapOperationsService->method('entityDelta')
			->willReturn(['state' => 'query-state-2', 'additions' => [], 'modifications' => [], 'deletions' => ['m1']]);
		$this->jmapOperationsService->expects(self::never())->method('entityFetchMessagePages');
		$this->dbMessageMapper->method('findByRemoteIds')->with($this->mailbox, ['m1'])->willReturn([$deleted]);
		$this->dbMessageMapper->expects(self::once())->method('deleteByRemoteIds')->with($this->mailbox, 'm1');
		$this->dbMessageMapper->expects(self::never())->method('insertBulk');
		$this->dbMessageMapper->expects(self::never())->method('updateBulk');
		$this->mailboxMapper->expects(self::once())->method('update')->with($this->mailbox);

		$result = $this->connector->syncMailbox($this->account, $this->mailbox, $this->createMock(LoggerInterface::class), 0);

		$this->assertSame([3], $result->deleted);
		$this->assertSame('query-state-2', $result->state);
	}

	public function testSyncMailboxKeepsStoredPagesButNotStateWhenALaterPageFails(): void {
		$this->jmapOperationsService->method('entityDelta')
			->willReturn(['state' => 'query-state', 'additions' => ['m1', 'm2'], 'modifications' => [], 'deletions' => []]);
		$this->jmapOperationsService->method('entityFetchMessagePages')
			->willReturnCallback(function (): Generator {
				yield ['m1' => $this->message('m1')];
				throw new ServiceException('JMAP request failed: timeout');
			});
		$this->dbMessageMapper->method('findByRemoteIds')->willReturn([]);
		$this->dbMessageMapper->expects(self::once())->method('insertBulk');
		$this->mailboxMapper->expects(self::never())->method('update');

		$this->expectException(ServiceException::class);

		try {
			$this->connector->syncMailbox($this->account, $this->mailbox, $this->createMock(LoggerInterface::class), 0);
		} finally {
			$this->assertNull($this->mailbox->getState());
		}
	}

	public function testSyncMailboxHoldsTheLocksUntilTheStateIsSaved(): void {
		$this->trackLocks();
		$locked = [];
		$this->jmapOperationsService->method('entityDelta')
			->willReturnCallback(function () use (&$locked): array {
				$locked['fetch changes'] = $this->isFullyLocked();
				return ['state' => 'query-state', 'additions' => ['m1'], 'modifications' => [], 'deletions' => []];
			});
		$this->jmapOperationsService->method('entityFetchMessagePages')
			->willReturn($this->pages(['m1' => $this->message('m1')]));
		$this->dbMessageMapper->method('findByRemoteIds')->willReturn([]);
		$this->dbMessageMapper->method('insertBulk')
			->willReturnCallback(function () use (&$locked): void {
				$locked['store messages'] = $this->isFullyLocked();
			});
		$this->mailboxMapper->method('update')
			->willReturnCallback(function (Mailbox $mailbox) use (&$locked): Mailbox {
				$locked['save state'] = $this->isFullyLocked();
				return $mailbox;
			});

		$this->connector->syncMailbox($this->account, $this->mailbox, $this->createMock(LoggerInterface::class), 0);

		$this->assertSame(['fetch changes' => true, 'store messages' => true, 'save state' => true], $locked);
		$this->assertFalse($this->mailbox->hasLocks(self::NOW));
	}

	public function testSyncMailboxReleasesTheLocksWhenItFails(): void {
		$this->trackLocks();
		$locked = false;
		$this->jmapOperationsService->method('entityDelta')
			->willReturnCallback(function () use (&$locked): never {
				$locked = $this->isFullyLocked();
				throw new ServiceException('request failed');
			});

		try {
			$this->connector->syncMailbox($this->account, $this->mailbox, $this->createMock(LoggerInterface::class), 0);
			$this->fail('The failure was not reported');
		} catch (ServiceException) {
			$this->assertTrue($locked);
			$this->assertFalse($this->mailbox->hasLocks(self::NOW));
		}
	}

	public static function lockingCalls(): array {
		return [
			'sync' => [static fn (JmapMessageConnector $connector, Account $account, Mailbox $mailbox) => $connector->syncMailbox($account, $mailbox, new NullLogger(), 0)],
			'clearing the cache' => [static fn (JmapMessageConnector $connector, Account $account, Mailbox $mailbox) => $connector->clearCache($account, $mailbox)],
			'repair' => [static fn (JmapMessageConnector $connector, Account $account, Mailbox $mailbox) => $connector->repairSync($account, $mailbox)],
		];
	}

	/** @dataProvider lockingCalls */
	public function testLeavesALockedMailboxAlone(callable $call): void {
		$this->mailbox->setSyncNewLock(self::NOW);
		$this->mailboxMapper->method('lockForNewSync')->willThrowException(MailboxLockedException::from($this->mailbox));
		$this->jmapOperationsService->expects($this->never())->method('entityDelta');
		$this->dbMessageMapper->expects($this->never())->method('deleteAll');
		$this->mailboxMapper->expects($this->never())->method('unlockFromNewSync');
		$this->expectException(MailboxLockedException::class);

		$call($this->connector, $this->account, $this->mailbox);
	}

	public static function lastSteps(): array {
		return [
			'while fetching the changes' => ['fetch changes'],
			'while fetching the second page' => ['fetch m2'],
			'while storing the last page' => ['store m2'],
		];
	}

	/**
	 * @dataProvider lastSteps
	 */
	public function testSyncMailboxStopsWhenAnotherProcessTookOverTheLocks(string $lastStep): void {
		$this->trackLocks();
		$steps = [];
		$this->jmapOperationsService->method('entityDelta')
			->willReturnCallback(static function () use (&$steps): array {
				$steps[] = 'fetch changes';
				return ['state' => 'query-state', 'additions' => ['m1', 'm2'], 'modifications' => [], 'deletions' => ['m0']];
			});
		$this->jmapOperationsService->method('entityFetchMessagePages')
			->willReturnCallback(function () use (&$steps): Generator {
				foreach (['m1', 'm2'] as $remoteId) {
					$steps[] = "fetch $remoteId";
					yield [$remoteId => $this->message($remoteId)];
				}
			});
		$this->dbMessageMapper->method('findByRemoteIds')->willReturn([]);
		$this->dbMessageMapper->method('deleteByRemoteIds')
			->willReturnCallback(static function () use (&$steps): void {
				$steps[] = 'delete m0';
			});
		$this->dbMessageMapper->method('insertBulk')
			->willReturnCallback(static function (Account $account, Message $message) use (&$steps): void {
				$steps[] = 'store ' . $message->getRemoteId();
			});
		$this->mailboxMapper->method('refreshSyncLocks')
			->willReturnCallback(static function (Mailbox $mailbox) use (&$steps, $lastStep): void {
				if (end($steps) === $lastStep) {
					$mailbox->setSyncNewLock(null);
					$mailbox->setSyncChangedLock(null);
					$mailbox->setSyncVanishedLock(null);
					throw MailboxLockedException::from($mailbox);
				}
			});
		$this->mailboxMapper->expects($this->never())->method('update');
		$this->mailboxMapper->expects($this->never())->method('unlockFromNewSync');

		try {
			$this->connector->syncMailbox($this->account, $this->mailbox, $this->createMock(LoggerInterface::class), 0);
			$this->fail('The sync went on without the locks');
		} catch (MailboxLockedException) {
			$this->assertSame($lastStep, end($steps));
		}
	}

	public function testSyncAllSkipsALockedMailbox(): void {
		$this->account->method('getMailAccount')->willReturn(new MailAccount());
		$this->mailbox->setName('Archive');
		$this->mailbox->setSyncInBackground(true);
		$other = new Mailbox();
		$other->setId(8);
		$other->setName('Projects');
		$other->setRemoteId('mailbox-2');
		$other->setSyncInBackground(true);
		$this->mailboxMapper->method('findAll')->willReturn([$this->mailbox, $other]);
		$this->mailboxMapper->method('lockForNewSync')
			->willReturnCallback(function (Mailbox $mailbox): void {
				if ($mailbox === $this->mailbox) {
					throw MailboxLockedException::from($mailbox);
				}
			});
		$this->jmapOperationsService->expects($this->once())
			->method('entityDelta')
			->with('mailbox-2')
			->willReturn(['state' => 'query-state', 'additions' => [], 'modifications' => [], 'deletions' => []]);
		$this->eventDispatcher->expects($this->once())
			->method('dispatchTyped')
			->with($this->isInstanceOf(SynchronizationEvent::class));

		$this->connector->syncAll($this->account);
	}

	public function testSyncAllRebuildsThreadsWhenTheOnlyMailboxIsLocked(): void {
		$this->account->method('getMailAccount')->willReturn(new MailAccount());
		$this->mailbox->setName('Archive');
		$this->mailbox->setSyncInBackground(true);
		$this->mailboxMapper->method('findAll')->willReturn([$this->mailbox]);
		$this->mailboxMapper->method('lockForNewSync')->willThrowException(MailboxLockedException::from($this->mailbox));
		$this->eventDispatcher->expects($this->once())
			->method('dispatchTyped')
			->with($this->callback(static fn (SynchronizationEvent $event): bool => $event->isRebuildThreads()));

		$this->connector->syncAll($this->account);
	}

	public function testRepairSyncHoldsTheLocksFromClearingToRefilling(): void {
		$this->trackLocks();
		$this->mailbox->setState('state-1');
		$steps = [];
		$this->dbMessageMapper->method('deleteAll')
			->willReturnCallback(function () use (&$steps): void {
				$steps[] = $this->isFullyLocked() ? 'clear' : 'clear unlocked';
			});
		$this->jmapOperationsService->method('entityDelta')
			->with('mailbox-1', '')
			->willReturnCallback(function () use (&$steps): array {
				$steps[] = $this->isFullyLocked() ? 'refill' : 'refill unlocked';
				return ['state' => 'state-2', 'additions' => [], 'modifications' => [], 'deletions' => []];
			});
		$this->mailboxMapper->expects($this->once())->method('unlockFromNewSync');

		$this->connector->repairSync($this->account, $this->mailbox);

		$this->assertSame(['clear', 'refill'], $steps);
		$this->assertFalse($this->mailbox->hasLocks(self::NOW));
	}

	public function testRepairSyncReleasesTheLocksWhenRefillingFails(): void {
		$this->trackLocks();
		$this->dbMessageMapper->expects($this->once())->method('deleteAll');
		$locked = false;
		$this->jmapOperationsService->method('entityDelta')
			->willReturnCallback(function () use (&$locked): never {
				$locked = $this->isFullyLocked();
				throw new ServiceException('request failed');
			});

		try {
			$this->connector->repairSync($this->account, $this->mailbox);
			$this->fail('The failure was not reported');
		} catch (ServiceException) {
			$this->assertTrue($locked);
			$this->assertFalse($this->mailbox->hasLocks(self::NOW));
		}
	}

	public function testFindMessagesSearchesEveryIdentifier(): void {
		$found = $this->message('m2');
		$found->setUid(12);
		$this->jmapOperationsService->expects(self::once())
			->method('entityIdentifiers')
			->with('mailbox-1', [])
			->willReturn(['state' => 'query-state', 'list' => ['m1', 'm2']]);
		$this->dbMessageMapper->expects(self::once())
			->method('findByRemoteIds')
			->with($this->mailbox, ['m1', 'm2'])
			->willReturn([$found]);

		$uids = $this->connector->findMessages($this->account, $this->mailbox, new SearchQuery());

		$this->assertSame([12], $uids);
	}

	public function testFindMessagesWithoutMatchesReturnsNothing(): void {
		$this->jmapOperationsService->method('entityIdentifiers')
			->willReturn(['state' => 'query-state', 'list' => []]);
		$this->dbMessageMapper->method('findByRemoteIds')->with($this->mailbox, [])->willReturn([]);

		$this->assertSame([], $this->connector->findMessages($this->account, $this->mailbox, new SearchQuery()));
	}

	private function message(string $remoteId): Message {
		$message = new Message();
		$message->setRemoteId($remoteId);
		return $message;
	}

	/**
	 * @param array<string, Message> ...$pages
	 */
	private function pages(array ...$pages): Generator {
		foreach ($pages as $page) {
			yield $page;
		}
	}

	public function testFlagMessagesSkipsMessagesThatNoLongerExist(): void {
		$existing = new Message();
		$existing->setRemoteId('r1');
		$existing->setFlagSeen(false);
		$gone = new Message();
		$gone->setRemoteId('r2');
		$this->jmapOperationsService->expects(self::once())
			->method('entityModifyFlags')
			->with(['$seen' => true], 'r1', 'r2')
			->willReturn(['r1' => true, 'r2' => 'notFound']);

		$result = $this->connector->flagMessages($this->account, $this->mailbox, 'seen', true, $existing, $gone);

		self::assertSame([$existing], $result);
		self::assertTrue($existing->getFlagSeen());
	}

	public function testFlagMessagesThrowsOnOtherErrors(): void {
		$message = new Message();
		$message->setRemoteId('r1');
		$this->jmapOperationsService->method('entityModifyFlags')
			->willReturn(['r1' => 'forbidden']);

		$this->expectException(ServiceException::class);

		$this->connector->flagMessages($this->account, $this->mailbox, 'seen', true, $message);
	}

	public function testMarkFolderReadFlagsTheUnreadMessagesOfTheMailbox(): void {
		$this->jmapOperationsService->expects(self::once())
			->method('entityIdentifiers')
			->with('mailbox-1', [['attribute' => 'tagAbsent', 'value' => '$seen']])
			->willReturn(['state' => 's1', 'list' => ['r1', 'r2']]);
		$this->jmapOperationsService->expects(self::once())
			->method('entityModifyFlags')
			->with(['$seen' => true], 'r1', 'r2')
			->willReturn(['r1' => true, 'r2' => 'notFound']);

		$this->connector->markFolderRead($this->account, $this->mailbox);
	}

	public function testMarkFolderReadWithoutUnreadMessages(): void {
		$this->jmapOperationsService->method('entityIdentifiers')
			->willReturn(['state' => 's1', 'list' => []]);
		$this->jmapOperationsService->expects(self::never())
			->method('entityModifyFlags');

		$this->connector->markFolderRead($this->account, $this->mailbox);
	}

	public function testMarkFolderReadWithoutRemoteId(): void {
		$mailbox = new Mailbox();
		$this->jmapOperationsService->expects(self::never())
			->method('entityIdentifiers');

		$this->connector->markFolderRead($this->account, $mailbox);
	}

	public function testMarkFolderReadThrowsOnOtherErrors(): void {
		$this->jmapOperationsService->method('entityIdentifiers')
			->willReturn(['state' => 's1', 'list' => ['r1', 'r2']]);
		$this->jmapOperationsService->method('entityModifyFlags')
			->willReturn(['r1' => 'forbidden', 'r2' => true]);

		$this->expectException(ServiceException::class);

		$this->connector->markFolderRead($this->account, $this->mailbox);
	}

	public function testClearCacheClearsAndAnnouncesTheCacheInOneTransaction(): void {
		$this->trackLocks();
		$this->mailbox->setState('state-1');
		$steps = [];
		$this->db->method('beginTransaction')
			->willReturnCallback(function () use (&$steps): void {
				$steps[] = 'begin';
			});
		$this->db->method('commit')
			->willReturnCallback(function () use (&$steps): void {
				$steps[] = 'commit';
			});
		$this->dbMessageMapper->method('deleteAll')
			->with($this->mailbox)
			->willReturnCallback(function () use (&$steps): void {
				$steps[] = $this->isFullyLocked() ? 'clear cache' : 'clear unlocked cache';
			});
		$this->mailboxMapper->method('update')
			->willReturnCallback(function (Mailbox $mailbox) use (&$steps): Mailbox {
				$steps[] = $mailbox->isCached() ? 'save cached mailbox' : 'save uncached mailbox';
				return $mailbox;
			});
		$this->eventDispatcher->method('dispatchTyped')
			->willReturnCallback(function (object $event) use (&$steps): void {
				$this->assertInstanceOf(MailboxCacheClearedEvent::class, $event);
				$this->assertSame($this->mailbox, $event->getMailbox());
				$steps[] = 'announce';
			});

		$this->connector->clearCache($this->account, $this->mailbox);

		$this->assertSame(['begin', 'clear cache', 'save uncached mailbox', 'announce', 'commit'], $steps);
		$this->assertFalse($this->mailbox->hasLocks(self::NOW));
	}

	public function testClearCacheRollsBackAFailedStateUpdate(): void {
		$this->trackLocks();
		$this->mailbox->setState('state-1');
		$this->mailboxMapper->method('update')->willThrowException(new DBException('update failed'));
		$this->db->expects($this->once())->method('rollBack');
		$this->db->expects($this->never())->method('commit');

		try {
			$this->connector->clearCache($this->account, $this->mailbox);
			$this->fail('The failure was not reported');
		} catch (ServiceException $e) {
			$this->assertInstanceOf(DBException::class, $e->getPrevious());
			$this->assertArrayNotHasKey('state', $this->mailbox->getUpdatedFields());
			$this->assertFalse($this->mailbox->hasLocks(self::NOW));
		}
	}
}
