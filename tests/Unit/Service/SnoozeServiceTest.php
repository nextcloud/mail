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
use OCA\Mail\Db\MailAccount;
use OCA\Mail\Db\Mailbox;
use OCA\Mail\Db\Message;
use OCA\Mail\Exception\ServiceException;
use OCA\Mail\Service\SnoozeService;

final class SnoozeServiceTest extends TestCase {
	private ServiceMockObject $serviceMock;
	private SnoozeService $service;

	protected function setUp(): void {
		parent::setUp();

		$this->serviceMock = $this->createServiceMock(SnoozeService::class);
		$this->service = $this->serviceMock->getService();

		$account = new MailAccount();
		$account->setId(1);
		$account->setSnoozeMailboxId(10);
		$snoozeMailbox = new Mailbox();
		$snoozeMailbox->setName('Snoozed');
		$message = new Message();
		$message->setMailboxId(10);
		$message->setUid(100);
		$this->serviceMock->getParameter('accountMapper')->method('getAllAccounts')
			->willReturn([$account]);
		$this->serviceMock->getParameter('mailboxMapper')->method('findById')
			->willReturn($snoozeMailbox);
		$this->serviceMock->getParameter('messageMapper')->method('findMessagesToUnSnooze')
			->willReturn([$message]);
	}

	public function testWakesAMessageWhoseUnreadFlagTheServerRejects(): void {
		$this->serviceMock->getParameter('mailManager')->method('flagMessage')
			->willThrowException(new ServiceException('store rejected', 0, new Horde_Imap_Client_Exception('store rejected')));
		$this->serviceMock->getParameter('mailManager')->expects($this->once())
			->method('moveMessage');
		$this->serviceMock->getParameter('messageSnoozeMapper')->expects($this->once())
			->method('deleteByMailboxIdAndUid')
			->with(10, 100);

		$this->service->wakeMessages();
	}
}
