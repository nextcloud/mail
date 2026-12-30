<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2022 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Mail\Tests\Unit\Controller;

use ChristophWurst\Nextcloud\Testing\TestCase;
use Closure;
use OC\AppFramework\Http;
use OCA\Mail\Account;
use OCA\Mail\AuditLog\AuditLogger;
use OCA\Mail\Controller\DraftsController;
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
use OCA\Mail\Service\SmimeService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\DB\Exception;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;

final class DraftsControllerTest extends TestCase {
	private string $appName;
	private DraftsService&MockObject $service;
	private string $userId;
	private IRequest&MockObject $request;
	private ITimeFactory&MockObject $timeFactory;
	private AccountService&MockObject $accountService;
	private DraftsController $controller;
	private SmimeService&MockObject $smimeService;
	private DelegationService&MockObject $delegationService;
	private AuditLogger&MockObject $auditLogger;
	private GovernanceLabelService&MockObject $governanceLabelService;

	protected function setUp(): void {
		parent::setUp();

		$this->appName = 'mail';
		$this->service = $this->createMock(DraftsService::class);
		$this->userId = 'john';
		$this->request = $this->createMock(IRequest::class);
		$this->accountService = $this->createMock(AccountService::class);
		$this->timeFactory = $this->createMock(ITimeFactory::class);
		$this->smimeService = $this->createMock(SmimeService::class);
		$this->delegationService = $this->createMock(DelegationService::class);
		$this->auditLogger = $this->createMock(AuditLogger::class);
		$this->delegationService->method('resolveAccountUserId')
			->willReturn($this->userId);
		$this->delegationService->method('resolveLocalMessageUserId')
			->willReturn($this->userId);
		$this->governanceLabelService = $this->createMock(GovernanceLabelService::class);

		$this->controller = new DraftsController(
			$this->appName,
			$this->userId,
			$this->request,
			$this->service,
			$this->accountService,
			$this->timeFactory,
			$this->smimeService,
			$this->delegationService,
			$this->auditLogger,
			$this->createMock(AliasesService::class),
			$this->governanceLabelService,
		);
	}

	public function testMove(): void {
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
			->with($message, $account);
		$this->auditLogger->expects(self::once())
			->method('delegatedDraftMoved')
			->with($this->userId, $this->userId, $message->getId());

		$expected = JsonResponse::success('Message moved to IMAP', Http::STATUS_ACCEPTED);
		$actual = $this->controller->move($message->getId());

		$this->assertEquals($expected, $actual);
	}

	public function testMoveNoMessage(): void {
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
		$actual = $this->controller->move($message->getId());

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
		$this->controller->move($message->getId());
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
		$this->controller->move($message->getId());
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
		$this->accountService->expects(self::once())
			->method('find')
			->willReturn($account);
		$this->service->expects(self::once())
			->method('deleteMessage')
			->with($this->userId, $message);
		$this->auditLogger->expects(self::once())
			->method('delegatedDraftDeleted')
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
		$this->accountService->expects(self::never())
			->method('find');
		$this->service->expects(self::never())
			->method('deleteMessage');

		$this->expectException(DoesNotExistException::class);
		$expected = JsonResponse::fail('', Http::STATUS_NOT_FOUND);
		$actual = $this->controller->destroy($message->getId());

		$this->assertEquals($expected, $actual);
	}

	/**
	 * Sets the id like the mapper does when it inserts the draft
	 */
	private static function assignDraftId(int $id): Closure {
		return static function (Account $account, LocalMessage $draft) use ($id): LocalMessage {
			$draft->setId($id);
			return $draft;
		};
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
		$message->setInReplyToMessageId('abc');
		$message->setType(LocalMessage::TYPE_DRAFT);
		$message->setSendAt(null);
		$message->setUpdatedAt(123456);
		$message->setRequestMdn(false);
		$message->setPgpMime(false);
		$message->setAiGenerated(false);
		$to = [['label' => 'Lewis', 'email' => 'tent@stardewvalley.com']];
		$cc = [['label' => 'Pierre', 'email' => 'generalstore@stardewvalley.com']];

		$savedMessage = clone $message;
		$savedMessage->setId(42);

		$account = new Account(new MailAccount());
		$this->accountService->expects(self::once())
			->method('find')
			->with($this->userId, $message->getAccountId())
			->willReturn($account);
		$this->timeFactory->expects(self::once())
			->method('getTime')
			->willReturn(123456);
		$this->service->expects(self::once())
			->method('saveMessage')
			->with($account, $message, $to, $cc, [], [])
			->willReturnCallback(self::assignDraftId(42));
		$this->auditLogger->expects(self::once())
			->method('delegatedDraftCreated')
			->with($this->userId, $this->userId, 42);

		$expected = JsonResponse::success($savedMessage, Http::STATUS_CREATED);
		$actual = $this->controller->create(
			$message->getAccountId(),
			$message->getSubject(),
			$message->getBodyPlain(),
			$message->getBodyHtml(),
			'<p>message</p>',
			$message->isHtml(),
			null,
			null,
			$to,
			$cc,
			[],
			[],
			$message->getAliasId(),
			$message->getInReplyToMessageId()
		);

		$this->assertEquals($expected, $actual);
	}

