<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2024 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\Service;

use ChristophWurst\Nextcloud\Testing\TestCase;
use Horde_Mime_Part;
use OCA\Mail\Account;
use OCA\Mail\Address;
use OCA\Mail\AddressList;
use OCA\Mail\Db\LocalAttachment;
use OCA\Mail\Db\LocalMessage;
use OCA\Mail\Db\MailAccount;
use OCA\Mail\Db\Recipient;
use OCA\Mail\Db\SmimeCertificate;
use OCA\Mail\Exception\AttachmentNotFoundException;
use OCA\Mail\Exception\ServiceException;
use OCA\Mail\Exception\SmimeSignException;
use OCA\Mail\Service\Attachment\AttachmentService;
use OCA\Mail\Service\DataUri\DataUriParser;
use OCA\Mail\Service\GroupsIntegration;
use OCA\Mail\Service\MimeMessage;
use OCA\Mail\Service\SmimeService;
use OCA\Mail\Service\TransmissionService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\Files\SimpleFS\InMemoryFile;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;

final class TransmissionServiceTest extends TestCase {

	private GroupsIntegration&MockObject $groupsIntegration;
	private AttachmentService&MockObject $attachmentService;
	private LoggerInterface&MockObject $logger;
	private SmimeService&MockObject $smimeService;
	private MockObject|TransmissionService $transmissionService;

