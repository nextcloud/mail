<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2016-2024 Nextcloud GmbH and Nextcloud contributors
 * SPDX-FileCopyrightText: 2014-2016 ownCloud, Inc.
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Mail\Tests\Unit\Model;

use ChristophWurst\Nextcloud\Testing\TestCase;
use Horde_Imap_Client;
use Horde_Imap_Client_Data_Fetch;
use Horde_Imap_Client_DateTime;
use Horde_Mime_Part;
use OCA\Mail\AddressList;
use OCA\Mail\Db\Tag;
use OCA\Mail\Html\ProxyHmacGenerator;
use OCA\Mail\Model\IMAPMessage;
use OCA\Mail\Service\Html;
use OCP\IRequest;
use OCP\IURLGenerator;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;
use RuntimeException;

final class IMAPMessageTest extends TestCase {
	private Html&MockObject $htmlService;

	protected function setUp(): void {
		$this->htmlService = $this->createMock(Html::class);
	}

	public function testIconvHtmlMessage(): void {
		$urlGenerator = $this->getMockBuilder(IURLGenerator::class)
			->disableOriginalConstructor()
			->getMock();
		//linkToRoute 'mail.proxy.proxy'
		$urlGenerator->expects($this->any())
			->method('linkToRoute')
			->willReturnCallback(fn ($url) => "https://docs.example.com/server/go.php?to=$url");
		$request = $this->getMockBuilder(IRequest::class)
			->disableOriginalConstructor()
			->getMock();
		$hmacGenerator = $this->createStub(ProxyHmacGenerator::class);
		$htmlService = new Html($urlGenerator, $request, $hmacGenerator, $this->createStub(LoggerInterface::class));

		$part = Horde_Mime_Part::parseMessage(file_get_contents(__DIR__ . '/../../data/mail-message-123.txt'),
			['level' => 1]);
		$plainTextBody = $part[$part->findBody('plain')]->getContents();
		$htmlBody = $part[$part->findBody('html')]->getContents();

		$inlineAttachmentPart = $part->getPart(2);
		$message = new IMAPMessage(
			1234,
			'<1576747741.9.1432038946316.JavaMail.root@ip-172-32-11-10>',
			[],
			AddressList::parse('from@mail.com'),
			AddressList::parse('to@mail.com'),
			AddressList::parse('cc@mail.com'),
			AddressList::parse('bcc@mail.com'),
			AddressList::parse('reply-to@mail.com'),
			'core/master has new results',
			$plainTextBody,
			$htmlBody,
			true,
			[],
			[],
			false,
			[],
			new Horde_Imap_Client_DateTime('2016-01-01 00:00:00'),
			'',
			'disposition',
			false,
			false,
			[],
			null,
			false,
			'',
			'',
			false,
			false,
			false,
			$htmlService,
			false,
		);

		$actualHtmlBody = $message->getHtmlBody(123);
		$this->assertGreaterThan(1000, strlen($actualHtmlBody));

		$actualPlainTextBody = $message->getPlainBody();
		$this->assertEquals($plainTextBody, $actualPlainTextBody);
	}

	private function createHtmlMessage(): IMAPMessage {
		return new IMAPMessage(
			1234,
			'<memo-test@example.com>',
			[],
			AddressList::parse('from@mail.com'),
			AddressList::parse('to@mail.com'),
			AddressList::parse('cc@mail.com'),
			AddressList::parse('bcc@mail.com'),
			AddressList::parse('reply-to@mail.com'),
			'subject',
			'plain body',
			'<p>html body</p>',
			true,
			[],
			[],
			false,
			[],
			new Horde_Imap_Client_DateTime('2016-01-01 00:00:00'),
			'',
			'disposition',
			false,
			false,
			[],
			null,
			false,
			'',
			'',
			false,
			false,
			false,
			$this->htmlService,
			false,
		);
	}

	public function testGetHtmlBodyIsMemoized(): void {
		$this->htmlService->expects($this->exactly(2))
			->method('sanitizeHtmlMailBody')
			->willReturnCallback(fn (int $id): string => "<p>$id</p>");
		$message = $this->createHtmlMessage();

		$first = $message->getHtmlBody(123);
		$second = $message->getHtmlBody(123);
		$other = $message->getHtmlBody(456);

		$this->assertSame('<p>123</p>', $first);
		$this->assertSame('<p>123</p>', $second);
		$this->assertSame('<p>456</p>', $other);
	}