	public function testCreateFromDraft(): void {
		$message = new LocalMessage();
		$message->setAccountId(1);
		$message->setAliasId(2);
		$message->setSubject('subject');
		$message->setBodyPlain(null);
		$message->setBodyHtml('<p>message</p>');
		$message->setEditorBody('<p>message</p>');
		$message->setHtml(true);
		$message->setInReplyToMessageId('abc');
		$message->setType(LocalMessage::TYPE_DRAFT);
		$message->setSendAt(null);
		$message->setUpdatedAt(123456);
		$message->setRequestMdn(false);
		$message->setPgpMime(false);
		$message->setAiGenerated(false);
		$to = [['label' => 'Lewis', 'email' => 'tent@stardewvalley.com']];
		$cc = [['label' => 'Pierre', 'email' => 'generalstore@stardewvalley.com']];

		$savedMessage = clone $message;
		$savedMessage->setId(42);

		$account = new Account(new MailAccount());
		$this->accountService->expects(self::once())
			->method('find')
			->with($this->userId, $message->getAccountId())
			->willReturn($account);
		$calls = [];
		$this->service->expects(self::once())
			->method('handleDraft')
			->with($account, 1)
			->willReturnCallback(static function () use (&$calls): void {
				$calls[] = 'handleDraft';
			});
		$this->timeFactory->expects(self::once())
			->method('getTime')
			->willReturn(123456);
		$this->service->expects(self::once())
			->method('saveMessage')
			->with($account, $message, $to, $cc, [], [])
			->willReturnCallback(static function (Account $account, LocalMessage $draft) use (&$calls): LocalMessage {
				$calls[] = 'saveMessage';
				return self::assignDraftId(42)($account, $draft);
			});

		$expected = JsonResponse::success($savedMessage, Http::STATUS_CREATED);
		$actual = $this->controller->create(
			$message->getAccountId(),
			$message->getSubject(),
			$message->getBodyPlain(),
			$message->getBodyHtml(),
			'<p>message</p>',
			$message->isHtml(),
			null,
			null,
			$to,
			$cc,
			[],
			[],
			$message->getAliasId(),
			$message->getInReplyToMessageId(),
			null,
			null,
			1,
			false
		);

		$this->assertEquals($expected, $actual);
		$this->assertSame(['saveMessage', 'handleDraft'], $calls);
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
		$this->governanceLabelService->expects(self::once())
			->method('setRequestedLabel')
			->with($this->userId, self::callback(static fn (LocalMessage $message): bool => $message->getGovernanceSourceRefs() === 'ref'), '42', null, null, []);
		$this->service->expects(self::once())
			->method('saveMessage')
			->willReturnCallback(self::assignDraftId(43));
		$this->service->expects(self::once())
			->method('handleDraft')
			->with($account, 7)
			->willReturnCallback(static function () use (&$calls): void {
				$calls[] = 'handleDraft';
			});

		$this->controller->create(1, 'subject', 'body', null, null, false, null, null, draftId: 7, governanceLabelId: '42');

		$this->assertSame(['restoreDraftLabel', 'handleDraft'], $calls);
	}

