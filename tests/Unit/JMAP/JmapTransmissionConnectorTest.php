<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\JMAP;

use ChristophWurst\Nextcloud\Testing\TestCase;
use JmapClient\Requests\Mail\MailParameters as MailParametersRequest;
use JmapClient\Responses\Mail\MailIdentityParameters;
use JmapClient\Responses\ResponseException;
use OCA\Mail\Account;
use OCA\Mail\Address;
use OCA\Mail\AddressList;
use OCA\Mail\Db\LocalMessage;
use OCA\Mail\Db\MailAccount;
use OCA\Mail\Db\Mailbox;
use OCA\Mail\Db\MailboxMapper;
use OCA\Mail\Db\Message;
use OCA\Mail\Db\Recipient;
use OCA\Mail\Exception\ServiceException;
use OCA\Mail\JMAP\Exception\JmapException;
use OCA\Mail\JMAP\JmapTransmissionConnector;
use OCA\Mail\Service\AliasesService;
use OCA\Mail\Service\GovernanceLabelService;
use OCA\Mail\Service\JMAP\JmapOperationsService;
use OCA\Mail\Service\TransmissionService;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;

final class JmapTransmissionConnectorTest extends TestCase {

	private JmapOperationsService&MockObject $jmapOperationsService;
	private TransmissionService&MockObject $transmissionService;
	private AliasesService&MockObject $aliasesService;
	private MailboxMapper&MockObject $mailboxMapper;
	private LoggerInterface&MockObject $logger;
	private GovernanceLabelService&MockObject $governanceLabelService;
	private JmapTransmissionConnector $connector;

