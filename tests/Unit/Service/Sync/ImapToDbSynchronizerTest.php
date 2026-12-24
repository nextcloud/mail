<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\Service\Sync;

use ChristophWurst\Nextcloud\Testing\TestCase;
use Horde_Imap_Client;
use Horde_Imap_Client_Base;
use Horde_Imap_Client_Data_Capability_Imap;
use Horde_Imap_Client_Exception;
use Horde_Imap_Client_Ids;
use Horde_Imap_Client_Socket;
use OCA\Mail\Account;
use OCA\Mail\Cache\HordeSyncTokenParser;
use OCA\Mail\Db\MailAccount;
use OCA\Mail\Db\Mailbox;
use OCA\Mail\Db\MailboxMapper;
use OCA\Mail\Db\Message;
use OCA\Mail\Db\MessageMapper as DatabaseMessageMapper;
use OCA\Mail\Db\TagMapper;
use OCA\Mail\Events\MailboxCacheClearedEvent;
use OCA\Mail\Events\NewMessagesSynchronized;
use OCA\Mail\Events\SynchronizationEvent;
use OCA\Mail\Exception\CouldNotConnectException;
use OCA\Mail\Exception\IncompleteSyncException;
use OCA\Mail\Exception\MailboxDoesNotSupportModSequencesException;
use OCA\Mail\Exception\MailboxLockedException;
use OCA\Mail\Exception\ServiceException;
use OCA\Mail\Exception\UidValidityChangedException;
use OCA\Mail\IMAP\MessageMapper as ImapMessageMapper;
use OCA\Mail\IMAP\Sync\Request;
use OCA\Mail\IMAP\Sync\Synchronizer;
use OCA\Mail\Model\IMAPMessage;
use OCA\Mail\Protocol\ProtocolFactory;
use OCA\Mail\Service\Classification\NewMessagesClassifier;
use OCA\Mail\Service\MailManager;
use OCA\Mail\Service\Sync\ImapToDbSynchronizer;
use OCA\Mail\Support\PerformanceLogger;
use OCA\Mail\Support\PerformanceLoggerTask;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\DB\Exception as DBException;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;
use function array_fill;
use function array_merge;
use function array_reverse;
use function array_slice;
use function count;
use function range;

final class ImapToDbSynchronizerTest extends TestCase {
	/** Horde's default in seconds */
	private const READ_TIMEOUT = 120;

	private DatabaseMessageMapper&MockObject $dbMapper;
	private ProtocolFactory&MockObject $protocolFactory;
	private ImapMessageMapper&MockObject $imapMapper;
	private MailboxMapper&MockObject $mailboxMapper;
	private Synchronizer&MockObject $imapSynchronizer;
	private IEventDispatcher&MockObject $dispatcher;
	private PerformanceLogger&MockObject $performanceLogger;
	private MailManager&MockObject $mailManager;
	private IDBConnection&MockObject $db;
	private ImapToDbSynchronizer $synchronizer;
	/** @var list<int[]> UID chunks passed to findByIds, in call order */
	private array $fetchedChunks = [];
	/** @var list<array{bool, int}> permflags flag and message count of each updateBulk call */
	private array $bulkUpdates = [];
	private int $storedMessageCount = 0;
	/** @var list<string> IMAP calls in order */
	private array $imapCalls = [];
	/** @var list<array{int, ?int}> UIDs that limit each call of findNextUids */
	private array $listedRanges = [];
	private int $now = 0;

	protected function setUp(): void {
		parent::setUp();
		$this->dbMapper = $this->createMock(DatabaseMessageMapper::class);
		$this->protocolFactory = $this->createMock(ProtocolFactory::class);
		$this->imapMapper = $this->createMock(ImapMessageMapper::class);
		$this->mailboxMapper = $this->createMock(MailboxMapper::class);
		$this->imapSynchronizer = $this->createMock(Synchronizer::class);
		$this->dispatcher = $this->createMock(IEventDispatcher::class);
		$this->performanceLogger = $this->createMock(PerformanceLogger::class);
		$this->performanceLogger->method('startWithLogger')
			->willReturn($this->createStub(PerformanceLoggerTask::class));
		$this->mailManager = $this->createMock(MailManager::class);
		$this->db = $this->createMock(IDBConnection::class);
		$timeFactory = $this->createStub(ITimeFactory::class);
		$timeFactory->method('getTime')->willReturnCallback(fn (): int => $this->now);
		$this->synchronizer = new ImapToDbSynchronizer(
			$this->dbMapper,
			$this->protocolFactory,
			$this->imapMapper,
			$this->mailboxMapper,
			$this->createStub(DatabaseMessageMapper::class),
			$this->imapSynchronizer,
			$this->dispatcher,
			$this->performanceLogger,
			$this->createStub(LoggerInterface::class),
			$this->mailManager,
			$this->createStub(TagMapper::class),
			$this->createStub(NewMessagesClassifier::class),
			$this->db,
			$timeFactory,
			new HordeSyncTokenParser(),
		);
	}

	public function testInitialSyncReadsTheCacheClientTokenBeforeFetching(): void {
		$initialClient = $this->createInitialSyncFixture(['uids' => [], 'all' => true, 'total' => 0]);
		[$account, $mailbox] = $this->createAccountAndMailbox();
		$this->dispatcher->expects($this->once())
			->method('dispatchTyped')
			->with($this->isInstanceOf(SynchronizationEvent::class));

		$this->synchronizer->sync($account, $initialClient, $mailbox, $this->createStub(LoggerInterface::class));

		$this->assertSame(['token INBOX', 'findNextUids'], $this->imapCalls);
		$this->assertSame(['newToken', 'newToken', 'newToken'], [$mailbox->getSyncNewToken(), $mailbox->getSyncChangedToken(), $mailbox->getSyncVanishedToken()]);
	}

	public function testIncompleteInitialSyncKeepsItsTokenWithoutBeingCached(): void {
		$initialClient = $this->createInitialSyncFixture(['uids' => [1], 'all' => false, 'total' => 10]);
		[$account, $mailbox] = $this->createAccountAndMailbox();
		$this->imapMapper->method('findByIds')->willReturn($this->stubImapMessages([1]));
		$this->mailboxMapper->expects($this->once())
			->method('update')
			->with($mailbox)
			->willReturnCallback(function (Mailbox $mailbox): Mailbox {
				$this->imapCalls[] = 'save ' . $mailbox->getSyncChangedToken();
				return $mailbox;
			});

		try {
			$this->synchronizer->sync($account, $initialClient, $mailbox, $this->createStub(LoggerInterface::class));
			$this->fail('Expected an IncompleteSyncException');
		} catch (IncompleteSyncException) {
		}

		$this->assertSame(['token INBOX', 'save newToken', 'findNextUids'], $this->imapCalls);
		$this->assertSame([null, 'newToken', 'newToken'], [$mailbox->getSyncNewToken(), $mailbox->getSyncChangedToken(), $mailbox->getSyncVanishedToken()]);
		$this->assertFalse($mailbox->isCached());
	}

	public function testResumedInitialSyncFinishesWithTheTokenOfItsFirstRun(): void {
		$initialClient = $this->createInitialSyncFixture(['uids' => [], 'all' => true, 'total' => 10]);
		[$account, $mailbox] = $this->createAccountAndMailbox();
		$mailbox->setSyncChangedToken('firstToken');
		$mailbox->setSyncVanishedToken('firstToken');

		$this->synchronizer->sync($account, $initialClient, $mailbox, $this->createStub(LoggerInterface::class));

		$this->assertSame(['findNextUids'], $this->imapCalls);
		$this->assertSame(['firstToken', 'firstToken', 'firstToken'], [$mailbox->getSyncNewToken(), $mailbox->getSyncChangedToken(), $mailbox->getSyncVanishedToken()]);
	}

	public static function provideStoredMessages(): \Iterator {
		yield 'moved here, older ones are missing' => [[10], range(1, 10), 0];
		yield 'moved here, as many missing as deleted on the server' => [[7, 8, 9, 10], [1, 2, 10], 0];
		yield 'nothing missing' => [range(1, 10), range(1, 20), 10];
		yield 'one deleted on the server' => [range(1, 10), [...range(1, 4), ...range(6, 20)], 10];
	}

