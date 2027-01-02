<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\Service\JMAP;

use ChristophWurst\Nextcloud\Testing\TestCase;
use JmapClient\Client;
use JmapClient\Enums\Mail\MailKeyword;
use JmapClient\Requests\Mail\MailParameters as MailParametersRequest;
use JmapClient\Requests\Mail\MailQuery;
use JmapClient\Requests\Quota\QuotaGet;
use JmapClient\Requests\Request;
use JmapClient\Responses\Mail\MailParameters as MailParametersResponse;
use JmapClient\Responses\Quota\QuotaParameters;
use JmapClient\Responses\ResponseBundle;
use JmapClient\Responses\ResponseException;
use JmapClient\Session\Account as JmapSessionAccount;
use JmapClient\Session\Session;
use OCA\Mail\Account;
use OCA\Mail\Db\MailAccount;
use OCA\Mail\Db\Message;
use OCA\Mail\Exception\ServiceException;
use OCA\Mail\JMAP\Exception\JmapException;
use OCA\Mail\JMAP\Exception\JmapUnknownMethod;
use OCA\Mail\JMAP\JmapMailboxAdapter;
use OCA\Mail\JMAP\JmapMessageAdapter;
use OCA\Mail\Protocol\ProtocolFactory;
use OCA\Mail\Service\JMAP\JmapOperationsService;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;
use ReflectionProperty;
use RuntimeException;

final class JmapOperationsServiceTest extends TestCase {

	private ProtocolFactory&MockObject $protocolFactory;
	private JmapMailboxAdapter&MockObject $jmapMailboxAdapter;
	private JmapMessageAdapter&MockObject $jmapMessageAdapter;
	private LoggerInterface&MockObject $logger;
	private Client&MockObject $dataStore;
	private JmapOperationsService $service;
	private array $sentRequest = [];

