<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2019 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\Listener;

use ChristophWurst\Nextcloud\Testing\TestCase;
use OCA\Mail\Account;
use OCA\Mail\Contracts\IMessageConnector;
use OCA\Mail\Db\MailAccount;
use OCA\Mail\Db\Mailbox;
use OCA\Mail\Db\MailboxMapper;
use OCA\Mail\Db\Message;
use OCA\Mail\Db\MessageMapper;
use OCA\Mail\Events\DraftMessageCreatedEvent;
use OCA\Mail\Events\DraftSavedEvent;
use OCA\Mail\Events\MessageDeletedEvent;
use OCA\Mail\Exception\ServiceException;
use OCA\Mail\Listener\DeleteDraftListener;
use OCA\Mail\Model\NewMessageData;
use OCA\Mail\Protocol\ProtocolFactory;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\EventDispatcher\IEventListener;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;

final class DeleteDraftListenerTest extends TestCase {
	/** @var ProtocolFactory|MockObject */
	private $protocolFactory;

	/** @var MailboxMapper|MockObject */
	private $mailboxMapper;

	private MessageMapper&MockObject $messageMapper;

	/** @var LoggerInterface|MockObject */
	private $logger;

	/** @var IEventDispatcher|MockObject */
	private $eventDispatcher;

	/** @var IEventListener */
	private $listener;