	/** @dataProvider provideStoredMessages */
	public function testInitialSyncDropsStoredMessagesOnlyWhenOlderOnesAreMissing(array $storedUids, array $serverUids, int $expectedStart): void {
		$initialClient = $this->createInitialSyncFixture(['uids' => [], 'all' => true, 'total' => 10]);
		[$account, $mailbox] = $this->createAccountAndMailbox();
		$this->stubStoredMessages($storedUids, $serverUids);

		$this->synchronizer->sync($account, $initialClient, $mailbox, $this->createStub(LoggerInterface::class));

		$this->assertSame([[$expectedStart, null]], $this->listedRanges);
		$this->assertTrue($mailbox->isCached());
	}

	public function testInitialSyncKeepsAMovedMessageWhenAnotherProcessTookOverTheLocks(): void {
		$initialClient = $this->createInitialSyncFixture(['uids' => [], 'all' => true, 'total' => 10]);
		[$account, $mailbox] = $this->createAccountAndMailbox();
		$this->stubStoredMessages([10], range(1, 10));
		$this->mailboxMapper->method('refreshSyncLocks')->willThrowException(MailboxLockedException::from($mailbox));

		try {
			$this->synchronizer->sync($account, $initialClient, $mailbox, $this->createStub(LoggerInterface::class));
			$this->fail('Expected a MailboxLockedException');
		} catch (MailboxLockedException) {
		}

		$this->assertSame(['token INBOX'], $this->imapCalls);
		$this->assertNull($mailbox->getSyncChangedToken());
	}

	public function testResumedInitialSyncLeavesOutMessagesAddedSinceItsFirstRun(): void {
		$initialClient = $this->createInitialSyncFixture(['uids' => [], 'all' => true, 'total' => 12]);
		[$account, $mailbox] = $this->createAccountAndMailbox();
		$firstToken = base64_encode('U11,V1');
		$mailbox->setSyncChangedToken($firstToken);
		$mailbox->setSyncVanishedToken($firstToken);
		$this->stubStoredMessages([5, 11], range(1, 11));

		$this->synchronizer->sync($account, $initialClient, $mailbox, $this->createStub(LoggerInterface::class));

		$this->assertSame([[5, 11]], $this->listedRanges);
		$this->assertSame($firstToken, $mailbox->getSyncNewToken());
	}

	public function testForcedSyncOfACachedMailboxStoresACurrentToken(): void {
		$initialClient = $this->createInitialSyncFixture(['uids' => [], 'all' => true, 'total' => 0]);
		[$account, $mailbox] = $this->createAccountAndCachedMailbox();
		$this->mailboxMapper->expects($this->once())
			->method('update')
			->with($mailbox);

		$this->synchronizer->sync($account, $initialClient, $mailbox, $this->createStub(LoggerInterface::class), force: true);

		$this->assertSame(['newToken', 'newToken', 'newToken'], [$mailbox->getSyncNewToken(), $mailbox->getSyncChangedToken(), $mailbox->getSyncVanishedToken()]);
	}

	public static function provideFetchDurations(): \Iterator {
		$limit = ImapToDbSynchronizer::WEB_INITIAL_SYNC_SECONDS;
		yield 'web request, stops at the limit' => [false, 0, intdiv($limit, 2), 2];
		yield 'web request, counts the time before the first chunk' => [false, intdiv($limit, 2), intdiv($limit, 2), 1];
		yield 'web request, stores at least one chunk' => [false, $limit, $limit, 1];
		yield 'background sync, has no limit' => [true, $limit, $limit, 4];
	}

	/** @dataProvider provideFetchDurations */
	public function testInitialSyncOfWebRequestsHasATimeLimit(bool $batchSync, int $secondsBeforeFetching, int $secondsPerChunk, int $expectedChunks): void {
		$total = 4 * ImapToDbSynchronizer::SYNC_CHUNK_SIZE;
		$initialClient = $this->createInitialSyncFixture(['uids' => range(1, $total), 'all' => true, 'total' => $total]);
		[$account, $mailbox] = $this->createAccountAndMailbox();
		$this->mailboxMapper->method('reloadSyncTokens')
			->willReturnCallback(function () use ($secondsBeforeFetching): void {
				$this->now += $secondsBeforeFetching;
			});
		$this->imapMapper->method('findByIds')
			->willReturnCallback(function (Horde_Imap_Client_Base $client, string $mailbox, array $uids) use ($secondsPerChunk): array {
				$this->now += $secondsPerChunk;
				return $this->stubImapMessages($uids);
			});
		$this->dbMapper->expects($this->exactly($expectedChunks))
			->method('insertBulk');

		try {
			$this->synchronizer->sync($account, $initialClient, $mailbox, $this->createStub(LoggerInterface::class), batchSync: $batchSync);
		} catch (IncompleteSyncException) {
		}

		$this->assertSame($expectedChunks === 4, $mailbox->isCached());
	}

	public function testInitialSyncStoresAChunkBeforeFetchingTheNext(): void {
		$chunkSize = ImapToDbSynchronizer::SYNC_CHUNK_SIZE;
		$initialClient = $this->createInitialSyncFixture(['uids' => range(1, $chunkSize + 1), 'all' => true, 'total' => $chunkSize + 1]);
		[$account, $mailbox] = $this->createAccountAndMailbox();
		$steps = [];
		$this->imapMapper->method('findByIds')
			->with($this->logicalNot($this->identicalTo($initialClient)), 'INBOX', $this->isType('array'), 'user')
			->willReturnCallback(function (Horde_Imap_Client_Base $client, string $mailbox, array $uids) use (&$steps): array {
				$steps[] = 'fetch ' . count($uids);
				return $this->stubImapMessages($uids);
			});
		$this->dbMapper->method('insertBulk')
			->willReturnCallback(function (Account $account, Message ...$messages) use (&$steps): void {
				$steps[] = 'store ' . count($messages);
			});

		$this->mailboxMapper->method('refreshSyncLocks')
			->with($mailbox, true, true, true)
			->willReturnCallback(function () use (&$steps): void {
				$steps[] = 'refresh';
			});

		$this->synchronizer->sync($account, $initialClient, $mailbox, $this->createStub(LoggerInterface::class));

		$this->assertSame(["fetch $chunkSize", 'refresh', "store $chunkSize", 'fetch 1', 'refresh', 'store 1', 'refresh'], $steps);
	}

	public function testInitialSyncKeepsStoredChunksWhenALaterChunkFails(): void {
		$chunkSize = ImapToDbSynchronizer::SYNC_CHUNK_SIZE;
		$initialClient = $this->createInitialSyncFixture(['uids' => range(1, 2 * $chunkSize), 'all' => true, 'total' => 2 * $chunkSize]);
		[$account, $mailbox] = $this->createAccountAndMailbox();
		$this->imapMapper->method('findByIds')
			->willReturnCallback(fn (Horde_Imap_Client_Base $client, string $mailbox, array $uids): array => match ($uids[0]) {
				1 => $this->stubImapMessages($uids),
				$chunkSize + 1 => throw new Horde_Imap_Client_Exception('connection lost'),
			});
		$this->dbMapper->expects($this->once())
			->method('insertBulk');

		try {
			$this->synchronizer->sync($account, $initialClient, $mailbox, $this->createStub(LoggerInterface::class));
			$this->fail('Expected a ServiceException');
		} catch (ServiceException) {
		}

		$this->assertFalse($mailbox->isCached());
	}

	public function testInitialSyncSkipsOnlyTheMessagesTheServerCanNotRead(): void {
		$uids = range(1, 2 * ImapToDbSynchronizer::RETRY_CHUNK_SIZE);
		$initialClient = $this->createInitialSyncFixture(['uids' => $uids, 'all' => true, 'total' => count($uids)]);
		[$account, $mailbox] = $this->createAccountAndMailbox();
		$this->stubUnreadableMessages([7]);
		$this->recordStoredMessages();

		$this->synchronizer->sync($account, $initialClient, $mailbox, $this->createStub(LoggerInterface::class));

		$this->assertSame(count($uids) - 1, $this->storedMessageCount);
		$this->assertTrue($mailbox->isCached());
	}

	public function testInitialSyncGoesOnAfterAPageThatTheServerCanNotRead(): void {
		$initialClient = $this->createInitialSyncFixture(
			['uids' => [1, 2], 'all' => false, 'total' => 3],
			['uids' => [9], 'all' => true, 'total' => 3],
		);
		[$account, $mailbox] = $this->createAccountAndMailbox();
		$this->stubUnreadableMessages([1, 2]);
		$this->dbMapper->expects($this->once())
			->method('insertBulk');

		$this->synchronizer->sync($account, $initialClient, $mailbox, $this->createStub(LoggerInterface::class));

		$this->assertSame([[0, null], [2, null]], $this->listedRanges);
		$this->assertTrue($mailbox->isCached());
	}

