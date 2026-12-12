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
use OCA\Mail\Db\MailAccount;
use OCA\Mail\Db\Mailbox;
use OCA\Mail\Exception\CouldNotConnectException;
use OCA\Mail\Exception\MailboxLockedException;
use OCA\Mail\Exception\ServiceException;
use OCP\IUser;
use ReflectionMethod;

final class RepairSyncJobTest extends TestCase {
	private ServiceMockObject $serviceMock;
	private RepairSyncJob $job;

	protected function setUp(): void {
		parent::setUp();

		$this->serviceMock = $this->createServiceMock(RepairSyncJob::class);
		$this->job = $this->serviceMock->getService();
		$this->job->setArgument([
			'accountId' => 123,
		]);
	}

	private function mockAccount(): void {
		$mailAccount = new MailAccount();
		$mailAccount->setId(123);
		$mailAccount->setUserId('user123');
		$mailAccount->setInboundPassword('password');
		$this->serviceMock->getParameter('accountService')
			->method('findById')
			->with(123)
			->willReturn(new Account($mailAccount));
		$this->serviceMock->getParameter('userManager')
			->method('get')
			->willReturn($this->createConfiguredMock(IUser::class, [
				'isEnabled' => true,
			]));
	}

	private function mockMailboxes(int ...$ids): void {
		$mailboxes = array_map(static function (int $id): Mailbox {
			$mailbox = new Mailbox();
			$mailbox->setId($id);
			return $mailbox;
		}, $ids);
		$this->serviceMock->getParameter('mailboxMapper')
			->method('findAll')
			->willReturn($mailboxes);
	}

	private function runJob(): void {
		(new ReflectionMethod(RepairSyncJob::class, 'run'))->invoke($this->job, ['accountId' => 123]);
	}

	public function testRepairsAllMailboxesAndDispatchesTheSyncEvent(): void {
		$this->mockAccount();
		$this->mockMailboxes(1, 2);
		$this->serviceMock->getParameter('syncService')
			->expects(self::exactly(2))
			->method('repairSync');
		$this->serviceMock->getParameter('dispatcher')
			->expects(self::once())
			->method('dispatchTyped');
		$this->serviceMock->getParameter('logger')
			->expects(self::never())
			->method('info');

		$this->runJob();
	}

	public static function connectionFailureProvider(): array {
		return [
			'unreachable server' => [
				Horde_Imap_Client_Exception::SERVER_CONNECT,
				'Error connecting to mail server.',
			],
			'failed login' => [
				Horde_Imap_Client_Exception::LOGIN_AUTHENTICATIONFAILED,
				'Authentication failed.',
			],
		];
	}

	/**
	 * @dataProvider connectionFailureProvider
	 */
	public function testLogsConnectionFailureOfTheRepairAtInfo(int $code, string $message): void {
		$this->mockAccount();
		$this->mockMailboxes(1, 2);
		$exception = new CouldNotConnectException(
			new Horde_Imap_Client_Exception($message, $code),
			'IMAP',
			'imap.example.com',
			993,
		);
		$this->serviceMock->getParameter('syncService')
			->expects(self::once())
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

		$this->runJob();
	}

	public function testOtherServiceFailuresStillPropagate(): void {
		$this->mockAccount();
		$this->mockMailboxes(1);
		$this->serviceMock->getParameter('syncService')
			->method('repairSync')
			->willThrowException(new ServiceException('Repair sync failed for 123:INBOX: Something broke'));
		$this->serviceMock->getParameter('logger')
			->expects(self::never())
			->method('info');

		$this->expectException(ServiceException::class);
		$this->runJob();
	}

	public function testLockedMailboxStillPropagates(): void {
		$this->mockAccount();
		$mailbox = new Mailbox();
		$mailbox->setId(1);
		$this->mockMailboxes(1);
		$this->serviceMock->getParameter('syncService')
			->method('repairSync')
			->willThrowException(MailboxLockedException::from($mailbox));
		$this->serviceMock->getParameter('logger')
			->expects(self::never())
			->method('info');

		$this->expectException(MailboxLockedException::class);
		$this->runJob();
	}
}
