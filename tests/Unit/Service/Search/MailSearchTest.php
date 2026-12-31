<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2020 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\Service\Search;

use ChristophWurst\Nextcloud\Testing\TestCase;
use OCA\Mail\Account;
use OCA\Mail\Contracts\IMailSearch;
use OCA\Mail\Db\Mailbox;
use OCA\Mail\Db\Message;
use OCA\Mail\Db\MessageMapper;
use OCA\Mail\Exception\MailboxLockedException;
use OCA\Mail\Exception\MailboxNotCachedException;
use OCA\Mail\IMAP\PreviewEnhancer;
use OCA\Mail\Service\MailManager;
use OCA\Mail\Service\Search\FilterStringParser;
use OCA\Mail\Service\Search\Flag;
use OCA\Mail\Service\Search\MailSearch;
use OCA\Mail\Service\Search\SearchQuery;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\MockObject\MockObject;

final class MailSearchTest extends TestCase {
	private const NOW = 1_000_000;

	private FilterStringParser&MockObject $filterStringParser;

	/** @var MailSearch */
	private $search;

	private MailManager&MockObject $mailManager;

	private PreviewEnhancer&MockObject $previewEnhancer;

	private MessageMapper&MockObject $messageMapper;

	private ITimeFactory&MockObject $timeFactory;

	protected function setUp(): void {
		parent::setUp();

		$this->filterStringParser = $this->createMock(FilterStringParser::class);
		$this->mailManager = $this->createMock(MailManager::class);
		$this->messageMapper = $this->createMock(MessageMapper::class);
		$this->previewEnhancer = $this->createMock(PreviewEnhancer::class);
		$this->timeFactory = $this->createMock(ITimeFactory::class);

		$this->search = new MailSearch(
			$this->filterStringParser,
			$this->mailManager,
			$this->messageMapper,
			$this->previewEnhancer,
			$this->timeFactory,
			$this->createStub(\OCA\Mail\Service\GovernanceLabelService::class),
		);
	}

	public function testFindMessagesNotCached(): void {
		$account = $this->createStub(Account::class);
		$mailbox = new Mailbox();
		$mailbox->setSyncNewToken('abc');
		$mailbox->setSyncChangedToken('def');
		$this->expectException(MailboxNotCachedException::class);

		$this->search->findMessages(
			$account,
			$mailbox,
			'DESC',
			null,
			null,
			null,
			null,
			null
		);
	}

	public function testFindMessagesNotCachedAndLocked(): void {
		$account = $this->createStub(Account::class);
		$mailbox = new Mailbox();
		$mailbox->setSyncNewLock(123);
		$this->expectException(MailboxLockedException::class);

		$this->search->findMessages(
			$account,
			$mailbox,
			'DESC',
			null,
			null,
			null,
			null,
			null,
		);
	}

	public function testFindMessagesNotCachedWithAnExpiredLock(): void {
		$account = $this->createStub(Account::class);
		$mailbox = new Mailbox();
		$mailbox->setSyncNewLock(self::NOW - Mailbox::LOCK_TIMEOUT);
		$this->timeFactory->method('getTime')->willReturn(self::NOW);
		$this->expectException(MailboxNotCachedException::class);

		$this->search->findMessages($account, $mailbox, IMailSearch::ORDER_NEWEST_FIRST, null, null, null, null, null);
	}

	public function testFindMessagesOfACachedMailboxWhileItSyncs(): void {
		$account = $this->createStub(Account::class);
		$account->method('getUserId')->willReturn('admin');
		$mailbox = $this->createCachedMailbox();
		$mailbox->setSyncNewLock(self::NOW);
		$this->timeFactory->method('getTime')->willReturn(self::NOW);
		$message = new Message();
		$this->messageMapper->method('findByIds')->willReturn([$message]);
		$this->previewEnhancer->method('process')->willReturnArgument(2);

		$messages = $this->search->findMessages($account, $mailbox, IMailSearch::ORDER_NEWEST_FIRST, null, null, null, null, null);

		$this->assertSame([$message], $messages);
	}

	public static function provideCacheResetsWhileListing(): \Iterator {
		yield 'reset still holds the lock' => [self::NOW, MailboxLockedException::class];
		yield 'cache cleared and unlocked' => [null, MailboxNotCachedException::class];
	}

