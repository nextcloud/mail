<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2022 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Mail\Tests\Unit\Controller;

use ChristophWurst\Nextcloud\Testing\TestCase;
use OC\AppFramework\Http;
use OCA\Mail\Account;
use OCA\Mail\AuditLog\AuditLogger;
use OCA\Mail\Controller\OutboxController;
use OCA\Mail\Db\LocalMessage;
use OCA\Mail\Db\MailAccount;
use OCA\Mail\Exception\ClientException;
use OCA\Mail\Exception\DelegationForbiddenException;
use OCA\Mail\Exception\ServiceException;
use OCA\Mail\Http\JsonResponse;
use OCA\Mail\Service\AccountService;
use OCA\Mail\Service\AliasesService;
use OCA\Mail\Service\DelegationService;
use OCA\Mail\Service\DraftsService;
use OCA\Mail\Service\GovernanceLabelService;
use OCA\Mail\Service\OutboxService;
use OCA\Mail\Service\SmimeService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\DB\Exception;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;

final class OutboxControllerTest extends TestCase {
	private string $appName;

	private OutboxService&MockObject $service;

	private string $userId;

	private IRequest&MockObject $request;

	private AccountService&MockObject $accountService;

	private SmimeService&MockObject $smimeService;

	private DelegationService&MockObject $delegationService;
	private AuditLogger&MockObject $auditLogger;

	private AliasesService&MockObject $aliasesService;

	private GovernanceLabelService&MockObject $governanceLabelService;

	private DraftsService&MockObject $draftsService;

	private OutboxController $controller;
	protected function setUp(): void {
		parent::setUp();

		$this->appName = 'mail';
		$this->service = $this->createMock(OutboxService::class);
		$this->userId = 'john';
		$this->request = $this->createMock(IRequest::class);
		$this->accountService = $this->createMock(AccountService::class);
		$this->smimeService = $this->createMock(SmimeService::class);
		$this->delegationService = $this->createMock(DelegationService::class);
		$this->auditLogger = $this->createMock(AuditLogger::class);
		$this->delegationService->method('resolveAccountUserId')
			->willReturn($this->userId);
		$this->delegationService->method('resolveLocalMessageUserId')
			->willReturn($this->userId);
		$this->aliasesService = $this->createMock(AliasesService::class);
		$this->governanceLabelService = $this->createMock(GovernanceLabelService::class);
		$this->draftsService = $this->createMock(DraftsService::class);

		$this->controller = new OutboxController(
			$this->appName,
			$this->userId,
			$this->request,
			$this->service,
			$this->accountService,
			$this->smimeService,
			$this->delegationService,
			$this->auditLogger,
			$this->aliasesService,
			$this->governanceLabelService,
			$this->draftsService,
		);
	}

	public function testIndex(): void {
		$messages = [
			new LocalMessage(),
			new LocalMessage()
		];
		$this->service->expects(self::once())
			->method('getMessages')
			->with($this->userId)
			->willReturn($messages);

		$expected = JsonResponse::success(['messages' => $messages]);
		$actual = $this->controller->index();

		$this->assertEquals($expected, $actual);
	}

	public function testIndexNoMessages(): void {
		$messages = [];

		$this->service->expects(self::once())
			->method('getMessages')
			->with($this->userId)
			->willReturn($messages);

		$expected = JsonResponse::success(['messages' => $messages]);
		$actual = $this->controller->index();

		$this->assertEquals($expected, $actual);
	}

	public function testShow(): void {
		$message = new LocalMessage();
		$message->setId(1);
		$message->setAccountId(1);

		$this->service->expects(self::once())
			->method('getMessage')
			->with($message->getId(), $this->userId)
			->willReturn($message);

		$expected = JsonResponse::success($message);
		$actual = $this->controller->show($message->getId());

		$this->assertEquals($expected, $actual);
	}

	public function testShowMessageNotFound(): void {
		$message = new LocalMessage();
		$message->setId(1);

		$this->service->expects(self::once())
			->method('getMessage')
			->with($message->getId(), $this->userId)
			->willThrowException(new DoesNotExistException(''));

		$this->expectException(DoesNotExistException::class);
		$this->controller->show($message->getId());
	}

