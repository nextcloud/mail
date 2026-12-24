<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\Service;

use ChristophWurst\Nextcloud\Testing\ServiceMockObject;
use ChristophWurst\Nextcloud\Testing\TestCase;
use Horde_Imap_Client_Exception;
use Horde_Imap_Client_Exception_ServerResponse;
use Horde_Imap_Client_Fetch_Results;
use Horde_Imap_Client_Interaction_Pipeline;
use Horde_Imap_Client_Interaction_Server;
use Horde_Imap_Client_Tokenize;
use OCA\Mail\Account;
use OCA\Mail\Db\MailAccount;
use OCA\Mail\Db\Message;
use OCA\Mail\Exception\ServiceException;
use OCA\Mail\Service\SnoozeService;
use RuntimeException;

final class SnoozeServiceTest extends TestCase {
	private ServiceMockObject $serviceMock;
	private SnoozeService $service;

	protected function setUp(): void {
		parent::setUp();

		$this->serviceMock = $this->createServiceMock(SnoozeService::class);
		$this->service = $this->serviceMock->getService();

		$message = new Message();
		$message->setMailboxId(10);
		$message->setUid(100);
		$this->serviceMock->getParameter('accountMapper')->method('getAllAccounts')
			->willReturn([$this->createAccount(1), $this->createAccount(2)]);
		$this->serviceMock->getParameter('messageMapper')->method('findMessagesToUnSnooze')
			->willReturn([$message]);
	}

	public function testReleasesTheClientsOfEachAccountAfterWakingItsMessages(): void {
		$calls = [];
		$this->serviceMock->getParameter('mailManager')->method('moveMessage')
			->willReturnCallback(static function (Account $account) use (&$calls): int {
				$calls[] = 'move ' . $account->getId();
				if ($account->getId() === 1) {
					throw new ServiceException('Authentication failed.');
				}
				return 1;
			});
		$this->serviceMock->getParameter('protocolFactory')->method('releaseClients')
			->willReturnCallback(static function (Account $account) use (&$calls): void {
				$calls[] = 'release ' . $account->getId();
			});

		$this->service->wakeMessages();

		$this->assertSame(['move 1', 'release 1', 'move 2', 'release 2'], $calls);
	}

	public function testWakesAMessageWhoseUnreadFlagTheServerRejects(): void {
		$this->serviceMock->getParameter('mailManager')->method('flagMessages')
			->willThrowException(new ServiceException('store rejected', 0, new Horde_Imap_Client_Exception_ServerResponse(
				'IMAP error reported by server.',
				0,
				Horde_Imap_Client_Interaction_Server::create(new Horde_Imap_Client_Tokenize('1 NO [CANNOT] Flag not allowed')),
				new Horde_Imap_Client_Interaction_Pipeline(new Horde_Imap_Client_Fetch_Results()),
			)));
		$this->serviceMock->getParameter('mailManager')->expects($this->exactly(2))
			->method('moveMessage');
		$this->serviceMock->getParameter('messageSnoozeMapper')->expects($this->exactly(2))
			->method('deleteByMailboxIdAndUid')
			->with(10, 100);

		$this->service->wakeMessages();
	}

	public function testDoesNotWakeAMessageWhenTheServerIsUnreachable(): void {
		$this->serviceMock->getParameter('mailManager')->method('flagMessages')
			->willThrowException(new ServiceException(
				'Could not set message flag on remote IMAP server: Error connecting to mail server.',
				0,
				new Horde_Imap_Client_Exception('Error connecting to mail server.', Horde_Imap_Client_Exception::SERVER_CONNECT),
			));
		$this->serviceMock->getParameter('mailManager')->expects($this->never())
			->method('moveMessage');
		$this->serviceMock->getParameter('messageSnoozeMapper')->expects($this->never())
			->method('deleteByMailboxIdAndUid');
		$this->serviceMock->getParameter('logger')->expects($this->exactly(2))
			->method('error');

		$this->service->wakeMessages();
	}

	public function testReleasesTheClientsAfterAnUnexpectedError(): void {
		$this->serviceMock->getParameter('mailManager')->method('moveMessage')
			->willThrowException(new RuntimeException());
		$this->serviceMock->getParameter('protocolFactory')->expects($this->once())
			->method('releaseClients')
			->with(new Account($this->createAccount(1)));
		$this->expectException(RuntimeException::class);

		$this->service->wakeMessages();
	}

	private function createAccount(int $id): MailAccount {
		$account = new MailAccount();
		$account->setId($id);
		$account->setSnoozeMailboxId(10);
		return $account;
	}
}
