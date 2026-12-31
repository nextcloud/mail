<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\IMAP;

use ChristophWurst\Nextcloud\Testing\TestCase;
use Horde_Imap_Client_Exception;
use Horde_Imap_Client_Fetch_Results;
use Horde_Imap_Client_Socket;
use Horde_Mail_Exception;
use Horde_Mail_Transport;
use Horde_Mail_Transport_Null;
use Horde_Mime_Part;
use Horde_Smtp_Exception;
use Horde_Smtp_Exception_Recipients;
use InvalidArgumentException;
use OCA\Mail\Account;
use OCA\Mail\Address;
use OCA\Mail\AddressList;
use OCA\Mail\Db\LocalAttachment;
use OCA\Mail\Db\LocalMessage;
use OCA\Mail\Db\MailAccount;
use OCA\Mail\Db\Mailbox;
use OCA\Mail\Db\Message;
use OCA\Mail\Db\Recipient;
use OCA\Mail\Db\SmimeCertificate;
use OCA\Mail\Exception\AttachmentNotFoundException;
use OCA\Mail\Exception\ServiceException;
use OCA\Mail\Exception\SmimeSignException;
use OCA\Mail\IMAP\ImapTransmissionConnector;
use OCA\Mail\IMAP\MessageMapper;
use OCA\Mail\Protocol\ProtocolFactory;
use OCA\Mail\Service\AliasesService;
use OCA\Mail\Service\Attachment\AttachmentService;
use OCA\Mail\Service\DataUri\DataUriParser;
use OCA\Mail\Service\GovernanceLabelService;
use OCA\Mail\Service\MimeMessage;
use OCA\Mail\Service\SmimeService;
use OCA\Mail\Service\TransmissionService;
use OCA\Mail\SMTP\SmtpClientFactory;
use OCA\Mail\Support\PerformanceLogger;
use OCA\Mail\Support\PerformanceLoggerTask;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\Files\SimpleFS\InMemoryFile;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use ReflectionMethod;

final class ImapTransmissionConnectorTest extends TestCase {

	private ProtocolFactory&MockObject $protocolFactory;
	private TransmissionService&MockObject $transmissionService;
	private AliasesService&MockObject $aliasesService;
	private SmtpClientFactory&MockObject $smtpClientFactory;
	private MimeMessage $mimeMessage;
	private MessageMapper&MockObject $messageMapper;
	private PerformanceLogger&MockObject $performanceLogger;
	private SmimeService&MockObject $smimeService;
	private AttachmentService&MockObject $attachmentService;
	private LoggerInterface&MockObject $logger;
	private GovernanceLabelService&MockObject $governanceLabelService;
	private ImapTransmissionConnector $connector;