	public function testSend(): void {
		$message = new LocalMessage();
		$message->setId(1);
		$message->setAccountId(1);
		$newMessage = new LocalMessage();
		$newMessage->setId(1);
		$newMessage->setAccountId(1);
		$newMessage->setStatus(LocalMessage::STATUS_PROCESSED);
		$account = new Account(new MailAccount());

		$this->service->expects(self::once())
			->method('getMessage')
			->with($message->getId(), $this->userId)
			->willReturn($message);
		$this->accountService->expects(self::once())
			->method('find')
			->with($this->userId, $message->getAccountId())
			->willReturn($account);
		$this->service->expects(self::once())
			->method('sendMessage')
			->with($message, $account)
			->willReturn($newMessage);
		$this->auditLogger->expects(self::once())
			->method('delegatedOutboxMessageSendAttempted')
			->with($this->userId, $this->userId, $message->getId(), $newMessage->getStatus());

		$expected = JsonResponse::success('Message sent', Http::STATUS_ACCEPTED);
		$actual = $this->controller->send($message->getId());

		$this->assertEquals($expected, $actual);
	}

	public function testSendFailedLogsFailureAction(): void {
		$message = new LocalMessage();
		$message->setId(1);
		$message->setAccountId(1);
		$newMessage = new LocalMessage();
		$newMessage->setId(1);
		$newMessage->setAccountId(1);
		$newMessage->setStatus(LocalMessage::STATUS_SMPT_SEND_FAIL);
		$account = new Account(new MailAccount());

		$this->service->expects(self::once())
			->method('getMessage')
			->with($message->getId(), $this->userId)
			->willReturn($message);
		$this->accountService->expects(self::once())
			->method('find')
			->with($this->userId, $message->getAccountId())
			->willReturn($account);
		$this->service->expects(self::once())
			->method('sendMessage')
			->with($message, $account)
			->willReturn($newMessage);
		$this->auditLogger->expects(self::once())
			->method('delegatedOutboxMessageSendAttempted')
			->with($this->userId, $this->userId, $message->getId(), $newMessage->getStatus());

		$actual = $this->controller->send($message->getId());

		$this->assertEquals(Http::STATUS_INTERNAL_SERVER_ERROR, $actual->getStatus());
	}

	public function testSendFailedReturnsRejectedRecipients(): void {
		$message = new LocalMessage();
		$message->setId(1);
		$message->setAccountId(1);
		$newMessage = new LocalMessage();
		$newMessage->setId(1);
		$newMessage->setAccountId(1);
		$newMessage->setStatus(LocalMessage::STATUS_ERROR);
		$newMessage->setRecipients([]);
		$newMessage->setRejectedRecipients(['unknown@example.com']);
		$account = new Account(new MailAccount());

		$this->service->expects(self::once())
			->method('getMessage')
			->with($message->getId(), $this->userId)
			->willReturn($message);
		$this->accountService->expects(self::once())
			->method('find')
			->with($this->userId, $message->getAccountId())
			->willReturn($account);
		$this->service->expects(self::once())
			->method('sendMessage')
			->with($message, $account)
			->willReturn($newMessage);

		$actual = $this->controller->send($message->getId());

		$this->assertEquals(Http::STATUS_INTERNAL_SERVER_ERROR, $actual->getStatus());
		$data = json_decode(json_encode($actual->getData()), true);
		$this->assertSame(['unknown@example.com'], $data['data'][0]['rejectedRecipients']);
	}

	public function testSendNoMessage(): void {
		$message = new LocalMessage();
		$message->setId(1);
		$message->setAccountId(1);

		$this->service->expects(self::once())
			->method('getMessage')
			->with($message->getId(), $this->userId)
			->willThrowException(new DoesNotExistException(''));
		$this->accountService->expects(self::never())
			->method('find');
		$this->service->expects(self::never())
			->method('sendMessage');

		$this->expectException(DoesNotExistException::class);
		$expected = JsonResponse::fail('', Http::STATUS_NOT_FOUND);
		$actual = $this->controller->send($message->getId());

		$this->assertEquals($expected, $actual);
	}

