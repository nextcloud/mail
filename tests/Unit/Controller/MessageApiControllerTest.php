<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2024 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace Unit\Controller;

use ChristophWurst\Nextcloud\Testing\TestCase;
use OCA\Mail\Account;
use OCA\Mail\Controller\MessageApiController;
use OCA\Mail\Db\Alias;
use OCA\Mail\Db\LocalAttachment;
use OCA\Mail\Db\LocalMessage;
use OCA\Mail\Db\MailAccount;
use OCA\Mail\Db\Mailbox;
use OCA\Mail\Db\Message;
use OCA\Mail\Exception\ClientException;
use OCA\Mail\Exception\ServiceException;
use OCA\Mail\Exception\SmimeDecryptException;
use OCA\Mail\Exception\UploadException;
use OCA\Mail\Model\IMAPMessage;
use OCA\Mail\Model\SmimeData;
use OCA\Mail\Service\AccountService;
use OCA\Mail\Service\AliasesService;
use OCA\Mail\Service\Attachment\AttachmentService;
use OCA\Mail\Service\DelegationService;
use OCA\Mail\Service\DkimService;
use OCA\Mail\Service\ItineraryService;
use OCA\Mail\Service\MailManager;
use OCA\Mail\Service\OutboxService;
use OCA\Mail\Service\SnoozeService;
use OCA\Mail\Service\TrustedSenderService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\DB\Exception;
use OCP\IRequest;
use OCP\IURLGenerator;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;

final class MessageApiControllerTest extends TestCase {
	private string $appName = 'mail';
	private string $userId = 'john';
	private MockObject|IRequest $request;
	private MockObject|AccountService $accountService;
	private AliasesService|MockObject $aliasesService;
	private AttachmentService|MockObject $attachmentService;
	private OutboxService|MockObject $outboxService;
	private MailManager|MockObject $mailManager;
	private LoggerInterface|MockObject $logger;
	private MockObject|ITimeFactory $time;
	private MockObject|IURLGenerator $urlGenerator;
	private DkimService|MockObject $dkimService;
	private MockObject|ItineraryService $itineraryService;
	private TrustedSenderService|MockObject $trustedSenderService;
	private DelegationService|MockObject $delegationService;
	private SnoozeService|MockObject $snoozeService;
	private MessageApiController $controller;
	private string $fromEmail = 'john@test.com';
	private int $accountId = 1;
	private Account $account;
	private LocalMessage $message;
	private int $messageId = 100;
	private int $mailboxId = 42;

