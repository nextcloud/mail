<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2023 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Service;

use ChristophWurst\Nextcloud\Testing\TestCase;
use Horde_Imap_Client_Data_Fetch;
use Horde_Mime_Headers;
use Horde_Mime_Headers_ContentParam_ContentType;
use Horde_Mime_Part;
use OCA\Mail\Address;
use OCA\Mail\AddressList;
use OCA\Mail\Db\SmimeCertificate;
use OCA\Mail\Db\SmimeCertificateMapper;
use OCA\Mail\Exception\ServiceException;
use OCA\Mail\Exception\SmimeDecryptException;
use OCA\Mail\Model\SmimeCertificateInfo;
use OCA\Mail\Model\SmimeCertificatePurposes;
use OCA\Mail\Service\SmimeService;
use OCA\Mail\Tests\Unit\AuditLog\AuditEvents;
use OCP\DB\Exception as DbException;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\ICertificateManager;
use OCP\ITempManager;
use OCP\Log\Audit\CriticalActionPerformedEvent;
use OCP\Security\ICrypto;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;

final class SmimeServiceTest extends TestCase {
	private $tempFiles = [];

	private ITempManager&MockObject $tempManager;

	private ICertificateManager&MockObject $certificateManager;

	private ICrypto&MockObject $crypto;

	private SmimeCertificateMapper&MockObject $certificateMapper;

	private LoggerInterface&MockObject $logger;

	private IEventDispatcher&MockObject $eventDispatcher;

	/** @var SmimeService&MockObject */
	private $smimeService;