	public function testSendClientException(): void {
		$message = new LocalMessage();
		$message->setId(1);
		$message->setAccountId(1);

		$this->service->expects(self::once())
			->method('getMessage')
			->with($message->getId(), $this->userId)
			->willReturn($message);
		$this->accountService->expects(self::once())
			->method('find')
			->with($this->userId, $message->getAccountId())
			->willThrowException(new ClientException());
		$this->service->expects(self::never())
			->method('sendMessage');

		$this->expectException(ClientException::class);
		$this->controller->send($message->getId());
	}

	public function testSendServiceException(): void {
		$message = new LocalMessage();
		$message->setId(1);
		$message->setAccountId(1);
		$account = new Account(new MailAccount());

		$this->service->expects(self::once())
			->method('getMessage')
			->with($message->getId(), $this->userId)
			->willReturn($message);
		$this->accountService->expects(self::once())
			->method('find')
			->with($this->userId, $message->getAccountId())
			->willReturn($account);
		$this->service->expects(self::once())
			->method('sendMessage')
			->willThrowException(new ServiceException());

		$this->expectException(ServiceException::class);
		$this->controller->send($message->getId());
	}

	public function testCreateFromDraft(): void {
		$draft = new LocalMessage();
		$draft->setId(31);
		$draft->setAccountId(1);
		$outboxMessage = new LocalMessage();
		$outboxMessage->setId(41);
		$this->draftsService->expects(self::once())
			->method('getMessage')
			->with($draft->getId(), $this->userId)
			->willReturn($draft);
		$this->accountService->expects(self::once())
			->method('find')
			->with($this->userId, $draft->getAccountId());
		$this->service->expects(self::once())
			->method('convertDraft')
			->with($draft, 1234567890)
			->willReturn($outboxMessage);
		$this->auditLogger->expects(self::once())
			->method('delegatedOutboxMessageCreatedFromDraft')
			->with($this->userId, $this->userId, $draft->getId());

		$actual = $this->controller->createFromDraft($draft->getId(), 1234567890);

		$this->assertEquals(JsonResponse::success($outboxMessage, Http::STATUS_CREATED), $actual);
	}

	public function testDestroy(): void {
		$message = new LocalMessage();
		$message->setId(1);
		$message->setAccountId(1);
		$account = new Account(new MailAccount());

		$this->service->expects(self::once())
			->method('getMessage')
			->with($message->getId(), $this->userId)
			->willReturn($message);
		$this->service->expects(self::once())
			->method('deleteMessage')
			->with($this->userId, $message);
		$this->auditLogger->expects(self::once())
			->method('delegatedOutboxMessageDeleted')
			->with($this->userId, $this->userId, $message->getId());

		$expected = JsonResponse::success('Message deleted', Http::STATUS_ACCEPTED);
		$actual = $this->controller->destroy($message->getId());

		$this->assertEquals($expected, $actual);
	}

	public function testDestroyNoMessage(): void {
		$message = new LocalMessage();
		$message->setId(1);
		$message->setAccountId(1);

		$this->service->expects(self::once())
			->method('getMessage')
			->with($message->getId(), $this->userId)
			->willThrowException(new DoesNotExistException(''));
		$this->service->expects(self::never())
			->method('deleteMessage');

		$this->expectException(DoesNotExistException::class);
		$expected = JsonResponse::fail('', Http::STATUS_NOT_FOUND);
		$actual = $this->controller->destroy($message->getId());

		$this->assertEquals($expected, $actual);
	}

