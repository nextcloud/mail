<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\BackgroundJob;

use ChristophWurst\Nextcloud\Testing\ServiceMockObject;
use ChristophWurst\Nextcloud\Testing\TestCase;
use Horde_Imap_Client_Exception;
use OCA\Mail\Account;
use OCA\Mail\BackgroundJob\RepairSyncJob;
use OCA\Mail\Contracts\IMailboxConnector;
use OCA\Mail\Db\MailAccount;
use OCA\Mail\Db\Mailbox;
use OCA\Mail\Exception\CouldNotConnectException;
use OCA\Mail\Exception\MailboxLockedException;
use OCA\Mail\Exception\ServiceException;
use OCP\BackgroundJob\IJobList;
use OCP\IUser;
use ReflectionMethod;

final class RepairSyncJobTest extends TestCase {
	private ServiceMockObject $serviceMock;
	private RepairSyncJob $job;

	protected function setUp(): void {
		parent::setUp();

		$this->serviceMock = $this->createServiceMock(RepairSyncJob::class);
		$this->job = $this->serviceMock->getService();
		$this->serviceMock->getParameter('time')
			->method('getTime')
			->willReturn(10_000_000);
		$this->job->setArgument([
			'accountId' => 123,
		]);
	}

	private function mockAccount(string $protocol): Account {
		$mailAccount = new MailAccount();
		$mailAccount->setId(123);
		$mailAccount->setUserId('user123');
		$mailAccount->setProtocol($protocol);
		$mailAccount->setInboundPassword('password');
		$account = new Account($mailAccount);
		$this->serviceMock->getParameter('accountService')
			->method('findById')
			->with(123)
			->willReturn($account);
		$this->serviceMock->getParameter('userManager')
			->method('get')
			->willReturn($this->createConfiguredMock(IUser::class, [
				'isEnabled' => true,
			]));
		return $account;
	}

	public function testReleasesClientsAfterRepair(): void {
		$account = $this->mockAccount(MailAccount::PROTOCOL_IMAP);
		$protocolFactory = $this->serviceMock->getParameter('protocolFactory');
		$protocolFactory->method('mailboxConnector')
			->willReturn($this->createMock(IMailboxConnector::class));
		$this->serviceMock->getParameter('mailboxMapper')
			->method('findAll')
			->willReturn([]);
		$this->serviceMock->getParameter('dispatcher')
			->expects(self::once())
			->method('dispatchTyped');
		$protocolFactory->expects(self::once())
			->method('releaseClients')
			->with($account);

		$this->job->start($this->createMock(IJobList::class));
	}

	public function testReleasesClientsWhenMailboxSyncFails(): void {
		$account = $this->mockAccount(MailAccount::PROTOCOL_IMAP);
		$mailboxConnector = $this->createMock(IMailboxConnector::class);
		$mailboxConnector->method('syncAll')
			->willThrowException(new ServiceException('Could not connect to IMAP'));
		$protocolFactory = $this->serviceMock->getParameter('protocolFactory');
		$protocolFactory->method('mailboxConnector')
			->willReturn($mailboxConnector);
		$this->serviceMock->getParameter('dispatcher')
			->expects(self::never())
			->method('dispatchTyped');
		$protocolFactory->expects(self::once())
			->method('releaseClients')
			->with($account);

		$this->job->start($this->createMock(IJobList::class));
	}

	public function testLogsUnreachableServerAtInfo(): void {
		$this->assertConnectionFailureLoggedAtInfo(
			Horde_Imap_Client_Exception::SERVER_CONNECT,
			'Error connecting to mail server.',
		);
	}

	public function testLogsFailedLoginAtInfo(): void {
		$this->assertConnectionFailureLoggedAtInfo(
			Horde_Imap_Client_Exception::LOGIN_AUTHENTICATIONFAILED,
			'Authentication failed.',
		);
	}

