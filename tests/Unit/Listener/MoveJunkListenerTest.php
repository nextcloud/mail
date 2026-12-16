<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2023 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Unit\Listener;

use ChristophWurst\Nextcloud\Testing\TestCase;
use OCA\Mail\Account;
use OCA\Mail\Db\MailAccount;
use OCA\Mail\Db\Mailbox;
use OCA\Mail\Db\MailboxMapper;
use OCA\Mail\Db\Message;
use OCA\Mail\Events\MessageFlaggedEvent;
use OCA\Mail\Exception\ClientException;
use OCA\Mail\Exception\ServiceException;
use OCA\Mail\Listener\MoveJunkListener;
use OCA\Mail\Service\MailManager;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;
use Psr\Log\Test\TestLogger;

final class MoveJunkListenerTest extends TestCase {
	private MailManager&MockObject $mailManager;
	private MailboxMapper&MockObject $mailboxMapper;
	private LoggerInterface $logger;
	private MoveJunkListener $listener;

	protected function setUp(): void {
		parent::setUp();

		$this->mailManager = $this->createMock(MailManager::class);
		$this->mailboxMapper = $this->createMock(MailboxMapper::class);
		$this->logger = new TestLogger();

		$this->mailManager->method('getMessageIdForUid')
			->willReturn(1);
		$this->mailManager->method('getMessage')
			->willReturn(new Message());
		$this->mailboxMapper->method('findSpecialUseMailbox')
			->willReturn(new Mailbox());

		$this->listener = new MoveJunkListener(
			$this->mailManager,
			$this->mailboxMapper,
			$this->logger
		);
	}

	public function testIgnoreOtherFlags(): void {
		$event = $this->createMock(MessageFlaggedEvent::class);
		$event->method('getFlag')
			->willReturn('test');

		$event->expects($this->never())
			->method('getAccount');

		$this->listener->handle($event);
	}

	public function testMoveJunkDisabled(): void {
		$mailAccount = new MailAccount();
		$account = new Account($mailAccount);

		$event = $this->createMock(MessageFlaggedEvent::class);
		$event->method('getFlag')
			->willReturn('$junk');
		$event->method('getAccount')
			->willReturn($account);

		$event->expects($this->never())
			->method('getMailbox');

		$this->listener->handle($event);
	}

	public function testMoveJunkMailboxNotFound(): void {
		$mailAccount = new MailAccount();
		$mailAccount->setJunkMailboxId(200);
		$mailAccount->setUserId('bob');
		$account = new Account($mailAccount);

		$mailbox = new Mailbox();
		$mailbox->setId(100);

		$this->mailManager->method('getMailbox')
			->willThrowException(new ClientException('Computer says no'));

		$message = new Message();
		$message->setUid(100);
		$event = new MessageFlaggedEvent(
			$account,
			$mailbox,
			$message,
			'$junk',
			true
		);

		$this->listener->handle($event);

		$this->assertCount(1, $this->logger->records);
	}

	public function testMoveJunkAlreadyInJunk(): void {
		$mailAccount = new MailAccount();
		$mailAccount->setJunkMailboxId(200);
		$mailAccount->setUserId('bob');
		$account = new Account($mailAccount);

		$mailbox = new Mailbox();
		$mailbox->setId(200);

		$this->mailManager->expects($this->never())
			->method('moveMessage');

		$message = new Message();
		$message->setUid(100);
		$event = new MessageFlaggedEvent(
			$account,
			$mailbox,
			$message,
			'$junk',
			true
		);

		$this->listener->handle($event);
	}

	public function testMoveJunkFailed(): void {
		$mailAccount = new MailAccount();
		$mailAccount->setJunkMailboxId(200);
		$mailAccount->setUserId('bob');
		$account = new Account($mailAccount);

		$mailbox = new Mailbox();
		$mailbox->setId(100);
		$mailbox->setName('INBOX');

		$junkMailbox = new Mailbox();
		$junkMailbox->setId(200);
		$junkMailbox->setName('Junk');

		$this->mailManager->method('getMailbox')
			->willReturn($junkMailbox);

		$this->mailManager->method('moveMessage')
			->willThrowException(new ServiceException('Computer says no'));

		$message = new Message();
		$message->setUid(100);
		$event = new MessageFlaggedEvent(
			$account,
			$mailbox,
			$message,
			'$junk',
			true
		);

		$this->listener->handle($event);

		$this->assertCount(1, $this->logger->records);
	}

	public function testMoveJunkAlreadyInInbox(): void {
		$mailAccount = new MailAccount();
		$mailAccount->setJunkMailboxId(200);
		$mailAccount->setUserId('bob');
		$account = new Account($mailAccount);

		$mailbox = new Mailbox();
		$mailbox->setId(100);
		$mailbox->setName('INBOX');

		$this->mailManager->expects($this->never())
			->method('moveMessage');

		$message = new Message();
		$message->setUid(100);
		$event = new MessageFlaggedEvent(
			$account,
			$mailbox,
			$message,
			'$junk',
			false
		);

		$this->listener->handle($event);
	}

	public function testMoveJunkToInboxFailed(): void {
		$mailAccount = new MailAccount();
		$mailAccount->setJunkMailboxId(200);
		$mailAccount->setUserId('bob');
		$account = new Account($mailAccount);

		$mailbox = new Mailbox();
		$mailbox->setId(200);
		$mailbox->setName('Junk');

		$junkMailbox = new Mailbox();
		$junkMailbox->setId(200);
		$junkMailbox->setName('Junk');

		$this->mailManager->method('getMailbox')
			->willReturn($junkMailbox);

		$this->mailManager->method('moveMessage')
			->willThrowException(new ServiceException('Computer says no'));

		$message = new Message();
		$message->setUid(100);
		$event = new MessageFlaggedEvent(
			$account,
			$mailbox,
			$message,
			'$junk',
			false
		);

		$this->listener->handle($event);

		$this->assertCount(1, $this->logger->records);
	}
}