	public function testCreate(): void {
		$message = new LocalMessage();
		$message->setAccountId(1);
		$message->setAliasId(2);
		$message->setSubject('subject');
		$message->setBodyPlain(null);
		$message->setBodyHtml('<p>message</p>');
		$message->setEditorBody('<p>message</p>');
		$message->setHtml(true);
		$message->setSmimeSign(false);
		$message->setSmimeEncrypt(false);
		$message->setInReplyToMessageId('abc');
		$message->setType(LocalMessage::TYPE_OUTGOING);
		$message->setRequestMdn(false);
		$message->setPgpMime(false);
		$message->setAiGenerated(false);
		$to = [['label' => 'Lewis', 'email' => 'tent@stardewvalley.com']];
		$cc = [['label' => 'Pierre', 'email' => 'generalstore@stardewvalley.com']];

		$account = new Account(new MailAccount());
		$this->accountService->expects(self::once())
			->method('find')
			->with($this->userId, $message->getAccountId())
			->willReturn($account);
		$this->service->expects(self::once())
			->method('saveMessage')
			->with($account, $message, $to, $cc, [], []);
		$this->auditLogger->expects(self::once())
			->method('delegatedOutboxMessageCreated')
			->with($this->userId, $this->userId, $message->getAccountId());

		$expected = JsonResponse::success($message, Http::STATUS_CREATED);
		$actual = $this->controller->create(
			$message->getAccountId(),
			$message->getSubject(),
			$message->getBodyPlain(),
			$message->getBodyHtml(),
			'<p>message</p>',
			$message->isHtml(),
			$message->getSmimeSign(),
			$message->getSmimeEncrypt(),
			$to,
			$cc,
			[],
			[],
			null,
			$message->getAliasId(),
			$message->getInReplyToMessageId()
		);

		$this->assertEquals($expected, $actual);
	}

	public function testCreateFromImapDraftRestoresLabelBeforeDeletingTheDraft(): void {
		$account = new Account(new MailAccount());
		$this->accountService->method('find')
			->willReturn($account);
		$calls = [];
		$this->governanceLabelService->expects(self::once())
			->method('restoreDraftLabel')
			->with($account, self::isInstanceOf(LocalMessage::class), 7)
			->willReturnCallback(static function (Account $account, LocalMessage $message) use (&$calls): void {
				$calls[] = 'restoreDraftLabel';
				$message->setGovernanceSourceRefs('ref');
			});
		$this->draftsService->expects(self::once())
			->method('handleDraft')
			->with($account, 7)
			->willReturnCallback(static function () use (&$calls): void {
				$calls[] = 'handleDraft';
			});
		$this->governanceLabelService->expects(self::once())
			->method('setRequestedLabel')
			->with($this->userId, self::callback(static fn (LocalMessage $message): bool => $message->getGovernanceSourceRefs() === 'ref'), '42', null, null, []);

		$this->controller->create(1, 'subject', 'body', null, null, false, false, false, draftId: 7, governanceLabelId: '42');

		$this->assertSame(['restoreDraftLabel', 'handleDraft'], $calls);
	}

	public function testCreateAccountNotFound(): void {
		$message = new LocalMessage();
		$message->setAccountId(1);
		$message->setAliasId(2);
		$message->setSubject('subject');
		$message->setBodyHtml('<p>message</p>');
		$message->setEditorBody('<p>message</p>');
		$message->setHtml(true);
		$message->setSmimeSign(false);
		$message->setSmimeEncrypt(false);
		$message->setInReplyToMessageId('abc');
		$message->setType(LocalMessage::TYPE_OUTGOING);
		$to = [['label' => 'Lewis', 'email' => 'tent@stardewvalley.com']];
		$cc = [['label' => 'Pierre', 'email' => 'generalstore@stardewvalley.com']];

		$this->accountService->expects(self::once())
			->method('find')
			->with($this->userId, $message->getAccountId())
			->willThrowException(new ClientException());
		$this->service->expects(self::never())
			->method('saveMessage');

		$this->expectException(ClientException::class);
		$actual = $this->controller->create(
			$message->getAccountId(),
			$message->getSubject(),
			$message->getBodyPlain(),
			$message->getBodyHtml(),
			'<p>message</p>',
			$message->isHtml(),
			$message->getSmimeSign(),
			$message->getSmimeEncrypt(),
			$to,
			$cc,
			[],
			[],
			null,
			$message->getAliasId(),
			$message->getInReplyToMessageId()
		);
	}

	public function testCreateWithAttachmentOfNotDelegatedAccount(): void {
		$attachments = [['type' => 'message-attachment', 'mailboxId' => 42, 'uid' => 7, 'id' => '2']];
		$this->delegationService->expects(self::once())
			->method('assertAttachmentSourceAccess')
			->with($attachments, $this->userId)
			->willThrowException(new DelegationForbiddenException('no access'));
		$this->service->expects(self::never())
			->method('saveMessage');

		$this->expectException(DelegationForbiddenException::class);

		$this->controller->create(1, 'subject', 'body', null, null, false, false, false, attachments: $attachments);
	}

