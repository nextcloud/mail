<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2022 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\Service;

use ChristophWurst\Nextcloud\Testing\TestCase;
use OC\EventDispatcher\EventDispatcher;
use OCA\Mail\Account;
use OCA\Mail\Db\LocalAttachment;
use OCA\Mail\Db\LocalMessage;
use OCA\Mail\Db\LocalMessageMapper;
use OCA\Mail\Db\MailAccount;
use OCA\Mail\Db\Recipient;
use OCA\Mail\Exception\ClientException;
use OCA\Mail\Exception\ServiceException;
use OCA\Mail\Protocol\ProtocolFactory;
use OCA\Mail\Send\Chain;
use OCA\Mail\Service\AccountService;
use OCA\Mail\Service\Attachment\AttachmentService;
use OCA\Mail\Service\MailManager;
use OCA\Mail\Service\OutboxService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\DB\Exception;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;

final class OutboxServiceTest extends TestCase {
	private LocalMessageMapper&MockObject $mapper;

	/** @var OutboxService */
	private $outboxService;

	/** @var string */
	private $userId;

	private ITimeFactory&MockObject $time;

	private AttachmentService&MockObject $attachmentService;

	private MailManager&MockObject $mailManager;

	private AccountService&MockObject $accountService;

	private ITimeFactory&MockObject $timeFactory;

	private LoggerInterface&MockObject $logger;
	private Chain&MockObject $chain;
	private ProtocolFactory&MockObject $protocolFactory;

