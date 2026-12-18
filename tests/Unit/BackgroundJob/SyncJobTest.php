<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2021 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\BackgroundJob;

use ChristophWurst\Nextcloud\Testing\ServiceMockObject;
use ChristophWurst\Nextcloud\Testing\TestCase;
use Horde_Imap_Client_Exception;
use OC\BackgroundJob\JobList;
use OCA\Mail\Account;
use OCA\Mail\AppInfo\Application;
use OCA\Mail\BackgroundJob\SyncJob;
use OCA\Mail\Contracts\IMailboxConnector;
use OCA\Mail\Contracts\IMessageConnector;
use OCA\Mail\Db\MailAccount;
use OCA\Mail\Exception\CouldNotConnectException;
use OCA\Mail\Exception\ServiceException;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IConfig;
use OCP\IUser;
use Throwable;

final class SyncJobTest extends TestCase {
	/** @var ServiceMockObject */
	private $serviceMock;

	/** @var SyncJob */
	private $job;

	protected function setUp(): void {
		parent::setUp();

		$this->serviceMock = $this->createServiceMock(SyncJob::class);
		$this->job = $this->serviceMock->getService();

		// Make sure the job is actually run
		$this->serviceMock->getParameter('time')
			->method('getTime')
			->willReturn(500000);
	}

	public function testAccountDoesntExist(): void {
		$this->serviceMock->getParameter('accountService')
			->expects(self::exactly(2))
			->method('findById')
			->with(123)
			->willThrowException(new DoesNotExistException(''));
		$this->serviceMock->getParameter('logger')
			->expects(self::once())
			->method('debug')
			->with('Could not find account <123> removing from jobs');
		$this->serviceMock->getParameter('jobList')
			->expects(self::once())
			->method('remove')
			->with(SyncJob::class, ['accountId' => 123]);
		$this->serviceMock->getParameter('protocolFactory')
			->expects(self::never())
			->method('mailboxConnector');

		$this->job->setArgument([
			'accountId' => 123,
		]);
		$this->job->setLastRun(0);
		$this->job->start($this->createMock(JobList::class));
	}

	public function testNoAuthentication(): void {
		$mailAccount = new MailAccount();
		$mailAccount->setProtocol(MailAccount::PROTOCOL_IMAP);
		$account = $this->createMock(Account::class);
		$account->method('getId')->willReturn(123);
		$account->method('getUserId')->willReturn('user123');
		$account->method('getMailAccount')->willReturn($mailAccount);

		$this->serviceMock->getParameter('accountService')
			->expects(self::exactly(2))
			->method('findById')
			->with(123)
			->willReturn($account);
		$this->serviceMock->getParameter('logger')
			->expects(self::once())
			->method('debug')
			->with('No authentication on IMAP possible, skipping background sync job');
		$this->serviceMock->getParameter('userManager')
			->expects(self::never())
			->method('get');
		$this->serviceMock->getParameter('protocolFactory')
			->expects(self::never())
			->method('mailboxConnector');

		$this->job->setArgument([
			'accountId' => 123,
		]);
		$this->job->start($this->createMock(JobList::class));
	}

	public function testUserDoesntExist(): void {
		$mailAccount = $this->createConfiguredMock(MailAccount::class, [
			'canAuthenticateImap' => true,
		]);
		$account = $this->createMock(Account::class);
		$account->method('getId')->willReturn(123);
		$account->method('getUserId')->willReturn('user123');
		$account->method('getMailAccount')->willReturn($mailAccount);
		$this->serviceMock->getParameter('accountService')
			->expects(self::exactly(2))
			->method('findById')
			->with(123)
			->willReturn($account);
		$user = $this->createStub(IUser::class);
		$this->serviceMock->getParameter('userManager')
			->expects(self::once())
			->method('get')
			->with('user123')
			->willReturn($user);
		$this->serviceMock->getParameter('logger')
			->expects(self::once())
			->method('debug')
			->with('Account 123 of user user123 could not be found or was disabled, skipping background sync');
		$this->serviceMock->getParameter('protocolFactory')
			->expects(self::never())
			->method('mailboxConnector');

		$this->job->setArgument([
			'accountId' => 123,
		]);
		$this->job->start($this->createMock(JobList::class));
	}

	private function mockSyncableAccount(): Account {
		$mailAccount = new MailAccount();
		$mailAccount->setProtocol(MailAccount::PROTOCOL_JMAP);
		$account = $this->createMock(Account::class);
		$account->method('getId')->willReturn(123);
		$account->method('getUserId')->willReturn('user123');
		$account->method('getMailAccount')->willReturn($mailAccount);
		$this->serviceMock->getParameter('accountService')
			->method('findById')
			->with(123)
			->willReturn($account);
		$user = $this->createConfiguredMock(IUser::class, [
			'isEnabled' => true,
		]);
		$this->serviceMock->getParameter('userManager')
			->method('get')
			->with('user123')
			->willReturn($user);
		return $account;
	}

	public function testReleasesClientsAfterSync(): void {
		$account = $this->mockSyncableAccount();
		$protocolFactory = $this->serviceMock->getParameter('protocolFactory');
		$protocolFactory->method('mailboxConnector')
			->willReturn($this->createMock(IMailboxConnector::class));
		$protocolFactory->method('messageConnector')
			->willReturn($this->createMock(IMessageConnector::class));
		$protocolFactory->expects(self::once())
			->method('releaseClients')
			->with($account);

		$this->job->setArgument([
			'accountId' => 123,
		]);
		$this->job->start($this->createMock(JobList::class));
	}