	private function assertConnectionFailureLoggedAtInfo(int $code, string $message): void {
		$account = $this->mockAccount(MailAccount::PROTOCOL_IMAP);
		$exception = new CouldNotConnectException(
			new Horde_Imap_Client_Exception($message, $code),
			'IMAP',
			'imap.example.com',
			993,
		);
		$mailboxConnector = $this->createMock(IMailboxConnector::class);
		$mailboxConnector->method('syncAll')
			->willThrowException($exception);
		$protocolFactory = $this->serviceMock->getParameter('protocolFactory');
		$protocolFactory->method('mailboxConnector')
			->willReturn($mailboxConnector);
		$logger = $this->serviceMock->getParameter('logger');
		$logger->expects(self::once())
			->method('info')
			->with(
				'Repair sync could not reach or log in to the mail server of account {accountId}',
				['accountId' => 123, 'exception' => $exception],
			);
		$logger->expects(self::never())
			->method('error');
		$this->serviceMock->getParameter('dispatcher')
			->expects(self::never())
			->method('dispatchTyped');
		$protocolFactory->expects(self::once())
			->method('releaseClients')
			->with($account);

		$this->job->start($this->createMock(IJobList::class));
	}

	public function testLogsUnreachableServerDuringRepairAtInfo(): void {
		$account = $this->mockAccount(MailAccount::PROTOCOL_IMAP);
		$exception = new CouldNotConnectException(
			new Horde_Imap_Client_Exception('Error connecting to mail server.', Horde_Imap_Client_Exception::SERVER_CONNECT),
			'IMAP',
			'imap.example.com',
			993,
		);
		$protocolFactory = $this->serviceMock->getParameter('protocolFactory');
		$protocolFactory->method('mailboxConnector')
			->willReturn($this->createMock(IMailboxConnector::class));
		$mailbox = new Mailbox();
		$mailbox->setId(1);
		$this->serviceMock->getParameter('mailboxMapper')
			->method('findAll')
			->willReturn([$mailbox]);
		$this->serviceMock->getParameter('syncService')
			->method('repairSync')
			->willThrowException($exception);
		$logger = $this->serviceMock->getParameter('logger');
		$logger->expects(self::once())
			->method('info')
			->with(
				'Repair sync could not reach or log in to the mail server of account {accountId}',
				['accountId' => 123, 'exception' => $exception],
			);
		$logger->expects(self::never())
			->method('error');
		$this->serviceMock->getParameter('dispatcher')
			->expects(self::never())
			->method('dispatchTyped');
		$protocolFactory->expects(self::once())
			->method('releaseClients')
			->with($account);

		$this->job->start($this->createMock(IJobList::class));
	}

	public function testOtherServiceFailuresStillPropagate(): void {
		$account = $this->mockAccount(MailAccount::PROTOCOL_IMAP);
		$mailboxConnector = $this->createMock(IMailboxConnector::class);
		$mailboxConnector->method('syncAll')
			->willThrowException(new ServiceException('IMAP error synchronizing account 123'));
		$protocolFactory = $this->serviceMock->getParameter('protocolFactory');
		$protocolFactory->method('mailboxConnector')
			->willReturn($mailboxConnector);
		$this->serviceMock->getParameter('logger')
			->expects(self::never())
			->method('info');
		$protocolFactory->expects(self::once())
			->method('releaseClients')
			->with($account);

		$this->expectException(ServiceException::class);
		(new ReflectionMethod(RepairSyncJob::class, 'run'))->invoke($this->job, ['accountId' => 123]);
	}

	public function testLockedMailboxStillPropagates(): void {
		$account = $this->mockAccount(MailAccount::PROTOCOL_IMAP);
		$mailbox = new Mailbox();
		$mailbox->setId(1);
		$protocolFactory = $this->serviceMock->getParameter('protocolFactory');
		$protocolFactory->method('mailboxConnector')
			->willReturn($this->createMock(IMailboxConnector::class));
		$this->serviceMock->getParameter('mailboxMapper')
			->method('findAll')
			->willReturn([$mailbox]);
		$this->serviceMock->getParameter('syncService')
			->method('repairSync')
			->willThrowException(MailboxLockedException::from($mailbox));
		$this->serviceMock->getParameter('logger')
			->expects(self::never())
			->method('info');
		$protocolFactory->expects(self::once())
			->method('releaseClients')
			->with($account);

		$this->expectException(MailboxLockedException::class);
		(new ReflectionMethod(RepairSyncJob::class, 'run'))->invoke($this->job, ['accountId' => 123]);
	}

	public function testSkipsJmapAccount(): void {
		$this->mockAccount(MailAccount::PROTOCOL_JMAP);
		$protocolFactory = $this->serviceMock->getParameter('protocolFactory');
		$protocolFactory->expects(self::never())
			->method('mailboxConnector');
		$protocolFactory->expects(self::never())
			->method('releaseClients');

		$this->job->start($this->createMock(IJobList::class));
	}
}
