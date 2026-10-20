<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2025 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\Service;

use ChristophWurst\Nextcloud\Testing\TestCase;
use Horde_Imap_Client_Exception;
use Horde_Imap_Client_Socket;
use Horde_Mail_Exception;
use Horde_Mail_Transport_Smtphorde;
use InvalidArgumentException;
use JmapClient\Exceptions\RequestException;
use OCA\Mail\Account;
use OCA\Mail\Db\MailAccount;
use OCA\Mail\Db\TagMapper;
use OCA\Mail\Exception\CouldNotConnectException;
use OCA\Mail\Exception\DuplicateEmailAddress;
use OCA\Mail\Protocol\ProtocolFactory;
use OCA\Mail\Service\AccountService;
use OCA\Mail\Service\SetupService;
use OCA\Mail\SMTP\SmtpClientFactory;
use OCA\Mail\Tests\Unit\AuditLog\AuditEvents;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\Log\Audit\CriticalActionPerformedEvent;
use OCP\Security\ICrypto;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\LoggerInterface;

final class SetupServiceTest extends TestCase {
	private const ACCOUNT_NAME = 'Test Account';
	private const EMAIL_ADDRESS = 'test@example.com';
	private const IMAP_HOST = 'imap.example.com';
	private const IMAP_PORT = 993;
	private const IMAP_SSL_MODE = 'ssl';
	private const IMAP_USER = 'test@example.com';
	private const IMAP_PASSWORD = 'imap-password';
	private const SMTP_HOST = 'smtp.example.com';
	private const SMTP_PORT = 465;
	private const SMTP_SSL_MODE = 'ssl';
	private const SMTP_USER = 'test@example.com';
	private const SMTP_PASSWORD = 'smtp-password';
	private const USER_ID = 'user123';
	private const AUTH_METHOD_PASSWORD = 'password';
	private const AUTH_METHOD_OAUTH2 = 'xoauth2';

	private AccountService&MockObject $accountService;
	private ICrypto&MockObject $crypto;
	private SmtpClientFactory&MockObject $smtpClientFactory;
	private ProtocolFactory&MockObject $protocolFactory;
	private LoggerInterface&MockObject $logger;
	private TagMapper&MockObject $tagMapper;
	private IEventDispatcher&MockObject $eventDispatcher;
	private SetupService $setupService;