	public function testPartialSyncReadsTheTokenOfTheSelectedMailboxBeforeTheImapSync(): void {
		[$account, $mailbox, $client] = $this->createPartialSyncFixture();
		$this->mockImapSync([], []);

		$this->synchronizer->sync($account, $client, $mailbox, $this->createStub(LoggerInterface::class));

		$this->assertSame(['select INBOX', 'token INBOX', 'sync', 'sync', 'sync'], $this->imapCalls);
	}

	public function testUidValidityChangeReadsTheTokenAgainForTheInitialSync(): void {
		[$account, $mailbox, $client] = $this->createPartialSyncFixture();
		$this->imapSynchronizer->method('sync')
			->willReturnCallback(function (): never {
				$this->imapCalls[] = 'sync';
				throw new UidValidityChangedException();
			});
		$this->stubFindNextUids(['uids' => [], 'all' => true, 'total' => 0]);

		$this->synchronizer->sync($account, $client, $mailbox, $this->createStub(LoggerInterface::class));

		$this->assertSame(['select INBOX', 'token INBOX', 'sync', 'token INBOX', 'findNextUids'], $this->imapCalls);
		$this->assertSame('newToken', $mailbox->getSyncChangedToken());
	}

	public static function syncTokenProvider(): \Iterator {
		$all = Horde_Imap_Client::SYNC_NEWMSGSUIDS | Horde_Imap_Client::SYNC_FLAGSUIDS | Horde_Imap_Client::SYNC_VANISHEDUIDS;
		yield 'full sync' => [$all, null, ['newToken', 'newToken', 'newToken']];
		yield 'known UIDs only advance the new token' => [$all, [1, 2], ['newToken', 'token', 'token']];
		yield 'changed messages only' => [Horde_Imap_Client::SYNC_FLAGSUIDS, null, ['token', 'newToken', 'token']];
		yield 'vanished messages only' => [Horde_Imap_Client::SYNC_VANISHEDUIDS, null, ['token', 'token', 'newToken']];
	}

	/**
	 * @dataProvider syncTokenProvider
	 *
	 * @param int[]|null $knownUids
	 * @param string[] $expected new, changed and vanished token
	 */
	public function testPartialSyncAdvancesTheTokensOfItsCriteria(int $criteria, ?array $knownUids, array $expected): void {
		[$account, $mailbox, $client] = $this->createPartialSyncFixture();
		$this->mockImapSync([], []);

		$this->synchronizer->sync($account, $client, $mailbox, $this->createStub(LoggerInterface::class), $criteria, $knownUids);

		$this->assertSame($expected, [$mailbox->getSyncNewToken(), $mailbox->getSyncChangedToken(), $mailbox->getSyncVanishedToken()]);
	}

	public function testSyncReportsAFailedLogin(): void {
		[$account, $mailbox] = $this->createAccountAndMailbox();
		$account->getMailAccount()->setInboundHost('imap.mail.test');
		$account->getMailAccount()->setInboundPort(993);
		$loginError = new Horde_Imap_Client_Exception(
			'Authentication failed.',
			Horde_Imap_Client_Exception::LOGIN_AUTHENTICATIONFAILED,
		);
		$client = $this->createMock(Horde_Imap_Client_Socket::class);
		$client->method('login')->willThrowException($loginError);

		$exception = null;
		try {
			$this->synchronizer->sync(
				$account,
				$client,
				$mailbox,
				$this->createStub(LoggerInterface::class),
			);
		} catch (CouldNotConnectException $e) {
			$exception = $e;
		}

		$this->assertInstanceOf(CouldNotConnectException::class, $exception);
		$this->assertSame('IMAP', $exception->getService());
		$this->assertSame('imap.mail.test', $exception->getHost());
		$this->assertSame(993, $exception->getPort());
		$this->assertSame($loginError, $exception->getPrevious());
	}

	public function testSyncOfANonSelectableMailboxReportsAFailedLogin(): void {
		[$account, $mailbox] = $this->createAccountAndMailbox();
		$account->getMailAccount()->setInboundHost('imap.mail.test');
		$account->getMailAccount()->setInboundPort(993);
		$mailbox->setSelectable(false);
		$client = $this->createMock(Horde_Imap_Client_Socket::class);
		$client->method('login')->willThrowException(new Horde_Imap_Client_Exception(
			'Authentication failed.',
			Horde_Imap_Client_Exception::LOGIN_AUTHENTICATIONFAILED,
		));

		$this->expectException(CouldNotConnectException::class);

		$this->synchronizer->sync(
			$account,
			$client,
			$mailbox,
			$this->createStub(LoggerInterface::class),
		);
	}

	public function testPartialSyncFetchesNewMessagesInAscendingChunks(): void {
		[$account, $mailbox, $client] = $this->createPartialSyncFixture(storedUids: range(1, 100));
		$chunkSize = ImapToDbSynchronizer::SYNC_CHUNK_SIZE;
		$this->mockImapSync(array_reverse(range(1, 100 + 2 * $chunkSize + 1)), []);
		$this->recordFetchedChunks($client);
		$this->dbMapper->expects($this->exactly(3))
			->method('insertBulk');
		$this->dispatcher->expects($this->exactly(3))
			->method('dispatch')
			->with(NewMessagesSynchronized::class, $this->isInstanceOf(NewMessagesSynchronized::class));

		$rebuildThreads = $this->synchronizer->sync(
			$account,
			$client,
			$mailbox,
			$this->createStub(LoggerInterface::class),
		);

		$this->assertSame([range(101, 100 + $chunkSize), range(101 + $chunkSize, 100 + 2 * $chunkSize), [101 + 2 * $chunkSize]], $this->fetchedChunks);
		$this->assertTrue($rebuildThreads);
	}

	public function testPartialSyncDoesNotFetchKnownMessagesButRebuildsTheirThreads(): void {
		[$account, $mailbox, $client] = $this->createPartialSyncFixture(storedUids: range(1, 100));
		$this->mockImapSync(range(1, 100), []);
		$this->imapMapper->expects($this->never())
			->method('findByIds');
		$this->dbMapper->expects($this->never())
			->method('insertBulk');
		$this->dispatcher->expects($this->never())
			->method('dispatch');

		$rebuildThreads = $this->synchronizer->sync(
			$account,
			$client,
			$mailbox,
			$this->createStub(LoggerInterface::class),
		);

		$this->assertTrue($rebuildThreads);
	}

	public function testPartialSyncStoresMailThatArrivedBeforeAMovedMessage(): void {
		[$account, $mailbox, $client] = $this->createPartialSyncFixture(storedUids: [1, 2, 3, 5]);
		$this->mockImapSync([4, 5], []);
		$this->recordFetchedChunks($client);
		$this->dbMapper->expects($this->once())
			->method('insertBulk');

		$this->synchronizer->sync($account, $client, $mailbox, $this->createStub(LoggerInterface::class));

		$this->assertSame([[4]], $this->fetchedChunks);
	}

	public function testPartialSyncSkipsNewChunksWithoutMessages(): void {
		[$account, $mailbox, $client] = $this->createPartialSyncFixture();
		$chunkSize = ImapToDbSynchronizer::SYNC_CHUNK_SIZE;
		$this->mockImapSync(range(1, $chunkSize + 100), []);
		$this->imapMapper->method('findByIds')
			->willReturnCallback(fn (Horde_Imap_Client_Base $client, string $mailbox, array $uids): array => match ($uids[0]) {
				1 => [],
				$chunkSize + 1 => $this->stubImapMessages($uids),
			});
		$this->dbMapper->expects($this->once())
			->method('insertBulk');
		$this->dispatcher->expects($this->once())
			->method('dispatch');

		$rebuildThreads = $this->synchronizer->sync(
			$account,
			$client,
			$mailbox,
			$this->createStub(LoggerInterface::class),
		);

		$this->assertTrue($rebuildThreads);
	}

	public static function provideFailedFetches(): \Iterator {
		yield 'lost connection' => [1];
		yield 'short outage' => [3];
	}

	/** @dataProvider provideFailedFetches */
	public function testPartialSyncFetchesAChunkAgainThatFailedSilently(int $failedFetches): void {
		[$account, $mailbox, $client] = $this->createPartialSyncFixture();
		$this->mockImapSync([1, 2], []);
		$this->stubFetches(static fn (array $uids, int $fetch): bool => $fetch > $failedFetches);
		$this->recordStoredMessages();

		$this->synchronizer->sync($account, $client, $mailbox, $this->createStub(LoggerInterface::class));

		$this->assertSame(2, $this->storedMessageCount);
		$this->assertSame('newToken', $mailbox->getSyncNewToken());
	}