	protected function setUp(): void {
		parent::setUp();

		$this->attachmentService = $this->createMock(AttachmentService::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->groupsIntegration = $this->createMock(GroupsIntegration::class);
		$this->smimeService = $this->createMock(SmimeService::class);
		$this->transmissionService = new TransmissionService(
			$this->groupsIntegration,
			$this->attachmentService,
			$this->logger,
			new MimeMessage(new DataUriParser()),
			$this->smimeService,
		);
	}

	public function testGetAddressList(): void {
		$expected = new AddressList([Address::fromRaw('Bob', 'bob@test.com')]);
		$recipient = new Recipient();
		$recipient->setLabel('Bob');
		$recipient->setEmail('bob@test.com');
		$recipient->setType(Recipient::TYPE_TO);
		$localMessage = new LocalMessage();
		$localMessage->setRecipients([$recipient]);

		$this->groupsIntegration->expects(self::once())
			->method('expand')
			->with([$recipient], 'sender')
			->willReturn([$recipient]);

		$actual = $this->transmissionService->getAddressList($localMessage, Recipient::TYPE_TO, 'sender');
		$this->assertEquals($expected, $actual);
	}

	public function testGetAttachments(): void {
		$id = 1;
		$expected = [[
			'type' => 'local',
			'id' => $id
		]];
		$attachment = new LocalAttachment();
		$attachment->setId($id);
		$localMessage = new LocalMessage();
		$localMessage->setAttachments([$attachment]);

		$actual = $this->transmissionService->getAttachments($localMessage);
		$this->assertEquals($expected, $actual);
	}

	public function testGetAttachmentContent(): void {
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

		$content = $this->transmissionService->getAttachmentContent($account, ['id' => 1, 'type' => 'local']);

		$this->assertEquals([
			'content' => "Hello, I'm a test file.",
			'type' => 'text/plain',
			'name' => 'test.txt',
			'disposition' => 'attachment',
			'contentId' => null,
		], $content);
	}

	public function testGetAttachmentContentInlineWithContentId(): void {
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

		$content = $this->transmissionService->getAttachmentContent($account, ['id' => 1, 'type' => 'local']);

		$this->assertEquals('fake png content', $content['content']);
		$this->assertEquals('inline', $content['disposition']);
		$this->assertEquals('img001@example.com', $content['contentId']);
		$this->assertEquals('logo.png', $content['name']);
	}

	public function testGetAttachmentContentNoId(): void {
		$mailAccount = new MailAccount();
		$mailAccount->setUserId('bob');
		$account = new Account($mailAccount);

		$this->logger->expects(self::once())
			->method('warning');

		$content = $this->transmissionService->getAttachmentContent($account, ['type' => 'local']);

		$this->assertNull($content);
	}

	public function testGetAttachmentContentNotFound(): void {
		$mailAccount = new MailAccount();
		$mailAccount->setUserId('bob');
		$account = new Account($mailAccount);

		$this->attachmentService->expects(self::once())
			->method('getAttachment')
			->willThrowException(new AttachmentNotFoundException());
		$this->logger->expects(self::once())
			->method('warning');

		$content = $this->transmissionService->getAttachmentContent($account, ['id' => 1, 'type' => 'local']);

		$this->assertNull($content);
	}

	private function buildAttachmentPart(Account $account, array $attachmentRef): Horde_Mime_Part {
		$message = new LocalMessage();
		$message->setBodyPlain('Body');

		$mimePart = $this->transmissionService->buildMimePart($account, $message, [$attachmentRef], false);

		$parts = iterator_to_array($mimePart->partIterator(), false);
		return end($parts);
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

		$part = $this->buildAttachmentPart($account, ['id' => 1, 'type' => 'local']);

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

		$part = $this->buildAttachmentPart($account, ['id' => 1, 'type' => 'local']);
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

		$part = $this->buildAttachmentPart($account, ['id' => 1, 'type' => 'local']);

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

		$this->buildAttachmentPart($account, ['type' => 'local']);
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

		$this->buildAttachmentPart($account, ['id' => 1, 'type' => 'local']);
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

		$part = $this->buildAttachmentPart($account, ['id' => 1, 'type' => 'local']);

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

		$part = $this->buildAttachmentPart($account, ['id' => 1, 'type' => 'local']);

		$this->assertEquals('', $part->getDisposition());
	}

	public function testBuildHeaders(): void {
		$message = new LocalMessage();
		$message->setSubject('Hello');
		$message->setInReplyToMessageId('<parent@example.com>');
		$message->setAiGenerated(true);

		$headers = $this->transmissionService->buildHeaders(
			$message,
			Address::fromRaw('Bob', 'bob@example.com'),
			new AddressList([Address::fromRaw('Alice', 'alice@example.com')]),
			new AddressList([Address::fromRaw('Carol', 'carol@example.com')]),
			new AddressList([Address::fromRaw('Dave', 'dave@example.com')]),
		)->toArray();

		$this->assertSame(
			['Date', 'Message-ID', 'From', 'To', 'Cc', 'Bcc', 'Subject', 'References', 'In-Reply-To', LocalMessage::HEADER_AI_GENERATED],
			array_keys($headers),
		);
		$this->assertSame('Bob <bob@example.com>', $headers['From']);
		$this->assertSame('Alice <alice@example.com>', $headers['To']);
		$this->assertSame('Carol <carol@example.com>', $headers['Cc']);
		$this->assertSame('Dave <dave@example.com>', $headers['Bcc']);
		$this->assertSame('Hello', $headers['Subject']);
		$this->assertSame('<parent@example.com>', $headers['References']);
		$this->assertSame('<parent@example.com>', $headers['In-Reply-To']);
		$this->assertSame('1', $headers[LocalMessage::HEADER_AI_GENERATED]);
	}

	public function testBuildHeadersOmitsWhatIsNotSet(): void {
		$headers = $this->transmissionService->buildHeaders(
			new LocalMessage(),
			Address::fromRaw('Bob', 'bob@example.com'),
			new AddressList([Address::fromRaw('Alice', 'alice@example.com')]),
			new AddressList([]),
			new AddressList([]),
		)->toArray();

		$this->assertSame(['Date', 'Message-ID', 'From', 'To'], array_keys($headers));
	}

	public function testApplySmimeSignature(): void {
		$send = new Horde_Mime_Part();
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

		$this->transmissionService->applySmimeSignature($localMessage, $account, $send);
		$this->assertEquals(LocalMessage::STATUS_RAW, $localMessage->getStatus());
	}

	public function testApplySmimeSignatureNoCertId(): void {
		$send = new Horde_Mime_Part();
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

		try {
			$this->transmissionService->applySmimeSignature($localMessage, $account, $send);
			$this->fail('Expected ServiceException');
		} catch (ServiceException) {
			$this->assertEquals(LocalMessage::STATUS_SMIME_SIGN_NO_CERT_ID, $localMessage->getStatus());
		}
	}

	public function testApplySmimeSignatureNoCertFound(): void {
		$send = new Horde_Mime_Part();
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

		try {
			$this->transmissionService->applySmimeSignature($localMessage, $account, $send);
			$this->fail('Expected ServiceException');
		} catch (ServiceException) {
			$this->assertEquals(LocalMessage::STATUS_SMIME_SIGN_CERT, $localMessage->getStatus());
		}
	}

	public function testApplySmimeSignatureFailedSigning(): void {
		$send = new Horde_Mime_Part();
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

		try {
			$this->transmissionService->applySmimeSignature($localMessage, $account, $send);
			$this->fail('Expected ServiceException');
		} catch (ServiceException) {
			$this->assertEquals(LocalMessage::STATUS_SMIME_SIGN_FAIL, $localMessage->getStatus());
		}
	}

	public function testApplySmimeEncryption(): void {
		$send = new Horde_Mime_Part();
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

		$this->transmissionService->applySmimeEncryption($localMessage, $to, $cc, $bcc, $account, $send);
		$this->assertEquals(LocalMessage::STATUS_RAW, $localMessage->getStatus());
	}

	public function testApplySmimeEncryptionNoCertId(): void {
		$send = new Horde_Mime_Part();
		$send->setContents('Test');
		$localMessage = new LocalMessage();
		$localMessage->setSmimeEncrypt(true);
		$mailAccount = new MailAccount();
		$mailAccount->setUserId('bob');
		$account = new Account($mailAccount);
		$to = new AddressList([Address::fromRaw('Bob', 'bob@test.com')]);
		$cc = new AddressList([]);
		$bcc = new AddressList([]);

		try {
			$this->transmissionService->applySmimeEncryption($localMessage, $to, $cc, $bcc, $account, $send);
			$this->fail('Expected ServiceException');
		} catch (ServiceException) {
			$this->assertEquals(LocalMessage::STATUS_SMIME_ENCRYPT_NO_CERT_ID, $localMessage->getStatus());
		}
	}

	public function testApplySmimeEncryptionNoAddressCerts(): void {
		$send = new Horde_Mime_Part();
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

		try {
			$this->transmissionService->applySmimeEncryption($localMessage, $to, $cc, $bcc, $account, $send);
			$this->fail('Expected ServiceException');
		} catch (ServiceException) {
			$this->assertEquals(LocalMessage::STATUS_SMIME_ENCRYT_FAIL, $localMessage->getStatus());
		}
	}

	public function testApplySmimeEncryptionNoCert(): void {
		$send = new Horde_Mime_Part();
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

		try {
			$this->transmissionService->applySmimeEncryption($localMessage, $to, $cc, $bcc, $account, $send);
			$this->fail('Expected ServiceException');
		} catch (ServiceException) {
			$this->assertEquals(LocalMessage::STATUS_SMIME_ENCRYPT_CERT, $localMessage->getStatus());
		}
	}

	public function testApplySmimeEncryptionEncryptFail(): void {
		$send = new Horde_Mime_Part();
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

		try {
			$this->transmissionService->applySmimeEncryption($localMessage, $to, $cc, $bcc, $account, $send);
			$this->fail('Expected ServiceException');
		} catch (ServiceException) {
			$this->assertEquals(LocalMessage::STATUS_SMIME_ENCRYT_FAIL, $localMessage->getStatus());
		}
	}
}