	protected function setUp(): void {
		parent::setUp();

		$this->accountService = $this->createMock(AccountService::class);
		$this->crypto = $this->createMock(ICrypto::class);
		$this->smtpClientFactory = $this->createMock(SmtpClientFactory::class);
		$this->protocolFactory = $this->createMock(ProtocolFactory::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->tagMapper = $this->createMock(TagMapper::class);
		$this->eventDispatcher = $this->createMock(IEventDispatcher::class);

		$this->setupService = new SetupService(
			$this->accountService,
			$this->crypto,
			$this->smtpClientFactory,
			$this->protocolFactory,
			$this->logger,
			$this->tagMapper,
			$this->eventDispatcher,
		);
	}

	private function mockSuccessfulImapConnection(): Horde_Imap_Client_Socket&MockObject {
		$imapClient = $this->createMock(Horde_Imap_Client_Socket::class);
		$imapClient->expects(self::once())->method('login');
		$imapClient->expects(self::once())->method('logout');

		$this->protocolFactory->expects(self::once())
			->method('newImapClient')
			->willReturn($imapClient);

		return $imapClient;
	}

	private function mockSuccessfulSmtpConnection(): Horde_Mail_Transport_Smtphorde&MockObject {
		$smtpTransport = $this->createMock(Horde_Mail_Transport_Smtphorde::class);
		$smtpTransport->expects(self::once())->method('getSMTPObject');

		$this->smtpClientFactory->expects(self::once())
			->method('create')
			->willReturn($smtpTransport);

		return $smtpTransport;
	}

	private function mockPasswordEncryption(): void {
		$this->crypto->expects(self::exactly(2))
			->method('encrypt')
			->willReturnOnConsecutiveCalls('encrypted-imap-password', 'encrypted-smtp-password');
	}

	private function assertAccountPropertiesMatch(
		MailAccount $account,
		string $accountName,
		string $emailAddress,
		string $imapHost,
		int $imapPort,
		string $imapSslMode,
		string $imapUser,
		string $smtpHost,
		int $smtpPort,
		string $smtpSslMode,
		string $smtpUser,
		string $uid,
		string $authMethod,
	): void {
		self::assertSame($accountName, $account->getName(), 'Account name does not match');
		self::assertSame($emailAddress, $account->getEmail(), 'Email address does not match');
		self::assertSame($imapHost, $account->getInboundHost(), 'IMAP host does not match');
		self::assertSame($imapPort, $account->getInboundPort(), 'IMAP port does not match');
		self::assertSame($imapSslMode, $account->getInboundSslMode(), 'IMAP SSL mode does not match');
		self::assertSame($imapUser, $account->getInboundUser(), 'IMAP user does not match');
		self::assertSame($smtpHost, $account->getOutboundHost(), 'SMTP host does not match');
		self::assertSame($smtpPort, $account->getOutboundPort(), 'SMTP port does not match');
		self::assertSame($smtpSslMode, $account->getOutboundSslMode(), 'SMTP SSL mode does not match');
		self::assertSame($smtpUser, $account->getOutboundUser(), 'SMTP user does not match');
		self::assertSame($uid, $account->getUserId(), 'User ID does not match');
		self::assertSame($authMethod, $account->getAuthMethod(), 'Auth method does not match');
	}

	public function testCreateNewImapAccountWithPasswordAuth(): void {
		$this->mockPasswordEncryption();

		$this->logger->expects(self::once())
			->method('info')
			->with('Setting up manually configured account');

		$debugCalls = [];
		$this->logger->expects(self::exactly(2))
			->method('debug')
			->willReturnCallback(function (string $message, array $context = []) use (&$debugCalls): void {
				$debugCalls[] = ['message' => $message, 'context' => $context];
			});

		$this->mockSuccessfulImapConnection();
		$this->mockSuccessfulSmtpConnection();

		$this->accountService->expects(self::once())
			->method('save')
			->with(self::callback(function (MailAccount $account): bool {
				$this->assertAccountPropertiesMatch(
					$account,
					self::ACCOUNT_NAME,
					self::EMAIL_ADDRESS,
					self::IMAP_HOST,
					self::IMAP_PORT,
					self::IMAP_SSL_MODE,
					self::IMAP_USER,
					self::SMTP_HOST,
					self::SMTP_PORT,
					self::SMTP_SSL_MODE,
					self::SMTP_USER,
					self::USER_ID,
					self::AUTH_METHOD_PASSWORD
				);
				$account->setId(42);
				return true;
			}))
			->willReturnCallback(function (MailAccount $account): MailAccount {
				$account->setId(42);
				return $account;
			});
		$this->eventDispatcher->expects(self::once())
			->method('dispatchTyped')
			->with(self::callback(fn (CriticalActionPerformedEvent $event): bool => AuditEvents::hasOperation($event, 'mail.account.created')
				&& $event->getLogMessage() === 'Mail account %s of "%s" was created'
				&& $event->getParameters() === [
					'accountId' => 42,
					'owner' => self::USER_ID,
					'emailAddress' => self::EMAIL_ADDRESS,
					'imapHost' => self::IMAP_HOST,
					'smtpHost' => self::SMTP_HOST,
					'authMethod' => self::AUTH_METHOD_PASSWORD,
				]));

		$this->accountService->expects(self::once())
			->method('findById')
			->with(42);

		$this->tagMapper->expects(self::once())
			->method('createDefaultTags')
			->with(self::isInstanceOf(MailAccount::class));

		$result = $this->setupService->createNewImapAccount(
			self::ACCOUNT_NAME,
			self::EMAIL_ADDRESS,
			self::IMAP_HOST,
			self::IMAP_PORT,
			self::IMAP_SSL_MODE,
			self::IMAP_USER,
			self::IMAP_PASSWORD,
			self::SMTP_HOST,
			self::SMTP_PORT,
			self::SMTP_SSL_MODE,
			self::SMTP_USER,
			self::SMTP_PASSWORD,
			self::USER_ID,
			self::AUTH_METHOD_PASSWORD
		);

		self::assertInstanceOf(Account::class, $result);

		// Verify debug log calls
		self::assertCount(2, $debugCalls);
		self::assertSame('Connecting to account {account}', $debugCalls[0]['message']);
		self::assertSame(['account' => self::EMAIL_ADDRESS], $debugCalls[0]['context']);
		self::assertStringContainsString('account created ', $debugCalls[1]['message']);
		self::assertSame([], $debugCalls[1]['context']);
	}

	public function testCreateNewImapAccountWithOAuth2(): void {
		$this->crypto->expects(self::never())->method('encrypt');

		$this->logger->expects(self::once())
			->method('info')
			->with('Setting up manually configured account');
		$this->logger->expects(self::once())
			->method('debug')
			->with(self::stringContains('account created '));

		$this->protocolFactory->expects(self::never())->method('newImapClient');
		$this->smtpClientFactory->expects(self::never())->method('create');

		$this->accountService->expects(self::once())
			->method('save')
			->with(self::callback(function (MailAccount $account): bool {
				$this->assertSame(self::AUTH_METHOD_OAUTH2, $account->getAuthMethod());
				$account->setId(42);
				return true;
			}));

		$this->tagMapper->expects(self::once())->method('createDefaultTags');

		$result = $this->setupService->createNewImapAccount(
			'OAuth2 Account',
			'oauth@example.com',
			self::IMAP_HOST,
			self::IMAP_PORT,
			self::IMAP_SSL_MODE,
			'oauth@example.com',
			null,
			self::SMTP_HOST,
			self::SMTP_PORT,
			self::SMTP_SSL_MODE,
			'oauth@example.com',
			null,
			'user456',
			self::AUTH_METHOD_OAUTH2
		);

		self::assertInstanceOf(Account::class, $result);
	}

	public function testUpdateExistingAccountLogsUpdate(): void {
		$this->accountService->expects(self::once())
			->method('save')
			->willReturnArgument(0);
		$this->eventDispatcher->expects(self::once())
			->method('dispatchTyped')
			->with(self::callback(fn (CriticalActionPerformedEvent $event): bool => AuditEvents::hasOperation($event, 'mail.account.updated')
				&& $event->getLogMessage() === 'Mail account %s of "%s" was updated'
				&& $event->getParameters()['accountId'] === 7
				&& $event->getParameters()['authMethod'] === self::AUTH_METHOD_OAUTH2));

		$this->setupService->createNewImapAccount(
			'OAuth2 Account',
			'oauth@example.com',
			self::IMAP_HOST,
			self::IMAP_PORT,
			self::IMAP_SSL_MODE,
			'oauth@example.com',
			null,
			self::SMTP_HOST,
			self::SMTP_PORT,
			self::SMTP_SSL_MODE,
			'oauth@example.com',
			null,
			self::USER_ID,
			self::AUTH_METHOD_OAUTH2,
			7,
		);
	}

	public function testCreateNewImapAccountWithInvalidAuthMethod(): void {
		$this->eventDispatcher->expects(self::never())->method('dispatchTyped');
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Invalid auth method invalid');

		$this->setupService->createNewImapAccount(
			self::ACCOUNT_NAME,
			self::EMAIL_ADDRESS,
			self::IMAP_HOST,
			self::IMAP_PORT,
			self::IMAP_SSL_MODE,
			self::IMAP_USER,
			self::IMAP_PASSWORD,
			self::SMTP_HOST,
			self::SMTP_PORT,
			self::SMTP_SSL_MODE,
			self::SMTP_USER,
			self::SMTP_PASSWORD,
			self::USER_ID,
			'invalid'
		);
	}

	public function testCreateNewImapAccountImapConnectionFailure(): void {
		$this->eventDispatcher->expects(self::never())->method('dispatchTyped');
		$this->expectException(CouldNotConnectException::class);

		$this->mockPasswordEncryption();

		$imapClient = $this->createMock(Horde_Imap_Client_Socket::class);
		$imapClient->expects(self::once())
			->method('login')
			->willThrowException(new Horde_Imap_Client_Exception('Connection failed'));
		$imapClient->expects(self::once())
			->method('logout');

		$this->protocolFactory->expects(self::once())
			->method('newImapClient')
			->willReturn($imapClient);

		$this->setupService->createNewImapAccount(
			self::ACCOUNT_NAME,
			self::EMAIL_ADDRESS,
			self::IMAP_HOST,
			self::IMAP_PORT,
			self::IMAP_SSL_MODE,
			self::IMAP_USER,
			self::IMAP_PASSWORD,
			self::SMTP_HOST,
			self::SMTP_PORT,
			self::SMTP_SSL_MODE,
			self::SMTP_USER,
			self::SMTP_PASSWORD,
			self::USER_ID,
			self::AUTH_METHOD_PASSWORD
		);
	}

	public function testCreateNewImapAccountSmtpConnectionFailure(): void {
		$this->eventDispatcher->expects(self::never())->method('dispatchTyped');
		$this->expectException(CouldNotConnectException::class);

		$this->mockPasswordEncryption();
		$this->mockSuccessfulImapConnection();

		$smtpTransport = $this->createMock(Horde_Mail_Transport_Smtphorde::class);
		$smtpTransport->expects(self::once())
			->method('getSMTPObject')
			->willThrowException(new Horde_Mail_Exception('SMTP connection failed'));

		$this->smtpClientFactory->expects(self::once())
			->method('create')
			->willReturn($smtpTransport);

		$this->setupService->createNewImapAccount(
			self::ACCOUNT_NAME,
			self::EMAIL_ADDRESS,
			self::IMAP_HOST,
			self::IMAP_PORT,
			self::IMAP_SSL_MODE,
			self::IMAP_USER,
			self::IMAP_PASSWORD,
			self::SMTP_HOST,
			self::SMTP_PORT,
			self::SMTP_SSL_MODE,
			self::SMTP_USER,
			self::SMTP_PASSWORD,
			self::USER_ID,
			self::AUTH_METHOD_PASSWORD
		);
	}

	public function testUpdatingExistingAccount(): void {
		$account = $this->createStub(Account::class);
		$account->expects(self::once())
			->method('getId')
			->willReturn(42);

		$this->accountService->expects(self::once())
			->method('findByUserIdAndAddress')
			->with(self::USER_ID, self::EMAIL_ADDRESS)
			->willReturn([
				$account
			]);

		$this->setupService->createNewImapAccount(
			self::ACCOUNT_NAME,
			self::EMAIL_ADDRESS,
			self::IMAP_HOST,
			self::IMAP_PORT,
			self::IMAP_SSL_MODE,
			self::IMAP_USER,
			self::IMAP_PASSWORD,
			self::SMTP_HOST,
			self::SMTP_PORT,
			self::SMTP_SSL_MODE,
			self::SMTP_USER,
			self::SMTP_PASSWORD,
			self::USER_ID,
			self::AUTH_METHOD_PASSWORD,
			42
		);
	}

	public function testCreatingDuplicatedAccount(): void {
		$this->expectException(DuplicateEmailAddress::class);

		$account = $this->createStub(Account::class);
		$account->expects(self::once())
			->method('getId')
			->willReturn(24);

		$this->accountService->expects(self::once())
			->method('findByUserIdAndAddress')
			->with(self::USER_ID, self::EMAIL_ADDRESS)
			->willReturn([
				$account
			]);

		$this->setupService->createNewImapAccount(
			self::ACCOUNT_NAME,
			self::EMAIL_ADDRESS,
			self::IMAP_HOST,
			self::IMAP_PORT,
			self::IMAP_SSL_MODE,
			self::IMAP_USER,
			self::IMAP_PASSWORD,
			self::SMTP_HOST,
			self::SMTP_PORT,
			self::SMTP_SSL_MODE,
			self::SMTP_USER,
			self::SMTP_PASSWORD,
			self::USER_ID,
			self::AUTH_METHOD_PASSWORD,
			42
		);
	}

	public function testCreateNewJmapAccountTestsConnection(): void {
		$this->crypto->expects(self::once())
			->method('encrypt')
			->with('jmap-password')
			->willReturn('encrypted-jmap-password');
		$this->protocolFactory->expects(self::once())
			->method('testConnection')
			->with(self::callback(fn (Account $account): bool => $account->getMailAccount()->isJmap()));
		$this->smtpClientFactory->expects(self::never())->method('create');
		$this->accountService->expects(self::once())
			->method('save')
			->with(self::callback(function (MailAccount $account): bool {
				self::assertSame(MailAccount::PROTOCOL_JMAP, $account->getProtocol());
				self::assertSame('jmap.example.com', $account->getInboundHost());
				self::assertSame(443, $account->getInboundPort());
				self::assertSame('yes', $account->getInboundSslMode());
				self::assertSame(self::IMAP_USER, $account->getInboundUser());
				self::assertSame('encrypted-jmap-password', $account->getInboundPassword());
				self::assertSame('/jmap/session', $account->getPath());
				self::assertSame(self::AUTH_METHOD_PASSWORD, $account->getAuthMethod());
				self::assertSame(self::USER_ID, $account->getUserId());
				self::assertFalse($account->getClassificationEnabled());
				self::assertNull($account->getOutboundHost());
				$account->setId(42);
				return true;
			}));
		$this->accountService->expects(self::once())
			->method('findById')
			->with(42);
		$this->tagMapper->expects(self::once())->method('createDefaultTags');

		$result = $this->setupService->createNewJmapAccount(
			self::ACCOUNT_NAME,
			self::EMAIL_ADDRESS,
			'jmap.example.com',
			443,
			'yes',
			self::IMAP_USER,
			'jmap-password',
			'/jmap/session',
			self::USER_ID,
			null,
			false,
		);

		self::assertInstanceOf(Account::class, $result);
	}

	public function testCreateNewJmapAccountWithoutPasswordSkipsConnectionTest(): void {
		$this->crypto->expects(self::never())->method('encrypt');
		$this->protocolFactory->expects(self::never())->method('testConnection');
		$this->accountService->expects(self::once())
			->method('save')
			->with(self::callback(function (MailAccount $account): bool {
				self::assertSame(42, $account->getId());
				self::assertNull($account->getInboundPassword());
				self::assertNull($account->getPath());
				return true;
			}));

		$this->setupService->createNewJmapAccount(
			self::ACCOUNT_NAME,
			self::EMAIL_ADDRESS,
			'jmap.example.com',
			443,
			'yes',
			self::IMAP_USER,
			null,
			null,
			self::USER_ID,
			42,
		);
	}

	public function testCreateNewJmapAccountConnectionFailure(): void {
		$response = $this->createMock(ResponseInterface::class);
		$response->method('getStatusCode')->willReturn(401);
		$this->crypto->method('encrypt')->willReturn('encrypted-jmap-password');
		$this->protocolFactory->expects(self::once())
			->method('testConnection')
			->willThrowException(new RequestException($this->createMock(RequestInterface::class), $response));
		$this->accountService->expects(self::never())->method('save');

		try {
			$this->setupService->createNewJmapAccount(
				self::ACCOUNT_NAME,
				self::EMAIL_ADDRESS,
				'jmap.example.com',
				443,
				'yes',
				self::IMAP_USER,
				'wrong-password',
				null,
				self::USER_ID,
			);
			self::fail('Expected CouldNotConnectException');
		} catch (CouldNotConnectException $e) {
			self::assertSame('JMAP', $e->getService());
			self::assertSame('jmap.example.com', $e->getHost());
			self::assertSame(443, $e->getPort());
			self::assertSame('AUTHENTICATION_WRONG_PASSWORD', $e->getReason());
		}
	}

	private function existingAccount(int $id): Account {
		$mailAccount = new MailAccount();
		$mailAccount->setId($id);
		return new Account($mailAccount);
	}

	public function testCreateNewJmapAccountExistingAddress(): void {
		$this->accountService->expects(self::once())
			->method('findByUserIdAndAddress')
			->with(self::USER_ID, self::EMAIL_ADDRESS)
			->willReturn([$this->existingAccount(7)]);
		$this->protocolFactory->expects(self::never())->method('testConnection');
		$this->accountService->expects(self::never())->method('save');
		$this->expectException(DuplicateEmailAddress::class);

		$this->setupService->createNewJmapAccount(
			self::ACCOUNT_NAME,
			self::EMAIL_ADDRESS,
			'jmap.example.com',
			443,
			'yes',
			self::IMAP_USER,
			'jmap-password',
			null,
			self::USER_ID,
		);
	}

	public function testUpdateJmapAccountKeepsOwnAddress(): void {
		$this->accountService->expects(self::once())
			->method('findByUserIdAndAddress')
			->with(self::USER_ID, self::EMAIL_ADDRESS)
			->willReturn([$this->existingAccount(42)]);
		$this->accountService->expects(self::once())->method('save');

		$this->setupService->createNewJmapAccount(
			self::ACCOUNT_NAME,
			self::EMAIL_ADDRESS,
			'jmap.example.com',
			443,
			'yes',
			self::IMAP_USER,
			null,
			null,
			self::USER_ID,
			42,
		);
	}
}