	/**
	 * @dataProvider provideCacheResetsWhileListing
	 * @param class-string<\Throwable> $exception
	 */
	public function testFindMessagesWhileASyncResetsTheCache(?int $lock, string $exception): void {
		$account = $this->createStub(Account::class);
		$account->method('getUserId')->willReturn('admin');
		$reloaded = new Mailbox();
		$reloaded->setSyncNewLock($lock);
		$mailbox = $this->createCachedMailbox($reloaded);
		$this->timeFactory->method('getTime')->willReturn(self::NOW);
		$this->previewEnhancer->expects($this->once())->method('process')->willReturnArgument(2);
		$this->expectException($exception);

		$this->search->findMessages($account, $mailbox, IMailSearch::ORDER_NEWEST_FIRST, null, null, null, null, null);
	}

	public function testNoFindMessages(): void {
		$account = $this->createMock(Account::class);
		$account->expects($this->once())
			->method('getUserId')
			->willReturn('admin');
		$mailbox = $this->createCachedMailbox();

		$messages = $this->search->findMessages(
			$account,
			$mailbox,
			'DESC',
			null,
			null,
			null,
			null,
			null
		);

		$this->assertEmpty($messages);
	}

	public function testFindFlagsLocally(): void {
		$account = $this->createMock(Account::class);
		$account->expects($this->once())
			->method('getUserId')
			->willReturn('admin');
		$mailbox = $this->createCachedMailbox();
		$query = new SearchQuery();
		$query->addFlag(Flag::is(Flag::SEEN));
		$this->filterStringParser->expects($this->once())
			->method('parse')
			->with('my search')
			->willReturn($query);
		$this->messageMapper->expects($this->once())
			->method('findByIds')
			->willReturn([
				$this->createMock(Message::class),
				$this->createMock(Message::class),
			]);
		$this->messageMapper->expects($this->once())
			->method('findThreadUnreadState')
			->willReturnArgument(0);
		$this->mailManager->expects($this->never())
			->method('findMessages');
		$this->previewEnhancer->expects($this->once())
			->method('process')
			->willReturnArgument(2);

		$messages = $this->search->findMessages(
			$account,
			$mailbox,
			'DESC',
			'my search',
			null,
			null,
			null,
			null,
			true
		);

		$this->assertCount(2, $messages);
	}

	public function testFindText(): void {
		$account = $this->createMock(Account::class);
		$account->expects($this->once())
			->method('getUserId')
			->willReturn('admin');
		$mailbox = $this->createCachedMailbox();
		$query = new SearchQuery();
		$query->addBody('my');
		$query->addBody('search');
		$this->filterStringParser->expects($this->once())
			->method('parse')
			->with('my search')
			->willReturn($query);
		$this->mailManager->expects($this->once())
			->method('findMessages')
			->with($account, $mailbox, $query)
			->willReturn([2, 3]);
		$this->messageMapper->expects($this->once())
			->method('findByIds')
			->willReturn([
				$this->createMock(Message::class),
				$this->createMock(Message::class),
			]);
		$this->messageMapper->expects($this->once())
			->method('findThreadUnreadState')
			->willReturnArgument(0);
		$this->previewEnhancer->expects($this->once())
			->method('process')
			->willReturnArgument(2);

		$messages = $this->search->findMessages(
			$account,
			$mailbox,
			'DESC',
			'my search',
			null,
			null,
			null,
			null,
			true
		);

		$this->assertCount(2, $messages);
	}

	public function testFindMessagesFlagsThreadsWithUnreadMessagesInTheThreadedView(): void {
		$account = $this->createMock(Account::class);
		$account->method('getUserId')->willReturn('admin');
		$mailbox = $this->createCachedMailbox();
		$this->filterStringParser->method('parse')->willReturn(new SearchQuery());
		$found = [$this->createMock(Message::class)];
		$flagged = [$this->createMock(Message::class), $this->createMock(Message::class)];
		$this->messageMapper->method('findByIds')->willReturn($found);
		$this->messageMapper->expects($this->once())
			->method('findThreadUnreadState')
			->with($found)
			->willReturn($flagged);
		$this->previewEnhancer->expects($this->once())
			->method('process')
			->with($account, $mailbox, $flagged)
			->willReturnArgument(2);

		$messages = $this->search->findMessages($account, $mailbox, 'DESC', null, null, null, null, IMailSearch::VIEW_THREADED, true);

		$this->assertSame($flagged, $messages);
	}

