<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2020 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Mail\Tests\Unit\Controller;

use ChristophWurst\Nextcloud\Testing\TestCase;
use Horde_Imap_Client_Exception;
use OCA\Mail\Account;
use OCA\Mail\AuditLog\Operation;
use OCA\Mail\Contracts\IMailSearch;
use OCA\Mail\Controller\MailboxesController;
use OCA\Mail\Db\Mailbox;
use OCA\Mail\Db\MailboxMapper;
use OCA\Mail\Exception\CouldNotConnectException;
use OCA\Mail\Exception\NotImplemented;
use OCA\Mail\Folder;
use OCA\Mail\Http\JsonResponse as MailJsonResponse;
use OCA\Mail\IMAP\MailboxStats;
use OCA\Mail\IMAP\Sync\Response;
use OCA\Mail\Service\AccountService;
use OCA\Mail\Service\DelegationService;
use OCA\Mail\Service\MailManager;
use OCA\Mail\Service\Sync\SyncService;
use OCA\Mail\Tests\Unit\DelegatedActionLog;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IConfig;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;

final class MailboxesControllerTest extends TestCase {
	/** @var string */
	private $appName = 'mail';

	private IRequest&MockObject $request;

	private AccountService&MockObject $accountService;

	/** @var string */
	private $userId = 'john';

	private MailManager&MockObject $mailManager;

	/** @var MailboxesController */
	private $controller;

	private SyncService&MockObject $syncService;

	private IConfig&MockObject $config;
	private ITimeFactory&MockObject $timeFactory;
	private DelegationService&MockObject $delegationService;
	private MailboxMapper&MockObject $mailboxMapper;
	private LoggerInterface&MockObject $logger;