	protected function setUp(): void {
		parent::setUp();

		$this->tempManager = $this->createMock(ITempManager::class);
		$this->certificateManager = $this->createMock(ICertificateManager::class);
		$this->crypto = $this->createMock(ICrypto::class);
		$this->certificateMapper = $this->createMock(SmimeCertificateMapper::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->eventDispatcher = $this->createMock(IEventDispatcher::class);

		$this->smimeService = new SmimeService(
			$this->tempManager,
			$this->certificateManager,
			$this->crypto,
			$this->certificateMapper,
			$this->logger,
			$this->eventDispatcher,
		);
	}

	protected function tearDown(): void {
		parent::tearDown();

		foreach ($this->tempFiles as $tempFile) {
			unlink($tempFile);
		}
		$this->tempFiles = [];
	}

	private function getTestCertificate(string $emailAddress, string $userId = 'user'): SmimeCertificate {
		$rawCert = file_get_contents(__DIR__ . "/../../data/smime-certs/{$emailAddress}.crt");
		$rawKey = file_get_contents(__DIR__ . "/../../data/smime-certs/{$emailAddress}.key");

		$certificate = new SmimeCertificate();
		$certificate->setId(42);
		$certificate->setUserId($userId);
		$certificate->setEmailAddress($emailAddress);
		$certificate->setCertificate($rawCert);
		$certificate->setPrivateKey($rawKey);
		return $certificate;
	}

	private function createTempFile(): string {
		$n = count($this->tempFiles);
		$tempFile = "/tmp/mail-smime-service-temp-{$n}";
		touch($tempFile);
		$this->tempFiles[] = $tempFile;
		return $tempFile;
	}

	public function testDecryptMimePartText(): void {
		$encryptedMessage = file_get_contents(__DIR__ . '/../../data/encrypted-message.txt');
		$decryptedBody = file_get_contents(__DIR__ . '/../../data/decrypted-message-body.txt');

		$certificate = $this->getTestCertificate('user@imap.localhost');
		$this->crypto->expects(self::exactly(2))
			->method('decrypt')
			->willReturnMap([
				[$certificate->getCertificate(), '', $certificate->getCertificate()],
				[$certificate->getPrivateKey(), '', $certificate->getPrivateKey()],
			]);
		$this->tempManager->expects(self::exactly(3))
			->method('getTemporaryFile')
			->willReturnCallback(fn () => $this->createTempFile());
		$this->certificateManager->expects(self::once())
			->method('getAbsoluteBundlePath')
			->willReturn(__DIR__ . '/../../data/smime-certs/imap.localhost.ca.crt');

		$this->assertEquals(
			$decryptedBody,
			$this->smimeService
				->decryptMimePartText($encryptedMessage, $certificate)
				->getDecryptedMessage(),
		);
	}

	public function testDecryptDataFetch(): void {
		$encryptedMessage = file_get_contents(__DIR__ . '/../../data/encrypted-message.txt');
		$decryptedBody = file_get_contents(__DIR__ . '/../../data/decrypted-message-body.txt');

		$message = $this->createMock(Horde_Imap_Client_Data_Fetch::class);
		$message->expects(self::once())
			->method('getFullMsg')
			->willReturn($encryptedMessage);
		$headers = new Horde_Mime_Headers();
		$contentType = new Horde_Mime_Headers_ContentParam_ContentType('', 'application/pkcs7-mime');
		$contentType['smime-type'] = 'enveloped-data';
		$headers['content-type'] = $contentType;
		$message->expects(self::once())
			->method('getHeaderText')
			->with('0', Horde_Imap_Client_Data_Fetch::HEADER_PARSE)
			->willReturn($headers);
		$certificate = $this->getTestCertificate('user@imap.localhost');
		$this->certificateMapper->expects(self::once())
			->method('findAllWithPrivateKey')
			->with('user')
			->willReturn([$certificate]);
		$this->crypto->expects(self::exactly(2))
			->method('decrypt')
			->willReturnMap([
				[$certificate->getCertificate(), '', $certificate->getCertificate()],
				[$certificate->getPrivateKey(), '', $certificate->getPrivateKey()],
			]);
		$this->tempManager->expects(self::exactly(3))
			->method('getTemporaryFile')
			->willReturnCallback(fn () => $this->createTempFile());
		$this->certificateManager->expects(self::once())
			->method('getAbsoluteBundlePath')
			->willReturn(__DIR__ . '/../../data/smime-certs/imap.localhost.ca.crt');

		$this->assertEquals(
			$decryptedBody,
			$this->smimeService->decryptDataFetch($message, 'user')->getDecryptedMessage(),
		);
	}

	public function testDecryptDataFetchWithOpaqueSignedData(): void {
		$encryptedMessage = file_get_contents(__DIR__ . '/../../data/encrypted-signed-opaque-message.txt');
		$decryptedBody = file_get_contents(__DIR__ . '/../../data/decrypted-signed-opaque-message-body.txt');

		$message = $this->createMock(Horde_Imap_Client_Data_Fetch::class);
		$message->expects(self::once())
			->method('getFullMsg')
			->willReturn($encryptedMessage);
		$headers = new Horde_Mime_Headers();
		$contentType = new Horde_Mime_Headers_ContentParam_ContentType('', 'application/pkcs7-mime');
		$contentType['smime-type'] = 'enveloped-data';
		$headers['content-type'] = $contentType;
		$message->expects(self::once())
			->method('getHeaderText')
			->with('0', Horde_Imap_Client_Data_Fetch::HEADER_PARSE)
			->willReturn($headers);
		$certificate = $this->getTestCertificate('user@imap.localhost');
		$this->certificateMapper->expects(self::once())
			->method('findAllWithPrivateKey')
			->with('user')
			->willReturn([$certificate]);
		$this->crypto->expects(self::exactly(2))
			->method('decrypt')
			->willReturnMap([
				[$certificate->getCertificate(), '', $certificate->getCertificate()],
				[$certificate->getPrivateKey(), '', $certificate->getPrivateKey()],
			]);
		$this->tempManager->expects(self::exactly(5))
			->method('getTemporaryFile')
			->willReturnCallback(fn () => $this->createTempFile());
		$this->certificateManager->expects(self::exactly(2))
			->method('getAbsoluteBundlePath')
			->willReturn(__DIR__ . '/../../data/smime-certs/imap.localhost.ca.crt');

		$this->assertEquals(
			$decryptedBody,
			$this->smimeService->decryptDataFetch($message, 'user')->getDecryptedMessage(),
		);
	}

	private function createEncryptedFetch(string $fullText): Horde_Imap_Client_Data_Fetch&MockObject {
		$message = $this->createMock(Horde_Imap_Client_Data_Fetch::class);
		$message->method('getFullMsg')
			->willReturn($fullText);
		$headers = new Horde_Mime_Headers();
		$contentType = new Horde_Mime_Headers_ContentParam_ContentType('', 'application/pkcs7-mime');
		$contentType['smime-type'] = 'enveloped-data';
		$headers['content-type'] = $contentType;
		$message->method('getHeaderText')
			->with('0', Horde_Imap_Client_Data_Fetch::HEADER_PARSE)
			->willReturn($headers);

		return $message;
	}

	private function mockDecryptionDependencies(): void {
		$this->crypto->method('decrypt')
			->willReturnArgument(0);
		$this->tempManager->method('getTemporaryFile')
			->willReturnCallback(fn () => $this->createTempFile());
		$this->certificateManager->method('getAbsoluteBundlePath')
			->willReturn(__DIR__ . '/../../data/smime-certs/imap.localhost.ca.crt');
	}

	public function testDecryptDataFetchWithSenderCertificate(): void {
		$message = $this->createEncryptedFetch(file_get_contents(__DIR__ . '/../../data/encrypted-message.txt'));
		$decryptedBody = file_get_contents(__DIR__ . '/../../data/decrypted-message-body.txt');
		$this->certificateMapper->expects(self::once())
			->method('findAllWithPrivateKey')
			->with('user')
			->willReturn([$this->getTestCertificate('debug@imap.localhost')]);
		$this->mockDecryptionDependencies();

		$result = $this->smimeService->decryptDataFetch($message, 'user');

		$this->assertEquals($decryptedBody, $result->getDecryptedMessage());
		$this->assertTrue($result->isEncrypted());
	}

	public function testDecryptDataFetchTriesNextCertificateAfterMismatch(): void {
		$message = $this->createEncryptedFetch(file_get_contents(__DIR__ . '/../../data/encrypted-message.txt'));
		$decryptedBody = file_get_contents(__DIR__ . '/../../data/decrypted-message-body.txt');
		$this->certificateMapper->expects(self::once())
			->method('findAllWithPrivateKey')
			->with('user')
			->willReturn([
				$this->getTestCertificate('user@domain.tld'),
				$this->getTestCertificate('user@imap.localhost'),
			]);
		$this->mockDecryptionDependencies();

		$result = $this->smimeService->decryptDataFetch($message, 'user');

		$this->assertEquals($decryptedBody, $result->getDecryptedMessage());
	}

	public function testDecryptDataFetchWithoutMatchingCertificate(): void {
		$message = $this->createEncryptedFetch(file_get_contents(__DIR__ . '/../../data/encrypted-message.txt'));
		$this->certificateMapper->expects(self::once())
			->method('findAllWithPrivateKey')
			->with('user')
			->willReturn([$this->getTestCertificate('user@domain.tld')]);
		$this->mockDecryptionDependencies();

		$this->expectException(SmimeDecryptException::class);
		$this->expectExceptionMessage('Failed to find a suitable S/MIME certificate for decryption');

		$this->smimeService->decryptDataFetch($message, 'user');
	}

	public function testDecryptDataFetchWithoutCertificates(): void {
		$message = $this->createEncryptedFetch(file_get_contents(__DIR__ . '/../../data/encrypted-message.txt'));
		$this->certificateMapper->expects(self::once())
			->method('findAllWithPrivateKey')
			->with('user')
			->willReturn([]);
		$this->crypto->expects(self::never())
			->method('decrypt');

		$this->expectException(SmimeDecryptException::class);
		$this->expectExceptionMessage('Failed to find a suitable S/MIME certificate for decryption');

		$this->smimeService->decryptDataFetch($message, 'user');
	}

	public function testDecryptDataFetchSkipsCertificateWithoutPrivateKey(): void {
		$message = $this->createEncryptedFetch(file_get_contents(__DIR__ . '/../../data/encrypted-message.txt'));
		$decryptedBody = file_get_contents(__DIR__ . '/../../data/decrypted-message-body.txt');
		$publicOnly = $this->getTestCertificate('user@imap.localhost');
		$publicOnly->setPrivateKey(null);
		$this->certificateMapper->expects(self::once())
			->method('findAllWithPrivateKey')
			->with('user')
			->willReturn([$publicOnly, $this->getTestCertificate('debug@imap.localhost')]);
		$this->mockDecryptionDependencies();

		$result = $this->smimeService->decryptDataFetch($message, 'user');

		$this->assertEquals($decryptedBody, $result->getDecryptedMessage());
	}

	public function testDecryptDataFetchWithDatabaseError(): void {
		$message = $this->createEncryptedFetch(file_get_contents(__DIR__ . '/../../data/encrypted-message.txt'));
		$dbException = new DbException('boom');
		$this->certificateMapper->expects(self::once())
			->method('findAllWithPrivateKey')
			->with('user')
			->willThrowException($dbException);

		try {
			$this->smimeService->decryptDataFetch($message, 'user');
			$this->fail('Expected a ServiceException');
		} catch (ServiceException $e) {
			$this->assertSame('Failed to fetch certificates with a private key: boom', $e->getMessage());
			$this->assertSame($dbException, $e->getPrevious());
		}
	}

	public function testDecryptDataFetchWithRegularMessage(): void {
		$messageText = file_get_contents(__DIR__ . '/../../data/mail-message-123.txt');

		$message = $this->createMock(Horde_Imap_Client_Data_Fetch::class);
		$message->expects(self::once())
			->method('getFullMsg')
			->willReturn($messageText);
		$headers = new Horde_Mime_Headers();
		$headers['content-type'] = new Horde_Mime_Headers_ContentParam_ContentType('', 'multipart/alternative');
		$message->expects(self::once())
			->method('getHeaderText')
			->with('0', Horde_Imap_Client_Data_Fetch::HEADER_PARSE)
			->willReturn($headers);

		$this->certificateMapper->expects(self::never())
			->method('findAllWithPrivateKey');

		$this->assertEquals(
			$messageText,
			$this->smimeService->decryptDataFetch($message, 'user')->getDecryptedMessage(),
		);
	}

	public function provideIsEncryptedData(): \Iterator {
		yield ['application/pkcs7-mime', ['smime-type' => 'enveloped-data'], true];
		yield ['application/pkcs7-mime', ['smime-type' => 'signed-data'], false];
		yield ['application/pkcs7-mime', [], false];
		// Should not happen in real life but who knows
		yield ['multipart/alternative', [], false];
		yield ['', [], false];
	}

	/**
	 * @dataProvider provideIsEncryptedData
	 */
	public function testIsEncrypted(?string $contentType,
		array $contentTypeParams,
		bool $expectedResult): void {
		$message = $this->createMock(Horde_Imap_Client_Data_Fetch::class);
		$headers = new Horde_Mime_Headers();
		$contentType = new Horde_Mime_Headers_ContentParam_ContentType('', $contentType);
		foreach ($contentTypeParams as $key => $value) {
			$contentType[$key] = $value;
		}
		$headers['content-type'] = $contentType;
		$message->expects(self::once())
			->method('getHeaderText')
			->with('0', Horde_Imap_Client_Data_Fetch::HEADER_PARSE)
			->willReturn($headers);

		$this->assertEquals($expectedResult, $this->smimeService->isEncrypted($message));
	}

	public function testIsEncryptedWhenHeaderIsMissing(): void {
		$message = $this->createMock(Horde_Imap_Client_Data_Fetch::class);
		$headers = new Horde_Mime_Headers();
		$message->expects(self::once())
			->method('getHeaderText')
			->with('0', Horde_Imap_Client_Data_Fetch::HEADER_PARSE)
			->willReturn($headers);
		$this->assertFalse($this->smimeService->isEncrypted($message));
	}

	public function testExtractSignedContent(): void {
		$signedMessage = file_get_contents(__DIR__ . '/../../data/signed-opaque-message.txt');
		$verifiedContent = file_get_contents(__DIR__ . '/../../data/decrypted-signed-opaque-message-body.txt');

		$this->tempManager->expects(self::exactly(2))
			->method('getTemporaryFile')
			->willReturnOnConsecutiveCalls(
				$this->createTempFile(),
				$this->createTempFile(),
			);
		$this->certificateManager->expects(self::once())
			->method('getAbsoluteBundlePath')
			->willReturn(__DIR__ . '/../../data/smime-certs/imap.localhost.ca.crt');

		$this->assertEquals(
			$verifiedContent,
			$this->smimeService->extractSignedContent($signedMessage),
		);
	}
	public function testFindCertificatesByAddressList(): void {
		$addressJohn = Address::fromRaw('John', 'john@foo.bar');
		$addressJane = Address::fromRaw('Jane', 'jane@foo.bar');

		$addressList = new AddressList([
			$addressJohn,
			$addressJane
		]);

		$certificateJohn = new SmimeCertificate();
		$certificateJohn->setId(1);
		$certificateJohn->setUserId('100');
		$certificateJohn->setCertificate('10101010');

		$certificateJane = new SmimeCertificate();
		$certificateJane->setId(2);
		$certificateJane->setUserId('100');
		$certificateJane->setCertificate('10101010');

		$this->certificateMapper
			->method('findAllByEmailAddresses')
			->with(100, ['john@foo.bar', 'jane@foo.bar'])
			->willReturn([$certificateJohn, $certificateJane]);

		$certificates = $this->smimeService->findCertificatesByAddressList($addressList, '100');
		$this->assertCount(2, $certificates);
	}

	public function testEncryptMimePartText(): void {
		$certificateDomainTld = $this->getTestCertificate('user@domain.tld');
		$certificateImapLocalhost = $this->getTestCertificate('user@imap.localhost');

		$certificates = [
			$certificateDomainTld,
			$certificateImapLocalhost
		];

		$mailBody = file_get_contents(__DIR__ . '/../../../tests/data/mime-html-image.txt');

		$mimePart = new \Horde_Mime_Part();
		$mimePart->setContents($mailBody);

		$this->crypto
			->method('decrypt')
			->willReturnArgument(0);
		$this->tempManager
			->method('getTemporaryFile')
			->willReturnCallback(fn () => $this->createTempFile());

		$encryptedMimePart = $this->smimeService->encryptMimePart($mimePart, $certificates);
		$encryptedText = $encryptedMimePart->toString([
			'canonical' => true,
			'headers' => true,
			'encode' => Horde_Mime_Part::ENCODE_8BIT,
		]);

		$decryptedTextImapLocalhost = $this->smimeService
			->decryptMimePartText($encryptedText, $certificateImapLocalhost)
			->getDecryptedMessage();
		$decryptedMimePartImapLocalhost = Horde_Mime_Part::parseMessage($decryptedTextImapLocalhost, [
			'forcemime' => true,
		]);

		$decryptionResult = $this->smimeService
			->decryptMimePartText($encryptedText, $certificateDomainTld);
		$decryptedTextDomainTld = $decryptionResult->getDecryptedMessage();
		$decryptedMimePartDomainTld = Horde_Mime_Part::parseMessage($decryptedTextDomainTld, [
			'forcemime' => true,
		]);

		$this->assertEquals($mimePart->getContents(), $decryptedMimePartImapLocalhost->getContents());
		$this->assertEquals($mimePart->getContents(), $decryptedMimePartDomainTld->getContents());
		$this->assertFalse($decryptionResult->isSigned());
	}

	public function provideParseCertificateData(): \Iterator {
		yield [
			$this->getTestCertificate('user@imap.localhost'),
			new SmimeCertificateInfo(
				'user',
				'user@imap.localhost',
				4862017735,
				new SmimeCertificatePurposes(true, true),
				true,
			),
		];
		yield [
			$this->getTestCertificate('cn-only@imap.localhost'),
			new SmimeCertificateInfo(
				'cn-only',
				'cn-only@imap.localhost',
				4862017727,
				new SmimeCertificatePurposes(true, true),
				true,
			),
		];
		yield [
			$this->getTestCertificate('user@domain.tld'),
			new SmimeCertificateInfo(
				'user',
				'user@domain.tld',
				4862017705,
				new SmimeCertificatePurposes(true, true),
				false,
			),
		];
		yield [ // Full chain: Leaf -> Intermediate CA -> CA
			$this->getTestCertificate('chain@imap.localhost'),
			new SmimeCertificateInfo(
				'chain',
				'chain@imap.localhost',
				4870519697,
				new SmimeCertificatePurposes(true, true),
				true,
			),
		];
		yield [ // Partial chain: Leaf -> Intermediate CA
			$this->getTestCertificate('chain-partial@imap.localhost'),
			new SmimeCertificateInfo(
				'chain',
				'chain@imap.localhost',
				4870519697,
				new SmimeCertificatePurposes(true, true),
				true,
			),
		];
		yield [ // Leaf only
			$this->getTestCertificate('chain-leaf-only@imap.localhost'),
			new SmimeCertificateInfo(
				'chain',
				'chain@imap.localhost',
				4870519697,
				new SmimeCertificatePurposes(true, true),
				false,
			),
		];
		yield [ // Email address only in SAN, not in Subject (RFC 8550 / government PKI pattern)
			$this->getTestCertificate('san-only@imap.localhost'),
			new SmimeCertificateInfo(
				'SAN Only User',
				'san-only@imap.localhost',
				4927747705,
				new SmimeCertificatePurposes(true, true),
				false,
			),
		];
	}

	/**
	 * @dataProvider provideParseCertificateData
	 */
	public function testParseCertificate(SmimeCertificate $certificate,
		SmimeCertificateInfo $expected): void {
		$this->certificateManager->expects(self::once())
			->method('getAbsoluteBundlePath')
			->willReturn(__DIR__ . '/../../data/smime-certs/imap.localhost.ca.crt');

		$this->tempManager->expects(self::once())
			->method('getTemporaryFile')
			->willReturnCallback(fn () => $this->createTempFile());

		$this->assertEquals(
			$expected,
			$this->smimeService->parseCertificate($certificate->getCertificate()),
		);
	}

	public static function provideCertificatesWithRepeatedSubjectFields(): \Iterator {
		yield 'repeated common name' => ['repeated-common-name@imap.localhost', 'Alice', 'alice@imap.localhost'];
		yield 'repeated email address' => ['repeated-email-address@imap.localhost', 'Alice', 'alice@imap.localhost'];
	}

	/**
	 * @dataProvider provideCertificatesWithRepeatedSubjectFields
	 */
	public function testParseCertificateUsesTheFirstOfRepeatedSubjectFields(string $name,
		string $expectedCommonName,
		string $expectedEmailAddress): void {
		$certificate = file_get_contents(__DIR__ . "/../../data/smime-certs/{$name}.crt");
		$this->certificateManager->method('getAbsoluteBundlePath')
			->willReturn(__DIR__ . '/../../data/smime-certs/imap.localhost.ca.crt');
		$this->tempManager->method('getTemporaryFile')
			->willReturnCallback(fn () => $this->createTempFile());

		$info = $this->smimeService->parseCertificate($certificate);

		self::assertSame($expectedCommonName, $info->getCommonName());
		self::assertSame($expectedEmailAddress, $info->getEmailAddress());
	}

	public function testEnrichCertificateOrError(): void {
		$certificate = $this->getTestCertificate('user@imap.localhost');
		$this->crypto->method('decrypt')->willReturnArgument(0);
		$this->certificateManager->method('getAbsoluteBundlePath')
			->willReturn(__DIR__ . '/../../data/smime-certs/imap.localhost.ca.crt');
		$this->tempManager->method('getTemporaryFile')
			->willReturnCallback(fn () => $this->createTempFile());
		$this->logger->expects(self::never())->method('warning');

		$enriched = $this->smimeService->enrichCertificateOrError($certificate);

		self::assertNull($enriched->getError());
		self::assertNotNull($enriched->getInfo());
		self::assertSame('user@imap.localhost', $enriched->getInfo()->getEmailAddress());
	}

	public function testEnrichCertificateOrErrorWithUnparseableCertificate(): void {
		$certificate = $this->getTestCertificate('user@imap.localhost');
		$this->crypto->method('decrypt')->willReturn('not a certificate');
		$this->logger->expects(self::once())->method('warning');

		$enriched = $this->smimeService->enrichCertificateOrError($certificate);

		self::assertNull($enriched->getInfo());
		self::assertSame('Could not parse certificate', $enriched->getError());
	}

	public function testEnrichCertificateOrErrorWithUndecryptableCertificate(): void {
		$certificate = $this->getTestCertificate('user@imap.localhost');
		$this->crypto->method('decrypt')->willThrowException(new \Exception('broken'));
		$this->logger->expects(self::once())->method('warning');

		$enriched = $this->smimeService->enrichCertificateOrError($certificate);

		self::assertNull($enriched->getInfo());
		self::assertStringStartsWith('Failed to decrypt certificate', $enriched->getError());
	}

	public function testSignMimePart(): void {
		$plainPart = Horde_Mime_Part::parseMessage(file_get_contents(__DIR__ . '/../../data/html-with-signature.txt'));
		$certificate = $this->getTestCertificate('debug@imap.localhost');

		$this->crypto
			->method('decrypt')
			->willReturnArgument(0);
		$this->tempManager
			->method('getTemporaryFile')
			->willReturnCallback(fn () => $this->createTempFile());

		// Can't compare to serialized part as the boundaries inside the signed MIME message are
		// generated randomly each time. => Verify the signed part instead.
		$actualPart = $this->smimeService->signMimePart($plainPart, $certificate);
		$messageTemp = $this->createTempFile();
		file_put_contents($messageTemp, $actualPart->toString([
			'canonical' => true,
			'headers' => true,
			'encode' => Horde_Mime_Part::ENCODE_8BIT,
		]));
		$this->assertTrue(openssl_pkcs7_verify(
			$messageTemp,
			0,
			null,
			[__DIR__ . '/../../data/smime-certs/imap.localhost.ca.crt'],
		));
	}

	public function testSignAndEncryptMimePart(): void {
		$certificateDomainTld = $this->getTestCertificate('user@domain.tld');
		$certificateImapLocalhost = $this->getTestCertificate('user@imap.localhost');

		$mailBody = file_get_contents(__DIR__ . '/../../../tests/data/mime-html-unicode.txt');
		$mimePart = Horde_Mime_Part::parseMessage($mailBody);

		$this->crypto
			->method('decrypt')
			->willReturnArgument(0);
		$this->tempManager
			->method('getTemporaryFile')
			->willReturnCallback(fn () => $this->createTempFile());
		$this->certificateManager->expects(self::once())
			->method('getAbsoluteBundlePath')
			->willReturn(__DIR__ . '/../../data/smime-certs/imap.localhost.ca.crt');

		$signedMimePart = $this->smimeService->signMimePart($mimePart, $certificateImapLocalhost);
		$encryptedMimePart = $this->smimeService->encryptMimePart(
			$signedMimePart,
			[$certificateDomainTld],
		);
		$encryptedText = $encryptedMimePart->toString([
			'canonical' => true,
			'headers' => true,
			'encode' => Horde_Mime_Part::ENCODE_8BIT,
		]);

		$decryptionResult = $this->smimeService
			->decryptMimePartText($encryptedText, $certificateDomainTld);
		$decryptedMimePart = Horde_Mime_Part::parseMessage($decryptionResult->getDecryptedMessage());

		$this->assertEquals(
			$signedMimePart->toString([
				'canonical' => true,
				'headers' => false,
				'encode' => Horde_Mime_Part::ENCODE_8BIT,
			]),
			$decryptedMimePart->toString([
				'canonical' => true,
				'headers' => false,
				'encode' => Horde_Mime_Part::ENCODE_8BIT,
			]),
		);
		$this->assertTrue($decryptionResult->isSigned());
		$this->assertTrue($decryptionResult->isSignatureValid());
	}

	private function mockCertificateParsing(): void {
		$this->certificateManager->method('getAbsoluteBundlePath')
			->willReturn(__DIR__ . '/../../data/smime-certs/imap.localhost.ca.crt');
		$this->tempManager->method('getTemporaryFile')
			->willReturnCallback(fn () => $this->createTempFile());
	}

	private function expectCertificateAuditEvent(string $operation, string $message, array $parameters): void {
		$this->eventDispatcher->expects(self::once())
			->method('dispatchTyped')
			->with(self::callback(fn (CriticalActionPerformedEvent $event): bool => AuditEvents::hasOperation($event, $operation)
				&& $event->getLogMessage() === $message
				&& $event->getParameters() === $parameters));
	}

	public function testCreateCertificateWithPrivateKeyLogsCriticalAction(): void {
		$rawCert = file_get_contents(__DIR__ . '/../../data/smime-certs/user@imap.localhost.crt');
		$rawKey = file_get_contents(__DIR__ . '/../../data/smime-certs/user@imap.localhost.key');
		$this->mockCertificateParsing();
		$this->crypto->method('encrypt')->willReturnArgument(0);
		$this->certificateMapper->expects(self::once())
			->method('insert')
			->willReturnCallback(function (SmimeCertificate $certificate): SmimeCertificate {
				$certificate->setId(42);
				return $certificate;
			});
		$this->expectCertificateAuditEvent(
			'mail.smime_certificate.created',
			'S/MIME certificate %s of "%s" was uploaded',
			['certificateId' => 42, 'owner' => 'user', 'hasPrivateKey' => true],
		);

		$certificate = $this->smimeService->createCertificate('user', $rawCert, $rawKey);

		$this->assertSame(42, $certificate->getId());
	}

	public function testCreateCertificateWithoutPrivateKeyLogsCriticalAction(): void {
		$rawCert = file_get_contents(__DIR__ . '/../../data/smime-certs/user@imap.localhost.crt');
		$this->mockCertificateParsing();
		$this->crypto->method('encrypt')->willReturnArgument(0);
		$this->certificateMapper->expects(self::once())
			->method('insert')
			->willReturnCallback(function (SmimeCertificate $certificate): SmimeCertificate {
				$certificate->setId(43);
				return $certificate;
			});
		$this->expectCertificateAuditEvent(
			'mail.smime_certificate.created',
			'S/MIME certificate %s of "%s" was uploaded',
			['certificateId' => 43, 'owner' => 'user', 'hasPrivateKey' => false],
		);

		$this->smimeService->createCertificate('user', $rawCert, null);
	}

	public function testCreateCertificateWithMismatchingPrivateKeyDoesNotLog(): void {
		$rawCert = file_get_contents(__DIR__ . '/../../data/smime-certs/user@imap.localhost.crt');
		$rawKey = file_get_contents(__DIR__ . '/../../data/smime-certs/debug@imap.localhost.key');
		$this->mockCertificateParsing();
		$this->crypto->method('encrypt')->willReturnArgument(0);
		$this->certificateMapper->expects(self::never())
			->method('insert');
		$this->eventDispatcher->expects(self::never())
			->method('dispatchTyped');

		$this->expectException(ServiceException::class);
		$this->expectExceptionMessage('Private key does not match certificate');

		$this->smimeService->createCertificate('user', $rawCert, $rawKey);
	}

	public function testDeleteCertificateLogsCriticalAction(): void {
		$certificate = new SmimeCertificate();
		$this->certificateMapper->expects(self::once())
			->method('find')
			->with(42, 'user')
			->willReturn($certificate);
		$this->certificateMapper->expects(self::once())
			->method('delete')
			->with($certificate);
		$this->expectCertificateAuditEvent(
			'mail.smime_certificate.deleted',
			'S/MIME certificate %s of "%s" was deleted',
			['certificateId' => 42, 'owner' => 'user'],
		);

		$this->smimeService->deleteCertificate(42, 'user');
	}
}
