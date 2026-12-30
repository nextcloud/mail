<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2021 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Mail\Tests\Unit\Controller;

use ChristophWurst\Nextcloud\Testing\TestCase;
use OCA\Mail\Account;
use OCA\Mail\AuditLog\AuditLogger;
use OCA\Mail\Controller\ThreadController;
use OCA\Mail\Db\MailAccount;
use OCA\Mail\Db\Mailbox;
use OCA\Mail\Db\Message;
use OCA\Mail\Exception\ClientException;
use OCA\Mail\Exception\DelegationForbiddenException;
use OCA\Mail\Exception\ServiceException;
use OCA\Mail\Model\EventData;
use OCA\Mail\Service\AccountService;
use OCA\Mail\Service\AiIntegrations\AiIntegrationsService;
use OCA\Mail\Service\DelegationService;
use OCA\Mail\Service\MailManager;
use OCA\Mail\Service\SnoozeService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;

final class ThreadControllerTest extends TestCase {
	/** @var string */
	private $appName;

	private IRequest&MockObject $request;

	/** @var string */
	private $userId;

	private AccountService&MockObject $accountService;

	private MailManager&MockObject $mailManager;

	private SnoozeService&MockObject $snoozeService;

	private AiIntegrationsService&MockObject $aiIntergrationsService;

	/** @var ThreadController */
	private $controller;

	private LoggerInterface&MockObject $logger;

	private DelegationService&MockObject $delegationService;
	private AuditLogger&MockObject $auditLogger;