	public static function provideAnsweredFetches(): \Iterator {
		// 1: all messages, 2: sample, 3 and 4: groups, 5: sample, from 6 on: single messages
		yield 'while it fetches groups' => [[2, 3]];
		yield 'while it fetches single messages' => [[2, 3, 5]];
	}

	/** @dataProvider provideAnsweredFetches */
	public function testPartialSyncFailsWhenTheServerStopsReturningMessages(array $answeredFetches): void {
		[$account, $mailbox, $client] = $this->createPartialSyncFixture();
		$this->mockImapSync(range(1, 2 * ImapToDbSynchronizer::RETRY_CHUNK_SIZE), []);
		$this->stubFetches(static fn (array $uids, int $fetch): bool => in_array($fetch, $answeredFetches, true));

		try {
			$this->synchronizer->sync($account, $client, $mailbox, $this->createStub(LoggerInterface::class));
			$this->fail('Expected a ServiceException');
		} catch (ServiceException) {
		}

		$this->assertSame('token', $mailbox->getSyncNewToken());
	}

	public function testPartialSyncKeepsItsTokenWhenTheServerIsGoneAfterAnEmptyChunk(): void {
		[$account, $mailbox, $client] = $this->createPartialSyncFixture();
		$this->mockImapSync([1, 2], []);
		$this->imapMapper->method('findByIds')->willReturn([]);
		$this->imapMapper->method('countByIds')
			->willThrowException(new Horde_Imap_Client_Exception('connection lost'));

		try {
			$this->synchronizer->sync($account, $client, $mailbox, $this->createStub(LoggerInterface::class));
			$this->fail('Expected a ServiceException');
		} catch (ServiceException) {
		}

		$this->assertSame('token', $mailbox->getSyncNewToken());
	}

	public function testPartialSyncSkipsOnlyTheMessagesTheServerCanNotRead(): void {
		[$account, $mailbox, $client] = $this->createPartialSyncFixture();
		$this->mockImapSync(range(1, 3 * ImapToDbSynchronizer::RETRY_CHUNK_SIZE), []);
		$this->stubUnreadableMessages([7, 8, ImapToDbSynchronizer::RETRY_CHUNK_SIZE + 1]);
		$this->recordStoredMessages();

		$this->synchronizer->sync($account, $client, $mailbox, $this->createStub(LoggerInterface::class));

		$this->assertSame(3 * ImapToDbSynchronizer::RETRY_CHUNK_SIZE - 3, $this->storedMessageCount);
		$this->assertSame('newToken', $mailbox->getSyncNewToken());
	}

	public function testPartialSyncSkipsUnreadableMessagesWhenTheServerReturnsOthers(): void {
		[$account, $mailbox, $client] = $this->createPartialSyncFixture();
		$newUids = range(1, 2 * ImapToDbSynchronizer::REFUSAL_SAMPLE_SIZE);
		$this->mockImapSync($newUids, []);
		$this->stubUnreadableMessages($newUids);
		$this->recordStoredMessages();

		$this->synchronizer->sync($account, $client, $mailbox, $this->createStub(LoggerInterface::class));

		$this->assertSame(0, $this->storedMessageCount);
		$this->assertSame('newToken', $mailbox->getSyncNewToken());
	}

	public function testPartialSyncGoesOnWithoutTheCacheAfterAFailedFetch(): void {
		[$account, $mailbox, $client] = $this->createPartialSyncFixture();
		$chunkSize = ImapToDbSynchronizer::SYNC_CHUNK_SIZE;
		$this->mockImapSync(range(1, 2 * $chunkSize), [2 * $chunkSize + 1]);
		$this->protocolFactory->expects($this->once())
			->method('imapClient')
			->with($account, false)
			->willReturn($this->createStub(Horde_Imap_Client_Socket::class));
		$this->imapMapper->method('findByIds')
			->willReturnCallback(function (Horde_Imap_Client_Base $usedClient, string $mailbox, array|Horde_Imap_Client_Ids $ids) use ($client): array {
				if ($usedClient === $client) {
					return [];
				}
				return $this->stubImapMessages(is_array($ids) ? $ids : $ids->ids);
			});
		$this->imapMapper->method('countByIds')
			->with($this->logicalNot($this->identicalTo($client)))
			->willReturnCallback(static fn (Horde_Imap_Client_Base $client, string $mailbox, Horde_Imap_Client_Ids $ids): int => $ids->all ? PHP_INT_MAX : count($ids));

		$this->synchronizer->sync($account, $client, $mailbox, $this->createStub(LoggerInterface::class));

		$this->assertSame('newToken', $mailbox->getSyncNewToken());
	}

	public function testPartialSyncRefreshesTheLocksWhileItRetries(): void {
		[$account, $mailbox, $client] = $this->createPartialSyncFixture();
		$this->mockImapSync([1], []);
		$this->stubUnreadableMessages([1]);
		$fetchesBeforeRefresh = [];
		$this->mailboxMapper->method('refreshSyncLocks')
			->willReturnCallback(function () use (&$fetchesBeforeRefresh): void {
				$fetchesBeforeRefresh[] = count($this->fetchedChunks);
			});

		$this->synchronizer->sync($account, $client, $mailbox, $this->createStub(LoggerInterface::class));

		$this->assertSame([1, 2, 3, 4, 5, 6, 6], $fetchesBeforeRefresh);
	}

	public static function provideRefusedMessages(): \Iterator {
		yield 'many' => [ImapToDbSynchronizer::SYNC_CHUNK_SIZE, ImapToDbSynchronizer::SYNC_CHUNK_SIZE, 1 + ImapToDbSynchronizer::REFUSAL_SAMPLE_SIZE];
		yield 'the only one of the mailbox' => [1, 1, 1 + 1];
		yield 'mailbox emptied meanwhile' => [1, 0, 1];
	}

	/** @dataProvider provideRefusedMessages */
	public function testPartialSyncFailsSoonWhenTheServerReturnsNoMessages(int $newMessages, int $total, int $expectedFetches): void {
		[$account, $mailbox, $client] = $this->createPartialSyncFixture();
		$uids = range(1, $newMessages);
		$this->mockImapSync($uids, []);
		$this->stubUnreadableMessages($uids, $total);

		try {
			$this->synchronizer->sync($account, $client, $mailbox, $this->createStub(LoggerInterface::class));
			$this->fail('Expected a ServiceException');
		} catch (ServiceException) {
		}

		$this->assertSame('token', $mailbox->getSyncNewToken());
		$this->assertCount($expectedFetches, $this->fetchedChunks);
	}

	public function testPartialSyncStopsSamplingWhenTheServerHangs(): void {
		[$account, $mailbox, $client] = $this->createPartialSyncFixture();
		$this->mockImapSync([1], []);
		$this->stubFetches(function (): bool {
			$this->now += self::READ_TIMEOUT;
			return false;
		});

		try {
			$this->synchronizer->sync($account, $client, $mailbox, $this->createStub(LoggerInterface::class));
			$this->fail('Expected a ServiceException');
		} catch (ServiceException) {
		}

		$this->assertCount(1 + 2, $this->fetchedChunks);
	}

	public function testPartialSyncGoesOnWhenOneSampleHangs(): void {
		[$account, $mailbox, $client] = $this->createPartialSyncFixture();
		$this->mockImapSync([1], []);
		$this->stubFetches(function (array $uids, int $fetch): bool {
			if ($fetch > 2) {
				return true;
			}
			$this->now += self::READ_TIMEOUT;
			return false;
		});

		$this->synchronizer->sync($account, $client, $mailbox, $this->createStub(LoggerInterface::class));

		$this->assertSame('newToken', $mailbox->getSyncNewToken());
	}

	public function testPartialSyncSamplesEachMessageOfASmallMailboxOnce(): void {
		[$account, $mailbox, $client] = $this->createPartialSyncFixture();
		$uids = range(1, ImapToDbSynchronizer::REFUSAL_SAMPLE_SIZE);
		$this->mockImapSync($uids, []);
		$this->stubUnreadableMessages($uids, count($uids));

		try {
			$this->synchronizer->sync($account, $client, $mailbox, $this->createStub(LoggerInterface::class));
			$this->fail('Expected a ServiceException');
		} catch (ServiceException) {
		}

		$sample = array_merge(...array_slice($this->fetchedChunks, -ImapToDbSynchronizer::REFUSAL_SAMPLE_SIZE));
		$this->assertEqualsCanonicalizing($uids, $sample);
	}