	public function testFindMessagesDoesNotLookUpThreadsInTheSingletonView(): void {
		$account = $this->createMock(Account::class);
		$account->method('getUserId')->willReturn('admin');
		$mailbox = $this->createCachedMailbox();
		$this->filterStringParser->method('parse')->willReturn(new SearchQuery());
		$found = [$this->createMock(Message::class)];
		$this->messageMapper->method('findByIds')->willReturn($found);
		$this->messageMapper->expects($this->never())
			->method('findThreadUnreadState');
		$this->previewEnhancer->method('process')->willReturnArgument(2);

		$messages = $this->search->findMessages($account, $mailbox, 'DESC', null, null, null, null, IMailSearch::VIEW_SINGLETON);

		$this->assertSame($found, $messages);
	}

	public function testFindMessagesMatchesUnreadThreads(): void {
		$account = $this->createMock(Account::class);
		$account->method('getUserId')->willReturn('admin');
		$mailbox = $this->createCachedMailbox();
		$query = new SearchQuery();
		$this->filterStringParser->method('parse')->willReturn($query);
		$this->messageMapper->expects($this->once())
			->method('findIdsByQuery')
			->with($mailbox, $query, 'DESC', null, null, null, true)
			->willReturn([]);
		$this->messageMapper->method('findByIds')->willReturn([]);
		$this->messageMapper->method('findThreadUnreadState')->willReturnArgument(0);
		$this->previewEnhancer->method('process')->willReturnArgument(2);

		$this->search->findMessages($account, $mailbox, 'DESC', null, null, null, null, IMailSearch::VIEW_THREADED, true);
	}

	public function testFindMessagesWithBodySearchMatchesUnreadThreads(): void {
		$account = $this->createMock(Account::class);
		$account->method('getUserId')->willReturn('admin');
		$mailbox = $this->createCachedMailbox();
		$query = new SearchQuery();
		$query->addBody('text');
		$this->filterStringParser->method('parse')->willReturn($query);
		$this->mailManager->method('findMessages')->willReturn([2, 3]);
		$this->messageMapper->expects($this->once())
			->method('findIdsByQuery')
			->with($mailbox, $query, 'DESC', null, [2, 3], null, true)
			->willReturn([]);
		$this->messageMapper->method('findByIds')->willReturn([]);
		$this->messageMapper->method('findThreadUnreadState')->willReturnArgument(0);
		$this->previewEnhancer->method('process')->willReturnArgument(2);

		$this->search->findMessages($account, $mailbox, 'DESC', 'text', null, null, null, IMailSearch::VIEW_THREADED, true);
	}

	public function testFindMessagesWithoutUnreadThreadsForOtherCallers(): void {
		$account = $this->createMock(Account::class);
		$account->method('getUserId')->willReturn('admin');
		$mailbox = $this->createCachedMailbox();
		$query = new SearchQuery();
		$this->filterStringParser->method('parse')->willReturn($query);
		$this->messageMapper->expects($this->once())
			->method('findIdsByQuery')
			->with($mailbox, $query, 'DESC', null, null, null, false)
			->willReturn([]);
		$this->messageMapper->method('findByIds')->willReturn([]);
		$this->messageMapper->expects($this->never())->method('findThreadUnreadState');
		$this->previewEnhancer->method('process')->willReturnArgument(2);

		$this->search->findMessages($account, $mailbox, 'DESC', 'is:unread', null, null, null, IMailSearch::VIEW_THREADED);
	}

	/**
	 * Creates a cached mailbox that MailManager loads again as is, or as $reloaded
	 */
	private function createCachedMailbox(?Mailbox $reloaded = null): Mailbox {
		$mailbox = new Mailbox();
		$mailbox->setId(10);
		$mailbox->setSyncNewToken('abc');
		$mailbox->setSyncChangedToken('def');
		$mailbox->setSyncVanishedToken('ghi');
		$this->mailManager->method('getMailbox')->with('admin', 10)->willReturn($reloaded ?? $mailbox);
		return $mailbox;
	}
}
