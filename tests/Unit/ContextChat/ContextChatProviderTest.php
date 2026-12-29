<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2025 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\ContextChat;

use ChristophWurst\Nextcloud\Testing\TestCase;
use OCA\Mail\Account;
use OCA\Mail\BackgroundJob\ContextChat\ScheduleJob;
use OCA\Mail\ContextChat\ContextChatProvider;
use OCA\Mail\Db\MailAccount;
use OCA\Mail\Db\Mailbox;
use OCA\Mail\Db\Message;
use OCA\Mail\Db\MessageMapper;
use OCA\Mail\Events\MailboxCacheClearedEvent;
use OCA\Mail\Events\MessageDeletedEvent;
use OCA\Mail\Events\NewMessagesSynchronized;
use OCA\Mail\Service\AccountService;
use OCA\Mail\Service\ContextChat\ContextChatSettingsService;
use OCA\Mail\Service\ContextChat\TaskService;
use OCA\Mail\Service\MailManager;
use OCP\BackgroundJob\IJobList;
use OCP\ContextChat\Events\ContentProviderRegisterEvent;
use OCP\ContextChat\IContentManager;
use OCP\DB\Exception;
use OCP\IURLGenerator;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;

final class ContextChatProviderTest extends TestCase {
	private TaskService&MockObject $taskService;

	private AccountService&MockObject $accountService;

	private MailManager&MockObject $mailManager;

	private MessageMapper&MockObject $messageMapper;

	private IURLGenerator&MockObject $urlGenerator;

	private IUserManager&MockObject $userManager;

	private IContentManager&MockObject $contentManager;

	private IJobList&MockObject $jobList;

	private LoggerInterface&MockObject $logger;

	private ContextChatSettingsService&MockObject $contextChatSettingsService;

	private bool $indexingEnabled = true;

	/** @var ContextChatProvider */
	private $contextChatProvider;