	protected function setUp(): void {
		parent::setUp();

		$this->jmapOperationsService = $this->createMock(JmapOperationsService::class);
		$this->transmissionService = $this->createMock(TransmissionService::class);
		$this->aliasesService = $this->createMock(AliasesService::class);
		$this->mailboxMapper = $this->createMock(MailboxMapper::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->governanceLabelService = $this->createMock(GovernanceLabelService::class);

		$this->connector = new JmapTransmissionConnector(
			$this->jmapOperationsService,
			$this->transmissionService,
			$this->aliasesService,
			$this->mailboxMapper,
			$this->logger,
			$this->governanceLabelService,
		);
	}

	public function testSaveMessageIncludesAttachment(): void {
		$mailAccount = new MailAccount();
		$mailAccount->setUserId('bob');
		$mailAccount->setName('Bob');
		$mailAccount->setEmail('bob@example.com');
		$account = new Account($mailAccount);

		$mailbox = new Mailbox();
		$mailbox->setId(9);
		$mailbox->setRemoteId('mbox-remote-1');

		$message = new LocalMessage();
		$message->setSubject('Test');
		$message->setBodyPlain('body');
		$message->setRecipients([]);

		$attachmentRef = ['type' => 'local', 'id' => 1];
		$attachmentContent = [
			'content' => 'file content',
			'type' => 'text/plain',
			'name' => 'test.txt',
			'disposition' => 'attachment',
			'contentId' => null,
		];

		$this->transmissionService->method('getAddressList')->willReturn(new AddressList([]));
		$this->transmissionService->expects(self::once())
			->method('getAttachments')
			->with($message)
			->willReturn([$attachmentRef]);
		$this->transmissionService->expects(self::once())
			->method('getAttachmentContent')
			->with($account, $attachmentRef)
			->willReturn($attachmentContent);

		$this->jmapOperationsService->expects(self::once())
			->method('connect')
			->with($account);

		$savedAttachments = null;
		$this->jmapOperationsService->expects(self::once())
			->method('entitySave')
			->willReturnCallback(function (MailParametersRequest $emailParams, array $attachments) use (&$savedAttachments) {
				$savedAttachments = $attachments;
				return 'remote-id';
			});

		$this->connector->saveMessage($account, $mailbox, $message, ['$draft']);

		$this->assertEquals([$attachmentContent], $savedAttachments);
	}

	public function testSaveMessageAddsGovernanceDraftHeader(): void {
		$mailAccount = new MailAccount();
		$mailAccount->setUserId('bob');
		$mailAccount->setName('Bob');
		$mailAccount->setEmail('bob@example.com');
		$account = new Account($mailAccount);
		$mailbox = new Mailbox();
		$mailbox->setRemoteId('mbox-remote-1');
		$message = new LocalMessage();
		$message->setSubject('Test');
		$message->setBodyPlain('body');
		$message->setRecipients([]);
		$this->transmissionService->method('getAddressList')->willReturn(new AddressList([]));
		$this->transmissionService->method('getAttachments')->willReturn([]);
		$this->governanceLabelService->expects(self::once())
			->method('buildDraftHeaderValue')
			->with($message, 'bob')
			->willReturn('label=42; reason=; sources=; by=bob; sig=00');
		$savedParameters = null;
		$this->jmapOperationsService->expects(self::once())
			->method('entitySave')
			->willReturnCallback(function (MailParametersRequest $parameters) use (&$savedParameters) {
				$savedParameters = $parameters;
				return 'remote-id';
			});

		$this->connector->saveMessage($account, $mailbox, $message, ['$draft']);

		$savedParameters->bind($wire);
		$this->assertSame(' label=42; reason=; sources=; by=bob; sig=00', $wire->{'header:' . GovernanceLabelService::DRAFT_HEADER . ':asRaw'} ?? null);
	}

	public function testSaveMessageSkipsMissingAttachment(): void {
		$mailAccount = new MailAccount();
		$mailAccount->setUserId('bob');
		$mailAccount->setName('Bob');
		$mailAccount->setEmail('bob@example.com');
		$account = new Account($mailAccount);

		$mailbox = new Mailbox();
		$mailbox->setId(9);
		$mailbox->setRemoteId('mbox-remote-1');

		$message = new LocalMessage();
		$message->setSubject('Test');
		$message->setBodyPlain('body');
		$message->setRecipients([]);

		$attachmentRef = ['type' => 'local', 'id' => 1];

		$this->transmissionService->method('getAddressList')->willReturn(new AddressList([]));
		$this->transmissionService->expects(self::once())
			->method('getAttachments')
			->willReturn([$attachmentRef]);
		$this->transmissionService->expects(self::once())
			->method('getAttachmentContent')
			->willReturn(null);

		$savedAttachments = null;
		$this->jmapOperationsService->expects(self::once())
			->method('entitySave')
			->willReturnCallback(function (MailParametersRequest $emailParams, array $attachments) use (&$savedAttachments) {
				$savedAttachments = $attachments;
				return 'remote-id';
			});

		$this->connector->saveMessage($account, $mailbox, $message, ['$draft']);

		$this->assertEquals([], $savedAttachments);
	}

	private function prepareSend(): array {
		$mailAccount = new MailAccount();
		$mailAccount->setUserId('bob');
		$mailAccount->setName('Bob');
		$mailAccount->setEmail('bob@example.com');
		$mailAccount->setDraftsMailboxId(5);
		$account = new Account($mailAccount);

		$sentMailbox = new Mailbox();
		$sentMailbox->setId(6);
		$sentMailbox->setRemoteId('sent-remote');
		$draftsMailbox = new Mailbox();
		$draftsMailbox->setId(5);
		$draftsMailbox->setRemoteId('drafts-remote');

		$message = new LocalMessage();
		$message->setSubject('Test');
		$message->setBodyPlain('body');
		$message->setStatus(LocalMessage::STATUS_RAW);

		$this->transmissionService->method('getAddressList')
			->willReturnCallback(static fn (LocalMessage $message, int $type) => $type === Recipient::TYPE_TO
				? new AddressList([Address::fromRaw('Alice', 'alice@example.com')])
				: new AddressList([]));
		$this->transmissionService->method('getAttachments')->willReturn([]);
		$this->mailboxMapper->method('findById')->with(5)->willReturn($draftsMailbox);
		$this->jmapOperationsService->method('identityFetch')
			->willReturn([new MailIdentityParameters(['id' => 'identity-1', 'email' => 'bob@example.com'])]);

		return [$account, $message, $sentMailbox];
	}

	public function testSendMessage(): void {
		[$account, $message, $sentMailbox] = $this->prepareSend();
		$this->jmapOperationsService->expects(self::once())
			->method('entitySend')
			->with('identity-1', self::isInstanceOf(MailParametersRequest::class), 'drafts-remote', 'sent-remote', 'bob@example.com', ['alice@example.com'], []);

		$this->connector->sendMessage($account, $message, $sentMailbox);

		$this->assertSame(LocalMessage::STATUS_PROCESSED, $message->getStatus());
	}

	public function testSendMessageFallsBackToFirstIdentity(): void {
		[$account, $message, $sentMailbox] = $this->prepareSend();
		$account->getMailAccount()->setEmail('alias@example.com');
		$this->jmapOperationsService->expects(self::once())
			->method('entitySend')
			->with('identity-1');

		$this->connector->sendMessage($account, $message, $sentMailbox);

		$this->assertSame(LocalMessage::STATUS_PROCESSED, $message->getStatus());
	}

	public static function sendFailureProvider(): \Iterator {
		yield 'message too large' => [new JmapException('', 'tooLarge'), LocalMessage::STATUS_MESSAGE_TOO_LARGE];
		yield 'transient server error' => [new JmapException('', ResponseException::SERVER_UNAVAILABLE), LocalMessage::STATUS_SMPT_SEND_FAIL];
		yield 'rate limit' => [new JmapException('', 'rateLimit'), LocalMessage::STATUS_RATELIMIT];
		yield 'too many recipients' => [new JmapException('', 'tooManyRecipients'), LocalMessage::STATUS_TOO_MANY_RECIPIENTS];
		yield 'permanent rejection' => [new JmapException('', 'forbiddenToSend'), LocalMessage::STATUS_ERROR];
		yield 'unknown error type' => [new JmapException('', 'somethingNew'), LocalMessage::STATUS_ERROR];
		yield 'delivery uncertain' => [new JmapException('', ResponseException::SERVER_FAIL, true), LocalMessage::STATUS_ERROR];
		yield 'not submitted' => [new ServiceException('upload failed'), LocalMessage::STATUS_SMPT_SEND_FAIL];
	}

	/**
	 * @dataProvider sendFailureProvider
	 */
	public function testSendMessageFailureStatus(ServiceException $exception, int $expectedStatus): void {
		[$account, $message, $sentMailbox] = $this->prepareSend();
		$this->jmapOperationsService->expects(self::once())
			->method('entitySend')
			->willThrowException($exception);
		$this->logger->expects(self::once())
			->method('error');

		$this->connector->sendMessage($account, $message, $sentMailbox);

		$this->assertSame($expectedStatus, $message->getStatus());
	}

	public function testSendMessageAddsAiGeneratedHeader(): void {
		[$account, $message, $sentMailbox] = $this->prepareSend();
		$message->setAiGenerated(true);
		$sentParameters = null;
		$this->jmapOperationsService->expects(self::once())
			->method('entitySend')
			->willReturnCallback(function (string $identity, MailParametersRequest $parameters) use (&$sentParameters): void {
				$sentParameters = $parameters;
			});

		$this->connector->sendMessage($account, $message, $sentMailbox);

		$sentParameters->bind($wire);
		$this->assertSame(' 1', $wire->{'header:' . LocalMessage::HEADER_AI_GENERATED . ':asRaw'} ?? null);
	}

	public function testSendMessageStripsAngleBracketsFromReplyMessageId(): void {
		[$account, $message, $sentMailbox] = $this->prepareSend();
		$message->setInReplyToMessageId('<original@example.com>');
		$sentParameters = null;
		$this->jmapOperationsService->expects(self::once())
			->method('entitySend')
			->willReturnCallback(function (string $identity, MailParametersRequest $parameters) use (&$sentParameters): void {
				$sentParameters = $parameters;
			});

		$this->connector->sendMessage($account, $message, $sentMailbox);

		$sentParameters->bind($wire);
		$this->assertSame(['original@example.com'], $wire->inReplyTo);
		$this->assertSame(['original@example.com'], $wire->references);
	}

	public function testSendMessageAddsGovernanceHeader(): void {
		[$account, $message, $sentMailbox] = $this->prepareSend();
		$message->setGovernanceLabelId('42');
		$message->setGovernanceRef('abcdefghijklmnopqrstuvwxyz012345');
		$this->governanceLabelService->method('buildHeaderValue')
			->with('abcdefghijklmnopqrstuvwxyz012345', 'bob')
			->willReturn('ref=abcdefghijklmnopqrstuvwxyz012345; by=bob; sig=00');
		$sentParameters = null;
		$this->jmapOperationsService->expects(self::once())
			->method('entitySend')
			->willReturnCallback(function (string $identity, MailParametersRequest $parameters) use (&$sentParameters): void {
				$sentParameters = $parameters;
			});

		$this->connector->sendMessage($account, $message, $sentMailbox);

		$sentParameters->bind($wire);
		$this->assertSame(' ref=abcdefghijklmnopqrstuvwxyz012345; by=bob; sig=00', $wire->{'header:' . GovernanceLabelService::HEADER . ':asRaw'} ?? null);
	}

	public function testSendMessageWithoutGovernanceLabel(): void {
		[$account, $message, $sentMailbox] = $this->prepareSend();
		$this->governanceLabelService->expects(self::never())
			->method('buildHeaderValue');
		$sentParameters = null;
		$this->jmapOperationsService->expects(self::once())
			->method('entitySend')
			->willReturnCallback(function (string $identity, MailParametersRequest $parameters) use (&$sentParameters): void {
				$sentParameters = $parameters;
			});

		$this->connector->sendMessage($account, $message, $sentMailbox);

		$sentParameters->bind($wire);
		$this->assertNull($wire->{'header:' . GovernanceLabelService::HEADER . ':asRaw'} ?? null);
	}

	private function mdnAccount(): Account {
		$mailAccount = new MailAccount();
		$mailAccount->setEmail('bob@example.com');
		return new Account($mailAccount);
	}

	private function readMessage(?string $remoteId = 'message-remote'): Message {
		$message = new Message();
		$message->setId(7);
		$message->setRemoteId($remoteId);
		return $message;
	}

	public function testSendMdn(): void {
		$account = $this->mdnAccount();
		$this->jmapOperationsService->expects(self::once())
			->method('connect')
			->with($account);
		$this->jmapOperationsService->method('identityFetch')->willReturn([
			new MailIdentityParameters(['id' => 'identity-1', 'email' => 'other@example.com']),
			new MailIdentityParameters(['id' => 'identity-2', 'email' => 'Bob@example.com']),
		]);
		$this->jmapOperationsService->expects(self::once())
			->method('entitySendMdn')
			->with('identity-2', 'message-remote');

		$this->connector->sendMdn($account, new Mailbox(), $this->readMessage());
	}

	public function testSendMdnWithoutMatchingIdentity(): void {
		$this->jmapOperationsService->method('identityFetch')
			->willReturn([new MailIdentityParameters(['id' => 'identity-1', 'email' => 'other@example.com'])]);
		$this->jmapOperationsService->expects(self::never())->method('entitySendMdn');

		$this->expectException(ServiceException::class);
		$this->expectExceptionMessage('No JMAP identity matches the email address');

		$this->connector->sendMdn($this->mdnAccount(), new Mailbox(), $this->readMessage());
	}

	public function testSendMdnWithoutRemoteId(): void {
		$this->jmapOperationsService->expects(self::never())->method('entitySendMdn');

		$this->expectException(ServiceException::class);
		$this->expectExceptionMessage('Message 7 does not have a JMAP remote ID');

		$this->connector->sendMdn($this->mdnAccount(), new Mailbox(), $this->readMessage(null));
	}

	public function testSendMdnAlreadySentByAnotherClient(): void {
		$this->jmapOperationsService->method('identityFetch')
			->willReturn([new MailIdentityParameters(['id' => 'identity-1', 'email' => 'bob@example.com'])]);
		$this->jmapOperationsService->expects(self::once())
			->method('entitySendMdn')
			->willThrowException(new JmapException('', 'mdnAlreadySent'));

		$this->connector->sendMdn($this->mdnAccount(), new Mailbox(), $this->readMessage());
	}

	public function testSendMdnFailure(): void {
		$this->jmapOperationsService->method('identityFetch')
			->willReturn([new MailIdentityParameters(['id' => 'identity-1', 'email' => 'bob@example.com'])]);
		$exception = new JmapException('rejected', 'forbiddenFrom');
		$this->jmapOperationsService->method('entitySendMdn')->willThrowException($exception);

		$this->expectExceptionObject($exception);

		$this->connector->sendMdn($this->mdnAccount(), new Mailbox(), $this->readMessage());
	}
}
