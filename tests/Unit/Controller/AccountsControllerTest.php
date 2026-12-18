<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2016-2024 Nextcloud GmbH and Nextcloud contributors
 * SPDX-FileCopyrightText: 2015-2016 ownCloud, Inc.
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Mail\Tests\Unit\Controller;

use ChristophWurst\Nextcloud\Testing\TestCase;
use Horde_Imap_Client_Exception;
use OCA\Mail\Account;
use OCA\Mail\Contracts\IMailManager;
use OCA\Mail\Contracts\IMailTransmission;
use OCA\Mail\Controller\AccountsController;
use OCA\Mail\Db\MailAccount;
use OCA\Mail\Db\Mailbox;
use OCA\Mail\Exception\ClientException;
use OCA\Mail\Exception\CouldNotConnectException;
use OCA\Mail\Exception\DelegationForbiddenException;
use OCA\Mail\Exception\DuplicateEmailAddress;
use OCA\Mail\Exception\LoginRateLimitedException;
use OCA\Mail\IMAP\MailboxSync;
use OCA\Mail\IMAP\Sync\Response;
use OCA\Mail\Service\AccountService;
use OCA\Mail\Service\AliasesService;
use OCA\Mail\Service\DelegationService;
use OCA\Mail\Service\SetupService;
use OCA\Mail\Service\Sync\SyncService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\IL10N;
use OCP\IRequest;
use OCP\Security\IRemoteHostValidator;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;

class AccountsControllerTest extends TestCase {
	/** @var string */
	private $appName;

	/** @var IRequest|MockObject */
	private $request;

	/** @var AccountService|MockObject */
	private $accountService;

	/** @var string */
	private $userId;

	/** @var LoggerInterface|MockObject */
	private $logger;

	/** @var IL10N|MockObject */
	private $l10n;

	/** @var AccountsController */
	private $controller;

	/** @var int */
	private $accountId;

	/** @var Account|MockObject */
	private $account;

	/** @var AliasesService|MockObject */
	private $aliasesService;

	/** @var IMailTransmission|MockObject */
	private $transmission;

	/** @var SetupService|MockObject */
	private $setupService;

	/** @var IMailManager|MockObject */
	private $mailManager;

	/** @var SyncService|MockObject */
	private $syncService;

	/** @var MailboxSync|MockObject */
	private $mailboxSync;

	/** @var ITimeFactory|MockObject */
	private $timeFactory;

	/** @var IConfig|(IConfig&MockObject)|MockObject */
	private IConfig|MockObject $config;

	/** @var IAppConfig|MockObject */
	private IAppConfig|MockObject $appConfig;

	/** @var DelegationService|MockObject */
	private $delegationService;
	/** @var IRemoteHostValidator|MockObject */
	private $hostValidator;

	protected function setUp(): void {
		parent::setUp();

		$this->appName = 'mail';
		$this->request = $this->createMock(IRequest::class);
		$this->accountService = $this->createMock(AccountService::class);
		$this->userId = 'manfred';
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->l10n = $this->createMock(IL10N::class);
		$this->aliasesService = $this->createMock(AliasesService::class);
		$this->transmission = $this->createMock(IMailTransmission::class);
		$this->setupService = $this->createMock(SetupService::class);
		$this->mailManager = $this->createMock(IMailManager::class);
		$this->syncService = $this->createMock(SyncService::class);
		$this->mailboxSync = $this->createMock(mailboxSync::class);
		$this->config = $this->createMock(IConfig::class);
		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->hostValidator = $this->createMock(IRemoteHostValidator::class);
		$this->hostValidator->method('isValid')->willReturn(true);
		$this->timeFactory = $this->createMock(ITimeFactory::class);
		$this->delegationService = $this->createMock(DelegationService::class);
		$this->delegationService->method('resolveAccountUserId')
			->willReturn($this->userId);

		$this->controller = new AccountsController(
			$this->appName,
			$this->request,
			$this->accountService,
			$this->userId,
			$this->logger,
			$this->l10n,
			$this->aliasesService,
			$this->transmission,
			$this->setupService,
			$this->mailManager,
			$this->syncService,
			$this->config,
			$this->hostValidator,
			$this->mailboxSync,
			$this->timeFactory,
			$this->delegationService,
			$this->appConfig,
		);
		$this->account = $this->createMock(Account::class);
		$this->accountId = 123;
	}