	protected function setUp(): void {
		parent::setUp();

		$this->mapper = $this->createMock(LocalMessageMapper::class);
		$this->attachmentService = $this->createMock(AttachmentService::class);
		$this->mailManager = $this->createMock(MailManager::class);
		$this->accountService = $this->createMock(AccountService::class);
		$this->timeFactory = $this->createMock(ITimeFactory::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->chain = $this->createMock(Chain::class);
		$this->protocolFactory = $this->createMock(ProtocolFactory::class);
		$this->outboxService = new OutboxService(
			$this->mapper,
			$this->attachmentService,
			$this->createMock(EventDispatcher::class),
			$this->mailManager,
			$this->accountService,
			$this->timeFactory,
			$this->logger,
			$this->chain,
			$this->protocolFactory,
		);
		$this->userId = 'linus';
		$this->time = $this->createMock(ITimeFactory::class);
	}

	public function testGetMessages(): void {
		$this->mapper->expects(self::once())
			->method('getAllForUser')
			->with($this->userId)
			->willReturn([
				[
					'id' => 1,
					'type' => 0,
					'account_id' => 1,
					'alias_id' => 2,
					'send_at' => $this->time->getTime(),
					'subject' => 'Test',
					'body' => 'Test',
					'html' => false,
					'reply_to_id' => null,
					'draft_id' => 99,
					'status' => 0,
					'raw' => 'Test',
				],
				[
					'id' => 2,
					'type' => 0,
					'account_id' => 1,
					'alias_id' => 2,
					'send_at' => $this->time->getTime(),
					'subject' => 'Second Test',
					'body' => 'Second Test',
					'html' => true,
					'reply_to_id' => null,
					'draft_id' => null,
					'status' => 0,
					'raw' => 'Second Test',
				]
			]);

		$this->outboxService->getMessages($this->userId);
	}

	public function testGetMessagesNoneFound(): void {
		$this->mapper->expects(self::once())
			->method('getAllForUser')
			->with($this->userId)
			->willThrowException(new Exception());

		$this->expectException(Exception::class);
		$this->outboxService->getMessages($this->userId);
	}

	public function testGetMessage(): void {
		$message = new LocalMessage();
		$message->setAccountId(1);
		$message->setSendAt($this->time->getTime());
		$message->setSubject('Test');
		$message->setBodyHtml('<p>message</p>');
		$message->setHtml(true);
		$message->setInReplyToMessageId('abcd');

		$this->mapper->expects(self::once())
			->method('findById')
			->with(1, $this->userId)
			->willReturn($message);

		$this->outboxService->getMessage(1, $this->userId);
	}

	public function testNoMessage(): void {
		$this->mapper->expects(self::once())
			->method('findById')
			->with(1, $this->userId)
			->willThrowException(new DoesNotExistException('Could not fetch any messages'));

		$this->expectException(DoesNotExistException::class);
		$this->outboxService->getMessage(1, $this->userId);
	}

	public function testDeleteMessage(): void {
		$message = new LocalMessage();
		$message->setId(10);
		$message->setAccountId(1);
		$message->setSendAt($this->time->getTime());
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

		$this->outboxService->deleteMessage($this->userId, $message);
	}

	public function testSaveMessage(): void {
		$message = new LocalMessage();
		$message->setAccountId(1);
		$message->setSendAt($this->time->getTime());
		$message->setSubject('Test');
		$message->setBodyHtml('<p>message</p>');
		$message->setHtml(true);
		$message->setInReplyToMessageId('abcd');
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

		$this->outboxService->saveMessage($account, $message, $to, $cc, $bcc, $attachments);
	}

	public function testSaveMessageNoAttachments(): void {
		$message = new LocalMessage();
		$message->setAccountId(1);
		$message->setSendAt($this->time->getTime());
		$message->setSubject('Test');
		$message->setBodyHtml('<p>message</p>');
		$message->setHtml(true);
		$message->setInReplyToMessageId('abcd');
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

		$result = $this->outboxService->saveMessage($account, $message, $to, $cc, $bcc, $attachments);
		$this->assertEquals($message2->getId(), $result->getId());
		$this->assertEmpty($result->getAttachments());
	}

	public function testUpdateMessage(): void {
		$message = new LocalMessage();
		$message->setId(10);
		$message->setAccountId(1);
		$message->setSendAt($this->time->getTime());
		$message->setSubject('Test');
		$message->setBodyHtml('<p>message</p>');
		$message->setHtml(true);
		$message->setInReplyToMessageId('abcd');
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

		$this->outboxService->updateMessage($account, $message, $to, $cc, $bcc, $attachments);
	}

	public function testUpdateMessageReusesStoredAttachments(): void {
		$stored = LocalAttachment::fromParams(['id' => 3, 'fileName' => 'offer.pdf', 'mimeType' => 'application/pdf']);
		$message = new LocalMessage();
		$message->setId(10);
		$message->setAccountId(1);
		$message->setType(LocalMessage::TYPE_OUTGOING);
		$message->setRecipients([]);
		$message->setAttachments([$stored]);
		$attachments = [['type' => 'message-attachment', 'mailboxId' => 9, 'uid' => 999, 'id' => '2', 'fileName' => 'offer.pdf']];
		$account = $this->createConfiguredMock(Account::class, [
			'getUserId' => $this->userId
		]);

		$this->mapper->expects(self::once())
			->method('updateWithRecipients')
			->willReturn($message);
		$this->attachmentService->expects(self::once())
			->method('handleAttachments')
			->with($account, $attachments, [$stored])
			->willReturn([3]);
		$this->attachmentService->expects(self::once())
			->method('updateLocalMessageAttachments')
			->with($this->userId, $message, [3])
			->willReturn([$stored]);

		$result = $this->outboxService->updateMessage($account, $message, [], [], [], $attachments);

		$this->assertSame([$stored], $result->getAttachments());
	}

	public function testUpdateMessageNoAttachments(): void {
		$message = new LocalMessage();
		$message->setId(10);
		$message->setAccountId(1);
		$message->setSendAt($this->time->getTime());
		$message->setSubject('Test');
		$message->setBodyHtml('<p>message</p>');
		$message->setHtml(true);
		$message->setInReplyToMessageId('abcd');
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

		$result = $this->outboxService->updateMessage($account, $message, $to, $cc, $bcc, $attachments);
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

		$this->outboxService->saveMessage($account, $message, $to, [], []);
	}

	public function testSendMessage(): void {
		$message = new LocalMessage();
		$message->setId(1);
		$message->setStatus(LocalMessage::STATUS_RAW);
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
		$account = $this->createConfiguredMock(Account::class, [
			'getUserId' => $this->userId
		]);

		$this->chain->expects(self::once())
			->method('process')
			->with($account, $message);

		$this->outboxService->sendMessage($message, $account);
	}

	public function testSendMessageAlreadyProcessed(): void {
		$message = new LocalMessage();
		$message->setId(1);
		$message->setStatus(LocalMessage::STATUS_PROCESSED);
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
		$account = $this->createConfiguredMock(Account::class, [
			'getUserId' => $this->userId
		]);

		$this->chain->expects(self::once())
			->method('process')
			->with($account, $message);

		$this->outboxService->sendMessage($message, $account);
	}

	public function testSendMessageTransmissionError(): void {
		$message = new LocalMessage();
		$message->setId(1);
		$message->setStatus(LocalMessage::STATUS_NO_SENT_MAILBOX);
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
		$account = $this->createConfiguredMock(Account::class, [
			'getUserId' => $this->userId
		]);

		$this->chain->expects(self::once())
			->method('process')
			->with($account, $message);

		$this->outboxService->sendMessage($message, $account);
		$this->assertEquals(LocalMessage::STATUS_NO_SENT_MAILBOX, $message->getStatus());
	}

	public function testConvertToOutboxMessageNoRecipients(): void {
		$message = new LocalMessage();
		$message->setId(10);
		$message->setAccountId(1);
		$sentAt = $this->time->getTime();
		$message->setSendAt($sentAt);
		$message->setSubject('Test');
		$message->setBodyHtml('<p>message</p>');
		$message->setHtml(true);
		$message->setInReplyToMessageId('abcd');
		$message->setType(LocalMessage::TYPE_DRAFT);

		$this->expectException(ClientException::class);
		$this->outboxService->convertDraft($message, $sentAt);
	}

	public function testFlushReleasesClientsOfEveryAccount(): void {
		$messageA = new LocalMessage();
		$messageA->setId(1);
		$messageA->setAccountId(1);
		$messageB = new LocalMessage();
		$messageB->setId(2);
		$messageB->setAccountId(2);
		$accountA = new Account(new MailAccount());
		$accountB = new Account(new MailAccount());
		$this->timeFactory->method('getTime')
			->willReturn(123456);
		$this->mapper->method('findDue')
			->willReturn([$messageA, $messageB]);
		$this->accountService->method('findById')
			->willReturnCallback(fn (int $id) => $id === 1 ? $accountA : $accountB);
		$this->chain->method('process')
			->willReturnCallback(function (Account $account, LocalMessage $message) use ($accountB) {
				if ($account === $accountB) {
					throw new ServiceException('Could not send');
				}
				return $message;
			});
		$released = [];
		$this->protocolFactory->expects(self::exactly(2))
			->method('releaseClients')
			->willReturnCallback(function (Account $account) use (&$released): void {
				$released[] = $account;
			});

		$this->outboxService->flush();

		self::assertSame([$accountA, $accountB], $released);
	}

	public function testFlushSkipsReleaseForDeletedAccount(): void {
		$message = new LocalMessage();
		$message->setId(1);
		$message->setAccountId(1);
		$this->timeFactory->method('getTime')
			->willReturn(123456);
		$this->mapper->method('findDue')
			->willReturn([$message]);
		$this->accountService->method('findById')
			->willThrowException(new DoesNotExistException(''));
		$this->chain->expects(self::never())
			->method('process');
		$this->protocolFactory->expects(self::never())
			->method('releaseClients');

		$this->outboxService->flush();
	}

	public function testFlushNoMessagesReleasesNothing(): void {
		$this->timeFactory->method('getTime')
			->willReturn(123456);
		$this->mapper->method('findDue')
			->willReturn([]);
		$this->protocolFactory->expects(self::never())
			->method('releaseClients');

		$this->outboxService->flush();
	}

	private function givenDueMessage(int $sendAt): LocalMessage {
		$message = new LocalMessage();
		$message->setId(1);
		$message->setAccountId(1);
		$message->setSendAt($sendAt);
		$this->timeFactory->method('getTime')
			->willReturn(100000);
		$this->mapper->method('findDue')
			->willReturn([$message]);
		$this->accountService->method('findById')
			->willReturn(new Account(new MailAccount()));
		return $message;
	}

	private function givenChainResultsInStatus(int $status): void {
		$this->chain->method('process')
			->willReturnCallback(function (Account $account, LocalMessage $message) use ($status): LocalMessage {
				$message->setStatus($status);
				return $message;
			});
	}

	public function testFlushKeepsRetryingWithinRetryPeriod(): void {
		$this->givenDueMessage(100000 - 3600);
		$this->givenChainResultsInStatus(LocalMessage::STATUS_SMPT_SEND_FAIL);
		$this->mapper->expects(self::never())
			->method('update');
		$this->logger->expects(self::never())
			->method('warning');

		$this->outboxService->flush();
	}

	public function testFlushGivesUpAfterRetryPeriod(): void {
		$this->givenDueMessage(100000 - OutboxService::MAX_RETRY_PERIOD);
		$this->givenChainResultsInStatus(LocalMessage::STATUS_SMPT_SEND_FAIL);
		$this->mapper->expects(self::once())
			->method('update')
			->with(self::callback(fn (LocalMessage $message): bool => $message->isFailed() === true
				&& $message->getStatus() === LocalMessage::STATUS_SMPT_SEND_FAIL))
			->willReturnArgument(0);
		$this->logger->expects(self::once())
			->method('warning')
			->with(
				'Giving up sending outbox message {id}, status {status}',
				self::callback(fn (array $context): bool => $context['id'] === 1
					&& $context['status'] === LocalMessage::STATUS_SMPT_SEND_FAIL
					&& $context['accountId'] === 1),
			);

		$this->outboxService->flush();
	}

	public static function dataNotRetriedStatuses(): \Iterator {
		yield 'unclear sent state' => [LocalMessage::STATUS_ERROR];
		yield 'message too large' => [LocalMessage::STATUS_MESSAGE_TOO_LARGE];
	}

	/**
	 * @dataProvider dataNotRetriedStatuses
	 */
	public function testFlushMarksNotRetriedStatusAsFailedImmediately(int $status): void {
		$this->givenDueMessage(100000);
		$this->givenChainResultsInStatus($status);
		$this->mapper->expects(self::once())
			->method('update')
			->with(self::callback(fn (LocalMessage $message): bool => $message->isFailed() === true))
			->willReturnArgument(0);
		$this->logger->expects(self::once())
			->method('warning');

		$this->outboxService->flush();
	}

	/**
	 * @dataProvider dataNotRetriedStatuses
	 */
	public function testFlushSkipsNotRetriedStatus(int $status): void {
		$this->givenDueMessage(100000)->setStatus($status);
		$this->chain->expects(self::never())
			->method('process');

		$this->outboxService->flush();
	}

	public function testFlushLogsSentOnlyForProcessedMessage(): void {
		$this->givenDueMessage(100000);
		$this->givenChainResultsInStatus(LocalMessage::STATUS_PROCESSED);
		$this->mapper->expects(self::never())
			->method('update');
		$this->logger->expects(self::once())
			->method('debug')
			->with('Outbox message {id} sent', ['id' => 1]);

		$this->outboxService->flush();
	}

	public function testFlushDoesNotLogSentForFailedMessage(): void {
		$this->givenDueMessage(100000);
		$this->givenChainResultsInStatus(LocalMessage::STATUS_SMIME_SIGN_FAIL);
		$this->logger->expects(self::never())
			->method('debug');

		$this->outboxService->flush();
	}

	public function testFlushIgnoresRawResultEvenAfterRetryPeriod(): void {
		$this->givenDueMessage(100000 - OutboxService::MAX_RETRY_PERIOD - 1);
		$this->givenChainResultsInStatus(LocalMessage::STATUS_RAW);
		$this->mapper->expects(self::never())
			->method('update');
		$this->logger->expects(self::never())
			->method('warning');

		$this->outboxService->flush();
	}

	public function testFlushKeepsRetryingWithoutSentMailboxAfterRetryPeriod(): void {
		$this->assertStatusIsRetriedAfterRetryPeriod(LocalMessage::STATUS_NO_SENT_MAILBOX);
	}

	public function testFlushKeepsRetryingFailedSentMailboxCopyAfterRetryPeriod(): void {
		$this->assertStatusIsRetriedAfterRetryPeriod(LocalMessage::STATUS_IMAP_SENT_MAILBOX_FAIL);
	}

	private function assertStatusIsRetriedAfterRetryPeriod(int $status): void {
		$this->givenDueMessage(100000 - OutboxService::MAX_RETRY_PERIOD - 1);
		$this->givenChainResultsInStatus($status);
		$this->mapper->expects(self::never())
			->method('update');
		$this->logger->expects(self::never())
			->method('warning');

		$this->outboxService->flush();
	}

	public function testConvertDraftResetsFailedFlag(): void {
		$draft = new LocalMessage();
		$draft->setType(LocalMessage::TYPE_DRAFT);
		$draft->setFailed(true);
		$draft->setRecipients([new Recipient()]);
		$this->mapper->expects(self::once())
			->method('update')
			->with(self::callback(fn (LocalMessage $message): bool => $message->getType() === LocalMessage::TYPE_OUTGOING
				&& $message->isFailed() === false))
			->willReturnArgument(0);

		$this->outboxService->convertDraft($draft, 123456);
	}
}
