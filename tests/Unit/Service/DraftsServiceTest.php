<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2022 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\Service;

use ChristophWurst\Nextcloud\Testing\TestCase;
use OCA\Mail\Account;
use OCA\Mail\Contracts\ITransmissionConnector;
use OCA\Mail\Db\LocalAttachment;
use OCA\Mail\Db\LocalMessage;
use OCA\Mail\Db\LocalMessageMapper;
use OCA\Mail\Db\MailAccount;
use OCA\Mail\Db\Mailbox;
use OCA\Mail\Db\MailboxMapper;
use OCA\Mail\Db\Message;
use OCA\Mail\Db\Recipient;
use OCA\Mail\Exception\ClientException;
use OCA\Mail\Exception\ServiceException;
use OCA\Mail\Protocol\ProtocolFactory;
use OCA\Mail\Service\AccountService;
use OCA\Mail\Service\Attachment\AttachmentService;
use OCA\Mail\Service\DraftsService;
use OCA\Mail\Service\MailManager;
use OCA\Mail\Service\OutboxService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\DB\Exception;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;

final class DraftsServiceTest extends TestCase {
	private MailboxMapper&MockObject $mailboxMapper;

	private LocalMessageMapper&MockObject $mapper;

	/** @var OutboxService */
	private $draftsService;

	/** @var string */
	private $userId;

	private ITimeFactory&MockObject $time;

	private AttachmentService&MockObject $attachmentService;

	private ProtocolFactory&MockObject $protocolFactory;

	private MailManager&MockObject $mailManager;
	private AccountService&MockObject $accountService;

	private ITimeFactory&MockObject $timeFactory;

	private LoggerInterface&MockObject $logger;