	public function testIndex(): void {
		$this->account->expects(self::once())
			->method('jsonSerialize')
			->will(self::returnValue([
				'accountId' => 123,
			]));
		$this->accountService->expects(self::once())
			->method('findByUserId')
			->with(self::equalTo($this->userId))
			->will(self::returnValue([$this->account]));
		$this->aliasesService->expects(self::any())
			->method('findAll')
			->with(self::equalTo($this->accountId), self::equalTo($this->userId))
			->will(self::returnValue(['a1', 'a2']));
		$this->accountService->expects(self::once())
			->method('findDelegatedAccounts')
			->with(self::equalTo($this->userId))
			->willReturn([]);

		$response = $this->controller->index();

		$expectedResponse = new JSONResponse([
			[
				'accountId' => 123,
				'aliases' => [
					'a1',
					'a2',
				],
				'isDelegated' => false,
			]
		]);
		self::assertEquals($expectedResponse, $response);
	}

	public function testShow(): void {
		$this->accountService->expects(self::once())
			->method('find')
			->with(self::equalTo($this->userId), self::equalTo($this->accountId))
			->will(self::returnValue($this->account));

		$response = $this->controller->show($this->accountId);

		$expectedResponse = new JSONResponse($this->account);
		self::assertEquals($expectedResponse, $response);
	}

	public function testShowDoesNotExist(): void {
		$this->accountService->expects(self::once())
			->method('find')
			->with(self::equalTo($this->userId), self::equalTo($this->accountId))
			->will(self::throwException(new DoesNotExistException('test123')));
		$this->expectException(DoesNotExistException::class);

		$this->controller->show($this->accountId);
	}

	public function testUpdateSignature(): void {
		$this->accountService->expects(self::once())
			->method('updateSignature')
			->with(self::equalTo($this->accountId), self::equalTo($this->userId), 'sig');
		$this->delegationService->expects(self::once())
			->method('logDelegatedAction')
			->with($this->userId, $this->userId, "$this->userId updated signature for account <$this->accountId> on behalf of $this->userId");

		$response = $this->controller->updateSignature($this->accountId, 'sig');

		$expectedResponse = new JSONResponse();
		self::assertEquals($expectedResponse, $response);
	}

	public function testDeleteSignature(): void {
		$this->accountService->expects(self::once())
			->method('updateSignature')
			->with(self::equalTo($this->accountId), self::equalTo($this->userId), null);

		$response = $this->controller->updateSignature($this->accountId, null);

		$expectedResponse = new JSONResponse();
		self::assertEquals($expectedResponse, $response);
	}

	public function testDestroy(): void {
		$this->accountService->expects(self::once())
			->method('delete')
			->with(self::equalTo($this->userId), self::equalTo($this->accountId));

		$response = $this->controller->destroy($this->accountId);

		$expectedResponse = new JSONResponse();
		self::assertEquals($expectedResponse, $response);
	}

	public function testDestroyDoesNotExist(): void {
		$this->accountService->expects(self::once())
			->method('delete')
			->with(self::equalTo($this->userId), self::equalTo($this->accountId))
			->will(self::throwException(new DoesNotExistException('test')));
		$this->expectException(DoesNotExistException::class);

		$this->controller->destroy($this->accountId);
	}

	public function testDestroyAsDelegateIsRejected(): void {
		$delegationService = $this->createMock(DelegationService::class);
		$delegationService->method('resolveAccountUserId')
			->willReturn('owner');
		$controller = new AccountsController(
			$this->appName,
			$this->request,
			$this->accountService,
			$this->userId,
			$this->logger,
			$this->l10n,
			$this->aliasesService,
			$this->transmission,
			$this->setupService,
			$this->mailManager,
			$this->syncService,
			$this->config,
			$this->hostValidator,
			$this->mailboxSync,
			$this->timeFactory,
			$delegationService,
			$this->appConfig,
		);
		$this->accountService->expects(self::once())
			->method('delete')
			->with($this->userId, $this->accountId)
			->willThrowException(new ClientException("Account $this->accountId does not exist"));
		$this->expectException(ClientException::class);

		$controller->destroy($this->accountId);
	}