	protected function setUp(): void {
		parent::setUp();

		$this->protocolFactory = $this->createMock(ProtocolFactory::class);
		$this->transmissionService = $this->createMock(TransmissionService::class);
		$this->aliasesService = $this->createMock(AliasesService::class);
		$this->smtpClientFactory = $this->createMock(SmtpClientFactory::class);
		$this->mimeMessage = new MimeMessage(new DataUriParser());
		$this->messageMapper = $this->createMock(MessageMapper::class);
		$this->performanceLogger = $this->createMock(PerformanceLogger::class);
		$this->smimeService = $this->createMock(SmimeService::class);
		$this->attachmentService = $this->createMock(AttachmentService::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->governanceLabelService = $this->createMock(GovernanceLabelService::class);

		$this->connector = new ImapTransmissionConnector(
			$this->protocolFactory,
			$this->transmissionService,
			$this->aliasesService,
			$this->smtpClientFactory,
			$this->mimeMessage,
			$this->messageMapper,
			$this->performanceLogger,
			$this->smimeService,
			$this->attachmentService,
			$this->logger,
			$this->governanceLabelService,
		);
	}

	/**
	 * @return mixed
	 */
	private function callPrivate(string $method, array $args) {
		$reflection = new ReflectionMethod(ImapTransmissionConnector::class, $method);
		return $reflection->invoke($this->connector, ...$args);
	}

	public function testBuildAttachmentMimePart(): void {
		$mailAccount = new MailAccount();
		$mailAccount->setUserId('bob');
		$account = new Account($mailAccount);

		$attachment = new LocalAttachment();
		$attachment->setFileName('test.txt');
		$attachment->setMimeType('text/plain');
		$attachment->setDisposition(LocalAttachment::DISPOSITION_ATTACHMENT);

		$file = new InMemoryFile(
			'test.txt',
			"Hello, I'm a test file."
		);

		$this->attachmentService->expects(self::once())
			->method('getAttachment')
			->willReturn([$attachment, $file]);
		$this->logger->expects(self::never())
			->method('warning');

		$part = $this->callPrivate('buildAttachmentMimePart', [$account, ['id' => 1, 'type' => 'local']]);

		$this->assertEquals('test.txt', $part->getContentTypeParameter('name'));
	}

	public function testBuildAttachmentMimePartKeepsNonAsciiFileName(): void {
		$mailAccount = new MailAccount();
		$mailAccount->setUserId('bob');
		$account = new Account($mailAccount);

		$attachment = new LocalAttachment();
		$attachment->setFileName('Договор.txt');
		$attachment->setMimeType('text/plain');
		$attachment->setDisposition(LocalAttachment::DISPOSITION_ATTACHMENT);

		$file = new InMemoryFile(
			'Договор.txt',
			"Hello, I'm a test file."
		);

		$this->attachmentService->expects(self::once())
			->method('getAttachment')
			->willReturn([$attachment, $file]);

		$part = $this->callPrivate('buildAttachmentMimePart', [$account, ['id' => 1, 'type' => 'local']]);
		$headers = $part->addMimeHeaders()->toString(['charset' => $part->getHeaderCharset()]);

		$this->assertStringContainsString("filename*=utf-8''%D0%94%D0%BE%D0%B3%D0%BE%D0%B2%D0%BE%D1%80.txt", (string)$headers);
	}

	public function testBuildAttachmentMimePartInlineWithContentId(): void {
		$mailAccount = new MailAccount();
		$mailAccount->setUserId('bob');
		$account = new Account($mailAccount);

		$attachment = new LocalAttachment();
		$attachment->setFileName('logo.png');
		$attachment->setMimeType('image/png');
		$attachment->setDisposition(LocalAttachment::DISPOSITION_INLINE);
		$attachment->setContentId('img001@example.com');

		$file = new InMemoryFile('logo.png', 'fake png content');

		$this->attachmentService->expects(self::once())
			->method('getAttachment')
			->willReturn([$attachment, $file]);

		$part = $this->callPrivate('buildAttachmentMimePart', [$account, ['id' => 1, 'type' => 'local']]);

		$this->assertEquals('inline', $part->getDisposition());
		$this->assertEquals('img001@example.com', $part->getContentId());
		$this->assertEquals('logo.png', $part->getContentTypeParameter('name'));
	}

	public function testBuildAttachmentMimePartNoId(): void {
		$mailAccount = new MailAccount();
		$mailAccount->setUserId('bob');
		$account = new Account($mailAccount);

		$this->logger->expects(self::once())
			->method('warning');

		$this->callPrivate('buildAttachmentMimePart', [$account, ['type' => 'local']]);
	}

	public function testBuildAttachmentMimePartNotFound(): void {
		$mailAccount = new MailAccount();
		$mailAccount->setUserId('bob');
		$account = new Account($mailAccount);

		$this->attachmentService->expects(self::once())
			->method('getAttachment')
			->willThrowException(new AttachmentNotFoundException());
		$this->logger->expects(self::once())
			->method('warning');

		$this->callPrivate('buildAttachmentMimePart', [$account, ['id' => 1, 'type' => 'local']]);
	}

	public function testBuildAttachmentMimePartKeepAdditionalContentTypeParameters(): void {
		$mailAccount = new MailAccount();
		$mailAccount->setUserId('bob');
		$account = new Account($mailAccount);
		$attachment = new LocalAttachment();
		$attachment->setMimeType('text/calendar; method=REQUEST; charset="utf-8"; name=event.ics');
		// iMIP attachments must not carry a Content-Disposition header.
		// See https://github.com/nextcloud/mail/issues/10416
		$attachment->setDisposition(LocalAttachment::DISPOSITION_OMIT);
		$file = new InMemoryFile(
			'event.ics',
			"BEGIN:VCALENDAR\nEND:VCALENDAR"
		);
		$this->attachmentService->expects(self::once())
			->method('getAttachment')
			->willReturn([$attachment, $file]);

		$part = $this->callPrivate('buildAttachmentMimePart', [$account, ['id' => 1, 'type' => 'local']]);

		$this->assertEquals('text/calendar', $part->getType());
		$this->assertEquals('REQUEST', $part->getContentTypeParameter('method'));
		$this->assertEquals('utf-8', $part->getContentTypeParameter('charset'));
		$this->assertEquals('event.ics', $part->getContentTypeParameter('name'));
	}

	public function testBuildAttachmentMimePartImipOmitsContentDisposition(): void {
		$mailAccount = new MailAccount();
		$mailAccount->setUserId('bob');
		$account = new Account($mailAccount);
		$attachment = new LocalAttachment();
		$attachment->setMimeType('text/calendar; method=REQUEST; charset="utf-8"; name=event.ics');
		// iMIP attachments must not carry a Content-Disposition header.
		// See https://github.com/nextcloud/mail/issues/10416
		$attachment->setDisposition(LocalAttachment::DISPOSITION_OMIT);
		$file = new InMemoryFile(
			'event.ics',
			"BEGIN:VCALENDAR\nEND:VCALENDAR"
		);
		$this->attachmentService->expects(self::once())
			->method('getAttachment')
			->willReturn([$attachment, $file]);

		$part = $this->callPrivate('buildAttachmentMimePart', [$account, ['id' => 1, 'type' => 'local']]);

		$this->assertEquals('', $part->getDisposition());
	}

	public function testApplySmimeSignature(): void {
		$send = new \Horde_Mime_Part();
		$send->setContents('Test');
		$localMessage = new LocalMessage();
		$localMessage->setSmimeSign(true);
		$localMessage->setSmimeCertificateId(1);
		$mailAccount = new MailAccount();
		$mailAccount->setUserId('bob');
		$account = new Account($mailAccount);
		$smimeCertificate = new SmimeCertificate();
		$smimeCertificate->setCertificate('123');

		$this->smimeService->expects(self::once())
			->method('findCertificate')
			->willReturn($smimeCertificate);
		$this->smimeService->expects(self::once())
			->method('signMimePart');

		$this->callPrivate('applySmimeSignature', [$localMessage, $account, $send]);
		$this->assertEquals(LocalMessage::STATUS_RAW, $localMessage->getStatus());
	}

	public function testApplySmimeSignatureNoCertId(): void {
		$send = new \Horde_Mime_Part();
		$send->setContents('Test');
		$localMessage = new LocalMessage();
		$localMessage->setSmimeSign(true);
		$mailAccount = new MailAccount();
		$mailAccount->setUserId('bob');
		$account = new Account($mailAccount);

		$this->smimeService->expects(self::never())
			->method('findCertificate');
		$this->smimeService->expects(self::never())
			->method('signMimePart');

		$this->expectException(ServiceException::class);
		$this->callPrivate('applySmimeSignature', [$localMessage, $account, $send]);
		$this->assertEquals(LocalMessage::STATUS_SMIME_SIGN_NO_CERT_ID, $localMessage->getStatus());
	}

	public function testApplySmimeSignatureNoCertFound(): void {
		$send = new \Horde_Mime_Part();
		$send->setContents('Test');
		$localMessage = new LocalMessage();
		$localMessage->setSmimeSign(true);
		$localMessage->setSmimeCertificateId(1);
		$mailAccount = new MailAccount();
		$mailAccount->setUserId('bob');
		$account = new Account($mailAccount);

		$this->smimeService->expects(self::once())
			->method('findCertificate')
			->willThrowException(new DoesNotExistException(''));
		$this->smimeService->expects(self::never())
			->method('signMimePart');

		$this->expectException(ServiceException::class);
		$this->callPrivate('applySmimeSignature', [$localMessage, $account, $send]);
		$this->assertEquals(LocalMessage::STATUS_SMIME_SIGN_CERT, $localMessage->getStatus());
	}

	public function testApplySmimeSignatureFailedSigning(): void {
		$send = new \Horde_Mime_Part();
		$send->setContents('Test');
		$localMessage = new LocalMessage();
		$localMessage->setSmimeSign(true);
		$localMessage->setSmimeCertificateId(1);
		$mailAccount = new MailAccount();
		$mailAccount->setUserId('bob');
		$account = new Account($mailAccount);
		$smimeCertificate = new SmimeCertificate();
		$smimeCertificate->setCertificate('123');

		$this->smimeService->expects(self::once())
			->method('findCertificate')
			->willReturn($smimeCertificate);
		$this->smimeService->expects(self::once())
			->method('signMimePart')
			->willThrowException(new SmimeSignException());

		$this->expectException(ServiceException::class);
		$this->callPrivate('applySmimeSignature', [$localMessage, $account, $send]);
		$this->assertEquals(LocalMessage::STATUS_SMIME_SIGN_FAIL, $localMessage->getStatus());
	}

	public function testApplySmimeEncryption(): void {
		$send = new \Horde_Mime_Part();
		$send->setContents('Test');
		$localMessage = new LocalMessage();
		$localMessage->setSmimeEncrypt(true);
		$localMessage->setSmimeCertificateId(1);
		$to = new AddressList([Address::fromRaw('Bob', 'bob@test.com')]);
		$cc = new AddressList([]);
		$bcc = new AddressList([]);
		$mailAccount = new MailAccount();
		$mailAccount->setUserId('bob');
		$account = new Account($mailAccount);
		$smimeCertificate = new SmimeCertificate();
		$smimeCertificate->setCertificate('123');

		$this->smimeService->expects(self::once())
			->method('findCertificatesByAddressList')
			->willReturn([$smimeCertificate]);
		$this->smimeService->expects(self::once())
			->method('findCertificate')
			->willReturn($smimeCertificate);
		$this->smimeService->expects(self::once())
			->method('encryptMimePart');

		$this->callPrivate('applySmimeEncryption', [$localMessage, $to, $cc, $bcc, $account, $send]);
		$this->assertEquals(LocalMessage::STATUS_RAW, $localMessage->getStatus());
	}

	public function testApplySmimeEncryptionNoCertId(): void {
		$send = new \Horde_Mime_Part();
		$send->setContents('Test');
		$localMessage = new LocalMessage();
		$localMessage->setSmimeEncrypt(true);
		$mailAccount = new MailAccount();
		$mailAccount->setUserId('bob');
		$account = new Account($mailAccount);
		$to = new AddressList([Address::fromRaw('Bob', 'bob@test.com')]);
		$cc = new AddressList([]);
		$bcc = new AddressList([]);

		$this->expectException(ServiceException::class);
		$this->callPrivate('applySmimeEncryption', [$localMessage, $to, $cc, $bcc, $account, $send]);
		$this->assertEquals(LocalMessage::STATUS_SMIME_ENCRYPT_NO_CERT_ID, $localMessage->getStatus());
	}

	public function testApplySmimeEncryptionNoAddressCerts(): void {
		$send = new \Horde_Mime_Part();
		$send->setContents('Test');
		$localMessage = new LocalMessage();
		$localMessage->setSmimeEncrypt(true);
		$localMessage->setSmimeCertificateId(1);
		$to = new AddressList([Address::fromRaw('Bob', 'bob@test.com')]);
		$cc = new AddressList([]);
		$bcc = new AddressList([]);
		$mailAccount = new MailAccount();
		$mailAccount->setUserId('bob');
		$account = new Account($mailAccount);

		$this->smimeService->expects(self::once())
			->method('findCertificatesByAddressList')
			->willThrowException(new ServiceException());
		$this->smimeService->expects(self::never())
			->method('findCertificate');
		$this->smimeService->expects(self::never())
			->method('encryptMimePart');

		$this->expectException(ServiceException::class);
		$this->callPrivate('applySmimeEncryption', [$localMessage, $to, $cc, $bcc, $account, $send]);
		$this->assertEquals(LocalMessage::STATUS_SMIME_ENCRYT_FAIL, $localMessage->getStatus());
	}

	public function testApplySmimeEncryptionNoCert(): void {
		$send = new \Horde_Mime_Part();
		$send->setContents('Test');
		$localMessage = new LocalMessage();
		$localMessage->setSmimeEncrypt(true);
		$localMessage->setSmimeCertificateId(1);
		$to = new AddressList([Address::fromRaw('Bob', 'bob@test.com')]);
		$cc = new AddressList([]);
		$bcc = new AddressList([]);
		$mailAccount = new MailAccount();
		$mailAccount->setUserId('bob');
		$account = new Account($mailAccount);
		$smimeCertificate = new SmimeCertificate();
		$smimeCertificate->setCertificate('123');

		$this->smimeService->expects(self::once())
			->method('findCertificatesByAddressList')
			->willReturn([$smimeCertificate]);
		$this->smimeService->expects(self::once())
			->method('findCertificate')
			->willThrowException(new DoesNotExistException(''));
		$this->smimeService->expects(self::never())
			->method('encryptMimePart');

		$this->expectException(ServiceException::class);
		$this->callPrivate('applySmimeEncryption', [$localMessage, $to, $cc, $bcc, $account, $send]);
		$this->assertEquals(LocalMessage::STATUS_SMIME_ENCRYPT_CERT, $localMessage->getStatus());
	}

	public function testApplySmimeEncryptionEncryptFail(): void {
		$send = new \Horde_Mime_Part();
		$send->setContents('Test');
		$localMessage = new LocalMessage();
		$localMessage->setSmimeEncrypt(true);
		$localMessage->setSmimeCertificateId(1);
		$to = new AddressList([Address::fromRaw('Bob', 'bob@test.com')]);
		$cc = new AddressList([]);
		$bcc = new AddressList([]);
		$mailAccount = new MailAccount();
		$mailAccount->setUserId('bob');
		$account = new Account($mailAccount);
		$smimeCertificate = new SmimeCertificate();
		$smimeCertificate->setCertificate('123');

		$this->smimeService->expects(self::once())
			->method('findCertificatesByAddressList')
			->willReturn([$smimeCertificate]);
		$this->smimeService->expects(self::once())
			->method('findCertificate')
			->willReturn($smimeCertificate);
		$this->smimeService->expects(self::once())
			->method('encryptMimePart')
			->willThrowException(new ServiceException());

		$this->expectException(ServiceException::class);
		$this->callPrivate('applySmimeEncryption', [$localMessage, $to, $cc, $bcc, $account, $send]);
		$this->assertEquals(LocalMessage::STATUS_SMIME_ENCRYT_FAIL, $localMessage->getStatus());
	}

	public function testSaveMessageIncludesAttachments(): void {
		$mailAccount = new MailAccount();
		$mailAccount->setUserId('bob');
		$mailAccount->setName('Bob');
		$mailAccount->setEmail('bob@example.com');
		$account = new Account($mailAccount);
		$mailbox = new Mailbox();
		$mailbox->setName('Drafts');

		$localMessage = new LocalMessage();
		$localMessage->setSubject('Hello');
		$localMessage->setBodyPlain('Body');
		$localMessage->setHtml(false);

		$recipient = new Recipient();
		$recipient->setLabel('Bob');
		$recipient->setEmail('bob@test.com');
		$recipient->setType(Recipient::TYPE_TO);

		$this->transmissionService->method('getAddressList')
			->willReturnCallback(function (LocalMessage $message, int $type) use ($recipient) {
				if ($type === Recipient::TYPE_TO) {
					return new AddressList([Address::fromRaw($recipient->getLabel(), $recipient->getEmail())]);
				}
				return new AddressList([]);
			});
		$this->transmissionService->method('getAttachments')
			->willReturn([['type' => 'local', 'id' => 1]]);

		$attachment = new LocalAttachment();
		$attachment->setFileName('test.txt');
		$attachment->setMimeType('text/plain');
		$attachment->setDisposition(LocalAttachment::DISPOSITION_ATTACHMENT);
		$file = new InMemoryFile('test.txt', 'Attachment contents');
		$this->attachmentService->expects(self::once())
			->method('getAttachment')
			->willReturn([$attachment, $file]);

		$this->performanceLogger->method('start')
			->willReturn($this->createMock(PerformanceLoggerTask::class));
		$this->protocolFactory->method('imapClient')
			->willReturn($this->createMock(Horde_Imap_Client_Socket::class));

		$capturedRaw = null;
		$this->messageMapper->expects(self::once())
			->method('save')
			->willReturnCallback(function ($client, $mailboxArg, string $raw) use (&$capturedRaw) {
				$capturedRaw = $raw;
				return 1;
			});

		$this->connector->saveMessage($account, $mailbox, $localMessage);

		$this->assertNotNull($capturedRaw);
		$this->assertStringContainsString('multipart/mixed', (string)$capturedRaw);
		$this->assertStringContainsString('test.txt', (string)$capturedRaw);
		$this->assertStringContainsString('Attachment contents', (string)$capturedRaw);
	}

	private function prepareMessage(?AddressList $to = null): array {
		$mailAccount = new MailAccount();
		$mailAccount->setUserId('bob');
		$mailAccount->setName('Bob');
		$mailAccount->setEmail('bob@example.com');
		$account = new Account($mailAccount);
		$mailbox = new Mailbox();

		$localMessage = new LocalMessage();
		$localMessage->setSubject('Hello');
		$localMessage->setBodyPlain('Body');
		$localMessage->setHtml(false);
		$localMessage->setStatus(LocalMessage::STATUS_RAW);

		$to ??= new AddressList([Address::fromRaw('Alice', 'alice@example.com')]);
		$this->transmissionService->method('getAddressList')
			->willReturnCallback(static fn (LocalMessage $message, int $type) => $type === Recipient::TYPE_TO
				? $to
				: new AddressList([]));
		$this->transmissionService->method('getAttachments')
			->willReturn([]);
		$this->performanceLogger->method('start')
			->willReturn($this->createMock(PerformanceLoggerTask::class));
		$this->protocolFactory->method('imapClient')
			->willReturn($this->createMock(Horde_Imap_Client_Socket::class));

		return [$account, $mailbox, $localMessage];
	}

	private function prepareAiGeneratedMessage(): array {
		$prepared = $this->prepareMessage();
		$prepared[2]->setAiGenerated(true);
		return $prepared;
	}

	public function testSendMessageAddsAiGeneratedHeader(): void {
		[$account, $sentMailbox, $localMessage] = $this->prepareMessage();
		$localMessage->setAiGenerated(true);
		$this->smtpClientFactory->method('create')
			->willReturn(new Horde_Mail_Transport_Null());
		$this->messageMapper->expects(self::once())
			->method('save');

		$this->connector->sendMessage($account, $localMessage, $sentMailbox);

		$this->assertSame(LocalMessage::STATUS_PROCESSED, $localMessage->getStatus());
		$this->assertStringContainsString(LocalMessage::HEADER_AI_GENERATED . ': 1', (string)$localMessage->getRaw());
	}

	public function testSendMessageAddsGovernanceHeader(): void {
		[$account, $sentMailbox, $localMessage] = $this->prepareAiGeneratedMessage();
		$localMessage->setGovernanceLabelId('42');
		$localMessage->setGovernanceRef('abcdefghijklmnopqrstuvwxyz012345');
		$this->smtpClientFactory->method('create')
			->willReturn(new Horde_Mail_Transport_Null());
		$this->governanceLabelService->expects(self::once())
			->method('buildHeaderValue')
			->with('abcdefghijklmnopqrstuvwxyz012345', 'bob')
			->willReturn('ref=abcdefghijklmnopqrstuvwxyz012345; by=bob; sig=00');

		$this->connector->sendMessage($account, $localMessage, $sentMailbox);

		$unfolded = preg_replace('/\r?\n(?=[ \t])/', '', (string)$localMessage->getRaw());
		$this->assertStringContainsString(GovernanceLabelService::HEADER . ': ref=abcdefghijklmnopqrstuvwxyz012345; by=bob; sig=00', (string)$unfolded);
	}

	public function testSendMessageWithoutGovernanceLabel(): void {
		[$account, $sentMailbox, $localMessage] = $this->prepareAiGeneratedMessage();
		$this->smtpClientFactory->method('create')
			->willReturn(new Horde_Mail_Transport_Null());
		$this->governanceLabelService->expects(self::never())
			->method('buildHeaderValue');

		$this->connector->sendMessage($account, $localMessage, $sentMailbox);

		$this->assertStringNotContainsString(GovernanceLabelService::HEADER, (string)$localMessage->getRaw());
	}

	public function testSendMessageWithoutSentCopy(): void {
		[$account, $sentMailbox, $localMessage] = $this->prepareAiGeneratedMessage();
		$account->getMailAccount()->setSaveSentCopy(false);
		$this->smtpClientFactory->method('create')
			->willReturn(new Horde_Mail_Transport_Null());
		$this->messageMapper->expects(self::never())
			->method('save');

		$this->connector->sendMessage($account, $localMessage, $sentMailbox);

		$this->assertSame(LocalMessage::STATUS_PROCESSED, $localMessage->getStatus());
	}

	public function testSentCopyRetryWithoutSentCopy(): void {
		[$account, $sentMailbox, $localMessage] = $this->prepareAiGeneratedMessage();
		$account->getMailAccount()->setSaveSentCopy(false);
		$localMessage->setStatus(LocalMessage::STATUS_IMAP_SENT_MAILBOX_FAIL);
		$localMessage->setRaw('raw');
		$this->smtpClientFactory->expects(self::never())
			->method('create');
		$this->messageMapper->expects(self::never())
			->method('save');

		$this->connector->sendMessage($account, $localMessage, $sentMailbox);

		$this->assertSame(LocalMessage::STATUS_PROCESSED, $localMessage->getStatus());
	}

	public function testSentCopyRetrySavesRawMessage(): void {
		[$account, $sentMailbox, $localMessage] = $this->prepareAiGeneratedMessage();
		$localMessage->setStatus(LocalMessage::STATUS_IMAP_SENT_MAILBOX_FAIL);
		$localMessage->setRaw('raw');
		$this->smtpClientFactory->expects(self::never())
			->method('create');
		$this->messageMapper->expects(self::once())
			->method('save')
			->with(self::anything(), $sentMailbox, 'raw', []);

		$this->connector->sendMessage($account, $localMessage, $sentMailbox);

		$this->assertSame(LocalMessage::STATUS_PROCESSED, $localMessage->getStatus());
	}

	public function testSentCopyRetryWithoutRawMessage(): void {
		[$account, $sentMailbox, $localMessage] = $this->prepareAiGeneratedMessage();
		$localMessage->setStatus(LocalMessage::STATUS_IMAP_SENT_MAILBOX_FAIL);
		$this->messageMapper->expects(self::never())
			->method('save');

		$this->connector->sendMessage($account, $localMessage, $sentMailbox);

		$this->assertSame(LocalMessage::STATUS_ERROR, $localMessage->getStatus());
	}

	private function transportFailingWith(Horde_Smtp_Exception $smtpException): Horde_Mail_Transport {
		$transport = $this->createMock(Horde_Mail_Transport::class);
		$transport->method('send')
			->willThrowException(new Horde_Mail_Exception($smtpException));
		return $transport;
	}

	public function testSendMessageRecipientRejected(): void {
		[$account, $sentMailbox, $localMessage] = $this->prepareAiGeneratedMessage();
		$smtpException = new Horde_Smtp_Exception_Recipients('5.1.1 <nobody@example.com>: Recipient address rejected');
		$smtpException->setSmtpCode(550);
		$smtpException->recipients = ['nobody@example.com'];
		$this->smtpClientFactory->method('create')
			->willReturn($this->transportFailingWith($smtpException));
		$this->messageMapper->expects(self::never())
			->method('save');
		$this->logger->expects(self::once())
			->method('error')
			->with(
				self::stringStartsWith('SMTP error: '),
				self::callback(fn (array $context): bool => $context['smtpErrorCode'] === 550
					&& $context['accountId'] === $account->getId()
					&& array_key_exists('localMessageId', $context)),
			);

		$this->connector->sendMessage($account, $localMessage, $sentMailbox);

		$this->assertSame(LocalMessage::STATUS_ERROR, $localMessage->getStatus());
		$this->assertSame(['nobody@example.com'], $localMessage->getRejectedRecipients());
	}

	private function transportRefusingInternationalizedData(): Horde_Mail_Transport {
		$transport = $this->createMock(Horde_Mail_Transport::class);
		$transport->method('send')
			->willThrowException(new InvalidArgumentException('Server does not support sending internationalized header data.'));
		return $transport;
	}

	public function testSendMessageInternationalizedRecipientUnsupported(): void {
		[$account, $sentMailbox, $localMessage] = $this->prepareMessage(new AddressList([
			Address::fromRaw('Alice', 'alice@example.com'),
			Address::fromRaw('Jörg', 'jörg@example.com'),
		]));
		$this->smtpClientFactory->method('create')
			->willReturn($this->transportRefusingInternationalizedData());
		$this->messageMapper->expects(self::never())
			->method('save');
		$this->logger->expects(self::once())
			->method('error')
			->with(
				self::anything(),
				self::callback(fn (array $context): bool => $context['accountId'] === $account->getId()
					&& array_key_exists('localMessageId', $context)),
			);

		$this->connector->sendMessage($account, $localMessage, $sentMailbox);

		$this->assertSame(LocalMessage::STATUS_ERROR, $localMessage->getStatus());
		$this->assertSame(['jörg@example.com'], $localMessage->getRejectedRecipients());
	}

	public function testSendMessageInternationalizedDomainIsNotReportedAsRejected(): void {
		[$account, $sentMailbox, $localMessage] = $this->prepareMessage(new AddressList([
			Address::fromRaw('X', 'x@bücher.example'),
			Address::fromRaw('Jörg', 'jörg@bücher.example'),
		]));
		$this->smtpClientFactory->method('create')
			->willReturn($this->transportRefusingInternationalizedData());

		$this->connector->sendMessage($account, $localMessage, $sentMailbox);

		$this->assertSame(LocalMessage::STATUS_ERROR, $localMessage->getStatus());
		$this->assertSame(['jörg@bücher.example'], $localMessage->getRejectedRecipients());
	}

	public function testSendMessageUnsupportedDataWithoutInternationalizedRecipient(): void {
		[$account, $sentMailbox, $localMessage] = $this->prepareMessage();
		$this->smtpClientFactory->method('create')
			->willReturn($this->transportRefusingInternationalizedData());

		$this->connector->sendMessage($account, $localMessage, $sentMailbox);

		$this->assertSame(LocalMessage::STATUS_ERROR, $localMessage->getStatus());
		$this->assertSame([], $localMessage->getRejectedRecipients());
	}

	public function testSendMessageInternationalizedRecipientSupported(): void {
		[$account, $sentMailbox, $localMessage] = $this->prepareMessage(new AddressList([
			Address::fromRaw('Jörg', 'jörg@example.com'),
		]));
		$account->getMailAccount()->setSaveSentCopy(false);
		$this->smtpClientFactory->method('create')
			->willReturn(new Horde_Mail_Transport_Null());

		$this->connector->sendMessage($account, $localMessage, $sentMailbox);

		$this->assertSame(LocalMessage::STATUS_PROCESSED, $localMessage->getStatus());
		$this->assertSame([], $localMessage->getRejectedRecipients());
	}

	public function testSendMessageTemporaryRecipientFailureIsNotReportedAsRejected(): void {
		[$account, $sentMailbox, $localMessage] = $this->prepareAiGeneratedMessage();
		$smtpException = new Horde_Smtp_Exception_Recipients('4.1.1 <nobody@example.com>: Recipient address rejected');
		$smtpException->setSmtpCode(450);
		$smtpException->recipients = ['nobody@example.com'];
		$this->smtpClientFactory->method('create')
			->willReturn($this->transportFailingWith($smtpException));
		$this->messageMapper->expects(self::never())
			->method('save');

		$this->connector->sendMessage($account, $localMessage, $sentMailbox);

		$this->assertSame(LocalMessage::STATUS_ERROR, $localMessage->getStatus());
		$this->assertSame([], $localMessage->getRejectedRecipients());
	}

	public function testSendMessageRetriableRecipientRefusalIsNotRejected(): void {
		[$account, $sentMailbox, $localMessage] = $this->prepareAiGeneratedMessage();
		$smtpException = new Horde_Smtp_Exception_Recipients('5.2.2 <nobody@example.com>: Mailbox full');
		$smtpException->setSmtpCode(552);
		$smtpException->recipients = ['nobody@example.com'];
		$this->smtpClientFactory->method('create')
			->willReturn($this->transportFailingWith($smtpException));
		$this->messageMapper->expects(self::never())
			->method('save');

		$this->connector->sendMessage($account, $localMessage, $sentMailbox);

		$this->assertSame(LocalMessage::STATUS_SMPT_SEND_FAIL, $localMessage->getStatus());
		$this->assertSame([], $localMessage->getRejectedRecipients());
	}

	public function testSendMessageSmtpErrorAfterDataIsLoggedWithCode(): void {
		[$account, $sentMailbox, $localMessage] = $this->prepareAiGeneratedMessage();
		$smtpException = new Horde_Smtp_Exception('Transaction failed');
		$smtpException->setSmtpCode(554);
		$this->smtpClientFactory->method('create')
			->willReturn($this->transportFailingWith($smtpException));
		$this->logger->expects(self::once())
			->method('error')
			->with(
				self::stringStartsWith('SMTP error: '),
				self::callback(fn (array $context): bool => $context['smtpErrorCode'] === 554),
			);

		$this->connector->sendMessage($account, $localMessage, $sentMailbox);

		$this->assertSame(LocalMessage::STATUS_ERROR, $localMessage->getStatus());
		$this->assertSame([], $localMessage->getRejectedRecipients());
	}

	public function testSendMessageNonSmtpFailureIsLoggedWithoutCode(): void {
		[$account, $sentMailbox, $localMessage] = $this->prepareAiGeneratedMessage();
		$transport = $this->createMock(Horde_Mail_Transport::class);
		$transport->method('send')
			->willThrowException(new Horde_Mail_Exception('broken'));
		$this->smtpClientFactory->method('create')
			->willReturn($transport);
		$this->logger->expects(self::once())
			->method('error')
			->with(
				'broken',
				self::callback(fn (array $context): bool => !array_key_exists('smtpErrorCode', $context)),
			);

		$this->connector->sendMessage($account, $localMessage, $sentMailbox);

		$this->assertSame(LocalMessage::STATUS_ERROR, $localMessage->getStatus());
		$this->assertSame([], $localMessage->getRejectedRecipients());
	}

	public function testSendMessageSentCopyFailure(): void {
		[$account, $sentMailbox, $localMessage] = $this->prepareAiGeneratedMessage();
		$this->smtpClientFactory->method('create')
			->willReturn(new Horde_Mail_Transport_Null());
		$this->messageMapper->expects(self::once())
			->method('save')
			->willThrowException(new Horde_Imap_Client_Exception('append failed'));
		$this->logger->expects(self::once())
			->method('error');

		$this->connector->sendMessage($account, $localMessage, $sentMailbox);

		$this->assertSame(LocalMessage::STATUS_IMAP_SENT_MAILBOX_FAIL, $localMessage->getStatus());
	}

	public function testSendMessageRetriableSmtpErrorIsLoggedAsWarningFirstTime(): void {
		[$account, $sentMailbox, $localMessage] = $this->prepareAiGeneratedMessage();
		$smtpException = new Horde_Smtp_Exception('Mailbox full');
		$smtpException->setSmtpCode(552);
		$smtpException->setEnhancedSmtpCode('5.2.2');
		$this->smtpClientFactory->method('create')
			->willReturn($this->transportFailingWith($smtpException));
		$this->logger->expects(self::once())
			->method('log')
			->with(
				LogLevel::WARNING,
				self::stringStartsWith('SMTP error: '),
				self::callback(fn (array $context): bool => $context['smtpErrorCode'] === 552),
			);
		$this->logger->expects(self::never())
			->method('error');

		$this->connector->sendMessage($account, $localMessage, $sentMailbox);

		$this->assertSame(LocalMessage::STATUS_SMPT_SEND_FAIL, $localMessage->getStatus());
	}

	/**
	 * @dataProvider dataMessageTooLarge
	 */
	public function testSendMessageTooLarge(string $enhancedCode): void {
		[$account, $sentMailbox, $localMessage] = $this->prepareAiGeneratedMessage();
		$smtpException = new Horde_Smtp_Exception('Message size exceeds fixed limit');
		$smtpException->setSmtpCode(552);
		$smtpException->setEnhancedSmtpCode($enhancedCode);
		$this->smtpClientFactory->method('create')
			->willReturn($this->transportFailingWith($smtpException));
		$this->logger->expects(self::once())
			->method('error')
			->with(self::stringStartsWith('SMTP error: '), self::anything());

		$this->connector->sendMessage($account, $localMessage, $sentMailbox);

		$this->assertSame(LocalMessage::STATUS_MESSAGE_TOO_LARGE, $localMessage->getStatus());
	}

	public function testSendMessageTooLargeForRecipient(): void {
		[$account, $sentMailbox, $localMessage] = $this->prepareAiGeneratedMessage();
		$smtpException = new Horde_Smtp_Exception_Recipients('Message too large for this recipient');
		$smtpException->setSmtpCode(552);
		$smtpException->setEnhancedSmtpCode('5.2.3');
		$smtpException->recipients = ['alice@example.com'];
		$this->smtpClientFactory->method('create')
			->willReturn($this->transportFailingWith($smtpException));

		$this->connector->sendMessage($account, $localMessage, $sentMailbox);

		$this->assertSame(LocalMessage::STATUS_MESSAGE_TOO_LARGE, $localMessage->getStatus());
		$this->assertSame(['alice@example.com'], $localMessage->getRejectedRecipients());
	}

	public static function dataMessageTooLarge(): \Iterator {
		yield 'message too big for system' => ['5.3.4'];
		yield 'message length exceeds administrative limit' => ['5.2.3'];
	}

	public function testSendMessageRetriableSmtpErrorIsLoggedAsInfoOnRetry(): void {
		[$account, $sentMailbox, $localMessage] = $this->prepareAiGeneratedMessage();
		$localMessage->setStatus(LocalMessage::STATUS_SMPT_SEND_FAIL);
		$smtpException = new Horde_Smtp_Exception('Mailbox full');
		$smtpException->setSmtpCode(552);
		$this->smtpClientFactory->method('create')
			->willReturn($this->transportFailingWith($smtpException));
		$this->logger->expects(self::once())
			->method('log')
			->with(LogLevel::INFO, self::stringStartsWith('SMTP error: '), self::anything());
		$this->logger->expects(self::never())
			->method('error');

		$this->connector->sendMessage($account, $localMessage, $sentMailbox);

		$this->assertSame(LocalMessage::STATUS_SMPT_SEND_FAIL, $localMessage->getStatus());
	}

	public function testSendMessageSmimeFailureIsLoggedAsErrorFirstTime(): void {
		[$account, $sentMailbox, $localMessage] = $this->prepareAiGeneratedMessage();
		$localMessage->setSmimeSign(true);
		$this->logger->expects(self::once())
			->method('log')
			->with(
				LogLevel::ERROR,
				'Could not send message: Requested S/MIME signature without certificate id',
				self::anything(),
			);

		$this->connector->sendMessage($account, $localMessage, $sentMailbox);

		$this->assertSame(LocalMessage::STATUS_SMIME_SIGN_NO_CERT_ID, $localMessage->getStatus());
	}

	public function testSendMessageSmimeFailureIsLoggedAsInfoOnRetry(): void {
		[$account, $sentMailbox, $localMessage] = $this->prepareAiGeneratedMessage();
		$localMessage->setSmimeSign(true);
		$localMessage->setStatus(LocalMessage::STATUS_SMIME_SIGN_NO_CERT_ID);
		$this->logger->expects(self::once())
			->method('log')
			->with(
				LogLevel::INFO,
				'Could not send message: Requested S/MIME signature without certificate id',
				self::anything(),
			);

		$this->connector->sendMessage($account, $localMessage, $sentMailbox);

		$this->assertSame(LocalMessage::STATUS_SMIME_SIGN_NO_CERT_ID, $localMessage->getStatus());
	}

	public function testSendMessageEncryptedSentCopyHasMimeVersion(): void {
		[$account, $sentMailbox, $localMessage] = $this->prepareMessage();
		$localMessage->setSmimeEncrypt(true);
		$localMessage->setSmimeCertificateId(1);
		$this->smimeService->expects(self::once())
			->method('encryptMimePart')
			->willReturn(Horde_Mime_Part::parseMessage(
				"Content-Type: application/pkcs7-mime; smime-type=enveloped-data\nContent-Transfer-Encoding: base64\n\nY2lwaGVydGV4dA==",
				['forcemime' => true],
			));
		$this->smtpClientFactory->method('create')
			->willReturn(new Horde_Mail_Transport_Null());
		$this->messageMapper->expects(self::once())
			->method('save');

		$this->connector->sendMessage($account, $localMessage, $sentMailbox);

		$this->assertMatchesRegularExpression('/^MIME-Version: 1\.0$/mi', (string)$localMessage->getRaw());
		$this->assertMatchesRegularExpression('/^Content-Type: application\/pkcs7-mime/mi', (string)$localMessage->getRaw());
	}

	public function testSentCopyRetryFailureIsLoggedAsInfo(): void {
		[$account, $sentMailbox, $localMessage] = $this->prepareAiGeneratedMessage();
		$localMessage->setStatus(LocalMessage::STATUS_IMAP_SENT_MAILBOX_FAIL);
		$localMessage->setRaw('raw');
		$this->messageMapper->expects(self::once())
			->method('save')
			->willThrowException(new Horde_Imap_Client_Exception('append failed'));
		$this->logger->expects(self::once())
			->method('info')
			->with(self::stringStartsWith('Copy to sent mailbox failed'), self::anything());
		$this->logger->expects(self::never())
			->method('error');

		$this->connector->sendMessage($account, $localMessage, $sentMailbox);

		$this->assertSame(LocalMessage::STATUS_IMAP_SENT_MAILBOX_FAIL, $localMessage->getStatus());
	}

	public function testSaveMessageAddsAiGeneratedHeader(): void {
		[$account, $mailbox, $localMessage] = $this->prepareMessage();
		$localMessage->setAiGenerated(true);
		$capturedRaw = null;
		$this->messageMapper->expects(self::once())
			->method('save')
			->willReturnCallback(function ($client, $mailboxArg, string $raw) use (&$capturedRaw) {
				$capturedRaw = $raw;
				return 1;
			});

		$this->connector->saveMessage($account, $mailbox, $localMessage);

		$this->assertStringContainsString(LocalMessage::HEADER_AI_GENERATED . ': 1', (string)$capturedRaw);
	}

	public function testSaveMessageAddsGovernanceDraftHeader(): void {
		[$account, $mailbox, $localMessage] = $this->prepareAiGeneratedMessage();
		$this->governanceLabelService->expects(self::once())
			->method('buildDraftHeaderValue')
			->with($localMessage, 'bob')
			->willReturn('label=42; reason=; sources=; by=bob; sig=00');
		$capturedRaw = null;
		$this->messageMapper->expects(self::once())
			->method('save')
			->willReturnCallback(function ($client, $mailboxArg, string $raw) use (&$capturedRaw) {
				$capturedRaw = $raw;
				return 1;
			});

		$this->connector->saveMessage($account, $mailbox, $localMessage);

		$unfolded = preg_replace('/\r?\n(?=[ \t])/', '', (string)$capturedRaw);
		$this->assertStringContainsString(GovernanceLabelService::DRAFT_HEADER . ': label=42; reason=; sources=; by=bob; sig=00', (string)$unfolded);
	}

	public function testSaveMessageWithoutGovernanceLabel(): void {
		[$account, $mailbox, $localMessage] = $this->prepareAiGeneratedMessage();
		$this->governanceLabelService->method('buildDraftHeaderValue')
			->willReturn(null);
		$capturedRaw = null;
		$this->messageMapper->expects(self::once())
			->method('save')
			->willReturnCallback(function ($client, $mailboxArg, string $raw) use (&$capturedRaw) {
				$capturedRaw = $raw;
				return 1;
			});

		$this->connector->saveMessage($account, $mailbox, $localMessage);

		$this->assertStringNotContainsString(GovernanceLabelService::DRAFT_HEADER, (string)$capturedRaw);
	}

	public function testSaveMessageKeepsBcc(): void {
		$mailAccount = new MailAccount();
		$mailAccount->setUserId('bob');
		$mailAccount->setName('Bob');
		$mailAccount->setEmail('bob@example.com');
		$account = new Account($mailAccount);
		$localMessage = new LocalMessage();
		$localMessage->setSubject('Hello');
		$localMessage->setBodyPlain('Body');

		$this->transmissionService->method('getAddressList')
			->willReturnCallback(static fn (LocalMessage $message, int $type) => match ($type) {
				Recipient::TYPE_TO => new AddressList([Address::fromRaw('Alice', 'alice@example.com')]),
				Recipient::TYPE_BCC => new AddressList([Address::fromRaw('Carol', 'carol@example.com')]),
				default => new AddressList([]),
			});
		$this->transmissionService->method('getAttachments')
			->willReturn([]);
		$this->performanceLogger->method('start')
			->willReturn($this->createMock(PerformanceLoggerTask::class));
		$this->protocolFactory->method('imapClient')
			->willReturn($this->createMock(Horde_Imap_Client_Socket::class));
		$capturedRaw = null;
		$this->messageMapper->expects(self::once())
			->method('save')
			->willReturnCallback(function ($client, $mailboxArg, string $raw) use (&$capturedRaw) {
				$capturedRaw = $raw;
				return 1;
			});

		$this->connector->saveMessage($account, new Mailbox(), $localMessage, ['$draft']);

		$this->assertMatchesRegularExpression('/^Bcc: Carol <carol@example\.com>$/mi', $capturedRaw);
		$this->assertMatchesRegularExpression('/^Message-ID: /mi', $capturedRaw);
		$this->assertMatchesRegularExpression('/^MIME-Version: 1\.0$/mi', $capturedRaw);
	}

	private function imapAccount(): Account {
		$mailAccount = new MailAccount();
		$mailAccount->setUserId('bob');
		$mailAccount->setName('Bob');
		$mailAccount->setEmail('bob@example.com');
		return new Account($mailAccount);
	}

	private function sharedImapClient(): Horde_Imap_Client_Socket&MockObject {
		$client = $this->createMock(Horde_Imap_Client_Socket::class);
		$client->expects(self::never())
			->method('logout');
		$this->protocolFactory->method('imapClient')
			->willReturn($client);
		return $client;
	}

	public function testRetryCopyToSentKeepsSharedClient(): void {
		$this->sharedImapClient();
		$message = new LocalMessage();
		$message->setStatus(LocalMessage::STATUS_IMAP_SENT_MAILBOX_FAIL);
		$message->setRaw('raw message');
		$this->messageMapper->expects(self::once())
			->method('save');

		$this->connector->sendMessage($this->imapAccount(), $message, new Mailbox());

		self::assertSame(LocalMessage::STATUS_PROCESSED, $message->getStatus());
	}

	public function testRetryCopyToSentFailureKeepsSharedClient(): void {
		$this->sharedImapClient();
		$message = new LocalMessage();
		$message->setStatus(LocalMessage::STATUS_IMAP_SENT_MAILBOX_FAIL);
		$message->setRaw('raw message');
		$this->messageMapper->method('save')
			->willThrowException(new Horde_Imap_Client_Exception('Connection lost'));

		$this->connector->sendMessage($this->imapAccount(), $message, new Mailbox());

		self::assertSame(LocalMessage::STATUS_IMAP_SENT_MAILBOX_FAIL, $message->getStatus());
	}

	public function testSaveMessageFailureKeepsSharedClient(): void {
		$this->sharedImapClient();
		$mailbox = new Mailbox();
		$mailbox->setName('Drafts');
		$message = new LocalMessage();
		$message->setSubject('Hello');
		$message->setBodyPlain('Body');
		$message->setHtml(false);
		$this->transmissionService->method('getAddressList')
			->willReturn(new AddressList([]));
		$this->transmissionService->method('getAttachments')
			->willReturn([]);
		$this->performanceLogger->method('start')
			->willReturn($this->createMock(PerformanceLoggerTask::class));
		$this->messageMapper->method('save')
			->willThrowException(new Horde_Imap_Client_Exception('APPEND failed'));
		$this->expectException(ServiceException::class);

		$this->connector->saveMessage($this->imapAccount(), $mailbox, $message);
	}

	public function testSendMdnKeepsSharedClient(): void {
		$client = $this->sharedImapClient();
		$client->method('fetch')
			->willReturn(new Horde_Imap_Client_Fetch_Results());
		$mailbox = new Mailbox();
		$mailbox->setName('INBOX');
		$message = new Message();
		$message->setId(1);
		$message->setUid(42);
		$this->expectException(ServiceException::class);
		$this->expectExceptionMessage('Message "1" not found.');

		$this->connector->sendMdn($this->imapAccount(), $mailbox, $message);
	}

	public function testSaveMessageAddsReplyHeaders(): void {
		[$account, $mailbox, $localMessage] = $this->prepareMessage();
		$localMessage->setInReplyToMessageId('<original@example.com>');
		$capturedRaw = null;
		$this->messageMapper->expects(self::once())
			->method('save')
			->willReturnCallback(function ($client, $mailboxArg, string $raw) use (&$capturedRaw) {
				$capturedRaw = $raw;
				return 1;
			});

		$this->connector->saveMessage($account, $mailbox, $localMessage, ['$draft']);

		$this->assertMatchesRegularExpression('/^In-Reply-To: <original@example\.com>$/mi', $capturedRaw);
		$this->assertMatchesRegularExpression('/^References: <original@example\.com>$/mi', $capturedRaw);
	}
}