	protected function setUp(): void {
		parent::setUp();

		$this->mailboxMapper = $this->createMock(MailboxMapper::class);
		$this->mapper = $this->createMock(LocalMessageMapper::class);
		$this->attachmentService = $this->createMock(AttachmentService::class);
		$this->protocolFactory = $this->createMock(ProtocolFactory::class);
		$this->mailManager = $this->createMock(MailManager::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->accountService = $this->createMock(AccountService::class);
		$this->timeFactory = $this->createMock(ITimeFactory::class);
		$this->draftsService = new DraftsService(
			$this->mapper,
			$this->attachmentService,
			$this->protocolFactory,
			$this->mailManager,
			$this->mailboxMapper,
			$this->logger,
			$this->accountService,
			$this->timeFactory
		);
		$this->userId = 'linus';
		$this->time = $this->createMock(ITimeFactory::class);
	}

	public function testGetMessage(): void {
		$message = new LocalMessage();
		$message->setAccountId(1);
		$message->setSendAt(null);
		$message->setUpdatedAt(123456);
		$message->setSubject('Test');
		$message->setBodyHtml('<p>message</p>');
		$message->setHtml(true);
		$message->setInReplyToMessageId('abcd');

		$this->mapper->expects(self::once())
			->method('findById')
			->with(1, $this->userId)
			->willReturn($message);

		$this->draftsService->getMessage(1, $this->userId);
	}

	public function testNoMessage(): void {
		$this->mapper->expects(self::once())
			->method('findById')
			->with(1, $this->userId)
			->willThrowException(new DoesNotExistException('Could not fetch any messages'));

		$this->expectException(DoesNotExistException::class);
		$this->draftsService->getMessage(1, $this->userId);
	}

	public function testDeleteMessage(): void {
		$message = new LocalMessage();
		$message->setId(10);
		$message->setAccountId(1);
		$message->setSendAt(null);
		$message->setSubject('Test');
		$message->setBodyHtml('<p>message</p>');
		$message->setHtml(true);
		$message->setInReplyToMessageId('abcd');

		$this->attachmentService->expects(self::once())
			->method('deleteLocalMessageAttachments')
			->with($this->userId, $message->getId());
		$this->mapper->expects(self::once())
			->method('deleteWithRecipients')
			->with($message);

		$this->draftsService->deleteMessage($this->userId, $message);
	}

	public function testSaveMessage(): void {
		$message = new LocalMessage();
		$message->setAccountId(1);
		$message->setSendAt(null);
		$message->setSubject('Test');
		$message->setBodyHtml('<p>message</p>');
		$message->setHtml(true);
		$message->setInReplyToMessageId('abcd');
		$message->setType(LocalMessage::TYPE_DRAFT);
		$to = [
			[
				'label' => 'Lewis',
				'email' => 'tent-living@startdewvalley.com',
				'type' => Recipient::TYPE_TO,
			]
		];
		$cc = [];
		$bcc = [];
		$attachments = [[]];
		$attachmentIds = [1];
		$rTo = Recipient::fromParams([
			'label' => 'Lewis',
			'email' => 'tent-living@startdewvalley.com',
			'type' => Recipient::TYPE_TO,
		]);
		$message2 = $message;
		$message2->setId(10);
		$account = $this->createConfiguredMock(Account::class, [
			'getUserId' => $this->userId
		]);

		$this->mapper->expects(self::once())
			->method('saveWithRecipients')
			->with($message, [$rTo], $cc, $bcc)
			->willReturn($message2);
		$this->attachmentService->expects(self::once())
			->method('handleAttachments')
			->with($account, $attachments)
			->willReturn($attachmentIds);
		$this->attachmentService->expects(self::once())
			->method('saveLocalMessageAttachments')
			->with($this->userId, 10, $attachmentIds);

		$this->draftsService->saveMessage($account, $message, $to, $cc, $bcc, $attachments);
	}

	public function testSaveMessageNoAttachments(): void {
		$message = new LocalMessage();
		$message->setAccountId(1);
		$message->setSendAt(null);
		$message->setSubject('Test');
		$message->setBodyHtml('<p>message</p>');
		$message->setHtml(true);
		$message->setInReplyToMessageId('abcd');
		$message->setType(LocalMessage::TYPE_DRAFT);
		$to = [
			[
				'label' => 'Lewis',
				'email' => 'tent-living@startdewvalley.com',
				'type' => Recipient::TYPE_TO,
			]
		];
		$cc = [];
		$bcc = [];
		$attachments = [];
		$rTo = Recipient::fromParams([
			'label' => 'Lewis',
			'email' => 'tent-living@startdewvalley.com',
			'type' => Recipient::TYPE_TO,
		]);
		$message2 = $message;
		$message2->setId(10);
		$account = $this->createConfiguredMock(Account::class, [
			'getUserId' => $this->userId
		]);

		$this->mapper->expects(self::once())
			->method('saveWithRecipients')
			->with($message, [$rTo], $cc, $bcc)
			->willReturn($message2);
		$this->attachmentService->expects(self::never())
			->method('handleAttachments');
		$this->attachmentService->expects(self::never())
			->method('saveLocalMessageAttachments');

		$result = $this->draftsService->saveMessage($account, $message, $to, $cc, $bcc, $attachments);
		$this->assertEquals($message2->getId(), $result->getId());
		$this->assertEmpty($result->getAttachments());
	}

	public function testUpdateMessage(): void {
		$message = new LocalMessage();
		$message->setId(10);
		$message->setAccountId(1);
		$message->setSendAt(null);
		$message->setSubject('Test');
		$message->setBodyHtml('<p>message</p>');
		$message->setHtml(true);
		$message->setInReplyToMessageId('abcd');
		$message->setType(LocalMessage::TYPE_DRAFT);
		$old = Recipient::fromParams([
			'label' => 'Pam',
			'email' => 'BuyMeAnAle@startdewvalley.com',
			'type' => Recipient::TYPE_TO,
		]);
		$message->setRecipients([$old]);
		$to = [
			[
				'label' => 'Linus',
				'email' => 'tent-living@startdewvalley.com',
				'type' => Recipient::TYPE_TO,
			]
		];
		$cc = [];
		$bcc = [];
		$attachments = [['type' => '']];
		$attachmentIds = [3];
		$rTo = Recipient::fromParams([
			'label' => 'Linus',
			'email' => 'tent-living@startdewvalley.com',
			'type' => Recipient::TYPE_TO,
		]);
		$message2 = $message;
		$message2->setRecipients([$rTo]);
		$account = $this->createConfiguredMock(Account::class, [
			'getUserId' => $this->userId
		]);

		$this->mapper->expects(self::once())
			->method('updateWithRecipients')
			->with($message, [$rTo], $cc, $bcc)
			->willReturn($message2);
		$this->attachmentService->expects(self::once())
			->method('handleAttachments')
			->with($account, $attachments)
			->willReturn($attachmentIds);
		$this->attachmentService->expects(self::once())
			->method('updateLocalMessageAttachments')
			->with($this->userId, $message2, $attachmentIds);

		$this->draftsService->updateMessage($account, $message, $to, $cc, $bcc, $attachments);
	}

	public function testConvertToOutboxMessage(): void {
		$message = new LocalMessage();
		$message->setId(10);
		$message->setAccountId(1);
		$message->setSendAt($this->time->getTime());
		$message->setSubject('Test');
		$message->setBodyHtml('<p>message</p>');
		$message->setHtml(true);
		$message->setInReplyToMessageId('abcd');
		$message->setType(LocalMessage::TYPE_OUTGOING);
		$old = Recipient::fromParams([
			'label' => 'Pam',
			'email' => 'BuyMeAnAle@startdewvalley.com',
			'type' => Recipient::TYPE_TO,
		]);
		$message->setRecipients([$old]);
		$to = [
			[
				'label' => 'Linus',
				'email' => 'tent-living@startdewvalley.com',
				'type' => Recipient::TYPE_TO,
			]
		];
		$cc = [];
		$bcc = [];
		$attachments = [['type' => '']];
		$attachmentIds = [3];
		$rTo = Recipient::fromParams([
			'label' => 'Linus',
			'email' => 'tent-living@startdewvalley.com',
			'type' => Recipient::TYPE_TO,
		]);
		$message2 = $message;
		$message2->setRecipients([$rTo]);
		$account = $this->createConfiguredMock(Account::class, [
			'getUserId' => $this->userId
		]);

		$this->mapper->expects(self::once())
			->method('updateWithRecipients')
			->with($message, [$rTo], $cc, $bcc)
			->willReturn($message2);
		$this->attachmentService->expects(self::once())
			->method('handleAttachments')
			->with($account, $attachments)
			->willReturn($attachmentIds);
		$this->attachmentService->expects(self::once())
			->method('updateLocalMessageAttachments')
			->with($this->userId, $message2, $attachmentIds);

		$this->draftsService->updateMessage($account, $message, $to, $cc, $bcc, $attachments);
	}

	public function testUpdateMessageNoAttachments(): void {
		$message = new LocalMessage();
		$message->setId(10);
		$message->setAccountId(1);
		$message->setSendAt(null);
		$message->setSubject('Test');
		$message->setBodyHtml('<p>message</p>');
		$message->setHtml(true);
		$message->setInReplyToMessageId('abcd');
		$message->setType(LocalMessage::TYPE_DRAFT);
		$old = Recipient::fromParams([
			'label' => 'Pam',
			'email' => 'BuyMeAnAle@startdewvalley.com',
			'type' => Recipient::TYPE_TO,
		]);
		$message->setRecipients([$old]);
		$to = [
			[
				'label' => 'Linus',
				'email' => 'tent-living@startdewvalley.com',
				'type' => Recipient::TYPE_TO,
			]
		];
		$cc = [];
		$bcc = [];
		$attachments = [];
		$rTo = Recipient::fromParams([
			'label' => 'Linus',
			'email' => 'tent-living@startdewvalley.com',
			'type' => Recipient::TYPE_TO,
		]);
		$message2 = $message;
		$message2->setRecipients([$rTo]);
		$account = $this->createConfiguredMock(Account::class, [
			'getUserId' => $this->userId
		]);
		$this->mapper->expects(self::once())
			->method('updateWithRecipients')
			->with($message, [$rTo], $cc, $bcc)
			->willReturn($message2);
		$this->attachmentService->expects(self::once())
			->method('updateLocalMessageAttachments')
			->with($this->userId, $message2, $attachments);
		$this->attachmentService->expects(self::never())
			->method('handleAttachments');
		$result = $this->draftsService->updateMessage($account, $message, $to, $cc, $bcc, $attachments);
		$this->assertEmpty($result->getAttachments());
	}

	public function testSaveMessageError(): void {
		$message = new LocalMessage();
		$message->setAccountId(1);
		$message->setSendAt($this->time->getTime());
		$message->setSubject('Test');
		$message->setBodyHtml('<p>message</p>');
		$message->setHtml(true);
		$message->setInReplyToMessageId('laskdjhsakjh33233928@startdewvalley.com');
		$message->setType(LocalMessage::TYPE_OUTGOING);
		$to = [
			[
				'label' => 'Gunther',
				'email' => 'museum@startdewvalley.com',
				'type' => Recipient::TYPE_TO,
			]
		];
		$rTo = Recipient::fromParams([
			'label' => 'Gunther',
			'email' => 'museum@startdewvalley.com',
			'type' => Recipient::TYPE_TO,
		]);
		$account = $this->createStub(Account::class);

		$this->mapper->expects(self::once())
			->method('saveWithRecipients')
			->with($message, [$rTo], [], [])
			->willThrowException(new Exception());
		$this->attachmentService->expects(self::never())
			->method('saveLocalMessageAttachments');
		$this->expectException(Exception::class);

		$this->draftsService->saveMessage($account, $message, $to, [], []);
	}

	public function testSendMessage(): void {
		$message = new LocalMessage();
		$message->setId(1);
		$recipient = new Recipient();
		$recipient->setEmail('museum@startdewvalley.com');
		$recipient->setLabel('Gunther');
		$recipient->setType(Recipient::TYPE_TO);
		$recipients = [$recipient];
		$attachment = new LocalAttachment();
		$attachment->setMimeType('image/png');
		$attachment->setFileName('SlimesInTheMines.png');
		$attachment->setCreatedAt($this->time->getTime());
		$attachments = [$attachment];
		$message->setRecipients($recipients);
		$message->setAttachments($attachments);
		$mailAccount = new MailAccount();
		$mailAccount->setUserId($this->userId);
		$mailAccount->setDraftsMailboxId(3);
		$account = new Account($mailAccount);
		$mailbox = new Mailbox();
		$connector = $this->createMock(ITransmissionConnector::class);

		$this->mailboxMapper->expects(self::once())
			->method('findById')
			->with(3)
			->willReturn($mailbox);
		$this->protocolFactory->expects(self::once())
			->method('transmissionConnector')
			->with($account)
			->willReturn($connector);
		$connector->expects(self::once())
			->method('saveMessage')
			->with($account, $mailbox, $message, ['$draft']);
		$this->attachmentService->expects(self::once())
			->method('deleteLocalMessageAttachments')
			->with($account->getUserId(), $message->getId());
		$this->mapper->expects(self::once())
			->method('deleteWithRecipients')
			->with($message);

		$this->draftsService->sendMessage($message, $account);
	}

	public function testSendMessageTransmissionError(): void {
		$message = new LocalMessage();
		$message->setId(1);
		$recipient = new Recipient();
		$recipient->setEmail('museum@startdewvalley.com');
		$recipient->setLabel('Gunther');
		$recipient->setType(Recipient::TYPE_TO);
		$recipients = [$recipient];
		$attachment = new LocalAttachment();
		$attachment->setMimeType('image/png');
		$attachment->setFileName('SlimesInTheMines.png');
		$attachment->setCreatedAt($this->time->getTime());
		$attachments = [$attachment];
		$message->setRecipients($recipients);
		$message->setAttachments($attachments);
		$mailAccount = new MailAccount();
		$mailAccount->setUserId($this->userId);
		$mailAccount->setDraftsMailboxId(3);
		$account = new Account($mailAccount);
		$mailbox = new Mailbox();
		$connector = $this->createMock(ITransmissionConnector::class);

		$this->mailboxMapper->expects(self::once())
			->method('findById')
			->with(3)
			->willReturn($mailbox);
		$this->protocolFactory->expects(self::once())
			->method('transmissionConnector')
			->with($account)
			->willReturn($connector);
		$connector->expects(self::once())
			->method('saveMessage')
			->with($account, $mailbox, $message, ['$draft'])
			->willThrowException(new ClientException());
		$this->mapper->expects(self::once())
			->method('update')
			->with($message);
		$this->attachmentService->expects(self::never())
			->method('deleteLocalMessageAttachments');
		$this->mapper->expects(self::never())
			->method('deleteWithRecipients');

		$this->expectException(ClientException::class);
		$this->draftsService->sendMessage($message, $account);
	}

	public function testSendMessageCreatesDraftsMailbox(): void {
		$message = new LocalMessage();
		$message->setId(1);
		$mailAccount = new MailAccount();
		$mailAccount->setUserId($this->userId);
		$mailAccount->setProtocol(MailAccount::PROTOCOL_JMAP);
		$account = new Account($mailAccount);
		$mailbox = new Mailbox();
		$connector = $this->createMock(ITransmissionConnector::class);

		$this->mailManager->expects(self::once())
			->method('createMailbox')
			->with($account, 'Drafts', [Mailbox::SPECIAL_USE_DRAFTS])
			->willReturn($mailbox);
		$this->protocolFactory->expects(self::once())
			->method('transmissionConnector')
			->with($account)
			->willReturn($connector);
		$connector->expects(self::once())
			->method('saveMessage')
			->with($account, $mailbox, $message, ['$draft']);
		$this->mapper->expects(self::once())
			->method('deleteWithRecipients')
			->with($message);

		$this->draftsService->sendMessage($message, $account);
	}

	public function testSendMessageDraftsMailboxCreationFails(): void {
		$message = new LocalMessage();
		$message->setId(1);
		$mailAccount = new MailAccount();
		$mailAccount->setUserId($this->userId);
		$account = new Account($mailAccount);

		$this->mailManager->expects(self::once())
			->method('createMailbox')
			->willThrowException(new ServiceException('Could not create mailbox'));
		$this->protocolFactory->expects(self::never())
			->method('transmissionConnector');
		$this->mapper->expects(self::once())
			->method('update')
			->with($message);
		$this->mapper->expects(self::never())
			->method('deleteWithRecipients');

		$this->expectException(ServiceException::class);
		try {
			$this->draftsService->sendMessage($message, $account);
		} finally {
			$this->assertTrue($message->getFailed());
		}
	}

	public function testSendMessageDraftsMailboxNotFound(): void {
		$message = new LocalMessage();
		$message->setId(1);
		$mailAccount = new MailAccount();
		$mailAccount->setUserId($this->userId);
		$mailAccount->setDraftsMailboxId(3);
		$account = new Account($mailAccount);

		$this->mailboxMapper->expects(self::once())
			->method('findById')
			->with(3)
			->willThrowException(new DoesNotExistException(''));
		$this->protocolFactory->expects(self::never())
			->method('transmissionConnector');
		$this->mapper->expects(self::once())
			->method('update')
			->with($message);
		$this->mapper->expects(self::never())
			->method('deleteWithRecipients');

		$this->expectException(ServiceException::class);
		try {
			$this->draftsService->sendMessage($message, $account);
		} finally {
			$this->assertTrue($message->getFailed());
		}
	}

	public function testHandleDraft(): void {
		$mailAccount = new MailAccount();
		$mailAccount->setUserId('linus');
		$mailAccount->setDraftsMailboxId(123);
		$account = new Account($mailAccount);
		$message = new Message();
		$message->setMailboxId(123);
		$mailbox = new Mailbox();

		$this->mailManager->expects(self::once())
			->method('getMessage')
			->with('linus', 1)
			->willReturn($message);
		$this->mailManager->expects(self::once())
			->method('getMailbox')
			->with('linus', 123)
			->willReturn($mailbox);
		$this->mailManager->expects(self::once())
			->method('purgeMessages')
			->with($account, $mailbox, $message);

		$this->draftsService->handleDraft($account, 1);
	}

	public function testHandleDraftNoDraftsMailboxSet(): void {
		$mailAccount = new MailAccount();
		$mailAccount->setUserId('linus');

		$this->mailManager->method('getMessage')
			->willReturn(new Message());
		$this->mailManager->expects(self::never())
			->method('purgeMessages');
		$this->logger->expects(self::once())
			->method('warning');

		$this->draftsService->handleDraft(new Account($mailAccount), 1);
	}

	public function testHandleDraftInAnotherMailboxIsNotDeleted(): void {
		$mailAccount = new MailAccount();
		$mailAccount->setUserId('linus');
		$mailAccount->setDraftsMailboxId(123);
		$message = new Message();
		$message->setMailboxId(456);

		$this->mailManager->method('getMessage')
			->willReturn($message);
		$this->mailManager->expects(self::never())
			->method('purgeMessages');

		$this->draftsService->handleDraft(new Account($mailAccount), 1);
	}

	public function testHandleDraftMailboxNotFound(): void {
		$mailAccount = new MailAccount();
		$mailAccount->setUserId('linus');
		$mailAccount->setDraftsMailboxId(123);
		$message = new Message();
		$message->setMailboxId(123);

		$this->mailManager->method('getMessage')
			->willReturn($message);
		$this->mailManager->method('getMailbox')
			->willThrowException(new ClientException());
		$this->mailManager->expects(self::never())
			->method('purgeMessages');
		$this->logger->expects(self::once())
			->method('error');

		$this->draftsService->handleDraft(new Account($mailAccount), 1);
	}

	public function testHandleDraftPurgeFails(): void {
		$mailAccount = new MailAccount();
		$mailAccount->setUserId('linus');
		$mailAccount->setDraftsMailboxId(123);
		$message = new Message();
		$message->setMailboxId(123);

		$this->mailManager->method('getMessage')
			->willReturn($message);
		$this->mailManager->method('getMailbox')
			->willReturn(new Mailbox());
		$this->mailManager->expects(self::once())
			->method('purgeMessages')
			->willThrowException(new ServiceException());
		$this->logger->expects(self::once())
			->method('error');

		$this->draftsService->handleDraft(new Account($mailAccount), 1);
	}

	public function testFlush(): void {
		$time = 123456;
		$message = new LocalMessage();
		$message->setId(1);
		$message->setAccountId(1);
		$messages = [$message];
		$mailAccount = new MailAccount();
		$mailAccount->setUserId('linus');
		$account = new Account($mailAccount);

		$this->timeFactory->expects(self::once())
			->method('getTime')
			->willReturn($time);
		$this->mapper->expects(self::once())
			->method('findDueDrafts')
			->with($time)
			->willReturn($messages);
		$this->accountService->expects(self::once())
			->method('findById')
			->willReturn($account);
		$this->logger->expects(self::once())
			->method('debug');
		$this->protocolFactory->expects(self::once())
			->method('releaseClients')
			->with($account);

		$this->draftsService->flush();
	}

	public function testFlushNoMessages(): void {
		$time = 123456;

		$this->timeFactory->expects(self::once())
			->method('getTime')
			->willReturn($time);
		$this->mapper->expects(self::once())
			->method('findDueDrafts')
			->with($time)
			->willReturn([]);
		$this->accountService->expects(self::never())
			->method('findById');
		$this->logger->expects(self::never())
			->method('debug');
		$this->protocolFactory->expects(self::never())
			->method('releaseClients');
		$this->logger->expects(self::never())
			->method('warning');

		$this->draftsService->flush();
	}
}