	public function testCreateManualSuccess(): void {
		$this->appConfig->expects(self::once())
			->method('getValueBool')
			->willReturn(true);
		$email = 'user@domain.tld';
		$accountName = 'Mail';
		$imapHost = 'localhost';
		$imapPort = 993;
		$imapSslMode = 'ssl';
		$imapUser = 'user@domain.tld';
		$imapPassword = 'mypassword';
		$smtpHost = 'localhost';
		$smtpPort = 465;
		$smtpSslMode = 'none';
		$smtpUser = 'user@domain.tld';
		$smtpPassword = 'mypassword';
		$account = $this->createStub(Account::class);
		$this->setupService->expects(self::once())
			->method('createNewAccount')
			->with($accountName, $email, $imapHost, $imapPort, $imapSslMode, $imapUser, $imapPassword, $smtpHost, $smtpPort, $smtpSslMode, $smtpUser, $smtpPassword, $this->userId, 'password')
			->willReturn($account);

		$response = $this->controller->create($accountName, $email, $imapHost, $imapPort, $imapSslMode, $imapUser, $smtpHost, $smtpPort, $smtpSslMode, $smtpUser, $imapPassword, $smtpPassword);

		$expectedResponse = \OCA\Mail\Http\JsonResponse::success($account, Http::STATUS_CREATED);

		self::assertEquals($expectedResponse, $response);
	}

	public function testCreateManualNotAllowed(): void {
		$email = 'user@domain.tld';
		$accountName = 'Mail';
		$imapHost = 'localhost';
		$imapPort = 993;
		$imapSslMode = 'ssl';
		$imapUser = 'user@domain.tld';
		$imapPassword = 'mypassword';
		$smtpHost = 'localhost';
		$smtpPort = 465;
		$smtpSslMode = 'none';
		$smtpUser = 'user@domain.tld';
		$smtpPassword = 'mypassword';
		$this->appConfig->expects(self::once())
			->method('getValueBool')
			->willReturn(false);
		$this->logger->expects(self::once())
			->method('info');
		$this->setupService->expects(self::never())
			->method('createNewAccount');

		$expectedResponse = \OCA\Mail\Http\JsonResponse::error('Could not create account');
		$response = $this->controller->create($accountName, $email, $imapHost, $imapPort, $imapSslMode, $imapUser, $smtpHost, $smtpPort, $smtpSslMode, $smtpUser, $imapPassword, $smtpPassword);

		self::assertEquals($expectedResponse, $response);
	}

	public function testCreateManualNoDuplicate(): void {
		$this->appConfig->expects(self::once())
			->method('getValueBool')
			->willReturn(true);
		$email = 'user@domain.tld';
		$accountName = 'Mail';
		$imapHost = 'localhost';
		$imapPort = 993;
		$imapSslMode = 'ssl';
		$imapUser = 'user@domain.tld';
		$imapPassword = 'mypassword';
		$smtpHost = 'localhost';
		$smtpPort = 465;
		$smtpSslMode = 'none';
		$smtpUser = 'user@domain.tld';
		$smtpPassword = 'mypassword';
		$this->setupService->expects(self::once())
			->method('createNewAccount')
			->with($accountName, $email, $imapHost, $imapPort, $imapSslMode, $imapUser, $imapPassword, $smtpHost, $smtpPort, $smtpSslMode, $smtpUser, $smtpPassword, $this->userId, 'password')
			->willThrowException(new DuplicateEmailAddress());

		$expectedResponse = \OCA\Mail\Http\JsonResponse::fail([
			'error' => 'ACCOUNT_EXISTS',
		]);
		$response = $this->controller->create($accountName, $email, $imapHost, $imapPort, $imapSslMode, $imapUser, $smtpHost, $smtpPort, $smtpSslMode, $smtpUser, $imapPassword, $smtpPassword, 'password');

		self::assertEquals($expectedResponse, $response);
	}

	public function testCreateManualFailure(): void {
		$this->appConfig->expects(self::once())
			->method('getValueBool')
			->willReturn(true);
		$email = 'user@domain.tld';
		$accountName = 'Mail';
		$imapHost = 'localhost';
		$imapPort = 993;
		$imapSslMode = 'ssl';
		$imapUser = 'user@domain.tld';
		$imapPassword = 'mypassword';
		$smtpHost = 'localhost';
		$smtpPort = 465;
		$smtpSslMode = 'none';
		$smtpUser = 'user@domain.tld';
		$smtpPassword = 'mypassword';
		$this->setupService->expects(self::once())
			->method('createNewAccount')
			->with($accountName, $email, $imapHost, $imapPort, $imapSslMode, $imapUser, $imapPassword, $smtpHost, $smtpPort, $smtpSslMode, $smtpUser, $smtpPassword, $this->userId, 'password')
			->willThrowException(new ClientException());
		$this->expectException(ClientException::class);

		$this->controller->create($accountName, $email, $imapHost, $imapPort, $imapSslMode, $imapUser, $smtpHost, $smtpPort, $smtpSslMode, $smtpUser, $imapPassword, $smtpPassword, 'password');
	}