	public function setUp(): void {
		parent::setUp();

		$this->request = $this->createMock(IRequest::class);
		$this->accountService = $this->createMock(AccountService::class);
		$this->mailManager = $this->createMock(MailManager::class);
		$this->syncService = $this->createMock(SyncService::class);
		$this->config = $this->createMock(IConfig::class);
		$this->timeFactory = $this->createMock(ITimeFactory::class);
		$this->delegationService = $this->createMock(DelegationService::class);
		$this->delegationService->method('resolveAccountUserId')->willReturn($this->userId);
		$this->delegationService->method('resolveMailboxUserId')->willReturn($this->userId);
		$this->mailboxMapper = $this->createMock(MailboxMapper::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		$this->controller = new MailboxesController(
			$this->appName,
			$this->request,
			$this->accountService,
			$this->userId,
			$this->mailManager,
			$this->syncService,
			$this->config,
			$this->timeFactory,
			$this->delegationService,
			$this->mailboxMapper,
			$this->logger,
		);
	}

	public function testIndex(): void {
		$account = $this->createMock(Account::class);
		$folder = $this->createMock(Folder::class);
		$accountId = 28;
		$this->accountService->expects($this->once())
			->method('find')
			->with($this->userId, $accountId)
			->willReturn($account);
		$this->mailManager->expects($this->once())
			->method('getMailboxes')
			->with($account)
			->willReturn([
				$folder
			]);
		$account->expects($this->once())
			->method('getEmail')
			->willReturn('user@example.com');
		$folder->expects($this->once())
			->method('getDelimiter')
			->willReturn('.');

		$result = $this->controller->index($accountId);

		$expected = new JSONResponse([
			'id' => 28,
			'email' => 'user@example.com',
			'mailboxes' => [
				$folder,
			],
			'delimiter' => '.',
		]);
		$this->assertEquals($expected, $result);
	}

	public static function syncViewProvider(): \Iterator {
		yield 'threaded view' => [IMailSearch::VIEW_THREADED, true];
		yield 'singleton view' => [IMailSearch::VIEW_SINGLETON, false];
		yield 'no view' => [null, false];
	}

	/**
	 * @dataProvider syncViewProvider
	 */
	public function testSyncPassesTheViewToTheSyncService(?string $view, bool $threaded): void {
		$account = $this->createStub(Account::class);
		$mailbox = new Mailbox();
		$mailbox->setAccountId(28);
		$this->mailManager->method('getMailbox')->willReturn($mailbox);
		$this->accountService->method('find')->willReturn($account);
		$this->syncService->expects($this->once())
			->method('syncMailbox')
			->with($account, $mailbox, $this->anything(), true, null, [1], IMailSearch::ORDER_NEWEST_FIRST, 'is:unread', $threaded)
			->willReturn(new Response([], [], [], null));

		$this->controller->sync(99, [1], null, false, 'newest', 'is:unread', $view);
	}

	public function testShow(): void {
		$this->expectException(NotImplemented::class);

		$this->controller->show();
	}

	public function testCreate(): void {
		$account = $this->createStub(Account::class);
		$mailbox = new Mailbox();
		$mailbox->setId(99);
		$accountId = 28;
		$this->accountService->expects($this->once())
			->method('find')
			->with($this->userId, $accountId)
			->willReturn($account);
		$this->mailManager->expects($this->once())
			->method('createMailbox')
			->with($account, 'new')
			->willReturn($mailbox);
		$this->delegationService->expects($this->once())
			->method('logDelegatedAction')
			->with($this->userId, $this->userId, Operation::DelegatedMailboxCreated)
			->willReturnCallback(DelegatedActionLog::rendersAs("$this->userId created mailbox: {$mailbox->getId()} on behalf of $this->userId"));

		$response = $this->controller->create($accountId, 'new');

		$expected = new JSONResponse($mailbox);
		$this->assertEquals($expected, $response);
	}

	public function testPatchRenameLogsDelegatedAction(): void {
		$mailboxId = 13;
		$mailbox = new Mailbox();
		$mailbox->setId($mailboxId);
		$mailbox->setAccountId(28);
		$account = $this->createStub(Account::class);
		$this->mailManager->expects($this->once())
			->method('getMailbox')
			->with($this->userId, $mailboxId)
			->willReturn($mailbox);
		$this->accountService->expects($this->once())
			->method('find')
			->with($this->userId, 28)
			->willReturn($account);
		$this->mailManager->expects($this->once())
			->method('renameMailbox')
			->with($account, $mailbox, 'renamed')
			->willReturn($mailbox);
		$this->delegationService->expects($this->once())
			->method('logDelegatedAction')
			->with($this->userId, $this->userId, Operation::DelegatedMailboxRenamed)
			->willReturnCallback(DelegatedActionLog::rendersAs("$this->userId changed mailbox: {$mailboxId}'s name to renamed on behalf of $this->userId"));

		$response = $this->controller->patch($mailboxId, 'renamed');

		$this->assertEquals(new JSONResponse($mailbox), $response);
	}

	public function testPatchSubscribeLogsDelegatedAction(): void {
		$mailboxId = 13;
		$mailbox = new Mailbox();
		$mailbox->setId($mailboxId);
		$mailbox->setAccountId(28);
		$account = $this->createStub(Account::class);
		$this->mailManager->expects($this->once())
			->method('getMailbox')
			->willReturn($mailbox);
		$this->accountService->expects($this->once())
			->method('find')
			->willReturn($account);
		$this->mailManager->expects($this->once())
			->method('updateSubscription')
			->with($account, $mailbox, true)
			->willReturn($mailbox);
		$this->delegationService->expects($this->once())
			->method('logDelegatedAction')
			->with($this->userId, $this->userId, Operation::DelegatedMailboxSubscribed)
			->willReturnCallback(DelegatedActionLog::rendersAs("$this->userId subscribed to mailbox: $mailboxId on behalf of $this->userId"));

		$this->controller->patch($mailboxId, null, true);
	}

	public function testPatchUnsubscribeLogsDelegatedAction(): void {
		$mailboxId = 13;
		$mailbox = new Mailbox();
		$mailbox->setId($mailboxId);
		$mailbox->setAccountId(28);
		$account = $this->createStub(Account::class);
		$this->mailManager->expects($this->once())
			->method('getMailbox')
			->willReturn($mailbox);
		$this->accountService->expects($this->once())
			->method('find')
			->willReturn($account);
		$this->mailManager->expects($this->once())
			->method('updateSubscription')
			->with($account, $mailbox, false)
			->willReturn($mailbox);
		$this->delegationService->expects($this->once())
			->method('logDelegatedAction')
			->with($this->userId, $this->userId, Operation::DelegatedMailboxUnsubscribed)
			->willReturnCallback(DelegatedActionLog::rendersAs("$this->userId unsubscribed to mailbox: $mailboxId on behalf of $this->userId"));

		$this->controller->patch($mailboxId, null, false);
	}

	public function testPatchEnableSyncLogsDelegatedAction(): void {
		$mailboxId = 13;
		$mailbox = new Mailbox();
		$mailbox->setId($mailboxId);
		$mailbox->setAccountId(28);
		$account = $this->createStub(Account::class);
		$this->mailManager->expects($this->once())
			->method('getMailbox')
			->willReturn($mailbox);
		$this->accountService->expects($this->once())
			->method('find')
			->willReturn($account);
		$this->mailboxMapper->expects($this->once())
			->method('update')
			->with($mailbox)
			->willReturn($mailbox);
		$this->delegationService->expects($this->once())
			->method('logDelegatedAction')
			->with($this->userId, $this->userId, Operation::DelegatedMailboxSyncEnabled)
			->willReturnCallback(DelegatedActionLog::rendersAs("$this->userId enabled background sync for mailbox: $mailboxId on behalf of $this->userId"));

		$this->controller->patch($mailboxId, null, null, true);
	}

	public function testMarkAllAsReadLogsDelegatedAction(): void {
		$mailboxId = 13;
		$mailbox = new Mailbox();
		$mailbox->setId($mailboxId);
		$mailbox->setAccountId(28);
		$account = $this->createStub(Account::class);
		$this->mailManager->expects($this->once())
			->method('getMailbox')
			->willReturn($mailbox);
		$this->accountService->expects($this->once())
			->method('find')
			->willReturn($account);
		$this->mailManager->expects($this->once())
			->method('markFolderAsRead')
			->with($account, $mailbox);
		$this->delegationService->expects($this->once())
			->method('logDelegatedAction')
			->with($this->userId, $this->userId, Operation::DelegatedMailboxMarkedRead)
			->willReturnCallback(DelegatedActionLog::rendersAs("$this->userId marked all messages as read in mailbox: $mailboxId on behalf of $this->userId"));

		$this->controller->markAllAsRead($mailboxId);
	}

	public function testDestroyLogsDelegatedAction(): void {
		$mailboxId = 13;
		$mailbox = new Mailbox();
		$mailbox->setId($mailboxId);
		$mailbox->setAccountId(28);
		$account = $this->createStub(Account::class);
		$this->mailManager->expects($this->once())
			->method('getMailbox')
			->willReturn($mailbox);
		$this->accountService->expects($this->once())
			->method('find')
			->willReturn($account);
		$this->mailManager->expects($this->once())
			->method('deleteMailbox')
			->with($account, $mailbox);
		$this->delegationService->expects($this->once())
			->method('logDelegatedAction')
			->with($this->userId, $this->userId, Operation::MailboxDeleted)
			->willReturnCallback(DelegatedActionLog::rendersAs("$this->userId deleted mailbox: $mailboxId on behalf of $this->userId"));

		$this->controller->destroy($mailboxId);
	}

	public function testClearMailboxLogsDelegatedAction(): void {
		$mailboxId = 13;
		$mailbox = new Mailbox();
		$mailbox->setId($mailboxId);
		$mailbox->setAccountId(28);
		$account = $this->createStub(Account::class);
		$this->mailManager->expects($this->once())
			->method('getMailbox')
			->willReturn($mailbox);
		$this->accountService->expects($this->once())
			->method('find')
			->willReturn($account);
		$this->mailManager->expects($this->once())
			->method('clearMailbox')
			->with($account, $mailbox);
		$this->delegationService->expects($this->once())
			->method('logDelegatedAction')
			->with($this->userId, $this->userId, Operation::MailboxCleared)
			->willReturnCallback(DelegatedActionLog::rendersAs("$this->userId cleared mailbox: $mailboxId on behalf of $this->userId"));

		$this->controller->clearMailbox($mailboxId);
	}

	public function testRepairLogsDelegatedAction(): void {
		$mailboxId = 13;
		$mailbox = new Mailbox();
		$mailbox->setId($mailboxId);
		$mailbox->setAccountId(28);
		$account = $this->createStub(Account::class);
		$this->mailManager->expects($this->once())
			->method('getMailbox')
			->willReturn($mailbox);
		$this->accountService->expects($this->once())
			->method('find')
			->willReturn($account);
		$this->syncService->expects($this->once())
			->method('repairSync')
			->with($account, $mailbox);
		$this->delegationService->expects($this->once())
			->method('logDelegatedAction')
			->with($this->userId, $this->userId, Operation::DelegatedMailboxRepaired)
			->willReturnCallback(DelegatedActionLog::rendersAs("$this->userId repaired mailbox: $mailboxId on behalf of $this->userId"));

		$this->controller->repair($mailboxId);
	}

	public function testStats(): void {
		$mailbox = new Mailbox();
		$mailbox->setUnseen(10);
		$mailbox->setMessages(42);
		$mailbox->setMyAcls(null);
		$this->mailManager->expects($this->once())
			->method('getMailbox')
			->with('john', 13)
			->willReturn($mailbox);

		$response = $this->controller->stats(13);

		$stats = new MailboxStats(42, 10, null);
		$expected = new JSONResponse($stats);
		$this->assertEquals($expected, $response);
	}

	public function testSyncReportsThatTheAccountCannotConnect(): void {
		$mailbox = new Mailbox();
		$mailbox->setAccountId(28);
		$this->mailManager->method('getMailbox')
			->with($this->userId, 13)
			->willReturn($mailbox);
		$account = $this->createStub(Account::class);
		$account->method('getId')->willReturn(28);
		$this->accountService->method('find')
			->with($this->userId, 28)
			->willReturn($account);
		$exception = new CouldNotConnectException(
			new Horde_Imap_Client_Exception('Authentication failed.', Horde_Imap_Client_Exception::LOGIN_AUTHENTICATIONFAILED),
			'IMAP',
			'imap.mail.test',
			993,
		);
		$this->syncService->method('syncMailbox')
			->willThrowException($exception);
		$this->logger->expects($this->once())
			->method('info')
			->with($exception->getMessage(), [
				'accountId' => 28,
				'exception' => $exception,
			]);

		$response = $this->controller->sync(13);

		$this->assertEquals(MailJsonResponse::fail([
			'message' => $exception->getMessage(),
			'type' => CouldNotConnectException::class,
			'reason' => 'AUTHENTICATION_WRONG_PASSWORD',
		], Http::STATUS_SERVICE_UNAVAILABLE), $response);
	}

	public function testUpdate(): void {
		$this->expectException(NotImplemented::class);

		$this->controller->update();
	}
}