	public function testUpdateWithAttachmentOfNotDelegatedAccount(): void {
		$message = new LocalMessage();
		$message->setId(1);
		$message->setAccountId(1);
		$attachments = [['type' => 'message', 'id' => 99]];
		$this->service->method('getMessage')
			->willReturn($message);
		$this->delegationService->expects(self::once())
			->method('assertAttachmentSourceAccess')
			->with($attachments, $this->userId)
			->willThrowException(new DelegationForbiddenException('no access'));
		$this->service->expects(self::never())
			->method('updateMessage');

		$this->expectException(DelegationForbiddenException::class);

		$this->controller->update(1, 1, 'subject', 'body', null, null, false, false, false, attachments: $attachments);
	}

	public function testCreateWithAliasOfOtherAccount(): void {
		$account = new Account(new MailAccount());
		$this->accountService->expects(self::once())
			->method('find')
			->with($this->userId, 1)
			->willReturn($account);
		$this->aliasesService->expects(self::once())
			->method('findForAccount')
			->with(3, 1)
			->willThrowException(new DoesNotExistException(''));
		$this->service->expects(self::never())
			->method('saveMessage');

		$this->expectException(DoesNotExistException::class);
		$this->controller->create(
			1,
			'subject',
			'message',
			null,
			'message',
			false,
			false,
			false,
			[['label' => 'Lewis', 'email' => 'tent@stardewvalley.com']],
			aliasId: 3,
		);
	}

	public function testCreateDbException(): void {
		$message = new LocalMessage();
		$message->setAccountId(1);
		$message->setAliasId(2);
		$message->setSubject('subject');
		$message->setBodyPlain(null);
		$message->setBodyHtml('<p>message</p>');
		$message->setEditorBody('<p>message</p>');
		$message->setHtml(true);
		$message->setSmimeSign(false);
		$message->setSmimeEncrypt(false);
		$message->setInReplyToMessageId('abc');
		$message->setType(LocalMessage::TYPE_OUTGOING);
		$to = [['label' => 'Lewis', 'email' => 'tent@stardewvalley.com']];
		$cc = [['label' => 'Pierre', 'email' => 'generalstore@stardewvalley.com']];

		$this->accountService->expects(self::once())
			->method('find')
			->with($this->userId, $message->getAccountId());
		$this->service->expects(self::once())
			->method('saveMessage')
			->willThrowException(new Exception());

		$this->expectException(Exception::class);
		$this->controller->create(
			$message->getAccountId(),
			$message->getSubject(),
			$message->getBodyPlain(),
			$message->getBodyHtml(),
			'<p>message</p>',
			$message->isHtml(),
			$message->getSmimeSign(),
			$message->getSmimeEncrypt(),
			$to,
			$cc,
			[],
			[],
			null,
			$message->getAliasId(),
			$message->getInReplyToMessageId()
		);
	}

	public function testUpdate(): void {
		$message = new LocalMessage();
		$message->setId(1);
		$message->setAccountId(1);
		$message->setAliasId(2);
		$message->setSubject('subject');
		$message->setBodyPlain(null);
		$message->setBodyHtml('<p>message</p>');
		$message->setEditorBody('<p>message</p>');
		$message->setHtml(true);
		$message->setSmimeSign(false);
		$message->setSmimeEncrypt(false);
		$message->setInReplyToMessageId('abc');
		$message->setType(LocalMessage::TYPE_OUTGOING);
		$message->setFailed(false);
		$to = [['label' => 'Lewis', 'email' => 'tent@stardewvalley.com']];
		$cc = [['label' => 'Pierre', 'email' => 'generalstore@stardewvalley.com']];

		$this->service->expects(self::once())
			->method('getMessage')
			->with($message->getId(), $this->userId)
			->willReturn($message);
		$account = new Account(new MailAccount());
		$this->accountService->expects(self::once())
			->method('find')
			->with($this->userId, $message->getAccountId())
			->willReturn($account);
		$this->service->expects(self::once())
			->method('updateMessage')
			->with($account, $message, $to, $cc, [], [])
			->willReturn($message);
		$this->auditLogger->expects(self::once())
			->method('delegatedOutboxMessageUpdated')
			->with($this->userId, $this->userId, $message->getId(), $message->getAccountId());

		$expected = JsonResponse::success($message, Http::STATUS_ACCEPTED);
		$actual = $this->controller->update(
			$message->getId(),
			$message->getAccountId(),
			$message->getSubject(),
			$message->getBodyPlain(),
			$message->getBodyHtml(),
			'<p>message</p>',
			$message->isHtml(),
			$message->getSmimeSign(),
			$message->getSmimeEncrypt(),
			$to,
			$cc,
			[],
			[],
			$message->getAliasId(),
			$message->getInReplyToMessageId()
		);

		$this->assertEquals($expected, $actual);
	}

