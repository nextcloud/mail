<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2017 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Mail\Tests\Unit\Service;

use ChristophWurst\Nextcloud\Testing\TestCase;
use Horde_Imap_Client_Socket;
use Horde_Mail_Exception;
use Horde_Mail_Transport;
use Horde_Mime_Part;
use Horde_Smtp_Exception;
use Horde_Smtp_Exception_Recipients;
use OCA\Mail\Account;
use OCA\Mail\Address;
use OCA\Mail\AddressList;
use OCA\Mail\Contracts\IMailManager;
use OCA\Mail\Db\Alias;
use OCA\Mail\Db\LocalAttachment;
use OCA\Mail\Db\LocalMessage;
use OCA\Mail\Db\MailAccount;
use OCA\Mail\Db\Mailbox as DbMailbox;
use OCA\Mail\Db\MailboxMapper;
use OCA\Mail\Db\Message as DbMessage;
use OCA\Mail\Db\Recipient;
use OCA\Mail\Exception\ServiceException;
use OCA\Mail\IMAP\IMAPClientFactory;
use OCA\Mail\IMAP\MessageMapper;
use OCA\Mail\Model\Message;
use OCA\Mail\Model\NewMessageData;
use OCA\Mail\Service\AliasesService;
use OCA\Mail\Service\MailTransmission;
use OCA\Mail\Service\TransmissionService;
use OCA\Mail\SMTP\SmtpClientFactory;
use OCA\Mail\Support\PerformanceLogger;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;

class MailTransmissionTest extends TestCase {
	private IMAPClientFactory|MockObject $imapClientFactory;
	private IMailManager|MockObject $mailManager;
	private SmtpClientFactory|MockObject $smtpClientFactory;
	private IEventDispatcher|MockObject $eventDispatcher;
	private MailboxMapper|MockObject $mailboxMapper;
	private MessageMapper|MockObject $messageMapper;
	private LoggerInterface|MockObject $logger;
	private PerformanceLogger|MockObject $performanceLogger;
	private MailTransmission $transmission;
	private AliasesService|MockObject $aliasService;
	private TransmissionService $transmissionService;