	protected function setUp(): void {
		parent::setUp();

		$this->request = $this->createMock(IRequest::class);
		$this->accountService = $this->createMock(AccountService::class);
		$this->aliasesService = $this->createMock(AliasesService::class);
		$this->attachmentService = $this->createMock(AttachmentService::class);
		$this->outboxService = $this->createMock(OutboxService::class);
		$this->mailManager = $this->createMock(MailManager::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->time = $this->createMock(ITimeFactory::class);
		$this->urlGenerator = $this->createMock(IURLGenerator::class);
		$this->dkimService = $this->createMock(DkimService::class);
		$this->itineraryService = $this->createMock(ItineraryService::class);
		$this->trustedSenderService = $this->createMock(TrustedSenderService::class);
		$this->delegationService = $this->createMock(DelegationService::class);
		$this->snoozeService = $this->createMock(SnoozeService::class);
		$this->delegationService->method('resolveAccountUserId')->willReturn($this->userId);
		$this->delegationService->method('resolveMessageUserId')->willReturn($this->userId);

		$this->controller = $this->createController($this->userId);

		$mailAccount = new MailAccount();
		$mailAccount->setId($this->accountId);
		$mailAccount->setEmail($this->fromEmail);
		$this->account = new Account($mailAccount);
		$this->message = new LocalMessage();
		$this->message->setAccountId($this->accountId);
		$this->message->setSubject('');
		$this->message->setBodyHtml('');
		$this->message->setHtml(true);
		$this->message->setType(LocalMessage::TYPE_OUTGOING);
	}

	private function createController(?string $userId): MessageApiController {
		return new MessageApiController(
			$this->appName,
			$userId,
			$this->request,
			$this->accountService,
			$this->aliasesService,
			$this->attachmentService,
			$this->outboxService,
			$this->mailManager,
			$this->logger,
			$this->time,
			$this->urlGenerator,
			$this->dkimService,
			$this->itineraryService,
			$this->trustedSenderService,
			$this->delegationService,
			$this->snoozeService,
		);
	}

	private function createAccount(?int $snoozeMailboxId): Account {
		$mailAccount = new MailAccount();
		$mailAccount->setId($this->accountId);
		$mailAccount->setEmail($this->fromEmail);
		$mailAccount->setSnoozeMailboxId($snoozeMailboxId);

		return new Account($mailAccount);
	}

	private function createMessage(?int $mailboxId = null): Message {
		$message = new Message();
		$message->setId($this->messageId);
		$message->setMailboxId($mailboxId ?? $this->mailboxId);
		$message->setUid(1);

		return $message;
	}

	private function createMailbox(int $id, ?int $accountId = null): Mailbox {
		$mailbox = new Mailbox();
		$mailbox->setId($id);
		$mailbox->setAccountId($accountId ?? $this->accountId);

		return $mailbox;
	}

	/**
	 * @dataProvider getDataProvider
	 */
	public function testGet(bool $encrypted, bool $signed, array $json): void {
		$message = new Message();
		$message->setId($this->messageId);
		$message->setMailboxId($this->mailboxId);
		$message->setUid(1);
		$mailbox = new Mailbox();
		$mailbox->setAccountId($this->accountId);
		$imapMessage = $this->createMock(IMAPMessage::class);

		$this->logger->expects(self::never())
			->method('warning');
		$this->logger->expects(self::never())
			->method('error');
		$this->mailManager->expects(self::once())
			->method('getMessage')
			->with($this->userId, $this->messageId)
			->willReturn($message);
		$this->mailManager->expects(self::once())
			->method('getMailbox')
			->with($this->userId, $this->mailboxId)
			->willReturn($mailbox);
		$this->accountService->expects(self::once())
			->method('find')
			->with($this->userId, $this->accountId)
			->willReturn($this->account);
		$this->mailManager->expects(self::once())
			->method('getImapMessage')
			->willReturn($imapMessage);
		$imapMessage->expects(self::once())
			->method('getFullMessage')
			->with($this->messageId, true)
			->willReturn(['id' => $this->messageId, 'attachments' => []]);
		$this->itineraryService->expects(self::once())
			->method('getCached')
			->willReturn(null);
		$this->trustedSenderService->expects(self::once())
			->method('isSenderTrusted')
			->willReturn(false);
		$imapMessage->expects(self::once())
			->method('isEncrypted')
			->willReturn($encrypted);
		$imapMessage->expects(self::once())
			->method('isSigned')
			->willReturn($signed);
		if ($signed) {
			$imapMessage->expects(self::once())
				->method('isSignatureValid')
				->willReturn(true);
		}
		$this->dkimService->expects(self::once())
			->method('getCached')
			->willReturn(null);
		$this->urlGenerator->expects(self::once())
			->method('linkToOCSRouteAbsolute')
			->willReturn('http://rawUrl');

		$expected = new DataResponse($json, Http::STATUS_OK);
		$actual = $this->controller->get($this->messageId);

		$this->assertEquals($expected, $actual);
	}

	public function getDataProvider(): array {
		$smime1 = new SmimeData();
		$smime1->setIsEncrypted(true);
		$smime1->setIsSigned(false);
		$smime2 = new SmimeData();
		$smime2->setIsEncrypted(false);
		$smime2->setIsSigned(true);
		$smime2->setSignatureIsValid(true);
		return [
			[
				'encrypted' => false,
				'signed' => false,
				'json' => [
					'attachments' => [],
					'id' => $this->messageId,
					'isSenderTrusted' => false,
					'smime' => (new SmimeData())->jsonSerialize(),
					'rawUrl' => 'http://rawUrl',
				]
			],
			[
				'encrypted' => true,
				'signed' => false,
				'json' => [
					'attachments' => [],
					'id' => $this->messageId,
					'isSenderTrusted' => false,
					'smime' => $smime1->jsonSerialize(),
					'rawUrl' => 'http://rawUrl',
				]
			],
			[
				'encrypted' => false,
				'signed' => true,
				'json' => [
					'attachments' => [],
					'id' => $this->messageId,
					'isSenderTrusted' => false,
					'smime' => $smime2->jsonSerialize(),
					'rawUrl' => 'http://rawUrl',
				]
			]
		];
	}

	public function testGetWithSmimeEncryptionFailed(): void {
		$message = new Message();
		$message->setId($this->messageId);
		$message->setMailboxId($this->mailboxId);
		$message->setEncrypted(true);
		$message->setUid(1);
		$mailbox = new Mailbox();
		$mailbox->setAccountId($this->accountId);
		$imapMessage = $this->createMock(IMAPMessage::class);
		$smime = new SmimeData();
		$smime->setIsEncrypted(true);
		$json = [
			'attachments' => [],
			'id' => $this->messageId,
			'isSenderTrusted' => false,
			'smime' => $smime->jsonSerialize(),
			'rawUrl' => 'http://rawUrl',
		];

		$this->logger->expects(self::once())
			->method('warning');
		$this->logger->expects(self::never())
			->method('error');
		$this->mailManager->expects(self::once())
			->method('getMessage')
			->with($this->userId, $this->messageId)
			->willReturn($message);
		$this->mailManager->expects(self::once())
			->method('getMailbox')
			->with($this->userId, $this->mailboxId)
			->willReturn($mailbox);
		$this->accountService->expects(self::once())
			->method('find')
			->with($this->userId, $this->accountId)
			->willReturn($this->account);
		$this->mailManager->expects(self::exactly(2))
			->method('getImapMessage')
			->willReturnCallback(function ($account, $mailbox, $message, $loadBody) use ($imapMessage) {
				if ($loadBody) {
					throw new SmimeDecryptException();
				}
				return $imapMessage;
			});
		$imapMessage->expects(self::once())
			->method('getFullMessage')
			->with($this->messageId, false)
			->willReturn(['id' => $this->messageId, 'attachments' => []]);
		$this->itineraryService->expects(self::once())
			->method('getCached')
			->willReturn(null);
		$this->trustedSenderService->expects(self::once())
			->method('isSenderTrusted')
			->willReturn(false);
		$imapMessage->expects(self::once())
			->method('isSigned')
			->willReturn(false);
		$imapMessage->expects(self::never())
			->method('isSignatureValid');
		$this->dkimService->expects(self::once())
			->method('getCached')
			->willReturn(null);
		$this->urlGenerator->expects(self::once())
			->method('linkToOCSRouteAbsolute')
			->willReturn('http://rawUrl');

		$expected = new DataResponse($json, Http::STATUS_PARTIAL_CONTENT);
		$actual = $this->controller->get($this->messageId);

		$this->assertEquals($expected, $actual);
	}

	public function testGetWithSmimeException(): void {
		$message = new Message();
		$message->setId($this->messageId);
		$message->setMailboxId($this->mailboxId);
		$message->setEncrypted(true);
		$message->setUid(1);
		$mailbox = new Mailbox();
		$mailbox->setAccountId($this->accountId);

		$this->logger->expects(self::never())
			->method('warning');
		$this->logger->expects(self::once())
			->method('error');
		$this->mailManager->expects(self::once())
			->method('getMessage')
			->with($this->userId, $this->messageId)
			->willReturn($message);
		$this->mailManager->expects(self::once())
			->method('getMailbox')
			->with($this->userId, $this->mailboxId)
			->willReturn($mailbox);
		$this->accountService->expects(self::once())
			->method('find')
			->with($this->userId, $this->accountId)
			->willReturn($this->account);
		$this->mailManager->expects(self::once())
			->method('getImapMessage')
			->willThrowException(new ServiceException());
		$this->itineraryService->expects(self::never())
			->method('getCached');
		$this->trustedSenderService->expects(self::never())
			->method('isSenderTrusted');
		$this->dkimService->expects(self::never())
			->method('getCached');
		$this->urlGenerator->expects(self::never())
			->method('linkToOCSRouteAbsolute');

		$expected = new DataResponse('Could not connect to IMAP server. Please check your logs.', Http::STATUS_INTERNAL_SERVER_ERROR);
		$actual = $this->controller->get($this->messageId);

		$this->assertEquals($expected, $actual);
	}

	public function testMailboxNotFound(): void {
		$message = new Message();
		$message->setId($this->messageId);
		$message->setMailboxId($this->mailboxId);
		$message->setEncrypted(true);
		$message->setUid(1);

		$this->logger->expects(self::never())
			->method('warning');
		$this->logger->expects(self::once())
			->method('error');
		$this->mailManager->expects(self::once())
			->method('getMessage')
			->with($this->userId, $this->messageId)
			->willReturn($message);
		$this->mailManager->expects(self::once())
			->method('getMailbox')
			->with($this->userId, $this->mailboxId)
			->willThrowException(new ClientException(''));
		$this->accountService->expects(self::never())
			->method('find');
		$this->mailManager->expects(self::never())
			->method('getImapMessage');
		$this->itineraryService->expects(self::never())
			->method('getCached');
		$this->trustedSenderService->expects(self::never())
			->method('isSenderTrusted');
		$this->dkimService->expects(self::never())
			->method('getCached');
		$this->urlGenerator->expects(self::never())
			->method('linkToOCSRouteAbsolute');

		$expected = new DataResponse('Account not found.', Http::STATUS_NOT_FOUND);
		$actual = $this->controller->get($this->messageId);

		$this->assertEquals($expected, $actual);
	}

	/**
	 * @dataProvider mailData
	 */
	public function testSend($messageStatus, $expected, ?string $expectedLogMessage = null): void {
		$this->message->setStatus($messageStatus);

		$this->accountService->expects(self::once())
			->method('find')
			->with($this->userId, $this->account->getId())
			->willReturn($this->account);
		$this->aliasesService->expects(self::never())
			->method('findByAliasForAccount');
		$this->request->expects(self::once())
			->method('getUploadedFile')
			->willReturn(null);
		$this->attachmentService->expects(self::never())
			->method('addFile');
		$this->attachmentService->expects(self::never())
			->method('deleteAttachment');
		$this->outboxService->expects(self::once())
			->method('saveMessage');
		$this->outboxService->expects(self::once())
			->method('sendMessage')
			->willReturn($this->message);
		if ($expectedLogMessage !== null) {
			$this->delegationService->expects(self::once())
				->method('logDelegatedAction')
				->with($this->userId, $this->userId, $expectedLogMessage);
		}

		$actual = $this->controller->send(
			$this->accountId,
			$this->fromEmail,
			'',
			'',
			true,
			[['email' => 'john@test.com']]
		);

		$this->assertEquals($expected, $actual);
	}

	public function testSendNoRecipient(): void {
		$this->message->setStatus(LocalMessage::STATUS_RAW);

		$this->accountService->expects(self::once())
			->method('find')
			->with($this->userId, $this->account->getId())
			->willReturn($this->account);
		$this->aliasesService->expects(self::never())
			->method('findByAliasForAccount');
		$this->request->expects(self::never())
			->method('getUploadedFile');
		$this->attachmentService->expects(self::never())
			->method('addFile');
		$this->attachmentService->expects(self::never())
			->method('deleteAttachment');
		$this->outboxService->expects(self::never())
			->method('saveMessage');
		$this->outboxService->expects(self::never())
			->method('sendMessage')
			->willReturn($this->message);

		$expected = new DataResponse('Recipients cannot be empty.', Http::STATUS_BAD_REQUEST);
		$actual = $this->controller->send(
			$this->accountId,
			$this->fromEmail,
			'',
			'',
			true,
			[]
		);

		$this->assertEquals($expected, $actual);
	}

	public function mailData(): \Iterator {
		yield [LocalMessage::STATUS_PROCESSED, new DataResponse('', Http::STATUS_OK), 'john sent a message on behalf of john'];
		yield [LocalMessage::STATUS_NO_SENT_MAILBOX, new DataResponse('Configuration error: Cannot send message without sent mailbox.', Http::STATUS_FORBIDDEN), 'john attempted sending a message on behalf of john but no sent mailbox is configured'];
		yield [LocalMessage::STATUS_SMPT_SEND_FAIL, new DataResponse('SMTP error: could not send message. Message sending will be retried. Please check the logs.', Http::STATUS_INTERNAL_SERVER_ERROR), 'john attempted sending a message on behalf of john but SMTP sending failed'];
		yield [LocalMessage::STATUS_IMAP_SENT_MAILBOX_FAIL, new DataResponse('Email was sent but could not be copied to sent mailbox. Copying will be retried. Please check the logs.', Http::STATUS_ACCEPTED), 'john sent a message on behalf of john but copying to sent mailbox failed'];
		yield [LocalMessage::STATUS_TOO_MANY_RECIPIENTS, new DataResponse('An error occurred. Please check the logs.', Http::STATUS_INTERNAL_SERVER_ERROR), 'john attempted sending a message on behalf of john but an unknown error occurred'];
	}

	/**
	 * @dataProvider exceptionData
	 */
	public function testSendException($exception, $expected): void {
		$this->accountService->expects(self::once())
			->method('find')
			->with($this->userId, $this->account->getId())
			->willReturn($this->account);
		$this->aliasesService->expects(self::never())
			->method('findByAliasForAccount');
		$this->request->expects(self::once())
			->method('getUploadedFile')
			->willReturn(null);
		$this->attachmentService->expects(self::never())
			->method('addFile');
		$this->attachmentService->expects(self::never())
			->method('deleteAttachment');
		$this->outboxService->expects(self::once())
			->method('saveMessage');
		$this->outboxService->expects(self::once())
			->method('sendMessage')
			->willThrowException($exception);

		$actual = $this->controller->send(
			$this->accountId,
			$this->fromEmail,
			'',
			'',
			true,
			[['email' => 'john@test.com']]
		);

		$this->assertEquals($expected, $actual);
	}

	public function exceptionData(): \Iterator {
		yield [new ServiceException(), new DataResponse('Processing error: could not send message. Please check the logs', Http::STATUS_BAD_REQUEST)];
		yield [new Exception(), new DataResponse('Fatal SMTP error: could not send message, and no resending is possible. Please check the mail server logs.', Http::STATUS_INTERNAL_SERVER_ERROR)];
	}

	public function testWithAttachment(): void {
		$this->message->setStatus(LocalMessage::STATUS_PROCESSED);
		$attachments = [
			'name' => [
				0 => [
					'Test'
				]
			],
			'type' => [
				0 => [
					'Test'
				]
			],
			'size' => [
				0 => [
					10
				]
			],
			'tmp_name' => [
				0 => [
					'Test'
				]
			],
		];
		$localAttachment = new LocalAttachment();
		$localAttachment->setId(1);

		$this->accountService->expects(self::once())
			->method('find')
			->with($this->userId, $this->account->getId())
			->willReturn($this->account);
		$this->aliasesService->expects(self::never())
			->method('findByAliasForAccount');
		$this->request->expects(self::once())
			->method('getUploadedFile')
			->willReturn($attachments);
		$this->attachmentService->expects(self::once())
			->method('addFile')
			->willReturn($localAttachment);
		$this->attachmentService->expects(self::never())
			->method('deleteAttachment');
		$this->outboxService->expects(self::once())
			->method('saveMessage');
		$this->outboxService->expects(self::once())
			->method('sendMessage')
			->willReturn($this->message);

		$expected = new DataResponse('', Http::STATUS_OK);
		$actual = $this->controller->send(
			$this->accountId,
			$this->fromEmail,
			'',
			'',
			true,
			[['email' => 'test@test.com']]
		);

		$this->assertEquals($expected, $actual);
	}

	public function testWithAttachmentError(): void {
		$attachments = [
			'name' => [
				0 => [
					'Test'
				],
			],
			'type' => [
				0 => [
					'Test'
				]
			],
			'size' => [
				0 => [
					10
				]
			],
			'tmp_name' => [
				0 => [
					'Test'
				]
			],
		];

		$this->accountService->expects(self::once())
			->method('find')
			->with($this->userId, $this->account->getId())
			->willReturn($this->account);
		$this->aliasesService->expects(self::never())
			->method('findByAliasForAccount');
		$this->request->expects(self::once())
			->method('getUploadedFile')
			->willReturn($attachments);
		$this->attachmentService->expects(self::once())
			->method('addFile')
			->willThrowException(new UploadException());
		$this->attachmentService->expects(self::never())
			->method('deleteAttachment');
		$this->logger->expects(self::once())
			->method('error');
		$this->outboxService->expects(self::never())
			->method('saveMessage');
		$this->outboxService->expects(self::never())
			->method('sendMessage');

		$expected = new DataResponse('Could not convert attachment(s) to local attachment(s). Please check the logs.', Http::STATUS_INTERNAL_SERVER_ERROR);
		$actual = $this->controller->send(
			$this->accountId,
			$this->fromEmail,
			'',
			'',
			true,
			[['email' => 'john@test.com']]
		);

		$this->assertEquals($expected, $actual);
	}

	public function testAlias(): void {
		$aliasMail = 'john-alias@test.com';
		$accountId = 1;
		$alias = new Alias();
		$alias->setId($accountId);
		$alias->setName('John');
		$alias->setAccountId($accountId);
		$alias->setAlias($aliasMail);
		$mailAccount = new MailAccount();
		$mailAccount->setId($accountId);
		$mailAccount->setEmail($this->fromEmail);
		$account = new Account($mailAccount);
		$this->message->setStatus(LocalMessage::STATUS_PROCESSED);

		$this->accountService->expects(self::once())
			->method('find')
			->with($this->userId, $account->getId())
			->willReturn($account);
		$this->aliasesService->expects(self::once())
			->method('findByAliasForAccount')
			->willReturn($alias);
		$this->request->expects(self::once())
			->method('getUploadedFile')
			->willReturn(null);
		$this->attachmentService->expects(self::never())
			->method('addFile');
		$this->attachmentService->expects(self::never())
			->method('deleteAttachment');
		$this->outboxService->expects(self::once())
			->method('saveMessage');
		$this->outboxService->expects(self::once())
			->method('sendMessage')
			->willReturn($this->message);

		$expected = new DataResponse('', Http::STATUS_OK);
		$actual = $this->controller->send(
			$accountId,
			$aliasMail,
			'',
			'',
			true,
			[['email' => 'john@test.com']]
		);

		$this->assertEquals($expected, $actual);
	}
	public function testNoAlias(): void {
		$aliasMail = 'john-alias@test.com';

		$this->accountService->expects(self::once())
			->method('find')
			->with($this->userId, $this->account->getId())
			->willReturn($this->account);
		$this->aliasesService->expects(self::once())
			->method('findByAliasForAccount')
			->willThrowException(new DoesNotExistException(''));
		$this->logger->expects(self::once())
			->method('error');
		$this->request->expects(self::never())
			->method('getUploadedFile');
		$this->attachmentService->expects(self::never())
			->method('addFile');
		$this->attachmentService->expects(self::never())
			->method('deleteAttachment');
		$this->outboxService->expects(self::never())
			->method('saveMessage');
		$this->outboxService->expects(self::never())
			->method('sendMessage');

		$expected = new DataResponse("Could not find alias $aliasMail. Please check the logs.", Http::STATUS_NOT_FOUND);
		$actual = $this->controller->send(
			$this->accountId,
			$aliasMail,
			'',
			'',
			true,
			[]
		);

		$this->assertEquals($expected, $actual);
	}

	public function testNoAccount(): void {
		$this->accountService->expects(self::once())
			->method('find')
			->with($this->userId, $this->accountId)
			->willThrowException(new ClientException());
		$this->logger->expects(self::once())
			->method('error');
		$this->aliasesService->expects(self::never())
			->method('findByAliasForAccount');
		$this->request->expects(self::never())
			->method('getUploadedFile');
		$this->attachmentService->expects(self::never())
			->method('addFile');
		$this->attachmentService->expects(self::never())
			->method('deleteAttachment');
		$this->outboxService->expects(self::never())
			->method('saveMessage');
		$this->outboxService->expects(self::never())
			->method('sendMessage');

		$expected = new DataResponse('Account not found.', Http::STATUS_NOT_FOUND);
		$actual = $this->controller->send(
			$this->accountId,
			$this->fromEmail,
			'',
			'',
			true,
			[]
		);

		$this->assertEquals($expected, $actual);
	}

	public function testSnooze(): void {
		$snoozeMailboxId = 99;
		$snoozedUntil = 1755600000;
		$now = 1755500000;

		$message = $this->createMessage();
		$srcMailbox = $this->createMailbox($this->mailboxId);
		$snoozeMailbox = $this->createMailbox($snoozeMailboxId);
		$account = $this->createAccount($snoozeMailboxId);

		$this->time->expects(self::once())
			->method('getTime')
			->willReturn($now);
		$this->mailManager->expects(self::once())
			->method('getMessage')
			->with($this->userId, $this->messageId)
			->willReturn($message);
		$this->mailManager->expects(self::exactly(2))
			->method('getMailbox')
			->willReturnMap([
				[$this->userId, $this->mailboxId, $srcMailbox],
				[$this->userId, $snoozeMailboxId, $snoozeMailbox],
			]);
		$this->accountService->expects(self::once())
			->method('find')
			->with($this->userId, $this->accountId)
			->willReturn($account);
		$this->snoozeService->expects(self::once())
			->method('snoozeMessage')
			->with($message, $snoozedUntil, $account, $srcMailbox, $account, $snoozeMailbox)
			->willReturn(true);
		$this->delegationService->expects(self::once())
			->method('logDelegatedAction')
			->with($this->userId, $this->userId, "$this->userId snoozed message <$this->messageId> to <$snoozedUntil> on behalf of $this->userId");

		$expected = new DataResponse([
			'id' => $this->messageId,
			'snoozedUntil' => $snoozedUntil,
		], Http::STATUS_OK);
		$actual = $this->controller->snooze($this->messageId, $snoozedUntil);

		$this->assertEquals($expected, $actual);
	}

	public function testSnoozeWithoutUser(): void {
		$controller = $this->createController(null);
		$this->snoozeService->expects(self::never())
			->method('snoozeMessage');

		$expected = new DataResponse('User is not logged in', Http::STATUS_UNAUTHORIZED);
		$actual = $controller->snooze($this->messageId, 1755600000);

		$this->assertEquals($expected, $actual);
	}

	public function testSnoozeMessageNotFound(): void {
		$this->time->method('getTime')
			->willReturn(1755500000);
		$this->mailManager->expects(self::once())
			->method('getMessage')
			->willThrowException(new DoesNotExistException(''));
		$this->snoozeService->expects(self::never())
			->method('snoozeMessage');

		$expected = new DataResponse('Message, Account or Mailbox not found', Http::STATUS_NOT_FOUND);
		$actual = $this->controller->snooze($this->messageId, 1755600000);

		$this->assertEquals($expected, $actual);
	}

	public function testSnoozeMailboxNotFound(): void {
		$this->time->method('getTime')
			->willReturn(1755500000);
		$this->mailManager->expects(self::once())
			->method('getMessage')
			->willReturn($this->createMessage());
		$this->mailManager->expects(self::once())
			->method('getMailbox')
			->willThrowException(new ClientException());
		$this->snoozeService->expects(self::never())
			->method('snoozeMessage');

		$expected = new DataResponse('Message, Account or Mailbox not found', Http::STATUS_NOT_FOUND);
		$actual = $this->controller->snooze($this->messageId, 1755600000);

		$this->assertEquals($expected, $actual);
	}

	public function testSnoozeAccountNotFound(): void {
		$this->time->method('getTime')
			->willReturn(1755500000);
		$this->mailManager->expects(self::once())
			->method('getMessage')
			->willReturn($this->createMessage());
		$this->mailManager->expects(self::once())
			->method('getMailbox')
			->willReturn($this->createMailbox($this->mailboxId));
		$this->accountService->expects(self::once())
			->method('find')
			->willThrowException(new ClientException());
		$this->snoozeService->expects(self::never())
			->method('snoozeMessage');

		$expected = new DataResponse('Message, Account or Mailbox not found', Http::STATUS_NOT_FOUND);
		$actual = $this->controller->snooze($this->messageId, 1755600000);

		$this->assertEquals($expected, $actual);
	}

	public function testSnoozeWithoutConfiguredSnoozeMailbox(): void {
		$this->time->method('getTime')
			->willReturn(1755500000);
		$this->mailManager->expects(self::once())
			->method('getMessage')
			->willReturn($this->createMessage());
		$this->mailManager->expects(self::once())
			->method('getMailbox')
			->willReturn($this->createMailbox($this->mailboxId));
		$this->accountService->expects(self::once())
			->method('find')
			->willReturn($this->createAccount(null));
		$this->snoozeService->expects(self::never())
			->method('snoozeMessage');

		$expected = new DataResponse('No snooze mailbox is configured for this account', Http::STATUS_CONFLICT);
		$actual = $this->controller->snooze($this->messageId, 1755600000);

		$this->assertEquals($expected, $actual);
	}

	public function testSnoozeMailboxMissing(): void {
		$snoozeMailboxId = 99;

		$this->time->method('getTime')
			->willReturn(1755500000);
		$this->mailManager->expects(self::once())
			->method('getMessage')
			->willReturn($this->createMessage());
		$this->mailManager->expects(self::exactly(2))
			->method('getMailbox')
			->willReturnCallback(function (string $uid, int $id): Mailbox {
				if ($id === 99) {
					throw new ClientException();
				}

				$mailbox = new Mailbox();
				$mailbox->setId($id);
				$mailbox->setAccountId($this->accountId);

				return $mailbox;
			});
		$this->accountService->expects(self::once())
			->method('find')
			->willReturn($this->createAccount($snoozeMailboxId));
		$this->snoozeService->expects(self::never())
			->method('snoozeMessage');

		$expected = new DataResponse('Snooze mailbox not found', Http::STATUS_CONFLICT);
		$actual = $this->controller->snooze($this->messageId, 1755600000);

		$this->assertEquals($expected, $actual);
	}

	public function testSnoozeRejectsPastTimestamp(): void {
		$now = 1755600000;

		$this->time->expects(self::once())
			->method('getTime')
			->willReturn($now);
		$this->mailManager->expects(self::never())
			->method('getMessage');
		$this->snoozeService->expects(self::never())
			->method('snoozeMessage');

		$expected = new DataResponse('The snooze time must be in the future and within the allowed range', Http::STATUS_UNPROCESSABLE_ENTITY);
		$actual = $this->controller->snooze($this->messageId, $now);

		$this->assertEquals($expected, $actual);
	}

	public function testSnoozeRejectsMillisecondTimestamp(): void {
		$now = 1755600000;

		$this->time->expects(self::once())
			->method('getTime')
			->willReturn($now);
		$this->mailManager->expects(self::never())
			->method('getMessage');
		$this->snoozeService->expects(self::never())
			->method('snoozeMessage');

		$expected = new DataResponse('The snooze time must be in the future and within the allowed range', Http::STATUS_UNPROCESSABLE_ENTITY);
		$actual = $this->controller->snooze($this->messageId, $now * 1000);

		$this->assertEquals($expected, $actual);
	}

	public function testSnoozeFailsToScheduleWakeUp(): void {
		$snoozeMailboxId = 99;
		$snoozedUntil = 1755600000;

		$message = $this->createMessage();
		$srcMailbox = $this->createMailbox($this->mailboxId);
		$snoozeMailbox = $this->createMailbox($snoozeMailboxId);
		$account = $this->createAccount($snoozeMailboxId);

		$this->time->method('getTime')
			->willReturn(1755500000);
		$this->mailManager->expects(self::once())
			->method('getMessage')
			->willReturn($message);
		$this->mailManager->expects(self::exactly(2))
			->method('getMailbox')
			->willReturnMap([
				[$this->userId, $this->mailboxId, $srcMailbox],
				[$this->userId, $snoozeMailboxId, $snoozeMailbox],
			]);
		$this->accountService->expects(self::once())
			->method('find')
			->willReturn($account);
		$this->snoozeService->expects(self::once())
			->method('snoozeMessage')
			->willReturn(false);
		$this->delegationService->expects(self::never())
			->method('logDelegatedAction');

		$expected = new DataResponse('The message was moved but could not be scheduled to wake up', Http::STATUS_INTERNAL_SERVER_ERROR);
		$actual = $this->controller->snooze($this->messageId, $snoozedUntil);

		$this->assertEquals($expected, $actual);
	}

	public function testSnoozeOnBehalfOfDelegatedOwner(): void {
		$owner = 'jane';
		$snoozeMailboxId = 99;
		$snoozedUntil = 1755600000;

		$message = $this->createMessage();
		$srcMailbox = $this->createMailbox($this->mailboxId);
		$snoozeMailbox = $this->createMailbox($snoozeMailboxId);
		$account = $this->createAccount($snoozeMailboxId);

		$this->delegationService = $this->createMock(DelegationService::class);
		$this->controller = $this->createController($this->userId);
		$this->delegationService->method('resolveMessageUserId')
			->with($this->messageId, $this->userId)
			->willReturn($owner);
		$this->time->method('getTime')
			->willReturn(1755500000);
		$this->mailManager->expects(self::once())
			->method('getMessage')
			->with($owner, $this->messageId)
			->willReturn($message);
		$this->mailManager->expects(self::exactly(2))
			->method('getMailbox')
			->willReturnMap([
				[$owner, $this->mailboxId, $srcMailbox],
				[$owner, $snoozeMailboxId, $snoozeMailbox],
			]);
		$this->accountService->expects(self::once())
			->method('find')
			->with($owner, $this->accountId)
			->willReturn($account);
		$this->snoozeService->expects(self::once())
			->method('snoozeMessage')
			->willReturn(true);
		$this->delegationService->expects(self::once())
			->method('logDelegatedAction')
			->with($this->userId, $owner, "$this->userId snoozed message <$this->messageId> to <$snoozedUntil> on behalf of $owner");

		$expected = new DataResponse([
			'id' => $this->messageId,
			'snoozedUntil' => $snoozedUntil,
		], Http::STATUS_OK);
		$actual = $this->controller->snooze($this->messageId, $snoozedUntil);

		$this->assertEquals($expected, $actual);
	}
}