	protected function setUp(): void {
		parent::setUp();

		if (!interface_exists(\OCP\ContextChat\IContentManager::class)) {
			$this->markTestSkipped();
		}

		$this->taskService = $this->createMock(TaskService::class);
		$this->accountService = $this->createMock(AccountService::class);
		$this->mailManager = $this->createMock(MailManager::class);
		$this->messageMapper = $this->createMock(MessageMapper::class);
		$this->urlGenerator = $this->createMock(IURLGenerator::class);
		$this->userManager = $this->createMock(IUserManager::class);
		$this->contentManager = $this->createMock(IContentManager::class);
		$this->jobList = $this->createMock(IJobList::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		$this->contextChatSettingsService = $this->createMock(ContextChatSettingsService::class);
		$this->contextChatSettingsService->method('isIndexingEnabled')
			->willReturnCallback(fn (string $userId): bool => $userId === 'user123' && $this->indexingEnabled);

		$this->contextChatProvider = new ContextChatProvider(
			$this->taskService,
			$this->accountService,
			$this->mailManager,
			$this->messageMapper,
			$this->urlGenerator,
			$this->userManager,
			$this->contentManager,
			$this->jobList,
			$this->logger,
			$this->contextChatSettingsService,
		);
	}

	public function provideEvents(): array {
		$mailAccount = new MailAccount();
		$mailAccount->setUserId('user123');
		$account = new Account($mailAccount);
		$mailbox = new Mailbox();
		$mailbox->setId(1);
		$messages = [];
		$messages[] = new Message();
		$messages[0]->setId(6);
		$messages[] = new Message();
		$messages[1]->setId(5);

		if (class_exists(\OCP\ContextChat\Events\ContentProviderRegisterEvent::class)) {
			return [
				'handle ContentProviderRegisterEvent' => [new \OCP\ContextChat\Events\ContentProviderRegisterEvent($this->createMock(IContentManager::class))],
				'handle NewMessagesSynchronized' => [new NewMessagesSynchronized($account, $mailbox, $messages)],
				'handle MessageDeletedEvent' => [new MessageDeletedEvent($account, $mailbox, 1)],
			];
		}

		return [
			'handle NewMessagesSynchronized' => [new NewMessagesSynchronized($account, $mailbox, $messages)],
			'handle MessageDeletedEvent' => [new MessageDeletedEvent($account, $mailbox, 1)],
		];
	}

	/**
	 * @dataProvider provideEvents
	 */
	public function testHandleWithoutContextChat($event): void {
		$this->contentManager->expects($this->once())
			->method('isContextChatAvailable')
			->willReturn(false);
		$this->contentManager->expects($this->never())->method('registerContentProvider');
		$this->contentManager->expects($this->never())->method('deleteContent');
		$this->taskService->expects($this->never())->method('updateOrCreate');
		$this->contextChatProvider->handle($event);
	}

	public function testHandleCacheClearedLetsTheMailboxBeImportedAgainWhileContextChatIsUnavailable(): void {
		$mailbox = new Mailbox();
		$mailbox->setId(7);
		$this->contentManager->method('isContextChatAvailable')
			->willReturn(false);
		$this->taskService->expects($this->once())
			->method('resetImport')
			->with(7);

		$this->contextChatProvider->handle(new MailboxCacheClearedEvent($this->createMock(Account::class), $mailbox));
	}

	/**
	 * @dataProvider provideEvents
	 */
	public function testHandleWithContextChat($event): void {
		$this->contentManager->expects($this->once())
			->method('isContextChatAvailable')
			->willReturn(true);

		if ($event instanceof ContentProviderRegisterEvent) {
			$this->contentManager->expects($this->once())
				->method('registerContentProvider');
		}

		if ($event instanceof NewMessagesSynchronized) {
			$this->taskService->expects($this->once())
				->method('updateOrCreate')
				->with(1, 4);
		}

		if ($event instanceof MessageDeletedEvent) {
			$this->contentManager->expects($this->once())
				->method('deleteContent');
		}

		$this->contextChatProvider->handle($event);
	}

	public function testHandleNewMessagesWithIndexingDisabled(): void {
		$this->indexingEnabled = false;
		$mailAccount = new MailAccount();
		$mailAccount->setUserId('user123');
		$mailbox = new Mailbox();
		$mailbox->setId(1);
		$message = new Message();
		$message->setId(5);
		$this->contentManager->method('isContextChatAvailable')->willReturn(true);
		$this->taskService->expects($this->never())->method('updateOrCreate');
		$this->taskService->expects($this->once())
			->method('resetImport')
			->with(1);

		$this->contextChatProvider->handle(new NewMessagesSynchronized(new Account($mailAccount), $mailbox, [$message]));
	}

	public function testTriggerInitialImportSchedulesEveryAccountAgain(): void {
		$first = new MailAccount();
		$first->setId(1);
		$second = new MailAccount();
		$second->setId(2);
		$this->accountService->method('getAllAcounts')->willReturn([$first, $second]);
		$steps = [];
		$this->taskService->method('resetImports')
			->willReturnCallback(function (int $accountId) use (&$steps): void {
				$steps[] = "clear $accountId";
			});
		$this->jobList->method('add')
			->willReturnCallback(function (string $job, array $argument) use (&$steps): void {
				$this->assertSame(ScheduleJob::class, $job);
				$steps[] = "schedule {$argument['accountId']}";
			});

		$this->contextChatProvider->triggerInitialImport();

		$this->assertSame(['clear 1', 'schedule 1', 'clear 2', 'schedule 2'], $steps);
	}

	public function testTriggerInitialImportSchedulesTheOtherAccountsWhenOneFails(): void {
		$first = new MailAccount();
		$first->setId(1);
		$second = new MailAccount();
		$second->setId(2);
		$this->accountService->method('getAllAcounts')->willReturn([$first, $second]);
		$exception = new Exception('update failed');
		$this->taskService->method('resetImports')
			->willReturnCallback(function (int $accountId) use ($exception): void {
				if ($accountId === 1) {
					throw $exception;
				}
			});
		$this->logger->expects($this->once())
			->method('warning')
			->with($this->anything(), ['exception' => $exception]);
		$this->jobList->expects($this->once())
			->method('add')
			->with(ScheduleJob::class, ['accountId' => 2]);

		$this->contextChatProvider->triggerInitialImport();
	}

	public function testTriggerInitialImportWithoutAccounts(): void {
		$this->accountService->method('getAllAcounts')->willReturn([]);
		$this->taskService->expects($this->never())->method('resetImports');
		$this->jobList->expects($this->never())->method('add');

		$this->contextChatProvider->triggerInitialImport();
	}

	public function testGetId(): void {
		$this->assertEquals('mail', $this->contextChatProvider->getId());
	}

	public function testGetAppId(): void {
		$this->assertEquals('mail', $this->contextChatProvider->getAppId());
	}

	public function testGetItemUrl(): void {
		$this->urlGenerator->expects($this->once())->method('linkToRouteAbsolute')->willReturnCallback(function ($route, $args) {
			$this->assertEquals('mail.page.thread', $route);
			$this->assertEquals(1, $args['mailboxId']);
			$this->assertEquals(2, $args['id']);
			return 'http://localhost/apps/mail/box/1/thread/2';
		});
		$itemUrl = $this->contextChatProvider->getItemUrl('1:2');
		$this->assertEquals('http://localhost/apps/mail/box/1/thread/2', $itemUrl);
	}
}