	public function testUpdateAccountNotDelegated(): void {
		$message = new LocalMessage();
		$message->setId(1);
		$message->setAccountId(1);
		$message->setStatus(LocalMessage::STATUS_RAW);
		$this->service->expects(self::once())
			->method('getMessage')
			->with($message->getId(), $this->userId)
			->willReturn($message);
		$this->delegationService->expects(self::once())
			->method('assertAccountAccess')
			->with(99, $this->userId)
			->willThrowException(new DelegationForbiddenException('no access'));
		$this->service->expects(self::never())
			->method('updateMessage');

		$this->expectException(DelegationForbiddenException::class);

		$this->controller->update(
			$message->getId(),
			99,
			'subject',
			null,
			'<p>message</p>',
			'<p>message</p>',
			true,
			false,
			false,
		);
	}

	public function testUpdateMessageNotFound(): void {
		$message = new LocalMessage();
		$message->setId(1);
		$message->setAccountId(1);
		$message->setAliasId(2);
		$message->setSubject('subject');
		$message->setBodyPlain(null);
		$message->setBodyHtml('<p>message</p>');
		$message->setEditorBody('<p>message</p>');
		$message->setHtml(true);
		$message->setSmimeSign(false);
		$message->setSmimeEncrypt(false);
		$message->setInReplyToMessageId('abc');
		$message->setType(LocalMessage::TYPE_OUTGOING);
		$message->setFailed(false);
		$to = [['label' => 'Lewis', 'email' => 'tent@stardewvalley.com']];
		$cc = [['label' => 'Pierre', 'email' => 'generalstore@stardewvalley.com']];

		$this->service->expects(self::once())
			->method('getMessage')
			->with($message->getId(), $this->userId)
			->willThrowException(new DoesNotExistException(''));
		$this->service->expects(self::never())
			->method('updateMessage');

		$this->expectException(DoesNotExistException::class);
		$expected = JsonResponse::fail('', Http::STATUS_NOT_FOUND);
		$actual = $this->controller->update(
			$message->getId(),
			$message->getAccountId(),
			$message->getSubject(),
			$message->getBodyPlain(),
			$message->getBodyHtml(),
			'<p>message</p>',
			$message->isHtml(),
			$message->getSmimeSign(),
			$message->getSmimeEncrypt(),
			$to,
			$cc,
			[],
			[],
			$message->getAliasId(),
			$message->getInReplyToMessageId()
		);

		$this->assertEquals($expected, $actual);
	}