	protected function setUp(): void {
		parent::setUp();

		$this->imapClientFactory = $this->createMock(IMAPClientFactory::class);
		$this->smtpClientFactory = $this->createMock(SmtpClientFactory::class);
		$this->eventDispatcher = $this->createMock(IEventDispatcher::class);
		$this->mailboxMapper = $this->createMock(MailboxMapper::class);
		$this->messageMapper = $this->createMock(MessageMapper::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->performanceLogger = $this->createMock(PerformanceLogger::class);
		$this->aliasService = $this->createMock(AliasesService::class);
		$this->transmissionService = $this->createMock(TransmissionService::class);
		$this->mailManager = $this->createMock(IMailManager::class);

		$this->transmission = new MailTransmission(
			$this->imapClientFactory,
			$this->smtpClientFactory,
			$this->eventDispatcher,
			$this->mailboxMapper,
			$this->messageMapper,
			$this->logger,
			$this->performanceLogger,
			$this->aliasService,
			$this->transmissionService,
			$this->mailManager,
		);
	}

	public function testSendNewMessage() {
		$mailAccount = new MailAccount();
		$mailAccount->setUserId('testuser');
		$mailAccount->setSentMailboxId(123);
		/** @var Account|MockObject $account */
		$account = $this->createMock(Account::class);
		$account->method('getMailAccount')->willReturn($mailAccount);
		$account->method('getName')->willReturn('Test User');
		$account->method('getEMailAddress')->willReturn('test@user');
		$account->method('getUserId')->willReturn('testuser');
		$localMessage = new LocalMessage();
		$localMessage->setSubject('Test');
		$localMessage->setBodyPlain('Test');
		$localMessage->setHtml(false);
		$transport = $this->createStub(Horde_Mail_Transport::class);

		$this->smtpClientFactory->expects($this->once())
			->method('create')
			->with($account)
			->willReturn($transport);
		$this->transmissionService->expects(self::once())
			->method('getSignMimePart')
			->willReturnCallback(static fn ($localMessage, $account, $mimePart) => $mimePart);
		$this->transmissionService->expects(self::once())
			->method('getEncryptMimePart')
			->willReturnCallback(static fn ($localMessage, $to, $cc, $bcc, $account, $mimePart) => $mimePart);

		$this->transmission->sendMessage($account, $localMessage);
	}

	public function testSendNewMessageSmimeError() {
		$mailAccount = new MailAccount();
		$mailAccount->setUserId('testuser');
		$mailAccount->setSentMailboxId(123);
		/** @var Account|MockObject $account */
		$account = $this->createMock(Account::class);
		$account->method('getMailAccount')->willReturn($mailAccount);
		$account->method('getName')->willReturn('Test User');
		$account->method('getEMailAddress')->willReturn('test@user');
		$account->method('getUserId')->willReturn('testuser');
		$localMessage = new LocalMessage();
		$localMessage->setSubject('Test');
		$localMessage->setBodyPlain('Test');
		$localMessage->setHtml(false);
		$transport = $this->createStub(Horde_Mail_Transport::class);

		$this->transmissionService->expects(self::once())
			->method('getSignMimePart')
			->willThrowException(new ServiceException());
		$this->smtpClientFactory->expects(self::once())
			->method('create')
			->with($account)
			->willReturn($transport);
		$this->eventDispatcher->expects(self::never())
			->method('dispatchTyped');

		$this->transmission->sendMessage($account, $localMessage);
	}

	public function testSendMessageFromAlias() {
		$mailAccount = new MailAccount();
		$mailAccount->setName('Bob');
		$mailAccount->setEmail('bob@example.org');
		$mailAccount->setUserId('bob');
		$mailAccount->setSentMailboxId(123);
		$account = new Account($mailAccount);
		$alias = new Alias();
		$alias->setId(1);
		$alias->setName('Info');
		$alias->setAlias('info@example.org');
		$localMessage = new LocalMessage();
		$localMessage->setSubject('Test');
		$localMessage->setBodyPlain('Test');
		$localMessage->setHtml(false);
		$localMessage->setAliasId(1);
		$localMessage->setRequestMdn(true);
		$transport = $this->createStub(Horde_Mail_Transport::class);
		$this->smtpClientFactory->expects($this->once())
			->method('create')
			->willReturn($transport);
		$this->aliasService->expects(self::once())
			->method('find')
			->willReturn($alias);
		$this->transmissionService->expects(self::once())
			->method('getSignMimePart')
			->willReturnCallback(static fn ($localMessage, $account, $mimePart) => $mimePart);
		$this->transmissionService->expects(self::once())
			->method('getEncryptMimePart')
			->willReturnCallback(static fn ($localMessage, $to, $cc, $bcc, $account, $mimePart) => $mimePart);

		$this->transmission->sendMessage($account, $localMessage);

		$this->assertEquals(LocalMessage::STATUS_RAW, $localMessage->getStatus());
		$this->assertStringContainsString('From: Info <info@example.org', $localMessage->getRaw());
		$this->assertStringContainsString('Disposition-Notification-To: Info <info@example.org>', $localMessage->getRaw());
	}

	public function testSendMessageAliasFallbackName() {
		$mailAccount = new MailAccount();
		$mailAccount->setName('Bob');
		$mailAccount->setEmail('bob@example.org');
		$mailAccount->setUserId('bob');
		$mailAccount->setSentMailboxId(123);
		$account = new Account($mailAccount);
		$alias = new Alias();
		$alias->setId(1);
		$alias->setAlias('info@example.org');
		$localMessage = new LocalMessage();
		$localMessage->setSubject('Test');
		$localMessage->setBodyPlain('Test');
		$localMessage->setHtml(false);
		$localMessage->setAliasId(1);
		$localMessage->setRequestMdn(true);
		$transport = $this->createStub(Horde_Mail_Transport::class);
		$this->smtpClientFactory->expects($this->once())
			->method('create')
			->willReturn($transport);
		$this->aliasService->expects(self::once())
			->method('find')
			->willReturn($alias);
		$this->transmissionService->expects(self::once())
			->method('getSignMimePart')
			->willReturnCallback(static fn ($localMessage, $account, $mimePart) => $mimePart);
		$this->transmissionService->expects(self::once())
			->method('getEncryptMimePart')
			->willReturnCallback(static fn ($localMessage, $to, $cc, $bcc, $account, $mimePart) => $mimePart);

		$this->transmission->sendMessage($account, $localMessage);

		$this->assertEquals(LocalMessage::STATUS_RAW, $localMessage->getStatus());
		$this->assertStringContainsString('From: Bob <info@example.org', $localMessage->getRaw());
		$this->assertStringContainsString('Disposition-Notification-To: Bob <info@example.org>', $localMessage->getRaw());
	}

	public function testSendMessageAliasDoesNotExist() {
		$mailAccount = new MailAccount();
		$mailAccount->setName('Bob');
		$mailAccount->setEmail('bob@example.org');
		$mailAccount->setUserId('bob');
		$mailAccount->setSentMailboxId(123);
		$account = new Account($mailAccount);
		$localMessage = new LocalMessage();
		$localMessage->setSubject('Test');
		$localMessage->setBodyPlain('Test');
		$localMessage->setHtml(false);
		$localMessage->setAliasId(1);
		$localMessage->setRequestMdn(true);
		$transport = $this->createStub(Horde_Mail_Transport::class);
		$this->smtpClientFactory->expects($this->once())
			->method('create')
			->willReturn($transport);
		$this->aliasService->expects(self::once())
			->method('find')
			->willThrowException(new DoesNotExistException('Alias does not exist'));
		$this->transmissionService->expects(self::once())
			->method('getSignMimePart')
			->willReturnCallback(static fn ($localMessage, $account, $mimePart) => $mimePart);
		$this->transmissionService->expects(self::once())
			->method('getEncryptMimePart')
			->willReturnCallback(static fn ($localMessage, $to, $cc, $bcc, $account, $mimePart) => $mimePart);

		$this->transmission->sendMessage($account, $localMessage);

		$this->assertEquals(LocalMessage::STATUS_RAW, $localMessage->getStatus());
		$this->assertStringContainsString('From: Bob <bob@example.org', $localMessage->getRaw());
		$this->assertStringContainsString('Disposition-Notification-To: Bob <bob@example.org>', $localMessage->getRaw());
	}

	public function testSendNewMessageWithMessageAsAttachment() {
		$userId = 'testuser';
		$mailAccount = new MailAccount();
		$mailAccount->setUserId($userId);
		$mailAccount->setSentMailboxId(123);
		/** @var Account|MockObject $account */
		$account = $this->createMock(Account::class);
		$account->method('getMailAccount')->willReturn($mailAccount);
		$account->method('getName')->willReturn('Test User');
		$account->method('getEMailAddress')->willReturn('test@user');
		$account->method('getUserId')->willReturn($userId);
		$localMessage = new LocalMessage();
		$localMessage->setSubject('Test');
		$localMessage->setBodyPlain('Test');
		$localMessage->setHtml(false);
		$attachment = new LocalAttachment();
		$attachment->setId(1);
		$localMessage->setAttachments([$attachment]);
		$message = new Message();
		$transport = $this->createStub(Horde_Mail_Transport::class);
		$attachmentMessage = new DbMessage();
		$attachmentMessage->setMailboxId(1234);
		$attachmentMessage->setUid(11);
		$mailbox = new DbMailbox();
		$mailbox->setAccountId(22);
		$mailbox->setName('mock');

		$this->smtpClientFactory->expects($this->once())
			->method('create')
			->with($account)
			->willReturn($transport);
		$this->transmissionService->expects(self::once())
			->method('getAttachments')
			->with($localMessage)
			->willReturn([[
				'type' => 'local',
				'id' => 1,
			]]
			);
		$this->transmissionService->expects(self::once())
			->method('handleAttachment');
		$this->transmissionService->expects(self::once())
			->method('getSignMimePart')
			->willReturnCallback(static fn ($localMessage, $account, $mimePart) => $mimePart);
		$this->transmissionService->expects(self::once())
			->method('getEncryptMimePart')
			->willReturnCallback(static fn ($localMessage, $to, $cc, $bcc, $account, $mimePart) => $mimePart);

		$this->transmission->sendMessage($account, $localMessage);
		$this->assertEquals(LocalMessage::STATUS_RAW, $localMessage->getStatus());
	}

	public function testReplyToAnExistingMessage() {
		$mailAccount = new MailAccount();
		$mailAccount->setUserId('testuser');
		$mailAccount->setSentMailboxId(123);
		/** @var Account|MockObject $account */
		$account = $this->createMock(Account::class);
		$account->method('getMailAccount')->willReturn($mailAccount);
		$account->method('getName')->willReturn('Test User');
		$account->method('getEMailAddress')->willReturn('test@user');
		$account->method('getUserId')->willReturn('testuser');
		$localMessage = new LocalMessage();
		$localMessage->setSubject('Test');
		$localMessage->setBodyPlain('Test');
		$localMessage->setHtml(false);
		$localMessage->setInReplyToMessageId('321');
		$repliedMessageUid = 321;
		$messageInReply = new DbMessage();
		$messageInReply->setUid($repliedMessageUid);
		$messageInReply->setMessageId('message@server');
		$message = new Message();
		$transport = $this->createStub(Horde_Mail_Transport::class);

		$this->smtpClientFactory->expects($this->once())
			->method('create')
			->with($account)
			->willReturn($transport);
		$this->transmissionService->expects(self::once())
			->method('getSignMimePart')
			->willReturnCallback(static fn ($localMessage, $account, $mimePart) => $mimePart);
		$this->transmissionService->expects(self::once())
			->method('getEncryptMimePart')
			->willReturnCallback(static fn ($localMessage, $to, $cc, $bcc, $account, $mimePart) => $mimePart);

		$this->transmission->sendMessage($account, $localMessage);
		$this->assertEquals(LocalMessage::STATUS_RAW, $localMessage->getStatus());
	}

	public function testSaveDraft() {
		$mailAccount = new MailAccount();
		$mailAccount->setUserId('testuser');
		$mailAccount->setDraftsMailboxId(123);
		/** @var Account|MockObject $account */
		$account = $this->createMock(Account::class);
		$account->method('getMailAccount')->willReturn($mailAccount);
		$account->method('getName')->willReturn('Test User');
		$account->method('getEMailAddress')->willReturn('test@user');
		$messageData = NewMessageData::fromRequest($account, 'sub', 'bod', 'to@d.com', '', '');
		$message = new Message();

		$client = $this->createStub(Horde_Imap_Client_Socket::class);
		$this->imapClientFactory->expects($this->once())
			->method('getClient')
			->with($account)
			->willReturn($client);
		$draftsMailbox = new DbMailbox();
		$this->mailboxMapper->expects($this->once())
			->method('findById')
			->with(123)
			->willReturn($draftsMailbox);
		$this->messageMapper->expects($this->once())
			->method('save')
			->with($client, $draftsMailbox, $this->anything())
			->willReturn(13);

		[, , $newId] = $this->transmission->saveDraft($messageData);

		$this->assertEquals(13, $newId);
	}

	public function testSendLocalDraft(): void {
		$mailAccount = new MailAccount();
		$mailAccount->setId(10);
		$mailAccount->setUserId('gunther');
		$mailAccount->setName('Gunther');
		$mailAccount->setEmail('gunther@stardewvalley-museum.com');
		$mailAccount->setDraftsMailboxId(123);
		$localMessage = new LocalMessage();
		$localMessage->setType(LocalMessage::TYPE_DRAFT);
		$localMessage->setAccountId($mailAccount->getId());
		$localMessage->setAliasId(2);
		$localMessage->setSendAt(123);
		$localMessage->setSubject('subject');
		$localMessage->setBodyHtml('message');
		$localMessage->setHtml(true);
		$localMessage->setInReplyToMessageId('abc');
		$localMessage->setAttachments([]);
		$to = Recipient::fromParams([
			'email' => 'emily@stardewvalleypub.com',
			'label' => 'Emily',
			'type' => Recipient::TYPE_TO
		]);
		$localMessage->setRecipients([$to]);
		$replyMessage = new DbMessage();
		$replyMessage->setMessageId('abc');

		$this->messageMapper->expects(self::once())
			->method('save');

		$this->transmission->saveLocalDraft(new Account($mailAccount), $localMessage);
	}

	public function testSaveLocalDraftWithAiGeneratedHeader(): void {
		$mailAccount = new MailAccount();
		$mailAccount->setId(10);
		$mailAccount->setUserId('gunther');
		$mailAccount->setName('Gunther');
		$mailAccount->setEmail('gunther@stardewvalley-museum.com');
		$mailAccount->setDraftsMailboxId(123);
		$localMessage = new LocalMessage();
		$localMessage->setType(LocalMessage::TYPE_DRAFT);
		$localMessage->setAccountId($mailAccount->getId());
		$localMessage->setSubject('subject');
		$localMessage->setBodyHtml('message');
		$localMessage->setHtml(true);
		$localMessage->setAttachments([]);
		$localMessage->setAiGenerated(true);
		$to = Recipient::fromParams([
			'email' => 'emily@stardewvalleypub.com',
			'label' => 'Emily',
			'type' => Recipient::TYPE_TO
		]);
		$localMessage->setRecipients([$to]);

		$this->messageMapper->expects(self::once())
			->method('save')
			->with(
				self::anything(),
				self::anything(),
				self::callback(static fn (string $raw) => str_contains($raw, LocalMessage::HEADER_AI_GENERATED . ': 1')),
				self::anything(),
			);

		$this->transmission->saveLocalDraft(new Account($mailAccount), $localMessage);
	}

	public function testSaveLocalDraftWithAttachment(): void {
		$mailAccount = new MailAccount();
		$mailAccount->setId(10);
		$mailAccount->setUserId('gunther');
		$mailAccount->setName('Gunther');
		$mailAccount->setEmail('gunther@stardewvalley-museum.com');
		$mailAccount->setDraftsMailboxId(123);
		$localMessage = new LocalMessage();
		$localMessage->setType(LocalMessage::TYPE_DRAFT);
		$localMessage->setAccountId($mailAccount->getId());
		$localMessage->setSubject('subject');
		$localMessage->setBodyHtml('message');
		$localMessage->setHtml(true);
		$localMessage->setRecipients([]);
		$attachment = ['id' => 1, 'type' => 'local'];
		$part = new Horde_Mime_Part();
		$part->setType('text/plain');
		$part->setDisposition('attachment');
		$part->setName('artifact.txt');
		$part->setContents('Ancient Doll');

		$this->transmissionService->expects(self::once())
			->method('getAttachments')
			->willReturn([$attachment]);
		$this->transmissionService->expects(self::once())
			->method('handleAttachment')
			->with(self::anything(), $attachment)
			->willReturn($part);
		$this->messageMapper->expects(self::once())
			->method('save')
			->with(
				self::anything(),
				self::anything(),
				self::callback(static fn (string $raw) => str_contains($raw, 'multipart/mixed')
					&& str_contains($raw, 'filename=artifact.txt')
					&& str_contains($raw, 'Ancient Doll')),
				self::anything(),
			);

		$this->transmission->saveLocalDraft(new Account($mailAccount), $localMessage);
	}

	public function testCreateDraftsMailboxAndSave(): void {
		$mailAccount = new MailAccount();
		$mailAccount->setId(10);
		$mailAccount->setUserId('alice');
		$mailAccount->setName('Alice');
		$mailAccount->setEmail('alice@mail.example');
		$mailAccount->setDraftsMailboxId(null);
		$localMessage = new LocalMessage();
		$localMessage->setType(LocalMessage::TYPE_DRAFT);
		$localMessage->setAccountId($mailAccount->getId());
		$localMessage->setAliasId(1);
		$localMessage->setSendAt(1000);
		$localMessage->setSubject('Subject');
		$localMessage->setBodyHtml('<p>Body</p>');
		$localMessage->setHtml(true);
		$to = new Recipient();
		$to->setLabel('Bob');
		$to->setEmail('bob@mail.example');
		$to->setType(Recipient::TYPE_TO);
		$localMessage->setRecipients([$to]);

		$this->mailManager->expects(self::once())
			->method('createMailbox');
		$this->messageMapper->expects(self::once())
			->method('save');

		$this->transmission->saveLocalDraft(new Account($mailAccount), $localMessage);
	}

	private function transportFailingWith(Horde_Smtp_Exception $smtpException): Horde_Mail_Transport {
		$transport = $this->createMock(Horde_Mail_Transport::class);
		$transport->method('send')
			->willThrowException(new Horde_Mail_Exception($smtpException));
		return $transport;
	}

	private function sendMessageWithTransport(Horde_Mail_Transport $transport, ?int $status = null): array {
		$mailAccount = new MailAccount();
		$mailAccount->setName('Bob');
		$mailAccount->setEmail('bob@mail.example');
		$mailAccount->setUserId('bob');
		$account = new Account($mailAccount);
		$localMessage = new LocalMessage();
		$localMessage->setSubject('Test');
		$localMessage->setBodyPlain('Test');
		$localMessage->setHtml(false);
		$localMessage->setStatus($status);
		$this->smtpClientFactory->method('create')
			->willReturn($transport);
		$this->transmissionService->method('getSignMimePart')
			->willReturnCallback(static fn ($localMessage, $account, $mimePart) => $mimePart);
		$this->transmissionService->method('getEncryptMimePart')
			->willReturnCallback(static fn ($localMessage, $to, $cc, $bcc, $account, $mimePart) => $mimePart);

		$this->transmission->sendMessage($account, $localMessage);

		return [$account, $localMessage];
	}

	public function testSendMessageRecipientRejected(): void {
		$smtpException = new Horde_Smtp_Exception_Recipients('5.1.1 <nobody@example.com>: Recipient address rejected');
		$smtpException->setSmtpCode(550);
		$smtpException->recipients = ['nobody@example.com'];
		$this->logger->expects(self::once())
			->method('error')
			->with(
				self::stringStartsWith('SMTP error: '),
				self::callback(fn (array $context): bool => $context['smtpErrorCode'] === 550
					&& array_key_exists('accountId', $context)
					&& array_key_exists('localMessageId', $context)),
			);

		[, $localMessage] = $this->sendMessageWithTransport($this->transportFailingWith($smtpException));

		$this->assertSame(LocalMessage::STATUS_ERROR, $localMessage->getStatus());
		$this->assertSame(['nobody@example.com'], $localMessage->getRejectedRecipients());
	}

	public function testSendMessageTemporaryRecipientRefusalIsNotRejected(): void {
		$smtpException = new Horde_Smtp_Exception_Recipients('4.1.1 <nobody@example.com>: Recipient address rejected');
		$smtpException->setSmtpCode(450);
		$smtpException->recipients = ['nobody@example.com'];

		[, $localMessage] = $this->sendMessageWithTransport($this->transportFailingWith($smtpException));

		$this->assertSame(LocalMessage::STATUS_ERROR, $localMessage->getStatus());
		$this->assertSame([], $localMessage->getRejectedRecipients());
	}

	public function testSendMessageRetriableRecipientRefusalIsNotRejected(): void {
		$smtpException = new Horde_Smtp_Exception_Recipients('5.2.2 <nobody@example.com>: Mailbox full');
		$smtpException->setSmtpCode(552);
		$smtpException->recipients = ['nobody@example.com'];

		[, $localMessage] = $this->sendMessageWithTransport($this->transportFailingWith($smtpException));

		$this->assertSame(LocalMessage::STATUS_SMPT_SEND_FAIL, $localMessage->getStatus());
		$this->assertSame([], $localMessage->getRejectedRecipients());
	}

	public function testSendMessageSmtpErrorAfterDataIsLoggedWithCode(): void {
		$smtpException = new Horde_Smtp_Exception('Transaction failed');
		$smtpException->setSmtpCode(554);
		$this->logger->expects(self::once())
			->method('error')
			->with(
				self::stringStartsWith('SMTP error: '),
				self::callback(fn (array $context): bool => $context['smtpErrorCode'] === 554),
			);

		[, $localMessage] = $this->sendMessageWithTransport($this->transportFailingWith($smtpException));

		$this->assertSame(LocalMessage::STATUS_ERROR, $localMessage->getStatus());
		$this->assertSame([], $localMessage->getRejectedRecipients());
	}

	public function testSendMessageNonSmtpFailureIsLoggedWithoutCode(): void {
		$transport = $this->createMock(Horde_Mail_Transport::class);
		$transport->method('send')
			->willThrowException(new Horde_Mail_Exception('broken'));
		$this->logger->expects(self::once())
			->method('error')
			->with(
				'broken',
				self::callback(fn (array $context): bool => !array_key_exists('smtpErrorCode', $context)),
			);

		[, $localMessage] = $this->sendMessageWithTransport($transport);

		$this->assertSame(LocalMessage::STATUS_ERROR, $localMessage->getStatus());
		$this->assertSame([], $localMessage->getRejectedRecipients());
	}

	public function testSendMessageRetriableSmtpErrorIsLoggedAsWarningFirstTime(): void {
		$smtpException = new Horde_Smtp_Exception('Mailbox full');
		$smtpException->setSmtpCode(552);
		$this->logger->expects(self::once())
			->method('log')
			->with(
				LogLevel::WARNING,
				self::stringStartsWith('SMTP error: '),
				self::callback(fn (array $context): bool => $context['smtpErrorCode'] === 552),
			);
		$this->logger->expects(self::never())
			->method('error');

		[, $localMessage] = $this->sendMessageWithTransport($this->transportFailingWith($smtpException));

		$this->assertSame(LocalMessage::STATUS_SMPT_SEND_FAIL, $localMessage->getStatus());
	}

	public function testSendMessageRetriableSmtpErrorIsLoggedAsInfoOnRetry(): void {
		$smtpException = new Horde_Smtp_Exception('Mailbox full');
		$smtpException->setSmtpCode(552);
		$this->logger->expects(self::once())
			->method('log')
			->with(LogLevel::INFO, self::stringStartsWith('SMTP error: '), self::anything());
		$this->logger->expects(self::never())
			->method('error');

		[, $localMessage] = $this->sendMessageWithTransport(
			$this->transportFailingWith($smtpException),
			LocalMessage::STATUS_SMPT_SEND_FAIL,
		);

		$this->assertSame(LocalMessage::STATUS_SMPT_SEND_FAIL, $localMessage->getStatus());
	}

	public function testSendMessageSmimeFailureIsLoggedAsErrorFirstTime(): void {
		$this->logger->expects(self::once())
			->method('log')
			->with(LogLevel::ERROR, 'S/MIME sign failed', self::anything());

		$localMessage = $this->sendMessageWithSmimeSignFailure(null);

		$this->assertSame(LocalMessage::STATUS_SMIME_SIGN_NO_CERT_ID, $localMessage->getStatus());
	}

	public function testSendMessageSmimeFailureIsLoggedAsInfoOnRetry(): void {
		$this->logger->expects(self::once())
			->method('log')
			->with(LogLevel::INFO, 'S/MIME sign failed', self::anything());

		$localMessage = $this->sendMessageWithSmimeSignFailure(LocalMessage::STATUS_SMIME_SIGN_NO_CERT_ID);

		$this->assertSame(LocalMessage::STATUS_SMIME_SIGN_NO_CERT_ID, $localMessage->getStatus());
	}

	private function sendMessageWithSmimeSignFailure(?int $status): LocalMessage {
		$mailAccount = new MailAccount();
		$mailAccount->setName('Bob');
		$mailAccount->setEmail('bob@mail.example');
		$mailAccount->setUserId('bob');
		$account = new Account($mailAccount);
		$localMessage = new LocalMessage();
		$localMessage->setSubject('Test');
		$localMessage->setBodyPlain('Test');
		$localMessage->setHtml(false);
		$localMessage->setStatus($status);
		$this->smtpClientFactory->method('create')
			->willReturn($this->createStub(Horde_Mail_Transport::class));
		$this->transmissionService->method('getSignMimePart')
			->willReturnCallback(static function (LocalMessage $message) {
				$message->setStatus(LocalMessage::STATUS_SMIME_SIGN_NO_CERT_ID);
				throw new ServiceException('S/MIME sign failed');
			});

		$this->transmission->sendMessage($account, $localMessage);

		return $localMessage;
	}

	public function testSendMessageWithAiGeneratedHeader(): void {
		$mailAccount = new MailAccount();
		$mailAccount->setName('Bob');
		$mailAccount->setEmail('bob@mail.example');
		$mailAccount->setUserId('bob');
		$mailAccount->setSentMailboxId(123);
		$account = new Account($mailAccount);
		$localMessage = new LocalMessage();
		$localMessage->setSubject('Test');
		$localMessage->setBodyPlain('Test');
		$localMessage->setHtml(false);
		$localMessage->setAiGenerated(true);
		$transport = $this->createStub(Horde_Mail_Transport::class);
		$this->smtpClientFactory->expects($this->once())
			->method('create')
			->willReturn($transport);
		$this->transmissionService->expects(self::once())
			->method('getSignMimePart')
			->willReturnCallback(static fn ($localMessage, $account, $mimePart) => $mimePart);
		$this->transmissionService->expects(self::once())
			->method('getEncryptMimePart')
			->willReturnCallback(static fn ($localMessage, $to, $cc, $bcc, $account, $mimePart) => $mimePart);

		$this->transmission->sendMessage($account, $localMessage);

		$this->assertStringContainsString(LocalMessage::HEADER_AI_GENERATED . ': 1', $localMessage->getRaw());
	}

	public function testSendMessageWithoutAiGeneratedHeader(): void {
		$mailAccount = new MailAccount();
		$mailAccount->setName('Bob');
		$mailAccount->setEmail('bob@mail.example');
		$mailAccount->setUserId('bob');
		$mailAccount->setSentMailboxId(123);
		$account = new Account($mailAccount);
		$localMessage = new LocalMessage();
		$localMessage->setSubject('Test');
		$localMessage->setBodyPlain('Test');
		$localMessage->setHtml(false);
		$localMessage->setAiGenerated(false);
		$transport = $this->createStub(Horde_Mail_Transport::class);
		$this->smtpClientFactory->expects($this->once())
			->method('create')
			->willReturn($transport);
		$this->transmissionService->expects(self::once())
			->method('getSignMimePart')
			->willReturnCallback(static fn ($localMessage, $account, $mimePart) => $mimePart);
		$this->transmissionService->expects(self::once())
			->method('getEncryptMimePart')
			->willReturnCallback(static fn ($localMessage, $to, $cc, $bcc, $account, $mimePart) => $mimePart);

		$this->transmission->sendMessage($account, $localMessage);

		$this->assertStringNotContainsString(LocalMessage::HEADER_AI_GENERATED, $localMessage->getRaw());
	}

	public function testSendMessageCc() {
		$mailAccount = new MailAccount();
		$mailAccount->setName('Bob');
		$mailAccount->setEmail('bob@mail.example');
		$mailAccount->setUserId('bob');
		$mailAccount->setSentMailboxId(123);
		$account = new Account($mailAccount);
		$localMessage = new LocalMessage();
		$localMessage->setSubject('Test');
		$localMessage->setBodyPlain('Test');
		$localMessage->setHtml(false);
		$transport = $this->createStub(Horde_Mail_Transport::class);
		$this->smtpClientFactory->expects($this->once())
			->method('create')
			->willReturn($transport);
		$this->transmissionService->expects(self::once())
			->method('getSignMimePart')
			->willReturnCallback(static fn ($localMessage, $account, $mimePart) => $mimePart);
		$this->transmissionService->expects(self::once())
			->method('getEncryptMimePart')
			->willReturnCallback(static fn ($localMessage, $to, $cc, $bcc, $account, $mimePart) => $mimePart);
		$this->transmissionService->expects(self::exactly(3))
			->method('getAddressList')
			->willReturnCallback(function ($localMessage, $type) {
				$addresses = [];

				if ($type === Recipient::TYPE_CC) {
					$addresses[] = Address::fromRaw('Alice', 'alice@mail.example');
				}

				if ($type === Recipient::TYPE_BCC) {
					$addresses[] = Address::fromRaw('Jane', 'jane@mail.example');
				}

				return new AddressList($addresses);
			});

		$this->transmission->sendMessage($account, $localMessage);

		$this->assertEquals(LocalMessage::STATUS_RAW, $localMessage->getStatus());
		$this->assertStringContainsString('From: Bob <bob@mail.example>', $localMessage->getRaw());
		$this->assertStringContainsString('Cc: Alice <alice@mail.example>', $localMessage->getRaw());
		$this->assertStringContainsString('Bcc: Jane <jane@mail.example>', $localMessage->getRaw());
	}

	public function testSendMessageOmitCc() {
		$mailAccount = new MailAccount();
		$mailAccount->setName('Bob');
		$mailAccount->setEmail('bob@example.org');
		$mailAccount->setUserId('bob');
		$mailAccount->setSentMailboxId(123);
		$account = new Account($mailAccount);
		$localMessage = new LocalMessage();
		$localMessage->setSubject('Test');
		$localMessage->setBodyPlain('Test');
		$localMessage->setHtml(false);
		$transport = $this->createStub(Horde_Mail_Transport::class);
		$this->smtpClientFactory->expects($this->once())
			->method('create')
			->willReturn($transport);
		$this->transmissionService->expects(self::once())
			->method('getSignMimePart')
			->willReturnCallback(static fn ($localMessage, $account, $mimePart) => $mimePart);
		$this->transmissionService->expects(self::once())
			->method('getEncryptMimePart')
			->willReturnCallback(static fn ($localMessage, $to, $cc, $bcc, $account, $mimePart) => $mimePart);
		$this->transmissionService->expects(self::exactly(3))
			->method('getAddressList')
			->willReturnCallback(static function ($message, $type) {
				$addresses = [];

				if ($type === Recipient::TYPE_TO) {
					$addresses[] = Address::fromRaw('Alice', 'alice@mail.example');
				}

				return new AddressList($addresses);
			});

		$this->transmission->sendMessage($account, $localMessage);

		$this->assertEquals(LocalMessage::STATUS_RAW, $localMessage->getStatus());
		$this->assertStringContainsString('From: Bob <bob@example.org>', $localMessage->getRaw());
		$this->assertStringNotContainsString('Cc:', $localMessage->getRaw());
		$this->assertStringNotContainsString('Bcc:', $localMessage->getRaw());
	}
}
