<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2021 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\Service\Sync;

use OCA\Mail\Account;
use OCA\Mail\Contracts\IMailboxConnector;
use OCA\Mail\Contracts\IMailSearch;
use OCA\Mail\Contracts\IMessageConnector;
use OCA\Mail\Db\Mailbox;
use OCA\Mail\Db\Message;
use OCA\Mail\Db\MessageMapper;
use OCA\Mail\Exception\CouldNotConnectException;
use OCA\Mail\Exception\MailboxLockedException;
use OCA\Mail\Exception\MailboxNotCachedException;
use OCA\Mail\Exception\ServiceException;
use OCA\Mail\IMAP\MailboxStats;
use OCA\Mail\IMAP\MailboxSync;
use OCA\Mail\IMAP\PreviewEnhancer;
use OCA\Mail\IMAP\Sync\Response;
use OCA\Mail\Protocol\ProtocolFactory;
use OCA\Mail\Service\Search\FilterStringParser;
use OCA\Mail\Service\Search\SearchQuery;
use OCA\Mail\Service\Sync\ImapToDbSynchronizer;
use OCA\Mail\Service\Sync\RecentSync;
use OCA\Mail\Service\Sync\SyncService;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class SyncServiceTest extends TestCase {
	private const NOW = 1_000_000;

	private ProtocolFactory&MockObject $protocolFactory;

	private IMailboxConnector&MockObject $mailboxConnector;

	private IMessageConnector&MockObject $messageConnector;

	private ITimeFactory&MockObject $timeFactory;

	private ImapToDbSynchronizer&MockObject $synchronizer;

	private MessageMapper&MockObject $messageMapper;

	private MailboxSync&MockObject $mailboxSync;

	private IMailSearch&MockObject $mailSearch;

	private RecentSync&MockObject $recentSync;

	/** @var SyncService */
	private $syncService;

	protected function setUp(): void {
		parent::setUp();

		$this->protocolFactory = $this->createMock(ProtocolFactory::class);
		$this->mailboxConnector = $this->createMock(IMailboxConnector::class);
		$this->messageConnector = $this->createMock(IMessageConnector::class);
		$this->synchronizer = $this->createMock(ImapToDbSynchronizer::class);
		$this->messageMapper = $this->createMock(MessageMapper::class);
		$this->mailboxSync = $this->createMock(MailboxSync::class);
		$this->timeFactory = $this->createMock(ITimeFactory::class);
		$this->mailSearch = $this->createMock(IMailSearch::class);
		$this->recentSync = $this->createMock(RecentSync::class);

		$this->protocolFactory->method('mailboxConnector')
			->willReturn($this->mailboxConnector);
		$this->protocolFactory->method('messageConnector')
			->willReturn($this->messageConnector);

		$this->syncService = new SyncService(
			$this->protocolFactory,
			$this->synchronizer,
			$this->createStub(FilterStringParser::class),
			$this->messageMapper,
			$this->createStub(PreviewEnhancer::class),
			$this->createStub(\Psr\Log\LoggerInterface::class),
			$this->mailboxSync,
			$this->timeFactory,
			$this->mailSearch,
			$this->createStub(\OCA\Mail\Service\GovernanceLabelService::class),
			$this->recentSync,
		);
	}

	public function testPartialSyncOnUncachedMailbox(): void {
		$account = $this->createStub(Account::class);
		$mailbox = $this->createMock(Mailbox::class);
		$mailbox->expects($this->once())
			->method('isCached')
			->willReturn(false);

		$this->expectException(MailboxNotCachedException::class);
		$this->syncService->syncMailbox(
			$account,
			$mailbox,
			42,
			true,
			null,
			[],
			'DESC'
		);
	}

	public static function lockProvider(): \Iterator {
		yield 'new messages, initial sync' => ['setSyncNewLock', false];
		yield 'changed messages, partial sync' => ['setSyncChangedLock', true];
		yield 'vanished messages, partial sync' => ['setSyncVanishedLock', true];
	}

	/**
	 * @dataProvider lockProvider
	 */
	public function testSyncLockedMailbox(string $setLock, bool $partialOnly): void {
		$account = $this->createStub(Account::class);
		$mailbox = $this->createCachedMailbox();
		$mailbox->$setLock(self::NOW);
		$this->timeFactory->method('getTime')->willReturn(self::NOW);
		$this->mailboxConnector->expects($this->never())->method('syncOne');
		$this->messageConnector->expects($this->never())->method('syncMailbox');
		$this->expectException(MailboxLockedException::class);

		$this->syncService->syncMailbox($account, $mailbox, 0, $partialOnly, null);
	}

	public function testPartialSyncOfALockedUncachedMailbox(): void {
		$account = $this->createStub(Account::class);
		$mailbox = new Mailbox();
		$mailbox->setSyncNewLock(self::NOW);
		$this->timeFactory->method('getTime')->willReturn(self::NOW);
		$this->mailboxConnector->expects($this->never())->method('syncOne');
		$this->expectException(MailboxNotCachedException::class);

		$this->syncService->syncMailbox($account, $mailbox, 0, true, null);
	}

	public function testSyncMailboxWithAnExpiredLock(): void {
		$account = $this->createStub(Account::class);
		$mailbox = $this->createCachedMailbox();
		$mailbox->setSyncNewLock(self::NOW - Mailbox::LOCK_TIMEOUT);
		$this->timeFactory->method('getTime')->willReturn(self::NOW);
		$this->mailboxConnector->expects($this->once())
			->method('syncOne')
			->with($account, $mailbox);
		$this->messageConnector->expects($this->once())
			->method('syncMailbox')
			->with($account, $mailbox, $this->isInstanceOf(\Psr\Log\LoggerInterface::class), 0, null)
			->willReturn(new \OCA\Mail\Protocol\SyncResult());

		$this->syncService->syncMailbox($account, $mailbox, 0, false, null);
	}

	public function testAcceptsARecentSync(): void {
		$account = $this->createStub(Account::class);
		$account->method('getUserId')->willReturn('user');
		$mailbox = $this->createCachedMailbox();
		$this->recentSync->method('isRecent')->with($mailbox)->willReturn(true);
		$this->mailboxConnector->expects($this->never())->method('syncOne');
		$this->messageConnector->expects($this->never())->method('syncMailbox');
		$message = $this->createMessage(3, false);
		$this->messageMapper->method('findUidsForIds')->willReturn([10]);
		$this->messageMapper->method('findNewIds')->willReturn([3]);
		$this->messageMapper->method('findByMailboxAndIds')
			->willReturnCallback(static fn (Mailbox $mailbox, string $userId, array $ids): array => $ids === [3] ? [$message] : []);

		$response = $this->createSyncService()
			->syncMailbox($account, $mailbox, 0, true, null, [1], acceptRecent: true);

		$this->assertEquals(new Response([$message], [], [1], $mailbox->getStats()), $response);
	}

	public static function noRecentSyncProvider(): \Iterator {
		yield 'no recent sync' => [true, false, true];
		yield 'not accepted' => [false, true, true];
		yield 'mailbox without a cache' => [true, true, false];
	}

	/**
	 * @dataProvider noRecentSyncProvider
	 */
	public function testSyncsWithTheMailServer(bool $acceptRecent, bool $isRecent, bool $isCached): void {
		$account = $this->createStub(Account::class);
		$mailbox = $this->createCachedMailbox();
		$mailbox->setSyncNewToken($isCached ? 'abc' : null);
		$this->recentSync->method('isRecent')->willReturn($isRecent);
		$this->mailboxConnector->expects($this->once())->method('syncOne');
		$this->messageConnector->expects($this->once())
			->method('syncMailbox')
			->willReturn(new \OCA\Mail\Protocol\SyncResult());

		$this->syncService->syncMailbox($account, $mailbox, 0, false, null, acceptRecent: $acceptRecent);
	}

	public static function rememberProvider(): \Iterator {
		yield 'complete poll' => [true, true, true];
		yield 'poll of the known messages only' => [true, false, false];
		yield 'complete sync that is not a poll' => [false, true, false];
	}

	/**
	 * @dataProvider rememberProvider
	 */
	public function testRemembersOnlyACompletePoll(bool $acceptRecent, bool $complete, bool $remembered): void {
		$mailbox = $this->createCachedMailbox();
		$now = self::NOW;
		$this->timeFactory->method('getTime')->willReturnCallback(static function () use (&$now): int {
			return $now;
		});
		$this->mailboxConnector->method('syncOne')->willReturnCallback(static function () use (&$now): void {
			$now += 5;
		});
		$this->messageConnector->method('syncMailbox')
			->willReturn(new \OCA\Mail\Protocol\SyncResult(complete: $complete));
		$this->recentSync->expects($remembered ? $this->once() : $this->never())
			->method('remember')
			->with($mailbox, self::NOW);

		$this->syncService->syncMailbox($this->createStub(Account::class), $mailbox, 0, true, null, acceptRecent: $acceptRecent);
	}

	public function testDoesNotRememberAFailedPoll(): void {
		$this->messageConnector->method('syncMailbox')
			->willThrowException(new ServiceException('failed'));
		$this->recentSync->expects($this->never())->method('remember');
		$this->expectException(ServiceException::class);

		$this->syncService->syncMailbox($this->createStub(Account::class), $this->createCachedMailbox(), 0, true, null, acceptRecent: true);
	}

	public static function failedSyncProvider(): \Iterator {
		yield 'mail server cannot be reached' => [new CouldNotConnectException(new \Exception('refused'), 'IMAP', 'mail.example.test', 143)];
		yield 'connection lost after the unread count was updated' => [new ServiceException('connection lost')];
		yield 'mailbox locked after the unread count was updated' => [MailboxLockedException::from(new Mailbox())];
	}

	/**
	 * @dataProvider failedSyncProvider
	 */
	public function testForgetsARecentSyncWhenASyncFails(ServiceException|MailboxLockedException $exception): void {
		$mailbox = $this->createCachedMailbox();
		$this->messageConnector->method('syncMailbox')->willThrowException($exception);
		$this->recentSync->expects($this->once())->method('forget')->with($mailbox);
		$this->expectExceptionObject($exception);

		$this->syncService->syncMailbox($this->createStub(Account::class), $mailbox, 0, true, null);
	}

	public function testRecentSyncDoesNotHideALock(): void {
		$mailbox = $this->createCachedMailbox();
		$mailbox->setSyncNewLock(self::NOW);
		$this->timeFactory->method('getTime')->willReturn(self::NOW);
		$this->recentSync->method('isRecent')->willReturn(true);
		$this->expectException(MailboxLockedException::class);

		$this->syncService->syncMailbox($this->createStub(Account::class), $mailbox, 0, true, null, acceptRecent: true);
	}

	public function testSyncMailboxReturnsFolderStats(): void {
		$account = $this->createMock(Account::class);
		$account->method('getUserId')->willReturn('user');
		$mailbox = new Mailbox();
		$mailbox->setMessages(42);
		$mailbox->setUnseen(10);
		$expectedResponse = new Response(
			[],
			[],
			[],
			new MailboxStats(42, 10, null)
		);
		$this->messageMapper
			->method('findUidsForIds')
			->with($mailbox, [])
			->willReturn([]);
		$this->mailboxConnector->expects($this->once())
			->method('syncOne')
			->with($account, $mailbox);
		$this->messageConnector->expects($this->once())
			->method('syncMailbox')
			->with(
				$account,
				$mailbox,
				$this->isInstanceOf(\Psr\Log\LoggerInterface::class),
				0,
				[]
			)
			->willReturn(new \OCA\Mail\Protocol\SyncResult());

		$response = $this->syncService->syncMailbox(
			$account,
			$mailbox,
			0,
			false,
			null,
			[]
		);

		$this->assertEquals($expectedResponse, $response);
	}

	public function testInitialSyncReturnsNoMessages(): void {
		$account = $this->createMock(Account::class);
		$account->method('getUserId')->willReturn('user');
		$mailbox = new Mailbox();
		$mailbox->setMessages(33000);
		$mailbox->setUnseen(24000);
		$this->messageConnector->expects($this->once())
			->method('syncMailbox')
			->willReturn(new \OCA\Mail\Protocol\SyncResult());
		// The client loads the first page itself, so the cache is not read
		$this->mailSearch->expects($this->never())
			->method('findMessages');
		$this->messageMapper->expects($this->never())
			->method('findNewIds');
		$this->messageMapper->expects($this->never())
			->method('findByMailboxAndIds');

		$response = $this->syncService->syncMailbox(
			$account,
			$mailbox,
			0,
			false,
			null,
			[]
		);

		$this->assertEquals(new Response([], [], [], new MailboxStats(33000, 24000, null)), $response);
	}

	public function testInitialSyncRequestForACachedMailboxReadsTheCache(): void {
		$account = $this->createMock(Account::class);
		$account->method('getUserId')->willReturn('user');
		$mailbox = $this->createCachedMailbox();
		$cached = [new Message()];
		$this->messageConnector->expects($this->once())
			->method('syncMailbox')
			->willReturn(new \OCA\Mail\Protocol\SyncResult());
		$this->mailSearch->expects($this->once())
			->method('findMessages')
			->willReturn($cached);

		$response = $this->syncService->syncMailbox(
			$account,
			$mailbox,
			0,
			false,
			null,
			[]
		);

		$this->assertEquals(new Response($cached, [], [], new MailboxStats(20000, 3, null)), $response);
	}

	/**
	 * @dataProvider threadedProvider
	 */
	public function testPartialSyncReadsTheCache(bool $threaded): void {
		$account = $this->createMock(Account::class);
		$account->method('getUserId')->willReturn('user');
		$mailbox = $this->createCachedMailbox();
		$this->messageConnector->expects($this->once())
			->method('syncMailbox')
			->willReturn(new \OCA\Mail\Protocol\SyncResult());
		$this->messageMapper->method('findUidsForIds')
			->with($mailbox, [1, 2])
			->willReturn([10, 20]);
		$this->messageMapper->expects($this->once())
			->method('findNewIds')
			->with($mailbox, [1, 2], null, IMailSearch::ORDER_NEWEST_FIRST, $threaded)
			->willReturn([3]);
		$this->messageMapper->expects($this->exactly(2))
			->method('findByMailboxAndIds')
			->willReturnCallback(function (Mailbox $requestedMailbox, string $userId, array $ids, bool $withRelatedData): array {
				$this->assertTrue($withRelatedData);
				return [];
			});

		$this->syncService->syncMailbox(
			$account,
			$mailbox,
			0,
			true,
			null,
			[1, 2],
			threaded: $threaded,
		);
	}

	public static function threadedProvider(): \Iterator {
		yield 'threaded' => [true];
		yield 'not threaded' => [false];
	}

	/**
	 * @dataProvider threadedProvider
	 */
	public function testPartialSyncWithAFilterFollowsTheView(bool $threaded): void {
		$account = $this->createMock(Account::class);
		$account->method('getUserId')->willReturn('user');
		$mailbox = $this->createCachedMailbox();
		$this->messageConnector->method('syncMailbox')
			->willReturn(new \OCA\Mail\Protocol\SyncResult());
		$this->messageMapper->method('findUidsForIds')->willReturn([10, 20]);
		$this->messageMapper->method('findNewIds')->willReturn([3]);
		$this->messageMapper->method('findByMailboxAndIds')->willReturn([]);
		$query = new SearchQuery();
		$filterStringParser = $this->createMock(FilterStringParser::class);
		$filterStringParser->method('parse')->willReturn($query);
		$this->messageMapper->expects($this->exactly(2))
			->method('findIdsByQuery')
			->with($mailbox, $query, $this->anything(), null, null, $this->anything(), $threaded)
			->willReturn([]);
		$this->messageMapper->expects($threaded ? $this->exactly(2) : $this->never())
			->method('findThreadUnreadState')
			->willReturn([]);
		$syncService = new SyncService(
			$this->protocolFactory,
			$this->synchronizer,
			$filterStringParser,
			$this->messageMapper,
			$this->createStub(PreviewEnhancer::class),
			$this->createStub(\Psr\Log\LoggerInterface::class),
			$this->mailboxSync,
			$this->timeFactory,
			$this->mailSearch,
			$this->createStub(\OCA\Mail\Service\GovernanceLabelService::class),
			$this->recentSync,
		);

		$syncService->syncMailbox($account, $mailbox, 0, true, null, [1, 2], 'newest', 'is:unread', $threaded);

		self::assertSame($threaded, $query->getThreaded());
	}

	public function testPartialSyncFlagsThreadsWithUnreadMessages(): void {
		$account = $this->createMock(Account::class);
		$account->method('getUserId')->willReturn('user');
		$mailbox = new Mailbox();
		$mailbox->setMessages(3);
		$mailbox->setUnseen(1);
		$mailbox->setSyncNewToken('token');
		$mailbox->setSyncChangedToken('token');
		$mailbox->setSyncVanishedToken('token');
		$this->messageConnector->method('syncMailbox')
			->willReturn(new \OCA\Mail\Protocol\SyncResult());
		$this->messageMapper->method('findUidsForIds')->willReturn([10]);
		$this->messageMapper->method('findNewIds')->willReturn([3]);
		$new = new Message();
		$new->setId(3);
		$changed = new Message();
		$changed->setId(1);
		$this->messageMapper->method('findByMailboxAndIds')
			->willReturnCallback(static fn (Mailbox $mailbox, string $userId, array $ids): array => $ids === [3] ? [$new] : [$changed]);
		$this->messageMapper->expects($this->exactly(2))
			->method('findThreadUnreadState')
			->willReturnCallback(static function (array $messages): array {
				foreach ($messages as $message) {
					$message->setThreadHasUnread(true);
				}
				return $messages;
			});
		$previewEnhancer = $this->createMock(PreviewEnhancer::class);
		$previewEnhancer->method('process')->willReturnArgument(2);
		$syncService = new SyncService(
			$this->protocolFactory,
			$this->synchronizer,
			$this->createStub(FilterStringParser::class),
			$this->messageMapper,
			$previewEnhancer,
			$this->createStub(\Psr\Log\LoggerInterface::class),
			$this->mailboxSync,
			$this->timeFactory,
			$this->mailSearch,
			$this->createStub(\OCA\Mail\Service\GovernanceLabelService::class),
			$this->recentSync,
		);

		$response = $syncService->syncMailbox($account, $mailbox, 0, true, null, [1], 'newest', null, true);

		$this->assertSame([$new], $response->getNewMessages());
		$this->assertSame([$changed], $response->getChangedMessages());
		$this->assertTrue($new->jsonSerialize()['threadHasUnread']);
		$this->assertTrue($changed->jsonSerialize()['threadHasUnread']);
	}

	public function testPartialSyncReportsKnownDeletedMessagesAsVanished(): void {
		$account = $this->createMock(Account::class);
		$account->method('getUserId')->willReturn('user');
		$mailbox = $this->createCachedMailbox();
		$kept = $this->createMessage(1, false);
		$deleted = $this->createMessage(2, true);
		$this->messageConnector->method('syncMailbox')
			->willReturn(new \OCA\Mail\Protocol\SyncResult());
		$this->messageMapper->method('findUidsForIds')->willReturn([10, 20]);
		$this->messageMapper->method('findNewIds')->willReturn([]);
		$this->messageMapper->method('findByMailboxAndIds')
			->willReturnCallback(static fn (Mailbox $mailbox, string $userId, array $ids): array => $ids === [1, 2] ? [$kept, $deleted] : []);

		$response = $this->createSyncService()->syncMailbox($account, $mailbox, 0, true, null, [1, 2]);

		$this->assertSame([$kept], $response->getChangedMessages());
		$this->assertSame([2], $response->getVanishedMessageUids());
	}

	public function testPartialSyncSkipsNewDeletedMessages(): void {
		$account = $this->createMock(Account::class);
		$account->method('getUserId')->willReturn('user');
		$mailbox = $this->createCachedMailbox();
		$deleted = $this->createMessage(3, true);
		$kept = $this->createMessage(4, false);
		$this->messageConnector->method('syncMailbox')
			->willReturn(new \OCA\Mail\Protocol\SyncResult());
		$this->messageMapper->method('findUidsForIds')->willReturn([10]);
		$this->messageMapper->method('findNewIds')->willReturn([3, 4]);
		$this->messageMapper->method('findByMailboxAndIds')
			->willReturnCallback(static fn (Mailbox $mailbox, string $userId, array $ids): array => $ids === [3, 4] ? [$deleted, $kept] : []);
		$previewEnhancer = $this->createMock(PreviewEnhancer::class);
		$previewEnhancer->expects($this->once())
			->method('process')
			->with($account, $mailbox, [$kept])
			->willReturnArgument(2);

		$response = $this->createSyncService($previewEnhancer)->syncMailbox($account, $mailbox, 0, true, null, [1]);

		$this->assertSame([$kept], $response->getNewMessages());
	}

	public function testPartialSyncKeepsDeletedMessagesInTrash(): void {
		$account = $this->createMock(Account::class);
		$account->method('getUserId')->willReturn('user');
		$mailbox = $this->createCachedMailbox();
		$mailbox->setSpecialUse('["trash"]');
		$newDeleted = $this->createMessage(3, true);
		$changedDeleted = $this->createMessage(2, true);
		$this->messageConnector->method('syncMailbox')
			->willReturn(new \OCA\Mail\Protocol\SyncResult());
		$this->messageMapper->method('findUidsForIds')->willReturn([20]);
		$this->messageMapper->method('findNewIds')->willReturn([3]);
		$this->messageMapper->method('findByMailboxAndIds')
			->willReturnCallback(static fn (Mailbox $mailbox, string $userId, array $ids): array => $ids === [3] ? [$newDeleted] : [$changedDeleted]);

		$response = $this->createSyncService()->syncMailbox($account, $mailbox, 0, true, null, [2]);

		$this->assertSame([$newDeleted], $response->getNewMessages());
		$this->assertSame([$changedDeleted], $response->getChangedMessages());
		$this->assertSame([], $response->getVanishedMessageUids());
	}

	public function testPartialSyncWithAFilterSkipsDeletedMessages(): void {
		$account = $this->createMock(Account::class);
		$account->method('getUserId')->willReturn('user');
		$mailbox = $this->createCachedMailbox();
		$kept = $this->createMessage(1, false);
		$deleted = $this->createMessage(2, true);
		$this->messageConnector->method('syncMailbox')
			->willReturn(new \OCA\Mail\Protocol\SyncResult());
		$this->messageMapper->method('findUidsForIds')->willReturn([10, 20]);
		$this->messageMapper->method('findNewIds')->willReturn([]);
		$this->messageMapper->method('findIdsByQuery')->willReturnArgument(5);
		$this->messageMapper->method('findByMailboxAndIds')
			->willReturnCallback(static fn (Mailbox $mailbox, string $userId, array $ids): array => $ids === [1, 2] ? [$kept, $deleted] : []);
		$filterStringParser = $this->createMock(FilterStringParser::class);
		$filterStringParser->method('parse')->willReturn(new SearchQuery());

		$response = $this->createSyncService(null, $filterStringParser)
			->syncMailbox($account, $mailbox, 0, true, null, [1, 2], 'newest', 'is:unread');

		$this->assertSame([$kept], $response->getChangedMessages());
		$this->assertSame([2], $response->getVanishedMessageUids());
	}

	public function testPartialSyncComputesThreadUnreadStateWithoutDeletedMessages(): void {
		$account = $this->createMock(Account::class);
		$account->method('getUserId')->willReturn('user');
		$mailbox = $this->createCachedMailbox();
		$newKept = $this->createMessage(4, false);
		$changedKept = $this->createMessage(1, false);
		$this->messageConnector->method('syncMailbox')
			->willReturn(new \OCA\Mail\Protocol\SyncResult());
		$this->messageMapper->method('findUidsForIds')->willReturn([10, 20]);
		$this->messageMapper->method('findNewIds')->willReturn([3, 4]);
		$this->messageMapper->method('findByMailboxAndIds')
			->willReturnCallback(fn (Mailbox $mailbox, string $userId, array $ids): array => match ($ids) {
				[3, 4] => [$this->createMessage(3, true), $newKept],
				[1, 2] => [$changedKept, $this->createMessage(2, true)],
				default => [],
			});
		$unreadStateInputs = [];
		$this->messageMapper->expects($this->exactly(2))
			->method('findThreadUnreadState')
			->willReturnCallback(static function (array $messages) use (&$unreadStateInputs): array {
				$unreadStateInputs[] = $messages;
				return $messages;
			});

		$response = $this->createSyncService()->syncMailbox($account, $mailbox, 0, true, null, [1, 2], 'newest', null, true);

		$this->assertSame([[$newKept], [$changedKept]], $unreadStateInputs);
		$this->assertSame([2], $response->getVanishedMessageUids());
	}

	public function testPartialSyncKeepsMessagesWithoutAKnownDeletedFlag(): void {
		$account = $this->createMock(Account::class);
		$account->method('getUserId')->willReturn('user');
		$mailbox = $this->createCachedMailbox();
		$unflagged = $this->createMessage(1, null);
		$this->messageConnector->method('syncMailbox')
			->willReturn(new \OCA\Mail\Protocol\SyncResult());
		$this->messageMapper->method('findUidsForIds')->willReturn([10]);
		$this->messageMapper->method('findNewIds')->willReturn([]);
		$this->messageMapper->method('findByMailboxAndIds')->willReturn([$unflagged]);

		$response = $this->createSyncService()->syncMailbox($account, $mailbox, 0, true, null, [1]);

		$this->assertSame([$unflagged], $response->getChangedMessages());
		$this->assertSame([], $response->getVanishedMessageUids());
	}

	public static function firstPageRequests(): \Iterator {
		yield 'empty list, oldest first, filtered, threaded' => [[], IMailSearch::ORDER_OLDEST_FIRST, 'is:unread', true, IMailSearch::VIEW_THREADED];
		yield 'no list, newest first, unfiltered, not threaded' => [null, IMailSearch::ORDER_NEWEST_FIRST, null, false, IMailSearch::VIEW_SINGLETON];
		yield 'only vanished known IDs' => [[1, 2], IMailSearch::ORDER_NEWEST_FIRST, null, true, IMailSearch::VIEW_THREADED];
	}

	/**
	 * @dataProvider firstPageRequests
	 */
	public function testPartialSyncWithoutSurvivingKnownIdsReturnsTheFirstPage(?array $knownIds, string $sortOrder, ?string $filter, bool $threaded, string $view): void {
		$account = $this->createMock(Account::class);
		$account->method('getUserId')->willReturn('user');
		$mailbox = $this->createCachedMailbox();
		$firstPage = [new Message(), new Message()];
		$this->messageConnector->method('syncMailbox')
			->willReturn(new \OCA\Mail\Protocol\SyncResult());
		$this->messageMapper->method('findUidsForIds')
			->willReturn([]);
		$this->mailSearch->expects($this->once())
			->method('findMessages')
			->with($account, $mailbox, $sortOrder, $filter, null, SyncService::FIRST_PAGE_SIZE, 'user', $view, true)
			->willReturn($firstPage);
		$this->messageMapper->expects($this->never())
			->method('findNewIds');

		$response = $this->syncService->syncMailbox($account, $mailbox, 0, true, null, $knownIds, $sortOrder, $filter, $threaded);

		$this->assertEquals(new Response($firstPage, [], $knownIds ?? [], new MailboxStats(20000, 3, null)), $response);
	}

	public function testPartialSyncWithKnownIdsVanishingDuringTheSyncReturnsTheFirstPage(): void {
		$account = $this->createMock(Account::class);
		$account->method('getUserId')->willReturn('user');
		$mailbox = $this->createCachedMailbox();
		$firstPage = [new Message()];
		$synced = false;
		$this->messageConnector->method('syncMailbox')
			->willReturnCallback(static function () use (&$synced): \OCA\Mail\Protocol\SyncResult {
				$synced = true;
				return new \OCA\Mail\Protocol\SyncResult();
			});
		$this->messageMapper->method('findUidsForIds')
			->with($mailbox, [1, 2])
			->willReturnCallback(static function () use (&$synced): array {
				return $synced ? [] : [10, 20];
			});
		$this->mailSearch->expects($this->once())
			->method('findMessages')
			->willReturn($firstPage);
		$this->messageMapper->expects($this->never())
			->method('findNewIds');

		$response = $this->syncService->syncMailbox($account, $mailbox, 0, true, null, [1, 2]);

		$this->assertEquals(new Response($firstPage, [], [1, 2], new MailboxStats(20000, 3, null)), $response);
	}

	public function testPartialSyncWithoutKnownIdsPropagatesSearchErrors(): void {
		$account = $this->createMock(Account::class);
		$account->method('getUserId')->willReturn('user');
		$mailbox = $this->createCachedMailbox();
		$this->messageConnector->method('syncMailbox')
			->willReturn(new \OCA\Mail\Protocol\SyncResult());
		$this->mailSearch->method('findMessages')
			->willThrowException(MailboxLockedException::from($mailbox));

		$this->expectException(MailboxLockedException::class);

		$this->syncService->syncMailbox($account, $mailbox, 0, true, null, []);
	}

	private function createMessage(int $id, ?bool $deleted): Message {
		$message = new Message();
		$message->setId($id);
		$message->setFlagDeleted($deleted);
		return $message;
	}

	private function createSyncService(?PreviewEnhancer $previewEnhancer = null, ?FilterStringParser $filterStringParser = null): SyncService {
		if ($previewEnhancer === null) {
			$previewEnhancer = $this->createMock(PreviewEnhancer::class);
			$previewEnhancer->method('process')->willReturnArgument(2);
		}

		return new SyncService(
			$this->protocolFactory,
			$this->synchronizer,
			$filterStringParser ?? $this->createStub(FilterStringParser::class),
			$this->messageMapper,
			$previewEnhancer,
			$this->createStub(\Psr\Log\LoggerInterface::class),
			$this->mailboxSync,
			$this->timeFactory,
			$this->mailSearch,
			$this->createStub(\OCA\Mail\Service\GovernanceLabelService::class),
			$this->recentSync,
		);
	}

	private function createCachedMailbox(): Mailbox {
		$mailbox = new Mailbox();
		$mailbox->setMessages(20000);
		$mailbox->setUnseen(3);
		$mailbox->setSyncNewToken('abc');
		$mailbox->setSyncChangedToken('def');
		$mailbox->setSyncVanishedToken('ghi');
		return $mailbox;
	}
}