	public function testUpdateManualSuccess(): void {
		$id = 135;
		$email = 'user@domain.tld';
		$accountName = 'Mail';
		$imapHost = 'localhost';
		$imapPort = 993;
		$imapSslMode = 'ssl';
		$imapUser = 'user@domain.tld';
		$imapPassword = 'mypassword';
		$smtpHost = 'localhost';
		$smtpPort = 465;
		$smtpSslMode = 'none';
		$smtpUser = 'user@domain.tld';
		$smtpPassword = 'mypassword';
		$account = $this->createStub(Account::class);
		$this->setupService->expects(self::once())
			->method('createNewAccount')
			->with($accountName, $email, $imapHost, $imapPort, $imapSslMode, $imapUser, $imapPassword, $smtpHost, $smtpPort, $smtpSslMode, $smtpUser, $smtpPassword, $this->userId, 'password', $id)
			->willReturn($account);
		$this->delegationService->expects(self::once())
			->method('logDelegatedAction')
			->with($this->userId, $this->userId, "$this->userId updated account <$id> on behalf of $this->userId");

		$response = $this->controller->update($id, $accountName, $email, $imapHost, $imapPort, $imapSslMode, $imapUser, $smtpHost, $smtpPort, $smtpSslMode, $smtpUser, $imapPassword, $smtpPassword);

		$expectedResponse = \OCA\Mail\Http\JsonResponse::success($account);

		self::assertEquals($expectedResponse, $response);
	}

	public function testUpdateManualFailure(): void {
		$id = 135;
		$email = 'user@domain.tld';
		$accountName = 'Mail';
		$imapHost = 'localhost';
		$imapPort = 993;
		$imapSslMode = 'ssl';
		$imapUser = 'user@domain.tld';
		$imapPassword = 'mypassword';
		$smtpHost = 'localhost';
		$smtpPort = 465;
		$smtpSslMode = 'none';
		$smtpUser = 'user@domain.tld';
		$smtpPassword = 'mypassword';
		$this->setupService->expects(self::once())
			->method('createNewAccount')
			->with($accountName, $email, $imapHost, $imapPort, $imapSslMode, $imapUser, $imapPassword, $smtpHost, $smtpPort, $smtpSslMode, $smtpUser, $smtpPassword, $this->userId, 'password', $id)
			->willThrowException(new ClientException());
		$this->expectException(ClientException::class);

		$this->controller->update($id, $accountName, $email, $imapHost, $imapPort, $imapSslMode, $imapUser, $smtpHost, $smtpPort, $smtpSslMode, $smtpUser, $imapPassword, $smtpPassword);
	}

	public function connectionFailuresData(): \Iterator {
		yield 'refused' => [new Horde_Imap_Client_Exception('Authentication failed.', Horde_Imap_Client_Exception::LOGIN_AUTHENTICATIONFAILED), false];
		yield 'rate limited' => [new LoginRateLimitedException('Authentication failed.'), true];
	}

	/**
	 * @dataProvider connectionFailuresData
	 */
	public function testCreateReportsWhetherTheLoginWasRateLimited(Horde_Imap_Client_Exception $previous, bool $rateLimited): void {
		$this->appConfig->method('getValueBool')
			->willReturn(true);
		$this->setupService->method('createNewAccount')
			->willThrowException(new CouldNotConnectException($previous, 'IMAP', 'imap.domain.test', 993));

		$response = $this->controller->create('Mail', 'alice@domain.test', 'imap.domain.test', 993, 'ssl', 'alice@domain.test', 'smtp.domain.test', 465, 'ssl', 'alice@domain.test', 'wrong', 'wrong', 'password');

		$this->assertSame([
			'error' => 'AUTHENTICATION_WRONG_PASSWORD',
			'service' => 'IMAP',
			'host' => 'imap.domain.test',
			'port' => 993,
			'rateLimited' => $rateLimited,
		], $response->getData()['data']);
	}