	protected function setUp(): void {
		parent::setUp();

		$this->protocolFactory = $this->createMock(ProtocolFactory::class);
		$this->jmapMailboxAdapter = $this->createMock(JmapMailboxAdapter::class);
		$this->jmapMessageAdapter = $this->createMock(JmapMessageAdapter::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->dataStore = $this->createMock(Client::class);

		$this->service = new JmapOperationsService(
			$this->protocolFactory,
			$this->jmapMailboxAdapter,
			$this->jmapMessageAdapter,
			$this->logger,
		);

		// Bypass connect()'s session handshake and inject an already-connected data store,
		// since blobUpload() only needs the data store and account id to be set.
		$dataStoreProperty = new ReflectionProperty(JmapOperationsService::class, 'dataStore');
		$dataStoreProperty->setValue($this->service, $this->dataStore);

		$dataAccountProperty = new ReflectionProperty(JmapOperationsService::class, 'dataAccount');
		$dataAccountProperty->setValue($this->service, 'account1');
	}

	public function testBlobUpload(): void {
		$content = 'hello world';

		$this->dataStore->expects(self::once())
			->method('upload')
			->with('account1', 'text/plain', $content)
			->willReturn(json_encode(['accountId' => 'account1', 'blobId' => 'blob123', 'type' => 'text/plain', 'size' => strlen($content)]));

		$blobId = $this->service->blobUpload('text/plain', $content);

		$this->assertEquals('blob123', $blobId);
	}

	public function testBlobUploadMissingBlobIdThrows(): void {
		$this->dataStore->expects(self::once())
			->method('upload')
			->willReturn(json_encode(['accountId' => 'account1']));

		$this->expectException(ServiceException::class);
		$this->expectExceptionMessage('Blob upload did not return a blob id');

		$this->service->blobUpload('text/plain', 'hello world');
	}

	/**
	 * Finds the sub-part carrying a blobId in a bound bodyStructure (attachments are
	 * appended as bodyStructure sibling parts, not via the separate "attachments"
	 * property, since a server rejects a create that sets both at once).
	 */
	private function findAttachmentPart(object $bodyStructure): ?object {
		foreach ($bodyStructure->subParts ?? [] as $subPart) {
			if (isset($subPart->blobId)) {
				return $subPart;
			}
		}
		return null;
	}

	public function testEntitySaveWithAttachmentsUploadsAndWiresBlobId(): void {
		$attachments = [
			[
				'content' => 'binary-jpeg-bytes',
				'type' => 'image/jpeg',
				'name' => 'photo.jpg',
				'disposition' => 'attachment',
				'contentId' => null,
			],
		];

		$this->dataStore->expects(self::once())
			->method('upload')
			->with('account1', 'image/jpeg', 'binary-jpeg-bytes')
			->willReturn(json_encode(['accountId' => 'account1', 'blobId' => 'real-uploaded-blob']));

		$captured = [];
		$this->dataStore->expects(self::once())
			->method('perform')
			->willReturnCallback(function (array $requests) use (&$captured) {
				$captured = $requests;
				$mailSetWire = $requests[0]->jsonSerialize();
				$emailId = array_key_first((array)$mailSetWire[1]['create']);
				return new ResponseBundle([
					'methodResponses' => [
						['Email/set', ['created' => [$emailId => ['id' => 'remote-email-1']]], 'c0'],
					],
				]);
			});

		// Mimics JmapTransmissionConnector::buildEmailParams(), which always builds an
		// explicit multipart/mixed bodyStructure before entitySave() wires attachments in.
		$email = new MailParametersRequest();
		$body = $email->bodyPartStructure();
		$body->type('multipart/mixed');
		$body->addPart()->id('text-plain')->type('text/plain')->charset('utf-8');
		$email->bodyPartValue('text-plain', 'body');

		$remoteId = $this->service->entitySave($email, $attachments);

		$this->assertEquals('remote-email-1', $remoteId);
		$this->assertCount(1, $captured);

		$mailSetWire = $captured[0]->jsonSerialize();
		$emailCreateObj = current((array)$mailSetWire[1]['create']);
		$this->assertFalse(isset($emailCreateObj->attachments), 'must not set the separate "attachments" property alongside bodyStructure');
		$attachmentPart = $this->findAttachmentPart($emailCreateObj->bodyStructure);
		$this->assertNotNull($attachmentPart);
		$this->assertEquals('real-uploaded-blob', $attachmentPart->blobId);
		$this->assertEquals('photo.jpg', $attachmentPart->name);
		$this->assertEquals('image/jpeg', $attachmentPart->type);
		$this->assertFalse(isset($attachmentPart->{'header:Content-Type:asRaw'}));
		$this->assertFalse(isset($attachmentPart->partId), 'must not set partId alongside blobId');
	}

	public function testEntitySaveWithoutDispositionOmitsNameAndDisposition(): void {
		$attachments = [
			[
				'content' => 'BEGIN:VCALENDAR',
				'type' => 'text/calendar; method=REQUEST',
				'name' => '',
				'disposition' => null,
				'contentId' => null,
			],
		];

		$this->dataStore->method('upload')
			->willReturn(json_encode(['accountId' => 'account1', 'blobId' => 'calendar-blob']));
		$captured = [];
		$this->dataStore->expects(self::once())
			->method('perform')
			->willReturnCallback(function (array $requests) use (&$captured) {
				$captured = $requests;
				$emailId = array_key_first((array)$requests[0]->jsonSerialize()[1]['create']);
				return new ResponseBundle([
					'methodResponses' => [
						['Email/set', ['created' => [$emailId => ['id' => 'remote-email-2']]], 'c0'],
					],
				]);
			});

		$email = new MailParametersRequest();
		$email->bodyPartStructure()->type('multipart/mixed');

		$this->service->entitySave($email, $attachments);

		$mailSetWire = $captured[0]->jsonSerialize();
		$emailCreateObj = current((array)$mailSetWire[1]['create']);
		$attachmentPart = $this->findAttachmentPart($emailCreateObj->bodyStructure);
		$this->assertNotNull($attachmentPart);
		$this->assertFalse(isset($attachmentPart->name));
		$this->assertFalse(isset($attachmentPart->disposition));
		$this->assertSame(' text/calendar; method=REQUEST', $attachmentPart->{'header:Content-Type:asRaw'});
		$this->assertFalse(isset($attachmentPart->type));
	}

	private function mockAttachmentFetch(string $type, ?string $contentType, array &$captured = []): void {
		$part = ['blobId' => 'blob-1', 'type' => $type, 'name' => 'invite.ics', 'size' => 15];
		if ($contentType !== null) {
			$part['header:Content-Type:asRaw'] = $contentType;
		}
		$this->dataStore->method('sessionStatus')->willReturn(true);
		$this->dataStore->method('perform')
			->willReturnCallback(static function (array $requests) use (&$captured, $part): ResponseBundle {
				$captured = $requests;
				return new ResponseBundle([
					'methodResponses' => [
						['Email/get', [
							'accountId' => 'account1',
							'state' => 'state-1',
							'list' => [['id' => 'email-1', 'attachments' => [$part]]],
							'notFound' => [],
						], '0'],
					],
				]);
			});
		$this->dataStore->method('download')
			->willReturnCallback(static function (string $account, string $identifier, &$data): void {
				$data = 'BEGIN:VCALENDAR';
			});
	}

	public function testAttachmentFetchRequestsContentTypeHeader(): void {
		$captured = [];
		$this->mockAttachmentFetch('text/calendar', null, $captured);

		$this->service->attachmentFetch('email-1', 'blob-1');

		$command = $captured[0]->jsonSerialize()[1];
		$this->assertContains('header:Content-Type:asRaw', $command['bodyProperties']);
		$this->assertContains('type', $command['bodyProperties']);
		$this->assertContains('blobId', $command['bodyProperties']);
	}

	public function testAttachmentFetchReportsContentTypeParameters(): void {
		$this->mockAttachmentFetch('text/calendar', " text/calendar; method=request;\r\n charset=\"utf-8\"");

		$attachments = $this->service->attachmentFetch('email-1', 'blob-1');

		$this->assertCount(1, $attachments);
		$this->assertSame('text/calendar', $attachments[0]->getType());
		$this->assertSame(['method' => 'request', 'charset' => 'utf-8'], $attachments[0]->getTypeParameters());
		$this->assertSame('BEGIN:VCALENDAR', $attachments[0]->getContent());
	}

	public function testAttachmentFetchLowerCasesParameterNames(): void {
		$this->mockAttachmentFetch('text/calendar', ' text/calendar; METHOD="Reply"');

		$attachments = $this->service->attachmentFetch('email-1', 'blob-1');

		$this->assertSame(['method' => 'Reply'], $attachments[0]->getTypeParameters());
	}

	public function testAttachmentFetchWithoutContentTypeHeader(): void {
		$this->mockAttachmentFetch('text/calendar', null);

		$attachments = $this->service->attachmentFetch('email-1', 'blob-1');

		$this->assertSame('text/calendar', $attachments[0]->getType());
		$this->assertSame([], $attachments[0]->getTypeParameters());
	}

	public function testEntitySaveWithoutAttachmentsDoesNotTouchUpload(): void {
		$this->dataStore->expects(self::never())->method('upload');
		$this->dataStore->expects(self::once())
			->method('perform')
			->willReturnCallback(function (array $requests) {
				$mailSetWire = $requests[0]->jsonSerialize();
				$emailId = array_key_first((array)$mailSetWire[1]['create']);
				return new ResponseBundle([
					'methodResponses' => [
						['Email/set', ['created' => [$emailId => ['id' => 'remote-email-3']]], 'c0'],
					],
				]);
			});

		$email = new MailParametersRequest();
		$remoteId = $this->service->entitySave($email, []);

		$this->assertEquals('remote-email-3', $remoteId);
	}

	public function testEntitySaveThrowsWhenAttachmentUploadFails(): void {
		$attachments = [
			[
				'content' => 'binary-jpeg-bytes',
				'type' => 'image/jpeg',
				'name' => 'photo.jpg',
				'disposition' => 'attachment',
				'contentId' => null,
			],
		];

		$this->dataStore->expects(self::once())
			->method('upload')
			->willReturn(json_encode(['accountId' => 'account1']));
		$this->dataStore->expects(self::never())->method('perform');

		$this->expectException(ServiceException::class);
		$this->expectExceptionMessage('Blob upload did not return a blob id');

		$this->service->entitySave(new MailParametersRequest(), $attachments);
	}

	private function sendEmail(): void {
		$email = new MailParametersRequest();
		$email->subject('Test');
		$this->service->entitySend('identity-1', $email, 'drafts-remote', 'sent-remote', 'bob@example.com', ['alice@example.com']);
	}

	public function testEntitySend(): void {
		$this->dataStore->expects(self::once())
			->method('perform')
			->willReturn(new ResponseBundle([
				'methodResponses' => [
					['Email/set', ['created' => ['1' => ['id' => 'staged-1']]], 'c0'],
					['EmailSubmission/set', ['created' => ['2' => ['id' => 'submission-1']]], 'c1'],
				],
			]));

		$this->sendEmail();
	}

	public function testEntitySendWithoutRecipients(): void {
		$this->dataStore->expects(self::never())->method('perform');

		try {
			$this->service->entitySend('identity-1', new MailParametersRequest(), 'drafts-remote', 'sent-remote', 'bob@example.com', []);
			$this->fail('Expected JmapException');
		} catch (JmapException $e) {
			$this->assertSame(ResponseException::INVALID_ARGUMENTS, $e->getType());
			$this->assertFalse($e->isOutcomeUncertain());
		}
	}

	public function testEntitySendRequestFailureIsUncertain(): void {
		$this->dataStore->expects(self::once())
			->method('perform')
			->willThrowException(new RuntimeException('connection reset'));

		try {
			$this->sendEmail();
			$this->fail('Expected JmapException');
		} catch (JmapException $e) {
			$this->assertTrue($e->isOutcomeUncertain());
		}
	}

	public function testEntitySendSaveFailure(): void {
		$this->dataStore->expects(self::once())
			->method('perform')
			->willReturn(new ResponseBundle([
				'methodResponses' => [
					['Email/set', ['notCreated' => ['1' => ['type' => 'overQuota']]], 'c0'],
					['error', ['type' => 'invalidResultReference'], 'c1'],
				],
			]));

		try {
			$this->sendEmail();
			$this->fail('Expected JmapException');
		} catch (JmapException $e) {
			$this->assertSame('overQuota', $e->getType());
			$this->assertFalse($e->isOutcomeUncertain());
		}
	}

	public function testEntitySendSubmissionFailureDiscardsStagedEmail(): void {
		$requests = [];
		$this->dataStore->expects(self::exactly(2))
			->method('perform')
			->willReturnCallback(function (array $commands) use (&$requests) {
				$requests[] = $commands;
				if (count($requests) === 1) {
					return new ResponseBundle([
						'methodResponses' => [
							['Email/set', ['created' => ['1' => ['id' => 'staged-1']]], 'c0'],
							['EmailSubmission/set', ['notCreated' => ['2' => ['type' => 'forbiddenToSend']]], 'c1'],
						],
					]);
				}
				return new ResponseBundle([
					'methodResponses' => [
						['Email/set', ['destroyed' => ['staged-1']], 'c0'],
					],
				]);
			});
		$this->logger->expects(self::never())->method('warning');

		try {
			$this->sendEmail();
			$this->fail('Expected JmapException');
		} catch (JmapException $e) {
			$this->assertSame('forbiddenToSend', $e->getType());
			$this->assertFalse($e->isOutcomeUncertain());
		}
		$this->assertSame(['staged-1'], $requests[1][0]->jsonSerialize()[1]['destroy']);
	}

	public function testEntitySendSubmissionFailureLogsWhenDiscardFails(): void {
		$this->dataStore->expects(self::exactly(2))
			->method('perform')
			->willReturnOnConsecutiveCalls(
				new ResponseBundle([
					'methodResponses' => [
						['Email/set', ['created' => ['1' => ['id' => 'staged-1']]], 'c0'],
						['error', ['type' => ResponseException::SERVER_UNAVAILABLE, 'description' => 'try later'], 'c1'],
					],
				]),
				$this->throwException(new RuntimeException('connection reset')),
			);
		$this->logger->expects(self::once())->method('warning');

		try {
			$this->sendEmail();
			$this->fail('Expected JmapException');
		} catch (JmapException $e) {
			$this->assertSame(ResponseException::SERVER_UNAVAILABLE, $e->getType());
		}
	}

	public function testEntitySendMdn(): void {
		$this->dataStore->method('sessionCapable')->with('mdn')->willReturn(true);
		$request = null;
		$this->dataStore->expects(self::once())
			->method('perform')
			->willReturnCallback(function (array $commands) use (&$request) {
				$request = $commands[0];
				return new ResponseBundle([
					'methodResponses' => [
						['MDN/send', ['sent' => ['1' => ['finalRecipient' => 'rfc822; bob@example.com']]], 'c0'],
						['Email/set', ['updated' => ['message-1' => null]], 'c0'],
					],
				]);
			});

		$this->service->entitySendMdn('identity-1', 'message-1');

		[$method, $arguments] = json_decode(json_encode($request), true);
		$this->assertSame('MDN/send', $method);
		$this->assertSame('account1', $arguments['accountId']);
		$this->assertSame('identity-1', $arguments['identityId']);
		$this->assertSame('message-1', $arguments['send']['1']['forEmailId']);
		$this->assertEquals([
			'actionMode' => 'manual-action',
			'sendingMode' => 'mdn-sent-manually',
			'type' => 'displayed',
		], $arguments['send']['1']['disposition']);
		$this->assertSame(['#1' => ['keywords/$mdnsent' => true]], $arguments['onSuccessUpdateEmail']);
	}

	public function testEntitySendMdnUnsupported(): void {
		$this->dataStore->method('sessionCapable')->with('mdn')->willReturn(false);
		$this->dataStore->expects(self::never())->method('perform');

		$this->expectException(ServiceException::class);
		$this->expectExceptionMessage('JMAP server does not support sending read receipts');

		$this->service->entitySendMdn('identity-1', 'message-1');
	}

	public static function mdnFailureProvider(): \Iterator {
		yield 'receipt rejected' => [['MDN/send', ['notSent' => ['1' => ['type' => 'mdnAlreadySent']]], 'c0'], 'mdnAlreadySent'];
		yield 'method rejected' => [['error', ['type' => ResponseException::INVALID_ARGUMENTS, 'description' => 'unknown identity'], 'c0'], ResponseException::INVALID_ARGUMENTS];
	}

	/**
	 * @dataProvider mdnFailureProvider
	 */
	public function testEntitySendMdnFailure(array $response, string $expectedType): void {
		$this->dataStore->method('sessionCapable')->willReturn(true);
		$this->dataStore->method('perform')
			->willReturn(new ResponseBundle(['methodResponses' => [$response]]));

		try {
			$this->service->entitySendMdn('identity-1', 'message-1');
			$this->fail('Expected JmapException');
		} catch (JmapException $e) {
			$this->assertSame($expectedType, $e->getType());
			$this->assertFalse($e->isOutcomeUncertain());
		}
	}

	public function testEntitySendMdnUnconfirmedIsUncertain(): void {
		$this->dataStore->method('sessionCapable')->willReturn(true);
		$this->dataStore->method('perform')
			->willReturn(new ResponseBundle(['methodResponses' => [['MDN/send', ['sent' => null, 'notSent' => null], 'c0']]]));

		try {
			$this->service->entitySendMdn('identity-1', 'message-1');
			$this->fail('Expected JmapException');
		} catch (JmapException $e) {
			$this->assertTrue($e->isOutcomeUncertain());
		}
	}

	public function testEntitySendMdnRequestFailureIsUncertain(): void {
		$this->dataStore->method('sessionCapable')->willReturn(true);
		$this->dataStore->method('perform')
			->willThrowException(new RuntimeException('connection reset'));

		try {
			$this->service->entitySendMdn('identity-1', 'message-1');
			$this->fail('Expected JmapException');
		} catch (JmapException $e) {
			$this->assertTrue($e->isOutcomeUncertain());
		}
	}

	private function account(int $id): Account {
		$mailAccount = new MailAccount();
		$mailAccount->setId($id);
		$mailAccount->setProtocol(MailAccount::PROTOCOL_JMAP);
		return new Account($mailAccount);
	}

	/**
	 * @return Client&MockObject
	 */
	private function client(bool $connected, ?string $sessionAccountId = 'u1'): Client {
		$client = $this->createMock(Client::class);
		$client->method('sessionStatus')->willReturn($connected);
		$client->method('sessionAccountDefault')
			->with('mail')
			->willReturn($sessionAccountId === null ? null : new JmapSessionAccount($sessionAccountId, []));
		return $client;
	}

	/**
	 * Returns the JMAP account id the service sends with its next request.
	 */
	private function requestedSessionAccountId(Client&MockObject $client): string {
		$accountId = null;
		$client->method('perform')
			->willReturnCallback(function (array $commands) use (&$accountId) {
				$accountId = $commands[0]->jsonSerialize()[1]['accountId'];
				throw new \RuntimeException('stop');
			});
		try {
			$this->service->collectionList();
		} catch (ServiceException) {
		}
		return $accountId;
	}

	public function testConnectReusesConnectedClient(): void {
		$account = $this->account(1);
		$client = $this->client(true);
		$client->expects(self::never())
			->method('connect');
		$this->protocolFactory->method('jmapClient')
			->with($account)
			->willReturn($client);

		$result = $this->service->connect($account);

		self::assertTrue($result);
	}

	public function testConnectEstablishesSessionWhenNotConnected(): void {
		$account = $this->account(1);
		$client = $this->client(false);
		$client->expects(self::once())
			->method('connect')
			->willReturn(new Session([]));
		$this->protocolFactory->method('jmapClient')
			->willReturn($client);

		$result = $this->service->connect($account);

		self::assertTrue($result);
	}

	public function testConnectWrapsConnectionFailure(): void {
		$account = $this->account(1);
		$client = $this->client(false);
		$client->method('connect')
			->willThrowException(new \RuntimeException('Connection refused'));
		$this->protocolFactory->method('jmapClient')
			->willReturn($client);
		$this->expectException(ServiceException::class);
		$this->expectExceptionMessage('Could not connect to JMAP server: Connection refused');

		$this->service->connect($account);
	}

	public function testConnectFailsWithoutDefaultMailAccount(): void {
		$account = $this->account(1);
		$client = $this->client(true, null);
		$this->protocolFactory->method('jmapClient')
			->willReturn($client);
		$this->expectException(ServiceException::class);
		$this->expectExceptionMessage('JMAP session does not provide a default mail account');

		$this->service->connect($account);
	}

	public function testConnectSwitchesBetweenAccounts(): void {
		$accountA = $this->account(1);
		$accountB = $this->account(2);
		$clientA = $this->client(true, 'jmap-a');
		$clientB = $this->client(true, 'jmap-b');
		$this->protocolFactory->method('jmapClient')
			->willReturnCallback(fn (Account $account) => match ($account) {
				$accountA => $clientA,
				$accountB => $clientB,
			});

		$this->service->connect($accountA);
		$this->service->connect($accountB);
		$this->service->connect($accountA);

		self::assertSame('jmap-a', $this->requestedSessionAccountId($clientA));
	}

	private function mockQuotaCapability(bool $capable): void {
		$this->dataStore->method('sessionCapable')
			->willReturnCallback(static fn (string $capability): bool => match ($capability) {
				'quota' => $capable,
				default => false,
			});
	}

	public function testEntityListSortsByKeyword(): void {
		$this->dataStore->expects(self::once())
			->method('perform')
			->with(self::callback(static fn (array $commands): bool => $commands[0] instanceof MailQuery
					&& json_decode(json_encode($commands[0]), true)[1]['sort'] === [
						['property' => 'hasKeyword', 'isAscending' => true, 'keyword' => MailKeyword::Flagged->value],
					]))
			->willReturn($this->emptyEntityListResponse());

		$this->service->entityList(null, [], [['attribute' => 'tag', 'direction' => true, 'value' => MailKeyword::Flagged->value]]);
	}

	public function testEntityListIgnoresKeywordSortWithoutValue(): void {
		$this->dataStore->expects(self::once())
			->method('perform')
			->with(self::callback(static fn (array $commands): bool => $commands[0] instanceof MailQuery
					&& !isset($commands[0]->jsonSerialize()[1]['sort'])))
			->willReturn($this->emptyEntityListResponse());

		$this->service->entityList(null, [], [['attribute' => 'tag', 'direction' => true]]);
	}

	public function testEntityListRequestsBodyPropertiesForDefaultGranularity(): void {
		$this->dataStore->expects(self::once())
			->method('perform')
			->with(self::callback(static fn (array $commands): bool => in_array('header:Content-Type:asRaw', $commands[1]->jsonSerialize()[1]['bodyProperties'] ?? [], true)))
			->willReturn($this->emptyEntityListResponse());

		$this->service->entityList();
	}

	public function testEntityListOmitsBodyPropertiesForBasicGranularity(): void {
		$this->dataStore->expects(self::once())
			->method('perform')
			->with(self::callback(static fn (array $commands): bool => !isset($commands[1]->jsonSerialize()[1]['bodyProperties'])))
			->willReturn($this->emptyEntityListResponse());

		$this->service->entityList(null, [], [], null, 'basic');
	}

	public function testEntityListLimitsAbsoluteRange(): void {
		$this->dataStore->expects(self::once())
			->method('perform')
			->with(self::callback(static function (array $commands): bool {
				$query = $commands[0]->jsonSerialize()[1];
				return $query['position'] === 50
					&& $query['limit'] === 25
					&& !isset($query['anchor']);
			}))
			->willReturn($this->emptyEntityListResponse());

		$this->service->entityList(null, [], [], ['anchor' => 'absolute', 'position' => 50, 'tally' => 25]);
	}

	public function testEntityListLimitsRelativeRangeFromAnchorRecord(): void {
		$this->dataStore->expects(self::once())
			->method('perform')
			->with(self::callback(static function (array $commands): bool {
				$query = $commands[0]->jsonSerialize()[1];
				return $query['anchor'] === 'M1234'
					&& $query['anchorOffset'] === 1
					&& $query['limit'] === 25
					&& !isset($query['position']);
			}))
			->willReturn($this->emptyEntityListResponse());

		$this->service->entityList(null, [], [], ['anchor' => 'relative', 'id' => 'M1234', 'position' => 1, 'tally' => 25]);
	}

	public function testEntityListIgnoresRelativeRangeWithoutAnchorRecord(): void {
		$this->dataStore->expects(self::once())
			->method('perform')
			->with(self::callback(static function (array $commands): bool {
				$query = $commands[0]->jsonSerialize()[1];
				return !isset($query['anchor'])
					&& !isset($query['anchorOffset'])
					&& !isset($query['limit']);
			}))
			->willReturn($this->emptyEntityListResponse());

		$this->service->entityList(null, [], [], ['anchor' => 'relative', 'position' => 1, 'tally' => 25]);
	}

	private function emptyEntityListResponse(): ResponseBundle {
		return new ResponseBundle([
			'methodResponses' => [
				['Email/query', ['accountId' => 'account1', 'queryState' => 'state-1', 'ids' => []], '0'],
				['Email/get', ['accountId' => 'account1', 'state' => 'state-1', 'list' => [], 'notFound' => []], '1'],
			],
		]);
	}

	public function testQuotaFetchWithoutQuotaCapability(): void {
		$this->mockQuotaCapability(false);
		$this->dataStore->expects(self::never())
			->method('perform');

		$quotas = $this->service->quotaFetch();

		self::assertSame([], $quotas);
	}

	public function testQuotaFetchReturnsQuotas(): void {
		$this->mockQuotaCapability(true);
		$this->dataStore->expects(self::once())
			->method('perform')
			->with(self::callback(static fn (array $commands): bool => count($commands) === 1
					&& $commands[0] instanceof QuotaGet
					&& $commands[0]->getAccount() === 'account1'))
			->willReturn(new ResponseBundle([
				'methodResponses' => [[
					'Quota/get',
					[
						'accountId' => 'account1',
						'state' => 'state-1',
						'list' => [[
							'id' => 'quota-1',
							'resourceType' => 'octets',
							'used' => 1056,
							'hardLimit' => 2000,
							'scope' => 'account',
							'name' => 'Storage',
							'types' => ['Email'],
						]],
						'notFound' => [],
					],
					'0',
				]],
			]));

		$quotas = $this->service->quotaFetch();

		self::assertCount(1, $quotas);
		self::assertInstanceOf(QuotaParameters::class, $quotas[0]);
		self::assertSame(1056, $quotas[0]->used());
		self::assertSame(2000, $quotas[0]->hardLimit());
	}

	public function testQuotaFetchUnknownMethod(): void {
		$this->mockQuotaCapability(true);
		$this->dataStore->method('perform')
			->willReturn(new ResponseBundle([
				'methodResponses' => [[
					'error',
					['type' => 'unknownMethod', 'description' => 'Quota/get'],
					'0',
				]],
			]));

		$this->expectException(JmapUnknownMethod::class);

		$this->service->quotaFetch();
	}

	public function testQuotaFetchMethodError(): void {
		$this->mockQuotaCapability(true);
		$this->dataStore->method('perform')
			->willReturn(new ResponseBundle([
				'methodResponses' => [[
					'error',
					['type' => 'serverFail', 'description' => 'backend unavailable'],
					'0',
				]],
			]));

		$this->expectException(ServiceException::class);
		$this->expectExceptionMessage('serverFail: backend unavailable');

		$this->service->quotaFetch();
	}

	public function testEntityIdentifiersReturnsEveryPage(): void {
		$ids = $this->remoteIds(1204);
		$requests = [];
		$this->dataStore->method('sessionStatus')->willReturn(true);
		$this->dataStore->method('perform')
			->willReturnCallback(function (array $commands) use ($ids, &$requests) {
				$requests[] = $commands[0]->jsonSerialize()[1];
				return $this->queryResponse($ids, $commands[0]);
			});

		$result = $this->service->entityIdentifiers('mailbox-1');

		$this->assertSame(['state' => 'query-state', 'list' => $ids], $result);
		$this->assertCount(3, $requests);
		$this->assertSame('mailbox-1', $requests[0]['filter']->inMailbox);
		$this->assertSame(1000, $requests[2]['position']);
	}

	public function testEntityDeltaWithoutStateReturnsEveryIdentifierAsAddition(): void {
		$ids = $this->remoteIds(600);
		$this->dataStore->method('sessionStatus')->willReturn(true);
		$this->dataStore->method('perform')
			->willReturnCallback(fn (array $commands) => $this->queryResponse($ids, $commands[0]));

		$delta = $this->service->entityDelta('mailbox-1', '');

		$this->assertSame([
			'state' => 'query-state',
			'additions' => $ids,
			'modifications' => [],
			'deletions' => [],
		], $delta);
	}

	public function testEntityIdentifiersThrowsUnknownMethod(): void {
		$this->dataStore->method('sessionStatus')->willReturn(true);
		$this->dataStore->method('perform')->willReturn(new ResponseBundle([
			'methodResponses' => [
				['error', ['type' => ResponseException::UNKNOWN_METHOD, 'description' => 'no query'], 'c0'],
			],
		]));

		$this->expectException(JmapUnknownMethod::class);
		$this->expectExceptionMessage('no query');

		$this->service->entityIdentifiers('mailbox-1');
	}

	public function testEntityFetchMessagePagesFetchesWithinTheServerLimit(): void {
		$this->dataStore->method('sessionStatus')->willReturn(true);
		$this->dataStore->method('sessionData')->willReturn(new Session([
			'capabilities' => ['urn:ietf:params:jmap:core' => ['maxObjectsInGet' => 2, 'maxCallsInRequest' => 1]],
		]));
		$requested = [];
		$this->dataStore->expects(self::exactly(3))
			->method('perform')
			->willReturnCallback(function (array $commands) use (&$requested) {
				$ids = $commands[0]->jsonSerialize()[1]['ids'];
				$requested[] = $ids;
				return $this->getResponse($ids);
			});
		$this->jmapMessageAdapter->method('convertToDatabaseMessage')
			->willReturnCallback(static function (MailParametersResponse $entry): Message {
				$message = new Message();
				$message->setRemoteId($entry->id());
				return $message;
			});

		$pages = iterator_to_array($this->service->entityFetchMessagePages('m1', 'm2', 'm3', 'm4', 'm5'), false);

		$this->assertSame([['m1', 'm2'], ['m3', 'm4'], ['m5']], $requested);
		$this->assertSame([['m1', 'm2'], ['m3', 'm4'], ['m5']], array_map(array_keys(...), $pages));
		$this->assertSame('m3', $pages[1]['m3']->getRemoteId());
	}

	public function testEntityFetchMessagePagesThrowsServiceExceptionOnMethodError(): void {
		$this->dataStore->method('sessionStatus')->willReturn(true);
		$this->dataStore->method('perform')->willReturn(new ResponseBundle([
			'methodResponses' => [
				['error', ['type' => ResponseException::SERVER_FAIL, 'description' => 'broken'], 'c0'],
			],
		]));

		$this->expectException(ServiceException::class);
		$this->expectExceptionMessage('serverFail: broken');

		iterator_to_array($this->service->entityFetchMessagePages('m1'), false);
	}

	public function testEntityFetchNativeCollectsEveryPage(): void {
		$this->dataStore->method('sessionStatus')->willReturn(true);
		$this->dataStore->method('sessionData')->willReturn(new Session([
			'capabilities' => ['urn:ietf:params:jmap:core' => ['maxObjectsInGet' => 2]],
		]));
		$this->dataStore->method('perform')
			->willReturnCallback(fn (array $commands) => $this->getResponse(...array_map(
				static fn ($command) => $command->jsonSerialize()[1]['ids'],
				$commands,
			)));

		$result = $this->service->entityFetchNative('m1', 'm2', 'm3');

		$this->assertSame(['m1', 'm2', 'm3'], array_keys($result));
		$this->assertContainsOnlyInstancesOf(MailParametersResponse::class, $result);
	}

	public function testEntityFetchNativeWithoutIdentifiersSendsNothing(): void {
		$this->dataStore->expects(self::never())->method('perform');

		$this->assertSame([], $this->service->entityFetchNative());
	}

	public function testEntityIdentifiersThrowsServiceExceptionWhenQueryChangesBetweenPages(): void {
		$ids = $this->remoteIds(600);
		$this->dataStore->method('sessionStatus')->willReturn(true);
		$this->dataStore->method('perform')
			->willReturnCallback(function (array $commands) use ($ids) {
				$position = $commands[0]->jsonSerialize()[1]['position'] ?? 0;
				return $this->queryResponse($ids, $commands[0], $position === 0 ? 'query-state' : 'query-state-2');
			});

		$this->expectException(ServiceException::class);
		$this->expectExceptionMessage('JMAP request failed');

		$this->service->entityIdentifiers('mailbox-1');
	}

	public function testEntityIdentifiersThrowsServiceExceptionOnUnexpectedResponse(): void {
		$this->dataStore->method('sessionStatus')->willReturn(true);
		$this->dataStore->method('perform')->willReturn($this->getResponse(['m1']));

		$this->expectException(ServiceException::class);
		$this->expectExceptionMessage('JMAP request failed');

		$this->service->entityIdentifiers('mailbox-1');
	}

	public function testEntityFetchMessagePagesThrowsServiceExceptionWhenConnectFails(): void {
		$this->dataStore->method('sessionStatus')->willReturn(false);
		$this->dataStore->method('connect')->willThrowException(new RuntimeException('server offline'));
		$this->dataStore->expects(self::never())->method('perform');

		$this->expectException(ServiceException::class);
		$this->expectExceptionMessage('JMAP request failed: server offline');

		iterator_to_array($this->service->entityFetchMessagePages('m1'), false);
	}

	/**
	 * @return list<string>
	 */
	private function remoteIds(int $count): array {
		return array_map(static fn (int $n): string => 'm' . $n, range(1, $count));
	}

	/**
	 * @param list<string> $ids
	 */
	private function queryResponse(array $ids, Request $query, string $state = 'query-state'): ResponseBundle {
		$arguments = $query->jsonSerialize()[1];
		$position = $arguments['position'] ?? 0;
		return new ResponseBundle([
			'methodResponses' => [
				['Email/query', [
					'queryState' => $state,
					'position' => $position,
					'total' => count($ids),
					'limit' => 500,
					'ids' => array_slice($ids, $position, 500),
				], $query->getIdentifier()],
			],
		]);
	}

	/**
	 * @param list<string> ...$calls ids requested by each get call
	 */
	private function getResponse(array ...$calls): ResponseBundle {
		$responses = [];
		foreach ($calls as $index => $ids) {
			$list = array_map(static fn (string $id): array => ['id' => $id], $ids);
			$responses[] = ['Email/get', ['state' => 'state-1', 'list' => $list, 'notFound' => []], 'c' . $index];
		}
		return new ResponseBundle(['methodResponses' => $responses]);
	}

	public function testBlobUploadRejectsContentOverTheServerLimit(): void {
		$this->dataStore->method('sessionData')->willReturn(new Session([
			'capabilities' => ['urn:ietf:params:jmap:core' => ['maxSizeUpload' => 10]],
		]));
		$this->dataStore->expects(self::never())
			->method('upload');

		try {
			$this->service->blobUpload('text/plain', 'hello world');
			$this->fail('Expected JmapException');
		} catch (JmapException $e) {
			$this->assertSame('tooLarge', $e->getType());
		}
	}

	private function mockMaxObjectsInSet(?int $limit): void {
		$capabilities = $limit === null ? [] : ['urn:ietf:params:jmap:core' => ['maxObjectsInSet' => $limit]];
		$this->dataStore->method('sessionData')
			->willReturn(new Session(['capabilities' => $capabilities]));
	}

	/**
	 * @param list<array> $responses Email/set response arguments, one per expected request
	 * @param list<array> $captured wire arguments of each sent Email/set request
	 */
	private function mockSetResponses(array $responses, array &$captured): void {
		$this->dataStore->expects(self::exactly(count($responses)))
			->method('perform')
			->willReturnCallback(static function (array $requests) use (&$responses, &$captured): ResponseBundle {
				$captured[] = $requests[0]->jsonSerialize()[1];
				return new ResponseBundle([
					'methodResponses' => [['Email/set', array_shift($responses), 'c0']],
				]);
			});
	}

	public function testEntityModifyFlagsSplitsRequestsByMaxObjectsInSet(): void {
		$this->mockMaxObjectsInSet(2);
		$captured = [];
		$this->mockSetResponses([
			['updated' => ['m1' => null, 'm2' => null]],
			['notUpdated' => ['m3' => ['type' => 'notFound']]],
		], $captured);

		$results = $this->service->entityModifyFlags(['$seen' => true], 'm1', 'm2', 'm3');

		self::assertSame(['m1', 'm2'], array_keys((array)$captured[0]['update']));
		self::assertSame(['m3'], array_keys((array)$captured[1]['update']));
		self::assertSame(['m1' => true, 'm2' => true, 'm3' => 'notFound'], $results);
	}

	public function testEntityDeleteSplitsRequestsByMaxObjectsInSet(): void {
		$this->mockMaxObjectsInSet(2);
		$captured = [];
		$this->mockSetResponses([
			['destroyed' => ['m1', 'm2']],
			['notDestroyed' => ['m3' => ['type' => 'notFound']]],
		], $captured);

		$results = $this->service->entityDelete('m1', 'm2', 'm3');

		self::assertSame(['m1', 'm2'], $captured[0]['destroy']);
		self::assertSame(['m3'], $captured[1]['destroy']);
		self::assertSame(['m1' => true, 'm2' => true, 'm3' => 'notFound'], $results);
	}

	public function testEntityMoveSplitsRequestsByMaxObjectsInSet(): void {
		$this->mockMaxObjectsInSet(2);
		$captured = [];
		$this->mockSetResponses([
			['updated' => ['m1' => null, 'm2' => null]],
			['updated' => ['m3' => null]],
		], $captured);

		$results = $this->service->entityMove('trash', 'm1', 'm2', 'm3');

		self::assertSame(['m1', 'm2'], array_keys((array)$captured[0]['update']));
		self::assertSame(['m3'], array_keys((array)$captured[1]['update']));
		self::assertSame(['m1' => true, 'm2' => true, 'm3' => true], $results);
	}

	public function testEntityDeleteUsesDefaultLimitWithoutCoreCapability(): void {
		$this->mockMaxObjectsInSet(null);
		$identifiers = array_map(static fn (int $i): string => "m$i", range(1, 501));
		$captured = [];
		$this->mockSetResponses([
			['destroyed' => array_slice($identifiers, 0, 500)],
			['destroyed' => ['m501']],
		], $captured);

		$results = $this->service->entityDelete(...$identifiers);

		self::assertCount(500, $captured[0]['destroy']);
		self::assertSame(['m501'], $captured[1]['destroy']);
		self::assertCount(501, $results);
	}

	public function testEntityDeleteWithoutIdentifiersSendsNoRequest(): void {
		$this->dataStore->expects(self::never())
			->method('perform');

		$results = $this->service->entityDelete();

		self::assertSame([], $results);
	}

	public function testEntityModifyFlagsThrowsWhenAChunkFails(): void {
		$this->mockMaxObjectsInSet(1);
		$this->dataStore->expects(self::exactly(2))
			->method('perform')
			->willReturnOnConsecutiveCalls(
				new ResponseBundle(['methodResponses' => [['Email/set', ['updated' => ['m1' => null]], 'c0']]]),
				new ResponseBundle(['methodResponses' => [['error', ['type' => 'serverFail', 'description' => 'backend unavailable'], 'c0']]]),
			);

		$this->expectException(ServiceException::class);
		$this->expectExceptionMessage('serverFail: backend unavailable');

		$this->service->entityModifyFlags(['$seen' => true], 'm1', 'm2');
	}

	private function respondToScriptSet(array $result): void {
		$this->dataStore->expects(self::once())
			->method('upload')
			->with('account1', 'application/sieve', 'keep;')
			->willReturn(json_encode(['blobId' => 'blob1']));
		$this->dataStore->expects(self::once())
			->method('perform')
			->willReturnCallback(function (array $requests) use ($result): ResponseBundle {
				$this->sentRequest = json_decode(json_encode($requests[0]), true);
				return new ResponseBundle(['methodResponses' => [$result]]);
			});
	}

	public function testCapabilitiesFollowConnectedAccount(): void {
		$accountA = $this->account(1);
		$accountB = $this->account(2);
		$clientA = $this->client(true, 'jmap-a');
		$clientA->method('sessionCapable')->willReturnCallback(static fn (string $value): bool => $value === 'sieve');
		$clientB = $this->client(true, 'jmap-b');
		$clientB->method('sessionCapable')->willReturnCallback(static fn (string $value): bool => $value === 'vacationresponse');
		$this->protocolFactory->method('jmapClient')
			->willReturnCallback(static fn (Account $account): Client => $account === $accountA ? $clientA : $clientB);

		$this->service->connect($accountA);
		self::assertTrue($this->service->scriptSupported());
		self::assertFalse($this->service->vacationSupported());

		$this->service->connect($accountB);
		self::assertFalse($this->service->scriptSupported());
		self::assertTrue($this->service->vacationSupported());
	}

	public function testScriptList(): void {
		$this->dataStore->expects(self::once())
			->method('perform')
			->with(self::callback(static fn (array $requests): bool => json_decode(json_encode($requests[0]), true)[1]['accountId'] === 'account1'))
			->willReturn(new ResponseBundle(['methodResponses' => [
				['SieveScript/get', ['list' => [['id' => 's1', 'name' => 'nextcloud', 'blobId' => 'blob1', 'isActive' => true]]], 'c0'],
			]]));

		$scripts = $this->service->scriptList();

		self::assertCount(1, $scripts);
		self::assertSame('s1', $scripts[0]->id());
		self::assertSame('nextcloud', $scripts[0]->label());
		self::assertTrue($scripts[0]->active());
	}

	public function testScriptListMethodError(): void {
		$this->dataStore->method('perform')->willReturn(new ResponseBundle(['methodResponses' => [
			['error', ['type' => 'accountNotSupportedByMethod', 'description' => 'No sieve'], 'c0'],
		]]));

		$this->expectException(ServiceException::class);
		$this->expectExceptionMessage('accountNotSupportedByMethod');
		$this->service->scriptList();
	}

	public function testScriptFetch(): void {
		$this->dataStore->expects(self::once())
			->method('download')
			->willReturnCallback(static function (string $account, string $id, &$data): void {
				$data = "$account/$id";
			});

		self::assertSame('account1/blob1', $this->service->scriptFetch('blob1'));
	}

	public function testScriptFetchFailure(): void {
		$this->dataStore->method('download')->willThrowException(new RuntimeException('Not found'));

		$this->expectException(ServiceException::class);
		$this->service->scriptFetch('blob1');
	}

	public function testScriptCreateActivatesScript(): void {
		$this->respondToScriptSet(['SieveScript/set', ['created' => ['1' => ['id' => 's1']]], 'c0']);

		$this->service->scriptCreate('nextcloud', 'keep;');

		self::assertSame('account1', $this->sentRequest[1]['accountId']);
		self::assertSame(['name' => 'nextcloud', 'blobId' => 'blob1'], array_values($this->sentRequest[1]['create'])[0]);
		self::assertSame('#1', $this->sentRequest[1]['onSuccessActivateScript']);
	}

	public function testScriptCreateRefused(): void {
		$this->respondToScriptSet(['SieveScript/set', ['notCreated' => ['1' => ['type' => 'invalidSieve', 'description' => 'Line 1']]], 'c0']);

		try {
			$this->service->scriptCreate('nextcloud', 'keep;');
			self::fail('Expected an exception');
		} catch (JmapException $e) {
			self::assertSame('invalidSieve', $e->getType());
			self::assertSame('Line 1', $e->getMessage());
		}
	}

	public function testScriptModifyActivatesScript(): void {
		$this->respondToScriptSet(['SieveScript/set', ['updated' => ['s1' => null]], 'c0']);

		$this->service->scriptModify('s1', 'keep;');

		self::assertSame(['s1' => ['blobId' => 'blob1']], $this->sentRequest[1]['update']);
		self::assertSame('s1', $this->sentRequest[1]['onSuccessActivateScript']);
	}

	public function testScriptModifyRefusedWithoutDescription(): void {
		$this->respondToScriptSet(['SieveScript/set', ['notUpdated' => ['s1' => ['type' => 'forbidden']]], 'c0']);

		try {
			$this->service->scriptModify('s1', 'keep;');
			self::fail('Expected an exception');
		} catch (JmapException $e) {
			self::assertSame('forbidden', $e->getType());
			self::assertSame('forbidden', $e->getMessage());
		}
	}

	private function respondWith(array $result): void {
		$this->dataStore->expects(self::once())
			->method('perform')
			->willReturnCallback(function (array $requests) use ($result): ResponseBundle {
				$this->sentRequest = json_decode(json_encode($requests[0]), true);
				return new ResponseBundle(['methodResponses' => [$result]]);
			});
	}

	public function provideScriptWritable(): \Iterator {
		yield 'own script' => [['updated' => ['s1' => null]], true];
		yield 'script of the server' => [['notUpdated' => ['s1' => ['type' => 'forbidden']]], false];
		yield 'other error' => [['notUpdated' => ['s1' => ['type' => 'rateLimit']]], true];
	}

	/**
	 * @dataProvider provideScriptWritable
	 */
	public function testScriptWritable(array $response, bool $expected): void {
		$this->respondWith(['SieveScript/set', $response, 'c0']);

		self::assertSame($expected, $this->service->scriptWritable('s1', 'blob1'));
		self::assertSame(['accountId' => 'account1', 'update' => ['s1' => ['blobId' => 'blob1']]], $this->sentRequest[1]);
	}

	public function testVacationFetch(): void {
		$this->respondWith(['VacationResponse/get', ['list' => [['id' => 'singleton', 'isEnabled' => true, 'subject' => 'Away']]], 'c0']);

		$vacation = $this->service->vacationFetch();

		self::assertSame('account1', $this->sentRequest[1]['accountId']);
		self::assertTrue($vacation?->enabled());
		self::assertSame('Away', $vacation->subject());
	}

	public function testVacationFetchMethodError(): void {
		$this->respondWith(['error', ['type' => 'serverFail', 'description' => 'Broken'], 'c0']);

		$this->expectException(ServiceException::class);
		$this->expectExceptionMessage('serverFail');
		$this->service->vacationFetch();
	}

	public function testVacationModifySendsEveryProperty(): void {
		$this->respondWith(['VacationResponse/set', ['updated' => ['singleton' => null]], 'c0']);

		$this->service->vacationModify(true, new \DateTimeImmutable('2026-12-01T01:00:00+01:00'), null, null, 'Back soon');

		self::assertSame(['singleton' => [
			'isEnabled' => true,
			'fromDate' => '2026-12-01T00:00:00Z',
			'toDate' => null,
			'subject' => null,
			'textBody' => 'Back soon',
			'htmlBody' => null,
		]], $this->sentRequest[1]['update']);
	}

	public function testVacationModifyRefused(): void {
		$this->respondWith(['VacationResponse/set', ['notUpdated' => ['singleton' => ['type' => 'invalidProperties', 'description' => 'Too long']]], 'c0']);

		$this->expectException(JmapException::class);
		$this->expectExceptionMessage('Too long');
		$this->service->vacationModify(true, null, null, null, 'Back soon');
	}
}