	public function testPartialSyncDoesNotFetchVanishedMessagesAgain(): void {
		[$account, $mailbox, $client] = $this->createPartialSyncFixture();
		$this->mockImapSync([1, 2], []);
		$this->imapMapper->expects($this->once())
			->method('findByIds')
			->willReturn([]);
		$this->imapMapper->method('countByIds')->willReturn(0);

		$this->synchronizer->sync($account, $client, $mailbox, $this->createStub(LoggerInterface::class));

		$this->assertSame('newToken', $mailbox->getSyncNewToken());
	}

	public function testPartialSyncKeepsStoredChunksAndTokenWhenALaterChunkFails(): void {
		[$account, $mailbox, $client] = $this->createPartialSyncFixture();
		$chunkSize = ImapToDbSynchronizer::SYNC_CHUNK_SIZE;
		$this->mockImapSync(range(1, 2 * $chunkSize), []);
		$this->imapMapper->method('findByIds')
			->willReturnCallback(fn (Horde_Imap_Client_Base $client, string $mailbox, array $uids): array => match ($uids[0]) {
				1 => $this->stubImapMessages($uids),
				$chunkSize + 1 => throw new Horde_Imap_Client_Exception('connection lost'),
			});
		$this->dbMapper->expects($this->once())
			->method('insertBulk');
		$this->dispatcher->expects($this->once())
			->method('dispatch');
		$this->mailboxMapper->expects($this->never())
			->method('update');

		try {
			$this->synchronizer->sync(
				$account,
				$client,
				$mailbox,
				$this->createStub(LoggerInterface::class),
			);
			$this->fail('Expected a ServiceException');
		} catch (ServiceException) {
		}

		$this->assertSame('token', $mailbox->getSyncNewToken());
	}

	public function testPartialSyncRefreshesTheLocksBeforeEachWriteAndTheTokens(): void {
		[$account, $mailbox, $client] = $this->createPartialSyncFixture();
		$chunkSize = ImapToDbSynchronizer::SYNC_CHUNK_SIZE;
		$this->mockImapSync(range(1, $chunkSize + 1), [1000]);
		$this->recordFetchedChunks($client);
		$steps = [];
		$this->mailboxMapper->expects($this->exactly(4))
			->method('refreshSyncLocks')
			->with($mailbox, true, true, true)
			->willReturnCallback(function () use (&$steps): void {
				$steps[] = 'refresh';
			});
		$this->dbMapper->method('insertBulk')
			->willReturnCallback(function () use (&$steps): void {
				$steps[] = 'insert';
			});
		$this->dbMapper->method('updateBulk')
			->willReturnCallback(function (Account $account, bool $permflagsEnabled, Message ...$messages) use (&$steps): array {
				$steps[] = 'update';
				return $messages;
			});
		$this->mailboxMapper->method('update')
			->willReturnCallback(function (Mailbox $mailbox) use (&$steps): Mailbox {
				$steps[] = 'save tokens';
				return $mailbox;
			});

		$this->synchronizer->sync($account, $client, $mailbox, $this->createStub(LoggerInterface::class));

		$this->assertSame(['refresh', 'insert', 'refresh', 'insert', 'refresh', 'update', 'refresh', 'save tokens'], $steps);
	}

	public function testPartialSyncOfChangedMessagesRefreshesOnlyItsLock(): void {
		[$account, $mailbox, $client] = $this->createPartialSyncFixture();
		$this->mockImapSync([], [5]);
		$this->recordFetchedChunks($client);
		$this->mailboxMapper->expects($this->exactly(2))
			->method('refreshSyncLocks')
			->with($mailbox, false, true, false);

		$this->synchronizer->sync($account, $client, $mailbox, $this->createStub(LoggerInterface::class), Horde_Imap_Client::SYNC_FLAGSUIDS);
	}

	public function testPartialSyncRefreshesTheLocksBeforeDeletingVanishedMessages(): void {
		[$account, $mailbox, $client] = $this->createPartialSyncFixture();
		$this->mockImapSync([], [], vanishedUids: [5, 6]);
		$steps = [];
		$this->recordLockSteps($steps);

		$this->synchronizer->sync($account, $client, $mailbox, $this->createStub(LoggerInterface::class));

		$this->assertSame(['refresh', 'delete 5,6', 'refresh'], $steps);
	}

	public function testForcedSyncRefreshesAllLocksWhateverTheCriteria(): void {
		[$account, $mailbox] = $this->createAccountAndMailbox();
		$client = $this->createInitialSyncFixture(['uids' => [], 'all' => true, 'total' => 0]);
		$this->mailboxMapper->expects($this->once())->method('lockForNewSync');
		$this->mailboxMapper->expects($this->once())->method('lockForChangeSync');
		$this->mailboxMapper->expects($this->once())->method('lockForVanishedSync');
		$this->mailboxMapper->expects($this->once())
			->method('refreshSyncLocks')
			->with($mailbox, true, true, true);

		$this->synchronizer->sync($account, $client, $mailbox, $this->createStub(LoggerInterface::class), Horde_Imap_Client::SYNC_FLAGSUIDS, force: true);
	}

	public function testUidValidityChangeRefreshesTheLocksBeforeClearingTheCache(): void {
		[$account, $mailbox, $client] = $this->createPartialSyncFixture();
		$this->imapSynchronizer->method('sync')->willThrowException(new UidValidityChangedException());
		$this->stubFindNextUids(['uids' => [], 'all' => true, 'total' => 0]);
		$steps = [];
		$this->recordLockSteps($steps);

		$this->synchronizer->sync($account, $client, $mailbox, $this->createStub(LoggerInterface::class));

		$this->assertSame(['refresh', 'clear cache', 'refresh'], $steps);
	}

	public function testMissingModSequencesRefreshTheLocksBeforeClearingTheCache(): void {
		[$account, $mailbox, $client] = $this->createPartialSyncFixture();
		$this->imapSynchronizer->method('sync')->willThrowException(new MailboxDoesNotSupportModSequencesException('no mod-sequences'));
		$this->stubFindNextUids(['uids' => [], 'all' => true, 'total' => 0]);
		$steps = [];
		$this->recordLockSteps($steps);

		$this->synchronizer->sync($account, $client, $mailbox, $this->createStub(LoggerInterface::class));

		$this->assertSame(['refresh', 'clear cache', 'refresh'], $steps);
	}

	public function testSyncUsesTheTokensStoredWhenItGotTheLocks(): void {
		$client = $this->createInitialSyncFixture(['uids' => [], 'all' => true, 'total' => 0]);
		[$account, $mailbox] = $this->createAccountAndCachedMailbox();
		$this->mailboxMapper->method('lockForVanishedSync')
			->willReturnCallback(function (): void {
				$this->imapCalls[] = 'lock';
			});
		$this->mailboxMapper->method('reloadSyncTokens')
			->willReturnCallback(function (Mailbox $mailbox): void {
				$this->imapCalls[] = 'reload';
				$mailbox->setSyncNewToken(null);
				$mailbox->setSyncChangedToken(null);
				$mailbox->setSyncVanishedToken(null);
			});

		$this->synchronizer->sync($account, $client, $mailbox, $this->createStub(LoggerInterface::class));

		$this->assertSame(['lock', 'reload', 'token INBOX', 'findNextUids'], $this->imapCalls);
	}

	public function testClearCacheAlsoClearsTokensStoredSinceTheMailboxWasLoaded(): void {
		[$account, $mailbox] = $this->createAccountAndMailbox();
		$this->mailboxMapper->method('reloadSyncTokens')
			->willReturnCallback(static function (Mailbox $mailbox): void {
				$mailbox->setSyncNewToken('token');
				$mailbox->setSyncChangedToken('token');
				$mailbox->setSyncVanishedToken('token');
				$mailbox->resetUpdatedFields();
			});

		$this->synchronizer->clearCache($account, $mailbox);

		$this->assertFalse($mailbox->isCached());
		$this->assertArrayHasKey('syncNewToken', $mailbox->getUpdatedFields());
	}

	public function testClearCacheClearsAndAnnouncesTheCacheInOneTransaction(): void {
		[$account, $mailbox] = $this->createAccountAndCachedMailbox();
		$steps = [];
		$this->db->method('beginTransaction')
			->willReturnCallback(function () use (&$steps): void {
				$steps[] = 'begin';
			});
		$this->db->method('commit')
			->willReturnCallback(function () use (&$steps): void {
				$steps[] = 'commit';
			});
		$this->dbMapper->method('deleteAll')
			->willReturnCallback(function () use (&$steps): void {
				$steps[] = 'clear cache';
			});
		$this->mailboxMapper->method('update')
			->willReturnCallback(function (Mailbox $mailbox) use (&$steps): Mailbox {
				$steps[] = $mailbox->isCached() ? 'save cached mailbox' : 'save uncached mailbox';
				return $mailbox;
			});
		$this->dispatcher->method('dispatchTyped')
			->willReturnCallback(function (object $event) use (&$steps, $mailbox): void {
				$this->assertInstanceOf(MailboxCacheClearedEvent::class, $event);
				$this->assertSame($mailbox, $event->getMailbox());
				$steps[] = 'announce';
			});

		$this->synchronizer->clearCache($account, $mailbox);

		$this->assertSame(['begin', 'clear cache', 'save uncached mailbox', 'announce', 'commit'], $steps);
	}