	protected function setUp(): void {
		parent::setUp();

		$this->protocolFactory = $this->createMock(ProtocolFactory::class);
		$this->mailboxMapper = $this->createMock(MailboxMapper::class);
		$this->messageMapper = $this->createMock(MessageMapper::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->eventDispatcher = $this->createMock(IEventDispatcher::class);

		$this->listener = new DeleteDraftListener(
			$this->protocolFactory,
			$this->mailboxMapper,
			$this->messageMapper,
			$this->logger,
			$this->eventDispatcher
		);
	}

	public function testHandleUnrelated(): void {
		$event = new Event();

		$this->listener->handle($event);

		$this->addToAssertionCount(1);
	}

	public function testHandleDraftSavedEventNoUid(): void {
		/** @var Account|MockObject $account */
		$account = $this->createStub(Account::class);
		/** @var NewMessageData|MockObject $newMessageData */
		$newMessageData = $this->createStub(NewMessageData::class);
		$event = new DraftSavedEvent(
			$account,
			$newMessageData,
			null
		);
		$this->protocolFactory->expects($this->never())
			->method('messageConnector');
		$this->logger->expects($this->never())
			->method('error');
		$this->eventDispatcher->expects($this->never())
			->method('dispatchTyped');

		$this->listener->handle($event);
	}

	public function testHandleDraftSavedEventNoDraftMailboxSet(): void {
		/** @var Account|MockObject $account */
		$account = $this->createMock(Account::class);
		$mailAccount = new MailAccount();
		$account->method('getMailAccount')->willReturn($mailAccount);
		/** @var NewMessageData|MockObject $newMessageData */
		$newMessageData = $this->createStub(NewMessageData::class);
		$draft = new Message();
		$uid = 123;
		$draft->setUid($uid);
		$event = new DraftSavedEvent(
			$account,
			$newMessageData,
			$draft
		);
		$this->mailboxMapper->expects($this->never())
			->method('findById');
		$this->protocolFactory->expects($this->never())
			->method('messageConnector');
		$this->logger->expects($this->once())->method('warning');

		$this->listener->handle($event);
	}

	public function testHandleDraftSavedEventDraftMailboxNotFound(): void {
		/** @var Account|MockObject $account */
		$account = $this->createMock(Account::class);
		$mailAccount = new MailAccount();
		$mailAccount->setDraftsMailboxId(123);
		$account->method('getMailAccount')->willReturn($mailAccount);
		/** @var NewMessageData|MockObject $newMessageData */
		$newMessageData = $this->createStub(NewMessageData::class);
		$draft = new Message();
		$uid = 123;
		$draft->setUid($uid);
		$event = new DraftSavedEvent(
			$account,
			$newMessageData,
			$draft
		);
		$this->mailboxMapper->expects($this->once())
			->method('findById')
			->with(123)
			->willThrowException(new DoesNotExistException(''));
		$this->protocolFactory->expects($this->never())
			->method('messageConnector');
		$this->logger->expects($this->once())->method('warning');

		$this->listener->handle($event);
	}

	public function testHandleDraftSavedEventDeletesDraftViaMessageConnector(): void {
		/** @var Account|MockObject $account */
		$account = $this->createMock(Account::class);
		$mailAccount = new MailAccount();
		$mailAccount->setDraftsMailboxId(123);
		$account->method('getMailAccount')->willReturn($mailAccount);
		/** @var NewMessageData|MockObject $newMessageData */
		$newMessageData = $this->createStub(NewMessageData::class);
		$draft = new Message();
		$uid = 123;
		$draft->setUid($uid);
		$event = new DraftSavedEvent(
			$account,
			$newMessageData,
			$draft
		);
		$mailbox = new Mailbox();
		$mailbox->setName('Drafts');
		$this->mailboxMapper->expects($this->once())
			->method('findById')
			->with(123)
			->willReturn($mailbox);

		/** @var IMessageConnector|MockObject $messageConnector */
		$messageConnector = $this->createMock(IMessageConnector::class);
		$this->protocolFactory->expects($this->once())
			->method('messageConnector')
			->with($account)
			->willReturn($messageConnector);
		$messageConnector->expects($this->once())
			->method('deleteMessages')
			->with($account, $mailbox, $draft)
			->willReturn([$draft]);
		$this->messageMapper->expects($this->once())
			->method('deleteByUid')
			->with($mailbox, $uid);

		$this->eventDispatcher->expects($this->once())
			->method('dispatchTyped')
			->with($this->callback(static fn (MessageDeletedEvent $deletedEvent): bool => $deletedEvent->getAccount() === $account
					&& $deletedEvent->getMailbox() === $mailbox
					&& $deletedEvent->getUid() === $uid));

		$this->listener->handle($event);
	}

	private function prepareDraftDeletion(): array {
		$mailAccount = new MailAccount();
		$mailAccount->setDraftsMailboxId(123);
		$account = new Account($mailAccount);
		$draft = new Message();
		$draft->setUid(123);
		$event = new DraftSavedEvent($account, $this->createStub(NewMessageData::class), $draft);
		$this->mailboxMapper->method('findById')
			->willReturn(new Mailbox());
		$messageConnector = $this->createMock(IMessageConnector::class);
		$this->protocolFactory->method('messageConnector')
			->willReturn($messageConnector);

		return [$event, $messageConnector];
	}

	public function testHandleDraftSavedEventDeleteFails(): void {
		[$event, $messageConnector] = $this->prepareDraftDeletion();
		$messageConnector->expects($this->once())
			->method('deleteMessages')
			->willThrowException(new ServiceException('Could not expunge'));
		$this->logger->expects($this->once())
			->method('error');
		$this->messageMapper->expects($this->never())
			->method('deleteByUid');
		$this->eventDispatcher->expects($this->never())
			->method('dispatchTyped');

		$this->listener->handle($event);
	}

	public function testHandleDraftSavedEventDraftNotDeleted(): void {
		[$event, $messageConnector] = $this->prepareDraftDeletion();
		$messageConnector->expects($this->once())
			->method('deleteMessages')
			->willReturn([]);
		$this->messageMapper->expects($this->never())
			->method('deleteByUid');
		$this->eventDispatcher->expects($this->never())
			->method('dispatchTyped');

		$this->listener->handle($event);
	}

	public function testHandleDraftMessageCreatedEventDeletesDraftInItsOwnMailbox(): void {
		$mailAccount = new MailAccount();
		$mailAccount->setId(1);
		$mailAccount->setDraftsMailboxId(123);
		$account = new Account($mailAccount);
		$draft = new Message();
		$draft->setMailboxId(456);
		$draft->setUid(7);
		$mailbox = new Mailbox();
		$mailbox->setId(456);
		$mailbox->setAccountId(1);
		$mailbox->setName('INBOX');
		$this->mailboxMapper->expects($this->once())
			->method('findById')
			->with(456)
			->willReturn($mailbox);
		$messageConnector = $this->createMock(IMessageConnector::class);
		$this->protocolFactory->method('messageConnector')
			->willReturn($messageConnector);
		$messageConnector->expects($this->once())
			->method('deleteMessages')
			->with($account, $mailbox, $draft)
			->willReturn([$draft]);
		$this->messageMapper->expects($this->once())
			->method('deleteByUid')
			->with($mailbox, 7);
		$this->eventDispatcher->expects($this->once())
			->method('dispatchTyped')
			->with($this->callback(static fn (MessageDeletedEvent $deletedEvent): bool => $deletedEvent->getMailbox() === $mailbox
					&& $deletedEvent->getUid() === 7));

		$this->listener->handle(new DraftMessageCreatedEvent($account, $draft));
	}

	public function testHandleDraftMessageCreatedEventDraftOfAnotherAccount(): void {
		$mailAccount = new MailAccount();
		$mailAccount->setId(1);
		$mailAccount->setDraftsMailboxId(123);
		$account = new Account($mailAccount);
		$draft = new Message();
		$draft->setMailboxId(456);
		$draft->setUid(7);
		$mailbox = new Mailbox();
		$mailbox->setId(456);
		$mailbox->setAccountId(2);
		$this->mailboxMapper->expects($this->once())
			->method('findById')
			->with(456)
			->willReturn($mailbox);
		$this->protocolFactory->expects($this->never())
			->method('messageConnector');
		$this->logger->expects($this->once())
			->method('warning');

		$this->listener->handle(new DraftMessageCreatedEvent($account, $draft));
	}

	public function testHandleMessageSentEventNoUid(): void {
		/** @var Account|MockObject $account */
		$account = $this->createStub(Account::class);
		/** @var NewMessageData|MockObject $newMessageData */
		$newMessageData = $this->createStub(NewMessageData::class);
		$event = new DraftSavedEvent(
			$account,
			$newMessageData,
			null
		);
		$this->protocolFactory->expects($this->never())
			->method('messageConnector');
		$this->logger->expects($this->never())
			->method('error');
		$this->eventDispatcher->expects($this->never())
			->method('dispatchTyped');

		$this->listener->handle($event);
	}
}
