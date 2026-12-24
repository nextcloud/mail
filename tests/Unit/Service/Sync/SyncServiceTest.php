<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2021 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\Service\Sync;

use OCA\Mail\Account;
use OCA\Mail\Contracts\IMailSearch;
use OCA\Mail\Db\Mailbox;
use OCA\Mail\Db\Message;
use OCA\Mail\Db\MessageMapper;
use OCA\Mail\Exception\MailboxLockedException;
use OCA\Mail\Exception\MailboxNotCachedException;
use OCA\Mail\IMAP\IMAPClientFactory;
use OCA\Mail\IMAP\MailboxStats;
use OCA\Mail\IMAP\MailboxSync;
use OCA\Mail\IMAP\PreviewEnhancer;
use OCA\Mail\IMAP\Sync\Response;
use OCA\Mail\Service\Search\FilterStringParser;
use OCA\Mail\Service\Search\SearchQuery;
use OCA\Mail\Service\Sync\ImapToDbSynchronizer;
use OCA\Mail\Service\Sync\SyncService;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class SyncServiceTest extends TestCase {
	private const NOW = 1_000_000;

	private IMAPClientFactory&MockObject $clientFactory;

	private ITimeFactory&MockObject $timeFactory;

	/** @var ImapToDbSynchronizer */
	private $synchronizer;

	/** @var MessageMapper */
	private $messageMapper;

	/** @var MailboxSync */
	private $mailboxSync;

	private IMailSearch&MockObject $mailSearch;

	/** @var SyncService */
	private $syncService;

	protected function setUp(): void {
		parent::setUp();

		$this->clientFactory = $this->createMock(IMAPClientFactory::class);
		$this->synchronizer = $this->createMock(ImapToDbSynchronizer::class);
		$this->messageMapper = $this->createMock(MessageMapper::class);
		$this->mailboxSync = $this->createMock(MailboxSync::class);
		$this->timeFactory = $this->createMock(ITimeFactory::class);
		$this->mailSearch = $this->createMock(IMailSearch::class);

		$this->syncService = new SyncService(
			$this->clientFactory,
			$this->synchronizer,
			$this->createStub(FilterStringParser::class),
			$this->messageMapper,
			$this->createStub(PreviewEnhancer::class),
			$this->createStub(\Psr\Log\LoggerInterface::class),
			$this->mailboxSync,
			$this->timeFactory,
			$this->mailSearch,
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
		$this->clientFactory->expects($this->never())->method('getClient');
		$this->synchronizer->expects($this->never())->method('sync');
		$this->expectException(MailboxLockedException::class);

		$this->syncService->syncMailbox($account, $mailbox, 0, $partialOnly, null);
	}

	public function testPartialSyncOfALockedUncachedMailbox(): void {
		$account = $this->createStub(Account::class);
		$mailbox = new Mailbox();
		$mailbox->setSyncNewLock(self::NOW);
		$this->timeFactory->method('getTime')->willReturn(self::NOW);
		$this->clientFactory->expects($this->never())->method('getClient');
		$this->expectException(MailboxNotCachedException::class);

		$this->syncService->syncMailbox($account, $mailbox, 0, true, null);
	}

	public function testSyncMailboxWithAnExpiredLock(): void {
		$account = $this->createStub(Account::class);
		$mailbox = $this->createCachedMailbox();
		$mailbox->setSyncNewLock(self::NOW - Mailbox::LOCK_TIMEOUT);
		$this->timeFactory->method('getTime')->willReturn(self::NOW);
		$client = $this->createStub(\Horde_Imap_Client_Socket::class);
		$this->clientFactory->expects($this->once())
			->method('getClient')
			->with($account)
			->willReturn($client);
		$this->synchronizer->expects($this->once())
			->method('sync')
			->with($account, $client, $mailbox, $this->isInstanceOf(\Psr\Log\LoggerInterface::class), 0, null);
		$this->mailboxSync->expects($this->once())
			->method('syncStats')
			->with($client, $mailbox);

		$this->syncService->syncMailbox($account, $mailbox, 0, false, null);
	}

	public function testSyncMailboxSyncsStatsOfSelectableMailbox(): void {
		$account = $this->createStub(Account::class);
		$client = $this->createStub(\Horde_Imap_Client_Socket::class);
		$mailbox = $this->createCachedMailbox();
		$mailbox->setSelectable(true);
		$this->clientFactory->method('getClient')
			->with($account)
			->willReturn($client);
		$this->mailboxSync->expects($this->once())
			->method('syncStats')
			->with($client, $mailbox);

		$this->syncService->syncMailbox($account, $mailbox, 0, false, null);
	}

	public function testSyncMailboxSkipsStatsOfNonSelectableMailbox(): void {
		$account = $this->createStub(Account::class);
		$mailbox = $this->createCachedMailbox();
		$mailbox->setSelectable(false);
		$this->clientFactory->method('getClient')
			->willReturn($this->createStub(\Horde_Imap_Client_Socket::class));
		$this->mailboxSync->expects($this->never())
			->method('syncStats');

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
		$this->clientFactory
			->method('getClient')
			->with($account)
			->willReturn($this->createStub(\Horde_Imap_Client_Socket::class));
		$this->messageMapper
			->method('findUidsForIds')
			->with($mailbox, [])
			->willReturn([]);
		$this->synchronizer->expects($this->once())
			->method('sync')
			->with(
				$account,
				$this->createStub(\Horde_Imap_Client_Socket::class),
				$mailbox,
				$this->createStub(\Psr\Log\LoggerInterface::class),
				0,
				[]
			);
		$this->mailboxSync->expects($this->once())
			->method('syncStats')
			->with($this->createStub(\Horde_Imap_Client_Socket::class), $mailbox);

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
		$this->clientFactory
			->method('getClient')
			->willReturn($this->createStub(\Horde_Imap_Client_Socket::class));
		$this->synchronizer->expects($this->once())
			->method('sync');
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
		$this->clientFactory
			->method('getClient')
			->willReturn($this->createStub(\Horde_Imap_Client_Socket::class));
		$this->synchronizer->expects($this->once())
			->method('sync');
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
		$this->clientFactory
			->method('getClient')
			->willReturn($this->createStub(\Horde_Imap_Client_Socket::class));
		$this->synchronizer->expects($this->once())
			->method('sync');
		$this->messageMapper->method('findUidsForIds')
			->with($mailbox, [1, 2])
			->willReturn([10, 20]);
		$this->messageMapper->expects($this->once())
			->method('findNewIds')
			->with($mailbox, [1, 2], null, IMailSearch::ORDER_NEWEST_FIRST, $threaded)
			->willReturn([3]);
		$this->messageMapper->method('findByMailboxAndIds')
			->willReturn([]);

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
		$this->clientFactory->method('getClient')
			->willReturn($this->createStub(\Horde_Imap_Client_Socket::class));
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
			$this->clientFactory,
			$this->synchronizer,
			$filterStringParser,
			$this->messageMapper,
			$this->createStub(PreviewEnhancer::class),
			$this->createStub(\Psr\Log\LoggerInterface::class),
			$this->mailboxSync,
			$this->timeFactory,
			$this->mailSearch,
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
		$this->clientFactory->method('getClient')
			->willReturn($this->createStub(\Horde_Imap_Client_Socket::class));
		$this->messageMapper->method('findUidsForIds')->willReturn([10]);
		$this->messageMapper->method('findNewIds')->willReturn([3]);
		$new = new Message();
		$new->setId(3);
		$changed = new Message();
		$changed->setId(1);
		$this->messageMapper->method('findByMailboxAndIds')
			->willReturnCallback(static fn (Mailbox $mailbox, string $userId, array $ids) => $ids === [3] ? [$new] : [$changed]);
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
			$this->clientFactory,
			$this->synchronizer,
			$this->createStub(FilterStringParser::class),
			$this->messageMapper,
			$previewEnhancer,
			$this->createStub(\Psr\Log\LoggerInterface::class),
			$this->mailboxSync,
			$this->timeFactory,
			$this->mailSearch,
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
		$this->clientFactory->method('getClient')
			->willReturn($this->createStub(\Horde_Imap_Client_Socket::class));
		$this->messageMapper->method('findUidsForIds')->willReturn([10, 20]);
		$this->messageMapper->method('findNewIds')->willReturn([]);
		$this->messageMapper->method('findByMailboxAndIds')
			->willReturnCallback(static fn (Mailbox $mailbox, string $userId, array $ids) => $ids === [1, 2] ? [$kept, $deleted] : []);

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
		$this->clientFactory->method('getClient')
			->willReturn($this->createStub(\Horde_Imap_Client_Socket::class));
		$this->messageMapper->method('findUidsForIds')->willReturn([10]);
		$this->messageMapper->method('findNewIds')->willReturn([3, 4]);
		$this->messageMapper->method('findByMailboxAndIds')
			->willReturnCallback(static fn (Mailbox $mailbox, string $userId, array $ids) => $ids === [3, 4] ? [$deleted, $kept] : []);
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
		$this->clientFactory->method('getClient')
			->willReturn($this->createStub(\Horde_Imap_Client_Socket::class));
		$this->messageMapper->method('findUidsForIds')->willReturn([20]);
		$this->messageMapper->method('findNewIds')->willReturn([3]);
		$this->messageMapper->method('findByMailboxAndIds')
			->willReturnCallback(static fn (Mailbox $mailbox, string $userId, array $ids) => $ids === [3] ? [$newDeleted] : [$changedDeleted]);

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
		$this->clientFactory->method('getClient')
			->willReturn($this->createStub(\Horde_Imap_Client_Socket::class));
		$this->messageMapper->method('findUidsForIds')->willReturn([10, 20]);
		$this->messageMapper->method('findNewIds')->willReturn([]);
		$this->messageMapper->method('findIdsByQuery')->willReturnArgument(5);
		$this->messageMapper->method('findByMailboxAndIds')
			->willReturnCallback(static fn (Mailbox $mailbox, string $userId, array $ids) => $ids === [1, 2] ? [$kept, $deleted] : []);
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
		$this->clientFactory->method('getClient')
			->willReturn($this->createStub(\Horde_Imap_Client_Socket::class));
		$this->messageMapper->method('findUidsForIds')->willReturn([10, 20]);
		$this->messageMapper->method('findNewIds')->willReturn([3, 4]);
		$this->messageMapper->method('findByMailboxAndIds')
			->willReturnCallback(fn (Mailbox $mailbox, string $userId, array $ids) => match ($ids) {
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
		$this->clientFactory->method('getClient')
			->willReturn($this->createStub(\Horde_Imap_Client_Socket::class));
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
		$this->clientFactory->method('getClient')
			->willReturn($this->createStub(\Horde_Imap_Client_Socket::class));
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
		$this->clientFactory->method('getClient')
			->willReturn($this->createStub(\Horde_Imap_Client_Socket::class));
		$this->synchronizer->method('sync')
			->willReturnCallback(static function () use (&$synced): bool {
				$synced = true;
				return false;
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
		$this->clientFactory->method('getClient')
			->willReturn($this->createStub(\Horde_Imap_Client_Socket::class));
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
			$this->clientFactory,
			$this->synchronizer,
			$filterStringParser ?? $this->createStub(FilterStringParser::class),
			$this->messageMapper,
			$previewEnhancer,
			$this->createStub(\Psr\Log\LoggerInterface::class),
			$this->mailboxSync,
			$this->timeFactory,
			$this->mailSearch,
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