	public function testReleasesClientsWhenSyncFails(): void {
		$account = $this->mockSyncableAccount();
		$mailboxConnector = $this->createMock(IMailboxConnector::class);
		$mailboxConnector->method('syncAll')
			->willThrowException(new ServiceException('Could not connect to JMAP server'));
		$protocolFactory = $this->serviceMock->getParameter('protocolFactory');
		$protocolFactory->method('mailboxConnector')
			->willReturn($mailboxConnector);
		$protocolFactory->expects(self::once())
			->method('releaseClients')
			->with($account);

		$this->job->setArgument([
			'accountId' => 123,
		]);
		$this->job->start($this->createMock(JobList::class));
	}

	private function mockFailingSync(Throwable $exception): void {
		$this->mockSyncableAccount();
		$mailboxConnector = $this->createMock(IMailboxConnector::class);
		$mailboxConnector->method('syncAll')
			->willThrowException($exception);
		$this->serviceMock->getParameter('protocolFactory')
			->method('mailboxConnector')
			->willReturn($mailboxConnector);
		$this->job->setArgument([
			'accountId' => 123,
		]);
	}

	public function testLogsUnreachableServerAtInfo(): void {
		$exception = new CouldNotConnectException(
			new Horde_Imap_Client_Exception('Error connecting to mail server.', Horde_Imap_Client_Exception::SERVER_CONNECT),
			'IMAP',
			'imap.example.com',
			993,
		);
		$this->mockFailingSync($exception);
		$logger = $this->serviceMock->getParameter('logger');
		$logger->expects(self::once())
			->method('info')
			->with('Cron mail sync could not reach or log in to the mail server of account {accountId}', [
				'accountId' => 123,
				'exception' => $exception,
			]);
		$logger->expects(self::never())
			->method('error');

		$this->job->start($this->createMock(JobList::class));
	}

	public function testLogsAuthenticationFailureAtInfo(): void {
		$exception = new CouldNotConnectException(
			new Horde_Imap_Client_Exception('Authentication failed.', Horde_Imap_Client_Exception::LOGIN_AUTHENTICATIONFAILED),
			'IMAP',
			'imap.example.com',
			993,
		);
		$this->mockFailingSync($exception);
		$logger = $this->serviceMock->getParameter('logger');
		$logger->expects(self::once())
			->method('info')
			->with('Cron mail sync authentication failed for account {accountId}', [
				'accountId' => 123,
				'exception' => $exception,
			]);
		$logger->expects(self::never())
			->method('error');

		$this->job->start($this->createMock(JobList::class));
	}

	public function testLogsOtherSyncFailuresAtError(): void {
		$exception = new ServiceException('IMAP error');
		$this->mockFailingSync($exception);
		$logger = $this->serviceMock->getParameter('logger');
		$logger->expects(self::once())
			->method('error')
			->with('Cron mail sync failed for account {accountId}', [
				'accountId' => 123,
				'exception' => $exception,
			]);
		$logger->expects(self::never())
			->method('info');

		$this->job->start($this->createMock(JobList::class));
	}

	public function testDisabledJob(): void {
		$config = $this->createMock(IConfig::class);

		$config->expects(self::once())
			->method('getSystemValueInt')
			->with('app.mail.background-sync-interval')
			->willReturn(-1);

		$serviceMock = $this->createServiceMock(SyncJob::class, [
			'config' => $config,
		]);

		$serviceMock->getParameter('accountService')
			->expects(self::never())
			->method('findById');

		$serviceMock->getService()->start($this->createMock(JobList::class));
	}

	public function testInactiveAccountUsesSixHourIntervalBeforeRun(): void {
		$mailAccount = new MailAccount();
		$mailAccount->setInboundPassword('secret');
		$account = $this->createMock(Account::class);
		$account->method('getUserId')->willReturn('user123');
		$account->method('getMailAccount')->willReturn($mailAccount);
		$this->serviceMock->getParameter('accountService')
			->expects(self::once())
			->method('findById')
			->with(123)
			->willReturn($account);
		$this->serviceMock->getParameter('config')
			->expects(self::once())
			->method('getUserValue')
			->with('user123', Application::APP_ID, 'ui-heartbeat', 500001)
			->willReturn((string)(500000 - 4 * 24 * 3600));

		$this->job->setArgument([
			'accountId' => 123,
		]);

		self::assertSame(6 * 3600, $this->job->getInterval());
	}

	public function testActiveAccountUsesFifteenMinuteIntervalBeforeRun(): void {
		$mailAccount = new MailAccount();
		$mailAccount->setInboundPassword('secret');
		$account = $this->createMock(Account::class);
		$account->method('getUserId')->willReturn('user123');
		$account->method('getMailAccount')->willReturn($mailAccount);
		$this->serviceMock->getParameter('accountService')
			->expects(self::once())
			->method('findById')
			->with(123)
			->willReturn($account);
		$this->serviceMock->getParameter('config')
			->expects(self::once())
			->method('getUserValue')
			->with('user123', Application::APP_ID, 'ui-heartbeat', 500001)
			->willReturn((string)(500000 - 3600));

		$this->job->setArgument([
			'accountId' => 123,
		]);

		self::assertSame(15 * 60, $this->job->getInterval());
	}
}