	public function testClearCacheRollsBackAFailedDelete(): void {
		[$account, $mailbox] = $this->createAccountAndCachedMailbox();
		$this->dbMapper->method('deleteAll')->willThrowException(new DBException('delete failed'));
		$this->db->expects($this->once())->method('rollBack');
		$this->mailboxMapper->expects($this->once())
			->method('unlockFromVanishedSync')
			->with($this->callback(static fn (Mailbox $mailbox): bool => $mailbox->isCached()));
		$this->expectException(ServiceException::class);

		$this->synchronizer->clearCache($account, $mailbox);
	}

	public function testSyncAccountSkipsMailboxesThatAnotherProcessIsSyncing(): void {
		[$account, , $client] = $this->createPartialSyncFixture();
		$locked = $this->createBackgroundMailbox(101);
		$free = $this->createBackgroundMailbox(102);
		$this->protocolFactory->method('imapClient')->willReturn($client);
		$this->mailboxMapper->method('findAll')->willReturn([$locked, $free]);
		$this->mailboxMapper->method('lockForNewSync')
			->willReturnCallback(static function (Mailbox $mailbox) use ($locked): void {
				if ($mailbox === $locked) {
					throw MailboxLockedException::from($mailbox);
				}
			});
		$this->mockImapSync([], []);
		$this->mailboxMapper->expects($this->once())
			->method('update')
			->with($free);
		$this->dispatcher->expects($this->once())
			->method('dispatchTyped')
			->with($this->isInstanceOf(SynchronizationEvent::class));

		$this->synchronizer->syncAccount($account, $this->createStub(LoggerInterface::class));
	}

	public function testSyncAccountContinuesWithANewClientAfterAFailedMailbox(): void {
		[$account, , $lostClient] = $this->createPartialSyncFixture();
		[, , $newClient] = $this->createPartialSyncFixture();
		$working = $this->createBackgroundMailbox(102);
		$this->mailboxMapper->method('findAll')->willReturn([$this->createBackgroundMailbox(101), $working]);
		$this->protocolFactory->method('imapClient')->willReturnOnConsecutiveCalls($lostClient, $newClient);
		$this->protocolFactory->expects($this->once())->method('releaseClients')->with($account);
		$this->imapSynchronizer->method('sync')
			->willReturnCallback(static fn (Horde_Imap_Client_Base $client): array => $client === $lostClient
				? throw new Horde_Imap_Client_Exception('connection lost')
				: [[], [], []]);
		$this->dispatcher->expects($this->once())
			->method('dispatchTyped')
			->with($this->isInstanceOf(SynchronizationEvent::class));

		try {
			$this->synchronizer->syncAccount($account, $this->createStub(LoggerInterface::class));
			$this->fail('Expected a ServiceException');
		} catch (ServiceException) {
		}

		$this->assertSame('newToken', $working->getSyncNewToken());
	}