	/**
	 * @dataProvider connectionFailuresData
	 */
	public function testUpdateReportsWhetherTheLoginWasRateLimited(Horde_Imap_Client_Exception $previous, bool $rateLimited): void {
		$this->setupService->method('createNewAccount')
			->willThrowException(new CouldNotConnectException($previous, 'IMAP', 'imap.domain.test', 993));

		$response = $this->controller->update(135, 'Mail', 'alice@domain.test', 'imap.domain.test', 993, 'ssl', 'alice@domain.test', 'smtp.domain.test', 465, 'ssl', 'alice@domain.test', 'wrong', 'wrong');

		$this->assertSame([
			'error' => 'AUTHENTICATION_WRONG_PASSWORD',
			'service' => 'IMAP',
			'host' => 'imap.domain.test',
			'port' => 993,
			'rateLimited' => $rateLimited,
		], $response->getData()['data']);
	}

	public function draftDataProvider(): array {
		return [
			[false, false],
			[true, true],
			[true, false],
			[true, true],
		];
	}

	public function testDraft(): void {
		$subject = 'Hello';
		$body = 'Hi!';
		$to = 'user1@example.com';
		$cc = '"user2" <user2@example.com>, user3@example.com';
		$bcc = 'user4@example.com';
		$id = 123;
		$newId = 1245;
		$newUid = 124;
		$account = $this->createStub(Account::class);
		$mailbox = new Mailbox();
		$this->accountService->expects(self::once())
			->method('find')
			->with($this->userId, $this->accountId)
			->will(self::returnValue($this->account));
		$this->transmission->expects(self::once())
			->method('saveDraft')
			->willReturn([$account, $mailbox, $newUid]);
		$this->mailManager->expects(self::once())
			->method('getMessageIdForUid')
			->willReturn($newId);
		$this->syncService->expects(self::once())
			->method('syncMailbox')
			->willReturn(new Response([], [], []));
		$this->delegationService->expects(self::once())
			->method('logDelegatedAction')
			->with($this->userId, $this->userId, "$this->userId saved draft in account <$this->accountId> on behalf of $this->userId");

		$actual = $this->controller->draft($this->accountId, $subject, $body, $to, $cc, $bcc, true, $id);

		$expected = new JSONResponse([
			'id' => $newId,
		]);
		self::assertEquals($expected, $actual);
	}

	public function testPatchAccountLogsDelegatedAction(): void {
		$mailAccount = new MailAccount();
		$mailAccount->setId($this->accountId);
		$mailAccount->setUserId($this->userId);
		$account = new Account($mailAccount);
		$this->accountService->expects(self::once())
			->method('find')
			->with($this->userId, $this->accountId)
			->willReturn($account);
		$this->accountService->expects(self::once())
			->method('save')
			->willReturn($mailAccount);
		$this->delegationService->expects(self::once())
			->method('logDelegatedAction')
			->with($this->userId, $this->userId, "$this->userId patched account <$this->accountId> on behalf of $this->userId");

		$response = $this->controller->patchAccount($this->accountId, 'plaintext');

		self::assertEquals(new JSONResponse(new Account($mailAccount)), $response);
	}

	public function testPatchAccountSpecialMailboxNotDelegated(): void {
		$mailAccount = new MailAccount();
		$mailAccount->setId($this->accountId);
		$mailAccount->setUserId($this->userId);
		$this->accountService->expects(self::once())
			->method('find')
			->with($this->userId, $this->accountId)
			->willReturn(new Account($mailAccount));
		$this->delegationService->expects(self::once())
			->method('assertMailboxAccess')
			->with(40, $this->userId)
			->willThrowException(new DelegationForbiddenException('no access'));
		$this->accountService->expects(self::never())
			->method('save');

		$this->expectException(DelegationForbiddenException::class);

		$this->controller->patchAccount($this->accountId, null, null, null, 40);
	}

	public function testUpdateSmimeCertificateLogsDelegatedAction(): void {
		$mailAccount = new MailAccount();
		$mailAccount->setId($this->accountId);
		$mailAccount->setUserId($this->userId);
		$account = new Account($mailAccount);
		$this->accountService->expects(self::once())
			->method('find')
			->with($this->userId, $this->accountId)
			->willReturn($account);
		$this->accountService->expects(self::once())
			->method('update')
			->with($mailAccount);
		$this->delegationService->expects(self::once())
			->method('logDelegatedAction')
			->with($this->userId, $this->userId, "$this->userId updated S/MIME certificate for account <$this->accountId> on behalf of $this->userId");

		$response = $this->controller->updateSmimeCertificate($this->accountId, 42);

		self::assertEquals(42, $mailAccount->getSmimeCertificateId());
		self::assertInstanceOf(JSONResponse::class, $response);
	}
}
