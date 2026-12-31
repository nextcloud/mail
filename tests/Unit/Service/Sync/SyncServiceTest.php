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
use OCA\Mail\Db\MessageTagChangeMapper;
use OCA\Mail\Exception\MailboxLockedException;
use OCA\Mail\Exception\MailboxNotCachedException;
use OCA\Mail\IMAP\MailboxStats;
use OCA\Mail\IMAP\MailboxSync;
use OCA\Mail\IMAP\PreviewEnhancer;
use OCA\Mail\IMAP\Sync\Response;
use OCA\Mail\Protocol\ProtocolFactory;
use OCA\Mail\Service\Search\FilterStringParser;
use OCA\Mail\Service\Search\SearchQuery;
use OCA\Mail\Service\Sync\ImapToDbSynchronizer;
use OCA\Mail\Service\Sync\SyncService;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class SyncServiceTest extends TestCase {
	private const NOW = 1_000_000;
	private const MARKER = self::NOW - SyncService::CHANGE_MARGIN - 60;
	private const KNOWN_MESSAGES = [
		1 => ['updatedAt' => 0, 'threadRootId' => '<thread-1@example.com>', 'messageId' => null, 'deleted' => false],
		2 => ['updatedAt' => 0, 'threadRootId' => null, 'messageId' => null, 'deleted' => false],
	];
	private const SECOND_DELETED = [1 => self::KNOWN_MESSAGES[1], 2 => ['deleted' => true] + self::KNOWN_MESSAGES[2]];

	private ProtocolFactory&MockObject $protocolFactory;

	private IMailboxConnector&MockObject $mailboxConnector;

	private IMessageConnector&MockObject $messageConnector;

	private ITimeFactory&MockObject $timeFactory;

	private ImapToDbSynchronizer&MockObject $synchronizer;

	private MessageMapper&MockObject $messageMapper;

	private MailboxSync&MockObject $mailboxSync;

	private IMailSearch&MockObject $mailSearch;

	private MessageTagChangeMapper&MockObject $messageTagChangeMapper;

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
		$this->messageTagChangeMapper = $this->createMock(MessageTagChangeMapper::class);

		$this->protocolFactory->method('mailboxConnector')
			->willReturn($this->mailboxConnector);
		$this->protocolFactory->method('messageConnector')
			->willReturn($this->messageConnector);

		$this->syncService = $this->createSyncService();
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
		$this->timeFactory->method('getTime')->willReturn(self::NOW);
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

		$this->assertEquals(new Response($cached, [], [], new MailboxStats(20000, 3, null), self::NOW - SyncService::CHANGE_MARGIN), $response);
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
		$this->messageMapper->method('findSyncStateByIds')
			->with($mailbox, [1, 2])
			->willReturn(self::KNOWN_MESSAGES);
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
		$this->messageMapper->method('findSyncStateByIds')->willReturn(self::KNOWN_MESSAGES);
		$this->messageMapper->method('findNewIds')->willReturn([3]);
		$this->messageMapper->method('findByMailboxAndIds')->willReturn([]);
		$query = new SearchQuery();
		$filterStringParser = $this->createMock(FilterStringParser::class);
		$filterStringParser->method('parse')->willReturn($query);
		$this->messageMapper->expects($this->exactly(2))
			->method('findIdsByQuery')
			->with($mailbox, $query, $this->anything(), null, null, $this->anything(), $threaded)
			->willReturn([]);
		$this->messageMapper->expects($threaded ? $this->once() : $this->never())
			->method('findThreadUnreadState')
			->willReturn([]);

		$this->createSyncService(null, $filterStringParser)
			->syncMailbox($account, $mailbox, 0, true, null, [1, 2], 'newest', 'is:unread', $threaded);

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
		$this->messageMapper->method('findSyncStateByIds')->willReturn([1 => self::KNOWN_MESSAGES[1]]);
		$this->messageMapper->method('findNewIds')->willReturn([3]);
		$new = new Message();
		$new->setId(3);
		$changed = new Message();
		$changed->setId(1);
		$this->messageMapper->method('findByMailboxAndIds')
			->willReturnCallback(static fn (Mailbox $mailbox, string $userId, array $ids): array => $ids === [3] ? [$new] : [$changed]);
		$this->messageMapper->expects($this->once())
			->method('findThreadUnreadState')
			->willReturnCallback(static function (array $messages): array {
				foreach ($messages as $message) {
					$message->setThreadHasUnread(true);
				}
				return $messages;
			});
		$this->messageMapper->method('findIdsInUnreadThreads')
			->with($mailbox, [1 => '<thread-1@example.com>'])
			->willReturn([1]);

		$response = $this->syncService->syncMailbox($account, $mailbox, 0, true, null, [1], 'newest', null, true);

		$this->assertSame([$new], $response->getNewMessages());
		$this->assertSame([$changed], $response->getChangedMessages());
		$this->assertTrue($new->jsonSerialize()['threadHasUnread']);
		$this->assertTrue($changed->jsonSerialize()['threadHasUnread']);
		$this->assertSame([1], $response->jsonSerialize()['idsInUnreadThreads']);
	}

	public function testPartialSyncWithAMarkerOnlyLoadsChangedMessages(): void {
		$account = $this->createMock(Account::class);
		$account->method('getUserId')->willReturn('user');
		$mailbox = $this->createCachedMailbox();
		$this->timeFactory->method('getTime')->willReturn(self::NOW);
		$this->messageConnector->method('syncMailbox')
			->willReturn(new \OCA\Mail\Protocol\SyncResult());
		$this->messageMapper->method('findSyncStateByIds')
			->willReturn([
				1 => self::KNOWN_MESSAGES[1],
				2 => ['updatedAt' => self::MARKER - 1] + self::KNOWN_MESSAGES[2],
				3 => ['updatedAt' => self::MARKER] + self::KNOWN_MESSAGES[2],
				4 => ['messageId' => '<retagged@example.com>'] + self::KNOWN_MESSAGES[2],
				5 => ['updatedAt' => self::MARKER] + self::KNOWN_MESSAGES[2],
				6 => ['updatedAt' => self::MARKER, 'deleted' => true] + self::KNOWN_MESSAGES[2],
			]);
		$this->messageMapper->method('findNewIds')->willReturn([]);
		$this->messageMapper->method('findIdsByQuery')
			->willReturnCallback(static fn (Mailbox $mailbox, SearchQuery $query, string $sortOrder, ?int $limit, ?array $uids, array $ids): array => array_values(array_diff($ids, [5])));
		$this->messageTagChangeMapper->method('findMessageIdsChangedSince')
			->with('user', self::MARKER)
			->willReturn(['<retagged@example.com>', '<elsewhere@example.com>', '<retagged@example.com>']);
		$this->messageMapper->method('findByMailboxAndIds')
			->willReturnCallback(fn (Mailbox $mailbox, string $userId, array $ids): array => array_map(fn (int $id): Message => $this->createMessage($id, false), array_values($ids)));
		$filterStringParser = $this->createStub(FilterStringParser::class);
		$filterStringParser->method('parse')->willReturn(new SearchQuery());

		$response = $this->createSyncService(null, $filterStringParser)
			->syncMailbox($account, $mailbox, 0, true, null, [1, 2, 3, 4, 5, 6, 7], 'newest', 'is:unread', changedSince: self::MARKER);

		$this->assertSame([3, 4], array_map(static fn (Message $message): int => $message->getId(), $response->getChangedMessages()));
		$this->assertSame([5, 6, 7], $response->getVanishedMessageUids());
		$this->assertSame(self::NOW - SyncService::CHANGE_MARGIN, $response->jsonSerialize()['syncedAt']);
	}

	public function testPartialSyncIgnoresAMarkerThatTheTagChangeLogMayNotCover(): void {
		$account = $this->createMock(Account::class);
		$account->method('getUserId')->willReturn('user');
		$mailbox = $this->createCachedMailbox();
		$this->timeFactory->method('getTime')->willReturn(self::NOW);
		$this->messageConnector->method('syncMailbox')
			->willReturn(new \OCA\Mail\Protocol\SyncResult());
		$this->messageMapper->method('findSyncStateByIds')->willReturn(self::KNOWN_MESSAGES);
		$this->messageMapper->method('findNewIds')->willReturn([]);
		$changed = [$this->createMessage(1, false), $this->createMessage(2, false)];
		$this->messageMapper->method('findByMailboxAndIds')
			->willReturnCallback(static fn (Mailbox $mailbox, string $userId, array $ids): array => $ids === [1, 2] ? $changed : []);

		$response = $this->syncService->syncMailbox($account, $mailbox, 0, true, null, [1, 2], changedSince: self::NOW - SyncService::CHANGE_MARGIN - intdiv(MessageTagChangeMapper::RETENTION, 2) - 1);

		$this->assertSame($changed, $response->getChangedMessages());
	}

	public function testPartialSyncReportsKnownDeletedMessagesAsVanished(): void {
		$account = $this->createMock(Account::class);
		$account->method('getUserId')->willReturn('user');
		$mailbox = $this->createCachedMailbox();
		$kept = $this->createMessage(1, false);
		$this->messageConnector->method('syncMailbox')
			->willReturn(new \OCA\Mail\Protocol\SyncResult());
		$this->messageMapper->method('findSyncStateByIds')->willReturn(self::SECOND_DELETED);
		$this->messageMapper->method('findNewIds')->willReturn([]);
		$this->messageMapper->method('findByMailboxAndIds')
			->willReturnCallback(static fn (Mailbox $mailbox, string $userId, array $ids): array => $ids === [1] ? [$kept] : []);

		$response = $this->createSyncService()->syncMailbox($account, $mailbox, 0, true, null, [1, 2]);

		$this->assertSame([$kept], $response->getChangedMessages());
		$this->assertSame([2], $response->getVanishedMessageUids());
	}

	public function testPartialSyncSkipsNewDeletedMessages(): void {
		$account = $this->createMock(Account::class);
		$account->method('getUserId')->willReturn('user');
		$mailbox = $this->createCachedMailbox();
		$deleted = $this->createMessage(3, true);
		$kept = $this->createMessage(4, null);
		$this->messageConnector->method('syncMailbox')
			->willReturn(new \OCA\Mail\Protocol\SyncResult());
		$this->messageMapper->method('findSyncStateByIds')->willReturn([1 => self::KNOWN_MESSAGES[1]]);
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
		$this->messageMapper->method('findSyncStateByIds')->willReturn([2 => ['deleted' => true] + self::KNOWN_MESSAGES[2]]);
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
		$this->messageConnector->method('syncMailbox')
			->willReturn(new \OCA\Mail\Protocol\SyncResult());
		$this->messageMapper->method('findSyncStateByIds')->willReturn(self::SECOND_DELETED);
		$this->messageMapper->method('findNewIds')->willReturn([]);
		$this->messageMapper->method('findIdsByQuery')->willReturnArgument(5);
		$this->messageMapper->method('findByMailboxAndIds')
			->willReturnCallback(static fn (Mailbox $mailbox, string $userId, array $ids): array => $ids === [1] ? [$kept] : []);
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
		$this->messageConnector->method('syncMailbox')
			->willReturn(new \OCA\Mail\Protocol\SyncResult());
		$this->messageMapper->method('findSyncStateByIds')->willReturn(self::SECOND_DELETED);
		$this->messageMapper->method('findNewIds')->willReturn([3, 4]);
		$this->messageMapper->method('findByMailboxAndIds')
			->willReturnCallback(fn (Mailbox $mailbox, string $userId, array $ids): array => $ids === [3, 4] ? [$this->createMessage(3, true), $newKept] : []);
		$this->messageMapper->expects($this->once())
			->method('findThreadUnreadState')
			->with([$newKept])
			->willReturnArgument(0);

		$response = $this->createSyncService()->syncMailbox($account, $mailbox, 0, true, null, [1, 2], 'newest', null, true);

		$this->assertSame([2], $response->getVanishedMessageUids());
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
		$this->timeFactory->method('getTime')->willReturn(self::NOW);
		$this->messageConnector->method('syncMailbox')
			->willReturn(new \OCA\Mail\Protocol\SyncResult());
		$this->messageMapper->method('findSyncStateByIds')
			->willReturn([]);
		$this->mailSearch->expects($this->once())
			->method('findMessages')
			->with($account, $mailbox, $sortOrder, $filter, null, SyncService::FIRST_PAGE_SIZE, 'user', $view, true)
			->willReturn($firstPage);
		$this->messageMapper->expects($this->never())
			->method('findNewIds');

		$response = $this->syncService->syncMailbox($account, $mailbox, 0, true, null, $knownIds, $sortOrder, $filter, $threaded);

		$this->assertEquals(new Response($firstPage, [], $knownIds ?? [], new MailboxStats(20000, 3, null), self::NOW - SyncService::CHANGE_MARGIN), $response);
	}

	public function testPartialSyncWithKnownIdsVanishingDuringTheSyncReturnsTheFirstPage(): void {
		$account = $this->createMock(Account::class);
		$account->method('getUserId')->willReturn('user');
		$mailbox = $this->createCachedMailbox();
		$firstPage = [new Message()];
		$synced = false;
		$this->timeFactory->method('getTime')->willReturn(self::NOW);
		$this->messageConnector->method('syncMailbox')
			->willReturnCallback(static function () use (&$synced): \OCA\Mail\Protocol\SyncResult {
				$synced = true;
				return new \OCA\Mail\Protocol\SyncResult();
			});
		$this->messageMapper->method('findSyncStateByIds')
			->with($mailbox, [1, 2])
			->willReturnCallback(static function () use (&$synced): array {
				return $synced ? [] : self::KNOWN_MESSAGES;
			});
		$this->mailSearch->expects($this->once())
			->method('findMessages')
			->willReturn($firstPage);
		$this->messageMapper->expects($this->never())
			->method('findNewIds');

		$response = $this->syncService->syncMailbox($account, $mailbox, 0, true, null, [1, 2]);

		$this->assertEquals(new Response($firstPage, [], [1, 2], new MailboxStats(20000, 3, null), self::NOW - SyncService::CHANGE_MARGIN), $response);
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
			$this->messageTagChangeMapper,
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