	public function testCreateWithEmptyRecipients(): void {
		$message = new LocalMessage();
		$message->setAccountId(1);
		$message->setAliasId(2);
		$message->setSubject('subject');
		$message->setBodyPlain(null);
		$message->setBodyHtml('<p>message</p>');
		$message->setEditorBody('<p>message</p>');
		$message->setHtml(true);
		$message->setInReplyToMessageId('abc');
		$message->setType(LocalMessage::TYPE_DRAFT);
		$message->setSendAt(null);
		$message->setUpdatedAt(123456);
		$message->setRequestMdn(false);
		$message->setPgpMime(false);
		$message->setAiGenerated(false);

		$savedMessage = clone $message;
		$savedMessage->setId(42);

		$account = new Account(new MailAccount());
		$this->accountService->expects(self::once())
			->method('find')
			->with($this->userId, $message->getAccountId())
			->willReturn($account);
		$this->timeFactory->expects(self::once())
			->method('getTime')
			->willReturn(123456);
		$this->service->expects(self::once())
			->method('saveMessage')
			->with($account, $message, [], [], [], [])
			->willReturnCallback(self::assignDraftId(42));

		$expected = JsonResponse::success($savedMessage, Http::STATUS_CREATED);
		$actual = $this->controller->create(
			$message->getAccountId(),
			$message->getSubject(),
			$message->getBodyPlain(),
			$message->getBodyHtml(),
			'<p>message</p>',
			$message->isHtml(),
			null,
			null,
			[],
			[],
			[],
			[],
			$message->getAliasId(),
			$message->getInReplyToMessageId()
		);

		$this->assertEquals($expected, $actual);
	}

	public function testCreateAccountNotFound(): void {
		$message = new LocalMessage();
		$message->setAccountId(1);
		$message->setAliasId(2);
		$message->setSubject('subject');
		$message->setBodyPlain(null);
		$message->setBodyHtml('<p>message</p>');
		$message->setEditorBody('<p>message</p>');
		$message->setHtml(true);
		$message->setInReplyToMessageId('abc');
		$message->setType(LocalMessage::TYPE_OUTGOING);
		$message->setSendAt(null);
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
			null,
			null,
			$to,
			$cc,
			[],
			[],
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

		$this->controller->create(1, 'subject', 'body', null, null, false, null, null, attachments: $attachments);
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

		$this->controller->update(1, 1, 'subject', 'body', null, null, false, null, null, attachments: $attachments);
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
			null,
			null,
			$to,
			$cc,
			[],
			[],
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
		$message->setInReplyToMessageId('abc');
		$message->setType(LocalMessage::TYPE_DRAFT);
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

		$expected = JsonResponse::success($message, Http::STATUS_ACCEPTED);
		$actual = $this->controller->update(
			$message->getId(),
			$message->getAccountId(),
			$message->getSubject(),
			$message->getBodyPlain(),
			$message->getBodyHtml(),
			'<p>message</p>',
			$message->isHtml(),
			null,
			null,
			false,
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
			null,
			null,
		);
	}

	public function testUpdateMoveToOutbox(): void {
		$message = new LocalMessage();
		$message->setId(1);
		$message->setAccountId(1);
		$message->setAliasId(2);
		$message->setSubject('subject');
		$message->setBodyPlain(null);
		$message->setBodyHtml('<p>message</p>');
		$message->setEditorBody('<p>message</p>');
		$message->setHtml(true);
		$message->setInReplyToMessageId('abc');
		$message->setType(LocalMessage::TYPE_OUTGOING);
		$message->setFailed(false);
		$message->setSendAt(123456);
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

		$expected = JsonResponse::success($message, Http::STATUS_ACCEPTED);
		$actual = $this->controller->update(
			$message->getId(),
			$message->getAccountId(),
			$message->getSubject(),
			$message->getBodyPlain(),
			$message->getBodyHtml(),
			'<p>message</p>',
			$message->isHtml(),
			null,
			null,
			false,
			$to,
			$cc,
			[],
			[],
			$message->getAliasId(),
			$message->getInReplyToMessageId(),
			$message->getSendAt()
		);

		$this->assertEquals($expected, $actual);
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
		$message->setInReplyToMessageId('abc');
		$message->setType(LocalMessage::TYPE_DRAFT);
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
			null,
			null,
			false,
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
		$message->setInReplyToMessageId('abc');
		$message->setType(LocalMessage::TYPE_DRAFT);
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
			null,
			null,
			false,
			$to,
			$cc,
			[],
			[],
			$message->getAliasId(),
			$message->getInReplyToMessageId()
		);
	}
}