	protected function setUp(): void {
		parent::setUp();

		$this->appName = 'mail';
		$this->request = $this->getMockBuilder(IRequest::class)->getMock();
		$this->userId = 'john';
		$this->accountService = $this->createMock(AccountService::class);
		$this->mailManager = $this->createMock(MailManager::class);
		$this->snoozeService = $this->createMock(SnoozeService::class);
		$this->aiIntergrationsService = $this->createMock(AiIntegrationsService::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->delegationService = $this->createMock(DelegationService::class);
		$this->auditLogger = $this->createMock(AuditLogger::class);
		$this->delegationService->method('resolveMessageUserId')->willReturn($this->userId);
		$this->delegationService->method('resolveMailboxUserId')->willReturn($this->userId);

		$this->controller = new ThreadController(
			$this->appName,
			$this->request,
			$this->userId,
			$this->accountService,
			$this->mailManager,
			$this->snoozeService,
			$this->aiIntergrationsService,
			$this->logger,
			$this->delegationService,
			$this->auditLogger,
		);
	}

	public function testMoveForbidden(): void {
		$this->mailManager
			->method('getMessage')
			->willThrowException(new DoesNotExistException('for some reason there is no such record'));

		$response = $this->controller->move(100, 20);

		$this->assertEquals(Http::STATUS_FORBIDDEN, $response->getStatus());
	}

	public function testMoveInbox(): void {
		$mailAccount = new MailAccount();
		$mailAccount->setId(1);
		$mailAccount->setTrashMailboxId(80);
		$this->accountService
			->method('find')
			->willReturn(new Account($mailAccount));
		$srcMailbox = new Mailbox();
		$srcMailbox->setId(20);
		$srcMailbox->setName('INBOX');
		$srcMailbox->setAccountId($mailAccount->getId());
		$dstMailbox = new Mailbox();
		$dstMailbox->setId(40);
		$dstMailbox->setName('Archive');
		$dstMailbox->setAccountId($mailAccount->getId());
		$this->mailManager->expects($this->atLeast(2))
			->method('getMailbox')
			->willReturnMap([
				[$this->userId, $srcMailbox->getId(), $srcMailbox],
				[$this->userId, $dstMailbox->getId(), $dstMailbox],
			]);
		$message = new Message();
		$message->setId(300);
		$message->setMailboxId($srcMailbox->getId());
		$message->setThreadRootId('some-thread-root-id-1');
		$this->mailManager
			->method('getMessage')
			->willReturn($message);
		$this->mailManager
			->expects(self::once())
			->method('moveThread');
		$this->auditLogger->expects(self::once())
			->method('delegatedThreadMoved')
			->with($this->userId, $this->userId, $message->getId(), $dstMailbox->getId());

		$response = $this->controller->move($message->getId(), $dstMailbox->getId());

		$this->assertEquals(Http::STATUS_OK, $response->getStatus());
	}

	public function testMoveDestinationMailboxNotDelegated(): void {
		$mailAccount = new MailAccount();
		$mailAccount->setId(1);
		$this->accountService
			->method('find')
			->willReturn(new Account($mailAccount));
		$srcMailbox = new Mailbox();
		$srcMailbox->setId(20);
		$srcMailbox->setAccountId($mailAccount->getId());
		$dstMailbox = new Mailbox();
		$dstMailbox->setId(40);
		$dstMailbox->setAccountId(2);
		$this->mailManager->expects($this->atLeast(2))
			->method('getMailbox')
			->willReturnMap([
				[$this->userId, $srcMailbox->getId(), $srcMailbox],
				[$this->userId, $dstMailbox->getId(), $dstMailbox],
			]);
		$message = new Message();
		$message->setId(300);
		$message->setMailboxId($srcMailbox->getId());
		$message->setThreadRootId('some-thread-root-id-1');
		$this->mailManager
			->method('getMessage')
			->willReturn($message);
		$this->delegationService->expects(self::once())
			->method('assertMailboxAccess')
			->with($dstMailbox->getId(), $this->userId)
			->willThrowException(new DelegationForbiddenException('no access'));
		$this->mailManager
			->expects(self::never())
			->method('moveThread');

		$this->expectException(DelegationForbiddenException::class);

		$this->controller->move($message->getId(), $dstMailbox->getId());
	}

	public function testSnooze(): void {
		$mailAccount = new MailAccount();
		$mailAccount->setId(1);
		$this->accountService
			->method('find')
			->willReturn(new Account($mailAccount));
		$srcMailbox = new Mailbox();
		$srcMailbox->setId(20);
		$srcMailbox->setAccountId($mailAccount->getId());
		$dstMailbox = new Mailbox();
		$dstMailbox->setId(40);
		$dstMailbox->setAccountId($mailAccount->getId());
		$this->mailManager->expects($this->atLeast(2))
			->method('getMailbox')
			->willReturnMap([
				[$this->userId, $srcMailbox->getId(), $srcMailbox],
				[$this->userId, $dstMailbox->getId(), $dstMailbox],
			]);
		$message = new Message();
		$message->setId(300);
		$message->setMailboxId($srcMailbox->getId());
		$message->setThreadRootId('some-thread-root-id-1');
		$this->mailManager
			->method('getMessage')
			->willReturn($message);
		$this->snoozeService
			->expects(self::once())
			->method('snoozeThread');
		$this->auditLogger->expects(self::once())
			->method('delegatedThreadSnoozed')
			->with($this->userId, $this->userId, $message->getId(), 1234567890, $dstMailbox->getId());

		$response = $this->controller->snooze($message->getId(), 1234567890, $dstMailbox->getId());

		$this->assertEquals(Http::STATUS_OK, $response->getStatus());
	}

	public function testUnSnooze(): void {
		$message = new Message();
		$message->setId(300);
		$this->mailManager
			->method('getMessage')
			->willReturn($message);
		$this->snoozeService
			->expects(self::once())
			->method('unSnoozeThread')
			->with($message, $this->userId);
		$this->auditLogger->expects(self::once())
			->method('delegatedThreadUnsnoozed')
			->with($this->userId, $this->userId, $message->getId());

		$response = $this->controller->unSnooze($message->getId());

		$this->assertEquals(Http::STATUS_OK, $response->getStatus());
	}

	public function testSnoozeDestinationMailboxNotDelegated(): void {
		$mailAccount = new MailAccount();
		$mailAccount->setId(1);
		$this->accountService
			->method('find')
			->willReturn(new Account($mailAccount));
		$srcMailbox = new Mailbox();
		$srcMailbox->setId(20);
		$srcMailbox->setAccountId($mailAccount->getId());
		$dstMailbox = new Mailbox();
		$dstMailbox->setId(40);
		$dstMailbox->setAccountId(2);
		$this->mailManager->expects($this->atLeast(2))
			->method('getMailbox')
			->willReturnMap([
				[$this->userId, $srcMailbox->getId(), $srcMailbox],
				[$this->userId, $dstMailbox->getId(), $dstMailbox],
			]);
		$message = new Message();
		$message->setId(300);
		$message->setMailboxId($srcMailbox->getId());
		$message->setThreadRootId('some-thread-root-id-1');
		$this->mailManager
			->method('getMessage')
			->willReturn($message);
		$this->delegationService->expects(self::once())
			->method('assertMailboxAccess')
			->with($dstMailbox->getId(), $this->userId)
			->willThrowException(new DelegationForbiddenException('no access'));
		$this->snoozeService
			->expects(self::never())
			->method('snoozeThread');

		$this->expectException(DelegationForbiddenException::class);

		$this->controller->snooze($message->getId(), 1234567890, $dstMailbox->getId());
	}

	public function testMoveTrash(): void {
		$mailAccount = new MailAccount();
		$mailAccount->setId(1);
		$mailAccount->setTrashMailboxId(80);
		$this->accountService
			->method('find')
			->willReturn(new Account($mailAccount));
		$srcMailbox = new Mailbox();
		$srcMailbox->setId(80);
		$srcMailbox->setName('Trash');
		$srcMailbox->setAccountId($mailAccount->getId());
		$dstMailbox = new Mailbox();
		$dstMailbox->setId(20);
		$dstMailbox->setName('Archive');
		$dstMailbox->setAccountId($mailAccount->getId());
		$this->mailManager->expects($this->atLeast(2))
			->method('getMailbox')
			->willReturnMap([
				[$this->userId, $srcMailbox->getId(), $srcMailbox],
				[$this->userId, $dstMailbox->getId(), $dstMailbox],
			]);
		$message = new Message();
		$message->setId(300);
		$message->setMailboxId($srcMailbox->getId());
		$message->setThreadRootId('some-thread-root-id-1');
		$this->mailManager
			->method('getMessage')
			->willReturn($message);
		$this->mailManager
			->expects(self::once())
			->method('moveThread');

		$response = $this->controller->move($message->getId(), $dstMailbox->getId());

		$this->assertEquals(Http::STATUS_OK, $response->getStatus());
	}

	public function testDeleteForbidden(): void {
		$this->mailManager
			->method('getMessage')
			->willThrowException(new DoesNotExistException('for some reason there is no such record'));

		$response = $this->controller->delete(100);

		$this->assertEquals(Http::STATUS_FORBIDDEN, $response->getStatus());
	}

	public function testDeleteInbox(): void {
		$mailAccount = new MailAccount();
		$mailAccount->setId(1);
		$mailAccount->setTrashMailboxId(80);
		$this->accountService
			->method('find')
			->willReturn(new Account($mailAccount));
		$mailbox = new Mailbox();
		$mailbox->setId(20);
		$mailbox->setAccountId($mailAccount->getId());
		$this->mailManager
			->method('getMailbox')
			->willReturn($mailbox);
		$message = new Message();
		$message->setId(300);
		$message->setMailboxId($mailbox->getId());
		$message->setThreadRootId('some-thread-root-id-1');
		$this->mailManager
			->method('getMessage')
			->willReturn($message);
		$this->mailManager
			->expects(self::once())
			->method('deleteThread');
		$this->auditLogger->expects(self::once())
			->method('delegatedThreadDeleted')
			->with($this->userId, $this->userId, $message->getId());

		$response = $this->controller->delete(300);

		$this->assertEquals(Http::STATUS_OK, $response->getStatus());
	}

	public function testDeleteTrash(): void {
		$mailAccount = new MailAccount();
		$mailAccount->setId(1);
		$mailAccount->setTrashMailboxId(80);
		$this->accountService
			->method('find')
			->willReturn(new Account($mailAccount));
		$mailbox = new Mailbox();
		$mailbox->setId(80);
		$mailbox->setAccountId($mailAccount->getId());
		$this->mailManager
			->method('getMailbox')
			->willReturn($mailbox);
		$message = new Message();
		$message->setId(300);
		$message->setMailboxId($mailbox->getId());
		$message->setThreadRootId('some-thread-root-id-1');
		$this->mailManager
			->method('getMessage')
			->willReturn($message);
		$this->mailManager
			->expects(self::once())
			->method('deleteThread');

		$response = $this->controller->delete($message->getId());

		$this->assertEquals(Http::STATUS_OK, $response->getStatus());
	}

	public function testSummarizeThread(): void {
		$mailAccount = new MailAccount();
		$mailAccount->setId(1);
		$this->accountService
			->expects(self::once())
			->method('find')
			->with('john', 1)
			->willReturn(new Account($mailAccount));
		$mailbox = new Mailbox();
		$mailbox->setId(20);
		$mailbox->setAccountId($mailAccount->getId());
		$this->mailManager
			->method('getMailbox')
			->willReturn($mailbox);
		$message1 = new Message();
		$message1->setId(300);
		$message1->setMailboxId($mailbox->getId());
		$message1->setPreviewText('message1');
		$message1->setThreadRootId('some-thread-root-id-1');

		$message2 = new Message();
		$message2->setId(301);
		$message2->setMailboxId($mailbox->getId());
		$message2->setThreadRootId('some-thread-root-id-1');

		$message3 = new Message();
		$message3->setId(302);
		$message3->setMailboxId($mailbox->getId());
		$message3->setThreadRootId('some-thread-root-id-1');

		$this->mailManager
			->method('getMessage')
			->willReturn($message1);
		$this->aiIntergrationsService
			->expects(self::once())
			->method('summarizeThread')
			->willReturn('example summary');

		$response = $this->controller->summarize(300);
		$this->assertEquals(Http::STATUS_OK, $response->getStatus());
		$this->assertEquals(['data' => 'example summary'], $response->getData());

	}

	public function testGenerateEventData(): void {
		$mailAccount = new MailAccount();
		$mailAccount->setId(1);
		$this->accountService->expects(self::once())
			->method('find')
			->with('john', 1)
			->willReturn(new Account($mailAccount));
		$mailbox = new Mailbox();
		$mailbox->setId(20);
		$mailbox->setAccountId($mailAccount->getId());
		$this->mailManager->expects(self::once())
			->method('getMailbox')
			->willReturn($mailbox);
		$message1 = new Message();
		$message1->setId(300);
		$message1->setMailboxId($mailbox->getId());
		$message1->setPreviewText('message1');
		$message1->setThreadRootId('some-thread-root-id-1');
		$message2 = new Message();
		$message2->setId(301);
		$message2->setMailboxId($mailbox->getId());
		$message2->setThreadRootId('some-thread-root-id-1');
		$message3 = new Message();
		$message3->setId(302);
		$message3->setMailboxId($mailbox->getId());
		$message3->setThreadRootId('some-thread-root-id-1');
		$this->mailManager->expects(self::once())
			->method('getMessage')
			->willReturn($message1);
		$this->aiIntergrationsService
			->expects(self::once())
			->method('generateEventData')
			->willReturn(new EventData('S', 'D'));

		$response = $this->controller->generateEventData(300);

		$this->assertEquals(Http::STATUS_OK, $response->getStatus());
	}

	public function testGenerateEventDataServiceFailure(): void {
		$mailAccount = new MailAccount();
		$mailAccount->setId(1);
		$account = new Account($mailAccount);
		$this->accountService->method('find')->willReturn($account);
		$mailbox = new Mailbox();
		$mailbox->setId(20);
		$mailbox->setAccountId($mailAccount->getId());
		$this->mailManager->method('getMailbox')->willReturn($mailbox);
		$message = new Message();
		$message->setId(300);
		$message->setMailboxId($mailbox->getId());
		$message->setThreadRootId('some-thread-root-id-1');
		$this->mailManager->method('getMessage')->willReturn($message);
		$this->mailManager->method('getThread')->willReturn([]);
		$exception = new ServiceException('AI task processing failed');
		$this->aiIntergrationsService
			->expects(self::once())
			->method('generateEventData')
			->with($account, $message->getThreadRootId(), [], $this->userId)
			->willThrowException($exception);
		$this->logger
			->expects(self::once())
			->method('error')
			->with('Generating event data failed: AI task processing failed', ['exception' => $exception]);

		$response = $this->controller->generateEventData(300);

		$this->assertSame(Http::STATUS_NO_CONTENT, $response->getStatus());
	}

	/**
	 * @return array{Account, string} the account and the thread root id the controller resolves
	 */
	private function arrangeThreadLookup(): array {
		$mailAccount = new MailAccount();
		$mailAccount->setId(1);
		$account = new Account($mailAccount);
		$this->accountService->method('find')->willReturn($account);
		$mailbox = new Mailbox();
		$mailbox->setId(20);
		$mailbox->setAccountId($mailAccount->getId());
		$this->mailManager->method('getMailbox')->willReturn($mailbox);
		$message = new Message();
		$message->setId(300);
		$message->setMailboxId($mailbox->getId());
		$message->setThreadRootId('some-thread-root-id-1');
		$this->mailManager->method('getMessage')->willReturn($message);
		$this->mailManager->method('getThread')->willReturn([]);

		return [$account, $message->getThreadRootId()];
	}

	public function testSummarizeThreadNoMessageLoadable(): void {
		[$account, $threadRootId] = $this->arrangeThreadLookup();
		$exception = new ClientException('None of the thread messages could be loaded');
		$this->aiIntergrationsService
			->expects(self::once())
			->method('summarizeThread')
			->with($account, $threadRootId, [], $this->userId)
			->willThrowException($exception);
		$this->logger
			->expects(self::once())
			->method('info')
			->with('Summarizing thread failed: None of the thread messages could be loaded', ['exception' => $exception]);
		$this->logger
			->expects(self::never())
			->method('error');

		$response = $this->controller->summarize(300);

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
	}

	public function testSummarizeThreadServiceFailure(): void {
		[$account, $threadRootId] = $this->arrangeThreadLookup();
		$exception = new ServiceException('AI task processing failed');
		$this->aiIntergrationsService
			->expects(self::once())
			->method('summarizeThread')
			->with($account, $threadRootId, [], $this->userId)
			->willThrowException($exception);
		$this->logger
			->expects(self::once())
			->method('error')
			->with('Summarizing thread failed: AI task processing failed', ['exception' => $exception]);

		$response = $this->controller->summarize(300);

		$this->assertSame(Http::STATUS_NO_CONTENT, $response->getStatus());
	}

	public function testGenerateEventDataNoMessageLoadable(): void {
		[$account, $threadRootId] = $this->arrangeThreadLookup();
		$exception = new ClientException('None of the thread messages could be loaded');
		$this->aiIntergrationsService
			->expects(self::once())
			->method('generateEventData')
			->with($account, $threadRootId, [], $this->userId)
			->willThrowException($exception);
		$this->logger
			->expects(self::once())
			->method('info')
			->with('Generating event data failed: None of the thread messages could be loaded', ['exception' => $exception]);
		$this->logger
			->expects(self::never())
			->method('error');

		$response = $this->controller->generateEventData(300);

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
	}
}