	public function testGetHtmlBodyCacheDistinguishesUrlModes(): void {
		$this->htmlService->expects($this->exactly(3))
			->method('sanitizeHtmlMailBody')
			->willReturnCallback(static fn (int $id, string $body, array $attachments, bool $absoluteUrls): string
				=> $absoluteUrls ? '<img src="https://cloud.example.test/attachment">' : '<img src="/attachment">',
			);
		$message = $this->createHtmlMessage();

		$this->assertSame('<img src="https://cloud.example.test/attachment">', $message->getFullMessage(123)['body']);
		$this->assertSame('<img src="/attachment">', $message->getHtmlBody(123, absoluteUrls: false));
		$this->assertSame('<img src="/attachment">', $message->getFullMessage(123, absoluteUrls: false)['body']);
		$this->assertSame('<img src="https://cloud.example.test/attachment">', $message->getFullMessage(123)['body']);
	}

	public function testGetHtmlBodyIsNotMemoizedWhenSanitizingFails(): void {
		$failed = false;
		$this->htmlService->method('sanitizeHtmlMailBody')
			->willReturnCallback(function (int $id) use (&$failed): string {
				if ($id === 456 && !$failed) {
					$failed = true;
					throw new RuntimeException('sanitizing failed');
				}
				return "<p>$id</p>";
			});
		$message = $this->createHtmlMessage();
		$message->getHtmlBody(123);
		try {
			$message->getHtmlBody(456);
		} catch (RuntimeException) {
		}

		$retry = $message->getHtmlBody(456);

		$this->assertSame('<p>456</p>', $retry);
	}

	public function testSerialize(): void {
		$data = new Horde_Imap_Client_Data_Fetch();
		$data->setUid(1234);
		$m = new IMAPMessage(
			1234,
			'foo',
			[ Horde_Imap_Client::FLAG_SEEN, Tag::LABEL_IMPORTANT ],
			AddressList::parse('from@mail.com'),
			AddressList::parse('to@mail.com'),
			AddressList::parse('cc@mail.com'),
			AddressList::parse('bcc@mail.com'),
			AddressList::parse('reply-to@mail.com'),
			'subject',
			'',
			'',
			true,
			[],
			[],
			false,
			[],
			new Horde_Imap_Client_DateTime('2016-01-01 00:00:00'),
			'',
			'disposition',
			false,
			false,
			[],
			null,
			false,
			null,
			'',
			false,
			false,
			false,
			$this->htmlService,
			false,
		);

		$json = $m->jsonSerialize();

		$this->assertEquals([
			'uid' => 1234,
			'messageId' => 'foo',
			'from' => [ [ 'label' => 'from@mail.com', 'email' => 'from@mail.com' ] ],
			'to' => [ [ 'label' => 'to@mail.com', 'email' => 'to@mail.com' ] ],
			'cc' => [ [ 'label' => 'cc@mail.com', 'email' => 'cc@mail.com' ] ],
			'bcc' => [ [ 'label' => 'bcc@mail.com', 'email' => 'bcc@mail.com' ] ],
			'replyTo' => [ [ 'label' => 'reply-to@mail.com', 'email' => 'reply-to@mail.com' ] ],
			'subject' => 'subject',
			'dateInt' => 1451606400,
			'flags' => [
				'seen' => true,
				'flagged' => false,
				'answered' => false,
				'deleted' => false,
				'draft' => false,
				'forwarded' => false,
				'hasAttachments' => false,
				'$mdnsent' => false,
				'important' => true,
			],
			'unsubscribeUrl' => null,
			'isOneClickUnsubscribe' => false,
			'unsubscribeMailto' => null,
			'hasHtmlBody' => true,
			'dispositionNotificationTo' => 'disposition',
			'hasDkimSignature' => false,
			'phishingDetails' => [],
			'scheduling' => [],
			'isPgpMimeEncrypted' => false,
			'hasAiGeneratedHeader' => false,
		], $json);
		$this->assertEquals(1234, $json['uid']);
	}
}