	public function testUpdateDbException(): void {
		$message = new LocalMessage();
		$message->setId(1);
		$message->setAccountId(1);
		$message->setAliasId(2);
		$message->setSubject('subject');
		$message->setBodyPlain(null);
		$message->setBodyHtml('<p>message</p>');
		$message->setEditorBody('<p>message</p>');
		$message->setHtml(true);
		$message->setSmimeSign(false);
		$message->setSmimeEncrypt(false);
		$message->setInReplyToMessageId('abc');
		$message->setType(LocalMessage::TYPE_OUTGOING);
		$message->setFailed(false);
		$to = [['label' => 'Lewis', 'email' => 'tent@stardewvalley.com']];
		$cc = [['label' => 'Pierre', 'email' => 'generalstore@stardewvalley.com']];

		$this->service->expects(self::once())
			->method('getMessage')
			->with($message->getId(), $this->userId)
			->willReturn($message);
		$account = new Account(new MailAccount());
		$this->accountService->expects(self::once())
			->method('find')
			->with($this->userId, $message->getAccountId())
			->willReturn($account);
		$this->service->expects(self::once())
			->method('updateMessage')
			->with($account, $message, $to, $cc, [], [])
			->willThrowException(new Exception());

		$this->expectException(Exception::class);
		$this->controller->update(
			$message->getId(),
			$message->getAccountId(),
			$message->getSubject(),
			$message->getBodyPlain(),
			$message->getBodyHtml(),
			'<p>message</p>',
			$message->isHtml(),
			$message->getSmimeSign(),
			$message->getSmimeEncrypt(),
			$to,
			$cc,
			[],
			[],
			$message->getAliasId(),
			$message->getInReplyToMessageId()
		);
	}

	public function testCreateValidateCertificateId(): void {
		$message = new LocalMessage();
		$message->setAccountId(1);
		$message->setAliasId(2);
		$message->setSubject('subject');
		$message->setBodyPlain(null);
		$message->setBodyHtml('<p>message</p>');
		$message->setEditorBody('<p>message</p>');
		$message->setHtml(true);
		$message->setSmimeSign(false);
		$message->setSmimeEncrypt(false);
		$message->setInReplyToMessageId('abc');
		$message->setType(LocalMessage::TYPE_OUTGOING);
		$to = [['label' => 'Lewis', 'email' => 'tent@stardewvalley.com']];
		$cc = [['label' => 'Pierre', 'email' => 'generalstore@stardewvalley.com']];

		$this->smimeService
			->method('findCertificate')
			->willThrowException(new DoesNotExistException('No such certificate'));
		$account = new Account(new MailAccount());
		$this->accountService->expects(self::once())
			->method('find')
			->with($this->userId, $message->getAccountId())
			->willReturn($account);

		$this->expectException(DoesNotExistException::class);
		$this->controller->create(
			$message->getAccountId(),
			$message->getSubject(),
			$message->getBodyPlain(),
			$message->getBodyHtml(),
			'<p>message</p>',
			$message->isHtml(),
			$message->getSmimeSign(),
			$message->getSmimeEncrypt(),
			$to,
			$cc,
			[],
			[],
			null,
			$message->getAliasId(),
			$message->getInReplyToMessageId(),
			100
		);
	}

	public function testUpdateValidateCertificateId(): void {
		$message = new LocalMessage();
		$message->setId(1);
		$message->setAccountId(1);
		$message->setAliasId(2);
		$message->setSubject('subject');
		$message->setBodyPlain(null);
		$message->setBodyHtml('<p>message</p>');
		$message->setEditorBody('<p>message</p>');
		$message->setHtml(true);
		$message->setSmimeSign(false);
		$message->setSmimeEncrypt(false);
		$message->setInReplyToMessageId('abc');
		$message->setType(LocalMessage::TYPE_OUTGOING);
		$message->setFailed(false);
		$to = [['label' => 'Lewis', 'email' => 'tent@stardewvalley.com']];
		$cc = [['label' => 'Pierre', 'email' => 'generalstore@stardewvalley.com']];

		$this->smimeService
			->method('findCertificate')
			->willThrowException(new DoesNotExistException('No such certificate'));
		$this->service->expects(self::once())
			->method('getMessage')
			->with($message->getId(), $this->userId)
			->willReturn($message);
		$account = new Account(new MailAccount());
		$this->accountService->expects(self::once())
			->method('find')
			->with($this->userId, $message->getAccountId())
			->willReturn($account);

		$this->expectException(DoesNotExistException::class);
		$this->controller->update(
			$message->getId(),
			$message->getAccountId(),
			$message->getSubject(),
			$message->getBodyPlain(),
			$message->getBodyHtml(),
			'<p>message</p>',
			$message->isHtml(),
			$message->getSmimeSign(),
			$message->getSmimeEncrypt(),
			$to,
			$cc,
			[],
			[],
			$message->getAliasId(),
			$message->getInReplyToMessageId(),
			100
		);
	}
}