	public function testSyncAccountLogsAllFailedMailboxesAndReportsTheFirst(): void {
		[$account, , $client] = $this->createPartialSyncFixture();
		$this->mailboxMapper->method('findAll')
			->willReturn([$this->createBackgroundMailbox(101), $this->createBackgroundMailbox(102)]);
		$this->protocolFactory->method('imapClient')->willReturn($client);
		$this->imapSynchronizer->method('sync')->willThrowException(new Horde_Imap_Client_Exception('unreadable'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->exactly(2))->method('error');

		$this->expectException(ServiceException::class);
		$this->expectExceptionMessage('Folder 101');

		$this->synchronizer->syncAccount($account, $logger);
	}

	public static function provideFailuresThatStopTheAccountSync(): \Iterator {
		yield 'failed login' => [new CouldNotConnectException(new Horde_Imap_Client_Exception('refused'), 'IMAP', 'imap.mail.test', 993), 1];
		yield 'incomplete initial sync' => [new IncompleteSyncException('5000 of 9000 messages cached'), 0];
	}

	/** @dataProvider provideFailuresThatStopTheAccountSync */
	public function testSyncAccountStopsAndReportsTheReason(ServiceException $reason, int $expectedEvents): void {
		[$account, , $client] = $this->createPartialSyncFixture();
		$this->mailboxMapper->method('findAll')
			->willReturn([$this->createBackgroundMailbox(101), $this->createBackgroundMailbox(102), $this->createBackgroundMailbox(103)]);
		$this->protocolFactory->method('imapClient')->willReturn($client);
		$this->imapSynchronizer->expects($this->exactly(2))
			->method('sync')
			->willReturnCallback(static fn (Horde_Imap_Client_Base $client, Request $request): array => throw match ($request->getMailbox()) {
				'Folder 101' => new Horde_Imap_Client_Exception('unreadable'),
				'Folder 102' => $reason,
			});
		$this->dispatcher->expects($this->exactly($expectedEvents))->method('dispatchTyped');

		$this->expectExceptionObject($reason);

		$this->synchronizer->syncAccount($account, $this->createStub(LoggerInterface::class));
	}

	public function testRepairSyncRefreshesTheLockBeforeDeleting(): void {
		[$account, $mailbox] = $this->createAccountAndMailbox();
		$this->stubRepairClient($account, [5]);
		$this->dbMapper->method('findAllUids')->willReturn([5, 6]);
		$this->mailboxMapper->method('lockForVanishedSync')
			->willReturnCallback(static function (Mailbox $mailbox): void {
				$mailbox->setSyncVanishedLock(1000);
			});
		$steps = [];
		$this->recordLockSteps($steps);
		$this->mailboxMapper->expects($this->once())->method('unlockFromVanishedSync');

		$this->synchronizer->repairSync($account, $mailbox, $this->createStub(LoggerInterface::class));

		$this->assertSame(['refresh', 'delete 5'], $steps);
	}

	public function testRepairSyncReportsAFailedLogin(): void {
		[$account, $mailbox] = $this->createAccountAndMailbox();
		$account->getMailAccount()->setInboundHost('imap.mail.test');
		$account->getMailAccount()->setInboundPort(993);
		$loginError = new Horde_Imap_Client_Exception(
			'Error connecting to mail server.',
			Horde_Imap_Client_Exception::SERVER_CONNECT,
		);
		$client = $this->createMock(Horde_Imap_Client_Socket::class);
		$client->method('login')->willThrowException($loginError);
		$this->protocolFactory->method('imapClient')
			->with($account, false)
			->willReturn($client);
		$this->mailboxMapper->method('lockForVanishedSync')
			->willReturnCallback(static function (Mailbox $mailbox): void {
				$mailbox->setSyncVanishedLock(1000);
			});
		$this->dbMapper->expects($this->never())->method('findAllUids');
		$this->dbMapper->expects($this->never())->method('deleteByUid');
		$this->mailboxMapper->expects($this->once())->method('unlockFromVanishedSync');

		$exception = null;
		try {
			$this->synchronizer->repairSync($account, $mailbox, $this->createStub(LoggerInterface::class));
		} catch (CouldNotConnectException $e) {
			$exception = $e;
		}

		$this->assertInstanceOf(CouldNotConnectException::class, $exception);
		$this->assertSame('IMAP', $exception->getService());
		$this->assertSame('imap.mail.test', $exception->getHost());
		$this->assertSame(993, $exception->getPort());
		$this->assertSame($loginError, $exception->getPrevious());
	}

	public function testRepairSyncStopsWhenAnotherProcessTookOverTheLock(): void {
		[$account, $mailbox] = $this->createAccountAndMailbox();
		$this->stubRepairClient($account, [5]);
		$this->dbMapper->method('findAllUids')->willReturn([5, 6]);
		$this->mailboxMapper->method('lockForVanishedSync')
			->willReturnCallback(static function (Mailbox $mailbox): void {
				$mailbox->setSyncVanishedLock(1000);
			});
		$this->mailboxMapper->method('refreshSyncLocks')
			->willReturnCallback(static function (Mailbox $mailbox): void {
				$mailbox->setSyncVanishedLock(null);
				throw MailboxLockedException::from($mailbox);
			});
		$this->dbMapper->expects($this->never())->method('deleteByUid');
		$this->mailboxMapper->expects($this->never())->method('unlockFromVanishedSync');

		$this->expectException(MailboxLockedException::class);
		$this->synchronizer->repairSync($account, $mailbox, $this->createStub(LoggerInterface::class));
	}

	public function testPartialSyncStopsWhenAnotherProcessTookOverTheLocks(): void {
		[$account, $mailbox, $client] = $this->createPartialSyncFixture();
		$chunkSize = ImapToDbSynchronizer::SYNC_CHUNK_SIZE;
		$this->mockImapSync(range(1, 2 * $chunkSize), []);
		$this->recordFetchedChunks($client);
		$mailbox->setSyncNewLock(1000);
		$mailbox->setSyncChangedLock(1000);
		$mailbox->setSyncVanishedLock(1000);
		$this->mailboxMapper->method('refreshSyncLocks')
			->willReturnCallback(function (Mailbox $mailbox): void {
				if (count($this->fetchedChunks) > 1) {
					$mailbox->setSyncNewLock(null);
					$mailbox->setSyncChangedLock(null);
					$mailbox->setSyncVanishedLock(null);
					throw MailboxLockedException::from($mailbox);
				}
			});
		$this->dbMapper->expects($this->once())
			->method('insertBulk');
		$this->mailboxMapper->expects($this->never())
			->method('update');
		$this->mailboxMapper->expects($this->never())
			->method('unlockFromNewSync');
		$this->mailboxMapper->expects($this->never())
			->method('unlockFromChangedSync');
		$this->mailboxMapper->expects($this->never())
			->method('unlockFromVanishedSync');

		$this->expectException(MailboxLockedException::class);
		$this->synchronizer->sync($account, $client, $mailbox, $this->createStub(LoggerInterface::class));
	}

	public function testPartialSyncFetchesChangedMessagesInChunks(): void {
		[$account, $mailbox, $client] = $this->createPartialSyncFixture();
		$chunkSize = ImapToDbSynchronizer::SYNC_CHUNK_SIZE;
		$this->mockImapSync([], range(1, 2 * $chunkSize + 1));
		$this->recordFetchedChunks($client);
		$this->dbMapper->expects($this->exactly(3))
			->method('updateBulk');

		$this->synchronizer->sync(
			$account,
			$client,
			$mailbox,
			$this->createStub(LoggerInterface::class),
		);

		$this->assertSame([range(1, $chunkSize), range($chunkSize + 1, 2 * $chunkSize), [2 * $chunkSize + 1]], $this->fetchedChunks);
	}

	public function testPartialSyncSkipsChangedChunksWithoutMessages(): void {
		[$account, $mailbox, $client] = $this->createPartialSyncFixture();
		$chunkSize = ImapToDbSynchronizer::SYNC_CHUNK_SIZE;
		$this->mockImapSync([], range(1, $chunkSize + 1));
		$this->imapMapper->method('findByIds')
			->willReturnCallback(fn (Horde_Imap_Client_Base $client, string $mailbox, array $uids): array => match ($uids[0]) {
				1 => [],
				$chunkSize + 1 => $this->stubImapMessages($uids),
			});
		$this->dbMapper->expects($this->once())
			->method('updateBulk');

		$this->synchronizer->sync(
			$account,
			$client,
			$mailbox,
			$this->createStub(LoggerInterface::class),
		);
	}

	public function testPartialSyncKeepsAllTokensWhenAChangedChunkFailsAfterNewMessages(): void {
		[$account, $mailbox, $client] = $this->createPartialSyncFixture();
		$chunkSize = ImapToDbSynchronizer::SYNC_CHUNK_SIZE;
		$changedStart = $chunkSize + 1;
		$this->mockImapSync(range(1, 10), range($changedStart, $changedStart + $chunkSize));
		$this->imapMapper->method('findByIds')
			->willReturnCallback(fn (Horde_Imap_Client_Base $client, string $mailbox, array $uids): array => match ($uids[0]) {
				1, $changedStart => $this->stubImapMessages($uids),
				$changedStart + $chunkSize => throw new Horde_Imap_Client_Exception('connection lost'),
			});
		$this->dbMapper->expects($this->once())
			->method('insertBulk');
		$this->dbMapper->expects($this->once())
			->method('updateBulk');
		$this->mailboxMapper->expects($this->never())
			->method('update');

		try {
			$this->synchronizer->sync(
				$account,
				$client,
				$mailbox,
				$this->createStub(LoggerInterface::class),
			);
			$this->fail('Expected a ServiceException');
		} catch (ServiceException) {
		}

		$this->assertSame(['token', 'token', 'token'], [$mailbox->getSyncNewToken(), $mailbox->getSyncChangedToken(), $mailbox->getSyncVanishedToken()]);
	}

	public function testPartialSyncDoesNotFetchNewMessagesAgainAsChanged(): void {
		[$account, $mailbox, $client] = $this->createPartialSyncFixture(qresync: true, storedUids: range(1, 10));
		$this->mockImapSync(range(11, 30), [5, ...range(11, 30)], hasQresync: true);
		$this->mailManager->method('isPermflagsEnabled')->willReturn(true);
		$this->recordFetchedChunks($client);
		$this->recordBulkUpdates();
		$this->dbMapper->expects($this->once())
			->method('insertBulk');

		$this->synchronizer->sync(
			$account,
			$client,
			$mailbox,
			$this->createStub(LoggerInterface::class),
		);

		$this->assertSame([range(11, 30), [5]], $this->fetchedChunks);
		$this->assertSame([[true, 20], [true, 1]], $this->bulkUpdates);
	}

	public function testPartialSyncUpdatesNewMessagesStoredByAnEarlierRun(): void {
		[$account, $mailbox, $client] = $this->createPartialSyncFixture(qresync: true, storedUids: range(1, 10));
		$this->mockImapSync(range(5, 30), range(5, 30), hasQresync: true);
		$this->recordFetchedChunks($client);
		$this->recordBulkUpdates();
		$this->dbMapper->expects($this->once())
			->method('insertBulk');

		$this->synchronizer->sync(
			$account,
			$client,
			$mailbox,
			$this->createStub(LoggerInterface::class),
		);

		$this->assertSame([range(11, 30), range(5, 10)], $this->fetchedChunks);
		$this->assertSame([[false, 20], [false, 6]], $this->bulkUpdates);
	}

	public function testPartialSyncWithoutQresyncOnlyUpdatesChangedMessages(): void {
		[$account, $mailbox, $client] = $this->createPartialSyncFixture(storedUids: range(1, 10));
		$this->mockImapSync(range(11, 30), [5]);
		$this->recordFetchedChunks($client);
		$this->recordBulkUpdates();

		$this->synchronizer->sync(
			$account,
			$client,
			$mailbox,
			$this->createStub(LoggerInterface::class),
		);

		$this->assertSame([[false, 1]], $this->bulkUpdates);
	}

	public function testPartialSyncOfChangedMessagesOnly(): void {
		[$account, $mailbox, $client] = $this->createPartialSyncFixture();
		$this->mockImapSync([], [5, 6]);
		$this->recordFetchedChunks($client);
		$this->recordBulkUpdates();
		$this->dbMapper->expects($this->never())
			->method('insertBulk');

		$this->synchronizer->sync(
			$account,
			$client,
			$mailbox,
			$this->createStub(LoggerInterface::class),
			Horde_Imap_Client::SYNC_FLAGSUIDS,
		);

		$this->assertSame([[5, 6]], $this->fetchedChunks);
		$this->assertSame([[false, 2]], $this->bulkUpdates);
	}

	/**
	 * @return array{Account, Mailbox}
	 */
	private function createAccountAndMailbox(): array {
		$mailAccount = new MailAccount();
		$mailAccount->setId(1);
		$mailAccount->setUserId('user');
		$mailbox = new Mailbox();
		$mailbox->setId(100);
		$mailbox->setName('INBOX');
		$mailbox->setAccountId(1);
		$mailbox->setSelectable(true);
		return [new Account($mailAccount), $mailbox];
	}

	/**
	 * @return array{Account, Mailbox}
	 */
	private function createAccountAndCachedMailbox(): array {
		[$account, $mailbox] = $this->createAccountAndMailbox();
		$mailbox->setSyncNewToken('token');
		$mailbox->setSyncChangedToken('token');
		$mailbox->setSyncVanishedToken('token');
		return [$account, $mailbox];
	}

	/**
	 * @param int[] $storedUids
	 *
	 * @return array{Account, Mailbox, Horde_Imap_Client_Socket&MockObject}
	 */
	private function createPartialSyncFixture(bool $qresync = false, array $storedUids = []): array {
		[$account, $mailbox] = $this->createAccountAndCachedMailbox();
		$capability = $this->createStub(Horde_Imap_Client_Data_Capability_Imap::class);
		$capability->method('isEnabled')->willReturnCallback(static fn (string $extension): bool => $qresync && $extension === 'QRESYNC');
		$client = $this->createMock(Horde_Imap_Client_Socket::class);
		$client->method('__get')->willReturnMap([['capability', $capability]]);
		$this->recordSyncToken($client);
		$this->dbMapper->method('findAllUids')->willReturn([]);
		$this->dbMapper->method('findStoredUids')
			->willReturnCallback(static fn (Mailbox $mailbox, array $uids): array => array_intersect($uids, $storedUids));
		return [$account, $mailbox, $client];
	}

	/**
	 * @param int[] $newUids
	 * @param int[] $changedUids
	 */
	/**
	 * @param int[] $newUids
	 * @param int[] $changedUids
	 * @param int[] $vanishedUids
	 */
	private function mockImapSync(array $newUids, array $changedUids, bool $hasQresync = false, array $vanishedUids = []): void {
		$this->imapSynchronizer->method('sync')
			->with($this->anything(), $this->anything(), $hasQresync, $this->anything(), $this->anything())
			->willReturnCallback(function () use ($newUids, $changedUids, $vanishedUids): array {
				$this->imapCalls[] = 'sync';
				return [$newUids, $changedUids, $vanishedUids];
			});
	}

	/**
	 * Records refreshes, cache clears and deletions in $steps
	 *
	 * @param list<string> $steps
	 */
	private function recordLockSteps(array &$steps): void {
		$this->mailboxMapper->method('refreshSyncLocks')
			->willReturnCallback(function () use (&$steps): void {
				$steps[] = 'refresh';
			});
		$this->dbMapper->method('deleteAll')
			->willReturnCallback(function () use (&$steps): void {
				$steps[] = 'clear cache';
			});
		$this->dbMapper->method('deleteByUid')
			->willReturnCallback(function (Mailbox $mailbox, int ...$uids) use (&$steps): void {
				$steps[] = 'delete ' . implode(',', $uids);
			});
	}

	private function recordSyncToken(Horde_Imap_Client_Socket&MockObject $client): void {
		$client->method('openMailbox')
			->willReturnCallback(function (string $mailbox): void {
				$this->imapCalls[] = "select $mailbox";
			});
		$client->method('getSyncToken')
			->willReturnCallback(function (string $mailbox): string {
				$this->imapCalls[] = "token $mailbox";
				return 'newToken';
			});
	}

	/**
	 * @param int[] $vanishedUids
	 */
	private function stubRepairClient(Account $account, array $vanishedUids): void {
		$client = $this->createStub(Horde_Imap_Client_Socket::class);
		$client->method('vanished')->willReturn(new Horde_Imap_Client_Ids($vanishedUids));
		$this->protocolFactory->method('imapClient')
			->with($account, false)
			->willReturn($client);
	}

	private function createBackgroundMailbox(int $id): Mailbox {
		$mailbox = new Mailbox();
		$mailbox->setId($id);
		$mailbox->setName("Folder $id");
		$mailbox->setAccountId(1);
		$mailbox->setSelectable(true);
		$mailbox->setSyncInBackground(true);
		$mailbox->setSyncNewToken('token');
		$mailbox->setSyncChangedToken('token');
		$mailbox->setSyncVanishedToken('token');
		return $mailbox;
	}

	/**
	 * @param array{uids: int[], all: bool, total: int} ...$pages
	 */
	private function stubFindNextUids(array ...$pages): void {
		$this->protocolFactory->method('imapClient')
			->with($this->anything(), false)
			->willReturn($this->createStub(Horde_Imap_Client_Socket::class));
		$this->imapMapper->method('findNextUids')
			->willReturnCallback(function (Horde_Imap_Client_Socket $client, string $mailbox, int $maxResults, int $highestKnownUid, LoggerInterface $logger, PerformanceLoggerTask $perf, ?int $belowUid = null) use (&$pages): array {
				$this->imapCalls[] = 'findNextUids';
				$this->listedRanges[] = [$highestKnownUid, $belowUid];
				return array_shift($pages) ?? $this->fail('All pages were listed already');
			});
	}

	/**
	 * @param int[] $storedUids
	 * @param int[] $serverUids
	 */
	private function stubStoredMessages(array $storedUids, array $serverUids): void {
		$this->dbMapper->method('findAllUids')
			->willReturnCallback(static function () use (&$storedUids): array {
				return $storedUids;
			});
		$this->dbMapper->method('findHighestUid')
			->willReturnCallback(static function (Mailbox $mailbox, ?int $belowUid = null) use (&$storedUids): ?int {
				$uids = array_filter($storedUids, static fn (int $uid): bool => $belowUid === null || $uid < $belowUid);
				return $uids === [] ? null : max($uids);
			});
		$this->dbMapper->method('deleteAll')
			->willReturnCallback(function () use (&$storedUids): void {
				$this->imapCalls[] = 'clear';
				$storedUids = [];
			});
		$this->imapMapper->method('countByIds')
			->willReturnCallback(static fn (Horde_Imap_Client_Base $client, string $mailbox, array|Horde_Imap_Client_Ids $ids): int => count(array_intersect($serverUids, is_array($ids) ? $ids : $ids->ids)));
	}

	/**
	 * @param array{uids: int[], all: bool, total: int} ...$pages of findNextUids
	 *
	 * @return Horde_Imap_Client_Socket&MockObject the cache-enabled client
	 */
	private function createInitialSyncFixture(array ...$pages): Horde_Imap_Client_Socket {
		$capability = $this->createStub(Horde_Imap_Client_Data_Capability_Imap::class);
		$client = $this->createMock(Horde_Imap_Client_Socket::class);
		$client->method('__get')->willReturnMap([['capability', $capability]]);
		$this->recordSyncToken($client);
		$this->stubFindNextUids(...$pages);
		return $client;
	}

	private function recordStoredMessages(): void {
		$this->dbMapper->method('insertBulk')
			->willReturnCallback(function (Account $account, Message ...$messages): void {
				$this->storedMessageCount += count($messages);
			});
	}

	private function recordBulkUpdates(): void {
		$this->dbMapper->method('updateBulk')
			->willReturnCallback(function (Account $account, bool $permflagsEnabled, Message ...$messages): array {
				$this->bulkUpdates[] = [$permflagsEnabled, count($messages)];
				return $messages;
			});
	}

	private function recordFetchedChunks(Horde_Imap_Client_Socket $client): void {
		$this->imapMapper->method('findByIds')
			->with($client, 'INBOX', $this->isType('array'), 'user')
			->willReturnCallback(function (Horde_Imap_Client_Base $client, string $mailbox, array $uids): array {
				$this->fetchedChunks[] = $uids;
				return $this->stubImapMessages($uids);
			});
	}

	/**
	 * @param int[] $uids
	 * @return IMAPMessage[]
	 */
	private function stubImapMessages(array $uids): array {
		return array_fill(0, count($uids), $this->createStub(IMAPMessage::class));
	}

	/**
	 * @param int[] $unreadableUids
	 * @param int $total messages on the server, their sequence numbers are also their UIDs
	 */
	private function stubUnreadableMessages(array $unreadableUids, int $total = PHP_INT_MAX): void {
		$this->stubFetches(static fn (array $uids): bool => array_intersect($uids, $unreadableUids) === [], $total);
	}

	/**
	 * @param callable(int[], int): bool $isAnswered called with the requested IDs and the number of the fetch
	 */
	private function stubFetches(callable $isAnswered, int $total = PHP_INT_MAX): void {
		$this->imapMapper->method('findByIds')
			->willReturnCallback(function (Horde_Imap_Client_Base $client, string $mailbox, array|Horde_Imap_Client_Ids $ids) use ($isAnswered): array {
				$uids = is_array($ids) ? $ids : $ids->ids;
				$this->fetchedChunks[] = $uids;
				return $isAnswered($uids, count($this->fetchedChunks)) ? $this->stubImapMessages($uids) : [];
			});
		$this->imapMapper->method('countByIds')
			->willReturnCallback(static fn (Horde_Imap_Client_Base $client, string $mailbox, Horde_Imap_Client_Ids $ids): int => $ids->all ? $total : count($ids));
	}
}
