<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\Service;

use ChristophWurst\Nextcloud\Testing\TestCase;
use OCA\Mail\Account;
use OCA\Mail\AuditLog\AuditLogger;
use OCA\Mail\Db\Alias;
use OCA\Mail\Db\AliasMapper;
use OCA\Mail\Db\Delegation;
use OCA\Mail\Db\DelegationAliasSignature;
use OCA\Mail\Db\DelegationAliasSignatureMapper;
use OCA\Mail\Db\DelegationMapper;
use OCA\Mail\Db\LocalMessageMapper;
use OCA\Mail\Db\MailAccount;
use OCA\Mail\Db\MailboxMapper;
use OCA\Mail\Db\MessageMapper;
use OCA\Mail\Exception\ClientException;
use OCA\Mail\Exception\DelegationExistsException;
use OCA\Mail\Exception\DelegationForbiddenException;
use OCA\Mail\Service\AccountService;
use OCA\Mail\Service\AliasesService;
use OCA\Mail\Service\DelegationService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IUser;
use OCP\IUserManager;
use OCP\Notification\IManager;
use OCP\Notification\INotification;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;

final class DelegationServiceTest extends TestCase {
	private DelegationMapper&MockObject $delegationMapper;
	private AccountService&MockObject $accountService;
	private MailboxMapper&MockObject $mailboxMapper;
	private MessageMapper&MockObject $messageMapper;
	private AliasMapper&MockObject $aliasMapper;
	private DelegationAliasSignatureMapper&MockObject $delegationAliasSignatureMapper;
	private AliasesService&MockObject $aliasesService;
	private LocalMessageMapper&MockObject $localMessageMapper;
	private IUserManager&MockObject $userManager;
	private IManager&MockObject $notificationManager;
	private ITimeFactory&MockObject $timeFactory;
	private AuditLogger&MockObject $auditLogger;
	private LoggerInterface&MockObject $logger;
	private DelegationService $service;

	private Account $account;

	protected function setUp(): void {
		parent::setUp();

		$this->delegationMapper = $this->createMock(DelegationMapper::class);
		$this->accountService = $this->createMock(AccountService::class);
		$this->mailboxMapper = $this->createMock(MailboxMapper::class);
		$this->messageMapper = $this->createMock(MessageMapper::class);
		$this->aliasMapper = $this->createMock(AliasMapper::class);
		$this->delegationAliasSignatureMapper = $this->createMock(DelegationAliasSignatureMapper::class);
		$this->aliasesService = $this->createMock(AliasesService::class);
		$this->localMessageMapper = $this->createMock(LocalMessageMapper::class);
		$this->userManager = $this->createMock(IUserManager::class);
		$this->notificationManager = $this->createMock(IManager::class);
		$this->timeFactory = $this->createMock(ITimeFactory::class);
		$this->auditLogger = $this->createMock(AuditLogger::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		$this->service = new DelegationService(
			$this->delegationMapper,
			$this->accountService,
			$this->mailboxMapper,
			$this->messageMapper,
			$this->aliasMapper,
			$this->delegationAliasSignatureMapper,
			$this->localMessageMapper,
			$this->aliasesService,
			$this->userManager,
			$this->notificationManager,
			$this->timeFactory,
			$this->auditLogger,
			$this->logger,
		);

		$mailAccount = new MailAccount();
		$mailAccount->setId(1);
		$mailAccount->setUserId('owner');
		$mailAccount->setEmail('owner@example.com');
		$this->account = new Account($mailAccount);
	}

	private function mockNotification(): INotification&MockObject {
		$notification = $this->createMock(INotification::class);
		$notification->method('setApp')->willReturnSelf();
		$notification->method('setUser')->willReturnSelf();
		$notification->method('setObject')->willReturnSelf();
		$notification->method('setSubject')->willReturnSelf();
		$notification->method('setDateTime')->willReturnSelf();
		$notification->method('setMessage')->willReturnSelf();

		$this->notificationManager->method('createNotification')->willReturn($notification);

		$user = $this->createMock(IUser::class);
		$user->method('getDisplayName')->willReturn('Owner User');
		$this->userManager->method('get')->with('owner')->willReturn($user);
		$this->timeFactory->method('getDateTime')->willReturn(new \DateTime());

		return $notification;
	}

	public function testDelegateSuccess(): void {
		$this->mockNotification();

		$this->delegationMapper->expects($this->once())
			->method('find')
			->with(1, 'delegatee')
			->willThrowException(new DoesNotExistException('Not found'));

		$expected = new Delegation();
		$expected->setAccountId(1);
		$expected->setUserId('delegatee');

		$this->delegationMapper->expects($this->once())
			->method('insert')
			->willReturnCallback(function (Delegation $d) {
				$d->setId(10);
				return $d;
			});

		$this->auditLogger->expects($this->once())
			->method('delegationGranted')
			->with($this->account, 'delegatee');

		$result = $this->service->delegate($this->account, 'delegatee', 'owner');

		$this->assertEquals(1, $result->getAccountId());
		$this->assertEquals('delegatee', $result->getUserId());
	}

	public function testDelegateThrowsWhenAlreadyExists(): void {
		$existing = new Delegation();
		$existing->setAccountId(1);
		$existing->setUserId('delegatee');

		$this->delegationMapper->expects($this->once())
			->method('find')
			->with(1, 'delegatee')
			->willReturn($existing);

		$this->delegationMapper->expects($this->never())
			->method('insert');

		$this->auditLogger->expects(self::never())
			->method('delegationGranted');

		$this->expectException(DelegationExistsException::class);

		$this->service->delegate($this->account, 'delegatee', 'owner');
	}

	public function testFindDelegatedToUsersForAccount(): void {
		$delegation = new Delegation();
		$delegation->setId(10);
		$delegation->setAccountId(1);
		$delegation->setUserId('delegatee');

		$this->delegationMapper->expects($this->once())
			->method('findDelegatedToUsers')
			->with(1)
			->willReturn([$delegation]);

		$user = $this->createMock(IUser::class);
		$user->method('getDisplayName')->willReturn('Delegatee Name');
		$this->userManager->method('get')->with('delegatee')->willReturn($user);

		$result = $this->service->findDelegatedToUsersForAccount(1);

		$this->assertCount(1, $result);
		$this->assertEquals('delegatee', $result[0]->getUserId());
		$this->assertEquals('Delegatee Name', $result[0]->getDisplayName());
	}

	public function testUnDelegateSuccess(): void {
		$this->mockNotification();

		$delegation = new Delegation();
		$delegation->setId(10);
		$delegation->setAccountId(1);
		$delegation->setUserId('delegatee');

		$this->delegationMapper->expects($this->once())
			->method('find')
			->with(1, 'delegatee')
			->willReturn($delegation);

		$this->delegationMapper->expects($this->once())
			->method('delete')
			->with($delegation);

		$this->auditLogger->expects($this->once())
			->method('delegationRevoked')
			->with($this->account, 'delegatee');

		$this->service->unDelegate($this->account, 'delegatee', 'owner');
	}

	public function testUnDelegateWhenNotFound(): void {
		$this->mockNotification();

		$this->delegationMapper->expects($this->once())
			->method('find')
			->with(1, 'delegatee')
			->willThrowException(new DoesNotExistException('Not found'));

		$this->delegationMapper->expects($this->never())
			->method('delete');

		$this->auditLogger->expects(self::never())
			->method('delegationRevoked');

		$this->service->unDelegate($this->account, 'delegatee', 'owner');
	}

	public function testResolveAccountUserIdOwner(): void {
		$mailAccount = new MailAccount();
		$mailAccount->setId(1);
		$mailAccount->setUserId('owner');

		$this->accountService->expects($this->once())
			->method('find')
			->with('owner', 1)
			->willReturn(new Account($mailAccount));

		$result = $this->service->resolveAccountUserId(1, 'owner');

		$this->assertEquals('owner', $result);
	}

	public function testResolveAccountUserIdDelegated(): void {
		$this->accountService->expects($this->once())
			->method('find')
			->with('delegatee', 1)
			->willThrowException(new ClientException('Not found'));

		$this->delegationMapper->expects($this->once())
			->method('findAccountOwnerForDelegatedUser')
			->with(1, 'delegatee')
			->willReturn('owner');

		$result = $this->service->resolveAccountUserId(1, 'delegatee');

		$this->assertEquals('owner', $result);
	}

	public function testResolveAccountUserIdNotFound(): void {
		$this->accountService->expects($this->once())
			->method('find')
			->with('stranger', 1)
			->willThrowException(new ClientException('Not found'));

		$this->delegationMapper->expects($this->once())
			->method('findAccountOwnerForDelegatedUser')
			->with(1, 'stranger')
			->willThrowException(new DoesNotExistException('No delegation found'));

		$this->expectException(ClientException::class);

		$this->service->resolveAccountUserId(1, 'stranger');
	}

	public function testResolveMailboxUserId(): void {
		$mailAccount = new MailAccount();
		$mailAccount->setId(1);
		$mailAccount->setUserId('owner');

		$this->mailboxMapper->expects($this->once())
			->method('findAccountIdForMailbox')
			->with(42)
			->willReturn(1);

		$this->accountService->expects($this->once())
			->method('find')
			->with('owner', 1)
			->willReturn(new Account($mailAccount));

		$result = $this->service->resolveMailboxUserId(42, 'owner');

		$this->assertEquals('owner', $result);
	}

	public function testResolveMessageUserId(): void {
		$mailAccount = new MailAccount();
		$mailAccount->setId(1);
		$mailAccount->setUserId('owner');

		$this->messageMapper->expects($this->once())
			->method('findAccountIdForMessage')
			->with(99)
			->willReturn(1);

		$this->accountService->expects($this->once())
			->method('find')
			->with('owner', 1)
			->willReturn(new Account($mailAccount));

		$result = $this->service->resolveMessageUserId(99, 'owner');

		$this->assertEquals('owner', $result);
	}

	public function testAssertAccountAccessGranted(): void {
		$mailAccount = new MailAccount();
		$mailAccount->setId(1);
		$mailAccount->setUserId('owner');
		$this->accountService->expects($this->once())
			->method('find')
			->with('delegatee', 1)
			->willThrowException(new ClientException('Not found'));
		$this->delegationMapper->expects($this->once())
			->method('findAccountOwnerForDelegatedUser')
			->with(1, 'delegatee')
			->willReturn('owner');

		$this->service->assertAccountAccess(1, 'delegatee');

		$this->addToAssertionCount(1);
	}

	public function testAssertAccountAccessDenied(): void {
		$this->accountService->expects($this->once())
			->method('find')
			->with('delegatee', 2)
			->willThrowException(new ClientException('Not found'));
		$this->delegationMapper->expects($this->once())
			->method('findAccountOwnerForDelegatedUser')
			->with(2, 'delegatee')
			->willThrowException(new DoesNotExistException('No delegation found'));

		$this->expectException(DelegationForbiddenException::class);

		$this->service->assertAccountAccess(2, 'delegatee');
	}

	public function testAssertAccountAccessDeniedUsesForbiddenStatus(): void {
		$this->accountService->method('find')
			->willThrowException(new ClientException('Not found'));
		$this->delegationMapper->method('findAccountOwnerForDelegatedUser')
			->willThrowException(new DoesNotExistException('No delegation found'));

		try {
			$this->service->assertAccountAccess(2, 'delegatee');
			$this->fail('Expected a DelegationForbiddenException');
		} catch (DelegationForbiddenException $e) {
			$this->assertSame(Http::STATUS_FORBIDDEN, $e->getHttpCode());
		}
	}

	public function testAssertMailboxAccessDenied(): void {
		$this->mailboxMapper->expects($this->once())
			->method('findAccountIdForMailbox')
			->with(42)
			->willReturn(2);
		$this->accountService->expects($this->once())
			->method('find')
			->with('delegatee', 2)
			->willThrowException(new ClientException('Not found'));
		$this->delegationMapper->expects($this->once())
			->method('findAccountOwnerForDelegatedUser')
			->with(2, 'delegatee')
			->willThrowException(new DoesNotExistException('No delegation found'));

		$this->expectException(DelegationForbiddenException::class);

		$this->service->assertMailboxAccess(42, 'delegatee');
	}

	public function testAssertAttachmentSourceAccessAllowsTheOwnersOtherAccounts(): void {
		$this->mailboxMapper->method('findAccountIdForMailbox')
			->with(42)
			->willReturn(2);
		$this->messageMapper->method('findAccountIdForMessage')
			->with(99)
			->willReturn(3);
		$this->accountService->expects($this->exactly(2))
			->method('find')
			->willReturnCallback(fn (string $userId, int $accountId) => match ([$userId, $accountId]) {
				['owner', 2], ['owner', 3] => new Account(new MailAccount()),
			});
		$this->delegationMapper->expects($this->never())
			->method('findAccountOwnerForDelegatedUser');

		$this->service->assertAttachmentSourceAccess([
			['type' => 'local', 'id' => 5],
			['type' => 'message-attachment', 'mailboxId' => 42, 'uid' => 7, 'id' => '2'],
			['type' => 'message', 'id' => 99],
		], 'owner');
	}

	public function testAssertAttachmentSourceAccessDeniesAccountNotDelegated(): void {
		$this->mailboxMapper->method('findAccountIdForMailbox')
			->with(42)
			->willReturn(2);
		$this->accountService->method('find')
			->with('delegatee', 2)
			->willThrowException(new ClientException('Not found'));
		$this->delegationMapper->method('findAccountOwnerForDelegatedUser')
			->with(2, 'delegatee')
			->willThrowException(new DoesNotExistException('No delegation found'));

		$this->expectException(DelegationForbiddenException::class);

		$this->service->assertAttachmentSourceAccess([
			['type' => 'message-attachment-inline', 'mailboxId' => 42, 'uid' => 7, 'id' => '2'],
		], 'delegatee');
	}

	public static function forwardedMessageTypeProvider(): array {
		return [
			'message' => ['message'],
			'message/rfc822' => ['message/rfc822'],
		];
	}

	/**
	 * @dataProvider forwardedMessageTypeProvider
	 */
	public function testAssertAttachmentSourceAccessDeniesForwardedMessageOfAccountNotDelegated(string $type): void {
		$this->messageMapper->method('findAccountIdForMessage')
			->with(99)
			->willReturn(2);
		$this->accountService->method('find')
			->with('delegatee', 2)
			->willThrowException(new ClientException('Not found'));
		$this->delegationMapper->method('findAccountOwnerForDelegatedUser')
			->with(2, 'delegatee')
			->willThrowException(new DoesNotExistException('No delegation found'));

		$this->expectException(DelegationForbiddenException::class);

		$this->service->assertAttachmentSourceAccess([
			['type' => $type, 'id' => 99],
		], 'delegatee');
	}

	public function testAssertAttachmentSourceAccessSkipsAttachmentsWithoutSource(): void {
		$this->messageMapper->expects($this->never())
			->method('findAccountIdForMessage');
		$this->mailboxMapper->expects($this->never())
			->method('findAccountIdForMailbox');
		$this->accountService->expects($this->never())
			->method('find');

		$this->service->assertAttachmentSourceAccess([
			['type' => 'message'],
			['type' => 'message/rfc822'],
			['type' => 'message-attachment', 'uid' => 7, 'id' => '2'],
			['type' => 'message-attachment-inline', 'uid' => 7, 'id' => '2'],
			['id' => 99],
		], 'delegatee');
	}

	public function testAssertMessageAccessDenied(): void {
		$this->messageMapper->expects($this->once())
			->method('findAccountIdForMessage')
			->with(99)
			->willReturn(2);
		$this->accountService->expects($this->once())
			->method('find')
			->with('delegatee', 2)
			->willThrowException(new ClientException('Not found'));
		$this->delegationMapper->expects($this->once())
			->method('findAccountOwnerForDelegatedUser')
			->with(2, 'delegatee')
			->willThrowException(new DoesNotExistException('No delegation found'));

		$this->expectException(DelegationForbiddenException::class);

		$this->service->assertMessageAccess(99, 'delegatee');
	}

	public function testResolveAliasUserId(): void {
		$mailAccount = new MailAccount();
		$mailAccount->setId(1);
		$mailAccount->setUserId('owner');

		$this->aliasMapper->expects($this->once())
			->method('findAccountIdForAlias')
			->with(7)
			->willReturn(1);

		$this->accountService->expects($this->once())
			->method('find')
			->with('owner', 1)
			->willReturn(new Account($mailAccount));

		$result = $this->service->resolveAliasUserId(7, 'owner');

		$this->assertEquals('owner', $result);
	}

	public function testResolveLocalMessageUserId(): void {
		$mailAccount = new MailAccount();
		$mailAccount->setId(1);
		$mailAccount->setUserId('owner');

		$this->localMessageMapper->expects($this->once())
			->method('findAccountIdForLocalMessage')
			->with(55)
			->willReturn(1);

		$this->accountService->expects($this->once())
			->method('find')
			->with('owner', 1)
			->willReturn(new Account($mailAccount));

		$result = $this->service->resolveLocalMessageUserId(55, 'owner');

		$this->assertEquals('owner', $result);
	}

	public function testDelegateSendsNotification(): void {
		$notification = $this->mockNotification();
		$now = new \DateTime();
		$this->timeFactory = $this->createMock(ITimeFactory::class);
		$this->timeFactory->method('getDateTime')->willReturn($now);

		$this->delegationMapper->method('find')
			->willThrowException(new DoesNotExistException('Not found'));
		$this->delegationMapper->method('insert')
			->willReturnCallback(function (Delegation $d) {
				$d->setId(10);
				return $d;
			});

		$notification->expects($this->once())->method('setApp')->with('mail')->willReturnSelf();
		$notification->expects($this->once())->method('setUser')->with('delegatee')->willReturnSelf();
		$notification->expects($this->once())->method('setObject')->with('delegation', '1')->willReturnSelf();
		$notification->expects($this->once())
			->method('setSubject')
			->with('account_delegation', [
				'id' => 1,
				'account_email' => 'owner@example.com',
			])
			->willReturnSelf();
		$notification->expects($this->once())->method('setDateTime')->willReturnSelf();
		$notification->expects($this->once())
			->method('setMessage')
			->with('account_delegation_changed', [
				'id' => 1,
				'delegated' => true,
				'current_user_id' => 'owner',
				'current_user_display_name' => 'Owner User',
				'account_email' => 'owner@example.com',
			])
			->willReturnSelf();
		$this->notificationManager->expects($this->once())
			->method('notify')
			->with($notification);

		$this->service->delegate($this->account, 'delegatee', 'owner');
	}

	public function testUnDelegateSendsRevokedNotification(): void {
		$notification = $this->mockNotification();

		$delegation = new Delegation();
		$delegation->setId(10);
		$delegation->setAccountId(1);
		$delegation->setUserId('delegatee');

		$this->delegationMapper->method('find')->willReturn($delegation);

		$notification->expects($this->once())->method('setApp')->with('mail')->willReturnSelf();
		$notification->expects($this->once())->method('setUser')->with('delegatee')->willReturnSelf();
		$notification->expects($this->once())->method('setObject')->with('delegation', '1')->willReturnSelf();
		$notification->expects($this->once())
			->method('setSubject')
			->with('account_delegation', [
				'id' => 1,
				'account_email' => 'owner@example.com',
			])
			->willReturnSelf();
		$notification->expects($this->once())
			->method('setMessage')
			->with('account_delegation_changed', [
				'id' => 1,
				'delegated' => false,
				'current_user_id' => 'owner',
				'current_user_display_name' => 'Owner User',
				'account_email' => 'owner@example.com',
			])
			->willReturnSelf();
		$this->notificationManager->expects($this->once())
			->method('notify')
			->with($notification);

		$this->service->unDelegate($this->account, 'delegatee', 'owner');
	}

	public function testUpdateSignatureForOwner(): void {
		$this->accountService->expects($this->once())
			->method('find')
			->with('owner', 1)
			->willReturn($this->account);
		$this->accountService->expects($this->once())
			->method('updateSignature')
			->with(1, 'owner', 'signature');
		$this->delegationMapper->expects($this->never())
			->method('find');

		$effectiveUserId = $this->service->updateSignature(1, 'owner', 'signature');

		$this->assertSame('owner', $effectiveUserId);
	}

	public function testUpdateSignatureForDelegatedUser(): void {
		$this->accountService->expects($this->once())
			->method('find')
			->with('delegatee', 1)
			->willThrowException(new ClientException('Not found'));
		$this->delegationMapper->expects($this->once())
			->method('findAccountOwnerForDelegatedUser')
			->with(1, 'delegatee')
			->willReturn('owner');

		$delegation = new Delegation();
		$delegation->setAccountId(1);
		$delegation->setUserId('delegatee');
		$this->delegationMapper->expects($this->once())
			->method('find')
			->with(1, 'delegatee')
			->willReturn($delegation);
		$this->delegationMapper->expects($this->once())
			->method('update')
			->with($delegation);

		$effectiveUserId = $this->service->updateSignature(1, 'delegatee', 'signature');

		$this->assertSame('owner', $effectiveUserId);
		$this->assertSame('signature', $delegation->getSignature());
		$this->assertTrue($delegation->hasSignatureOverride());
	}

	public function testUpdateSignatureClearsDelegatedSignature(): void {
		$this->accountService->expects($this->once())
			->method('find')
			->with('delegatee', 1)
			->willThrowException(new ClientException('Not found'));
		$this->delegationMapper->expects($this->once())
			->method('findAccountOwnerForDelegatedUser')
			->with(1, 'delegatee')
			->willReturn('owner');

		$delegation = new Delegation();
		$delegation->setAccountId(1);
		$delegation->setUserId('delegatee');
		$delegation->setSignature('signature');
		$this->delegationMapper->expects($this->once())
			->method('find')
			->with(1, 'delegatee')
			->willReturn($delegation);
		$this->delegationMapper->expects($this->once())
			->method('update')
			->with($delegation);

		$this->service->updateSignature(1, 'delegatee', null);

		$this->assertNull($delegation->getSignature());
		$this->assertTrue($delegation->hasSignatureOverride());
	}

	public function testUpdateSignatureThrowsWhenNotDelegated(): void {
		$this->accountService->expects($this->once())
			->method('find')
			->with('stranger', 1)
			->willThrowException(new ClientException('Not found'));
		$this->delegationMapper->expects($this->once())
			->method('findAccountOwnerForDelegatedUser')
			->with(1, 'stranger')
			->willThrowException(new DoesNotExistException('Not found'));

		$this->expectException(ClientException::class);

		$this->service->updateSignature(1, 'stranger', 'signature');
	}

	public function testUpdateSignatureThrowsWhenDelegationDisappeared(): void {
		$this->accountService->expects($this->once())
			->method('find')
			->with('delegatee', 1)
			->willThrowException(new ClientException('Not found'));
		$this->delegationMapper->expects($this->once())
			->method('findAccountOwnerForDelegatedUser')
			->with(1, 'delegatee')
			->willReturn('owner');
		$this->delegationMapper->expects($this->once())
			->method('find')
			->with(1, 'delegatee')
			->willThrowException(new DoesNotExistException('Not found'));

		$this->expectException(DelegationForbiddenException::class);

		$this->service->updateSignature(1, 'delegatee', 'signature');
	}

	public function testGetEffectiveSignatureForOwner(): void {
		$this->account->getMailAccount()->setSignature('owner signature');
		$this->delegationMapper->expects($this->never())
			->method('find');

		$signature = $this->service->getEffectiveSignature($this->account, 'owner');

		$this->assertSame('owner signature', $signature);
	}

	public function testGetEffectiveSignatureUsesDelegatedOverride(): void {
		$this->account->getMailAccount()->setSignature('owner signature');

		$delegation = new Delegation();
		$delegation->setSignature('delegate signature');
		$delegation->setSignatureOverride(true);
		$this->delegationMapper->expects($this->once())
			->method('find')
			->with(1, 'delegatee')
			->willReturn($delegation);

		$signature = $this->service->getEffectiveSignature($this->account, 'delegatee');

		$this->assertSame('delegate signature', $signature);
	}

	public function testGetEffectiveSignatureFallsBackToOwnerSignature(): void {
		$this->account->getMailAccount()->setSignature('owner signature');

		$delegation = new Delegation();
		$delegation->setSignature('stale delegate signature');
		$delegation->setSignatureOverride(false);
		$this->delegationMapper->expects($this->once())
			->method('find')
			->with(1, 'delegatee')
			->willReturn($delegation);

		$signature = $this->service->getEffectiveSignature($this->account, 'delegatee');

		$this->assertSame('owner signature', $signature);
	}

	public function testGetEffectiveSignatureKeepsClearedDelegatedSignature(): void {
		$this->account->getMailAccount()->setSignature('owner signature');

		$delegation = new Delegation();
		$delegation->setSignature(null);
		$delegation->setSignatureOverride(true);
		$this->delegationMapper->expects($this->once())
			->method('find')
			->with(1, 'delegatee')
			->willReturn($delegation);

		$signature = $this->service->getEffectiveSignature($this->account, 'delegatee');

		$this->assertNull($signature);
	}

	public function testGetEffectiveSignatureThrowsWhenDelegationDisappeared(): void {
		$this->delegationMapper->expects($this->once())
			->method('find')
			->with(1, 'delegatee')
			->willThrowException(new DoesNotExistException('Not found'));

		$this->expectException(DelegationForbiddenException::class);

		$this->service->getEffectiveSignature($this->account, 'delegatee');
	}

	public function testUpdateAliasSignatureForOwner(): void {
		$this->aliasMapper->expects($this->once())
			->method('findAccountIdForAlias')
			->with(10)
			->willReturn(1);
		$this->accountService->expects($this->once())
			->method('find')
			->with('owner', 1)
			->willReturn($this->account);

		$alias = new Alias();
		$alias->setId(10);
		$this->aliasesService->expects($this->once())
			->method('updateSignature')
			->with('owner', 10, 'alias signature')
			->willReturn($alias);
		$this->delegationAliasSignatureMapper->expects($this->never())
			->method('insert');
		$this->delegationAliasSignatureMapper->expects($this->never())
			->method('update');

		$result = $this->service->updateAliasSignature(10, 'owner', 'alias signature');

		$this->assertSame('owner', $result['effectiveUserId']);
		$this->assertSame($alias, $result['alias']);
	}

	public function testUpdateAliasSignatureForDelegatedUserInsertsOverride(): void {
		$this->aliasMapper->expects($this->once())
			->method('findAccountIdForAlias')
			->with(10)
			->willReturn(1);
		$this->accountService->expects($this->once())
			->method('find')
			->with('delegatee', 1)
			->willThrowException(new ClientException('Not found'));
		$this->delegationMapper->expects($this->once())
			->method('findAccountOwnerForDelegatedUser')
			->with(1, 'delegatee')
			->willReturn('owner');

		$delegation = new Delegation();
		$delegation->setId(5);
		$delegation->setAccountId(1);
		$delegation->setUserId('delegatee');
		$this->delegationMapper->expects($this->once())
			->method('find')
			->with(1, 'delegatee')
			->willReturn($delegation);

		$this->delegationAliasSignatureMapper->expects($this->once())
			->method('findForDelegationAndAlias')
			->with(5, 10)
			->willThrowException(new DoesNotExistException('Not found'));
		$this->delegationAliasSignatureMapper->expects($this->once())
			->method('insert')
			->with($this->callback(static fn (DelegationAliasSignature $override): bool => $override->getDelegationId() === 5
					&& $override->getAliasId() === 10
					&& $override->getSignature() === 'delegate alias signature'));

		$alias = new Alias();
		$alias->setId(10);
		$this->aliasesService->expects($this->once())
			->method('find')
			->with(10, 'owner')
			->willReturn($alias);

		$result = $this->service->updateAliasSignature(10, 'delegatee', 'delegate alias signature');

		$this->assertSame('owner', $result['effectiveUserId']);
		$this->assertSame('delegate alias signature', $result['alias']->getSignature());
	}

	public function testUpdateAliasSignatureForDelegatedUserUpdatesOverride(): void {
		$this->aliasMapper->expects($this->once())
			->method('findAccountIdForAlias')
			->with(10)
			->willReturn(1);
		$this->accountService->expects($this->once())
			->method('find')
			->with('delegatee', 1)
			->willThrowException(new ClientException('Not found'));
		$this->delegationMapper->expects($this->once())
			->method('findAccountOwnerForDelegatedUser')
			->with(1, 'delegatee')
			->willReturn('owner');

		$delegation = new Delegation();
		$delegation->setId(5);
		$delegation->setAccountId(1);
		$delegation->setUserId('delegatee');
		$this->delegationMapper->expects($this->once())
			->method('find')
			->with(1, 'delegatee')
			->willReturn($delegation);

		$override = new DelegationAliasSignature();
		$override->setDelegationId(5);
		$override->setAliasId(10);
		$override->setSignature('old signature');
		$this->delegationAliasSignatureMapper->expects($this->once())
			->method('findForDelegationAndAlias')
			->with(5, 10)
			->willReturn($override);
		$this->delegationAliasSignatureMapper->expects($this->once())
			->method('update')
			->with($override);
		$this->delegationAliasSignatureMapper->expects($this->never())
			->method('insert');

		$alias = new Alias();
		$alias->setId(10);
		$this->aliasesService->expects($this->once())
			->method('find')
			->with(10, 'owner')
			->willReturn($alias);

		$this->service->updateAliasSignature(10, 'delegatee', 'new signature');

		$this->assertSame('new signature', $override->getSignature());
	}

	public function testUpdateAliasSignatureForDelegatedUserClearsOverride(): void {
		$this->aliasMapper->expects($this->once())
			->method('findAccountIdForAlias')
			->with(10)
			->willReturn(1);
		$this->accountService->expects($this->once())
			->method('find')
			->with('delegatee', 1)
			->willThrowException(new ClientException('Not found'));
		$this->delegationMapper->expects($this->once())
			->method('findAccountOwnerForDelegatedUser')
			->with(1, 'delegatee')
			->willReturn('owner');

		$delegation = new Delegation();
		$delegation->setId(5);
		$delegation->setAccountId(1);
		$delegation->setUserId('delegatee');
		$this->delegationMapper->expects($this->once())
			->method('find')
			->with(1, 'delegatee')
			->willReturn($delegation);

		$override = new DelegationAliasSignature();
		$override->setDelegationId(5);
		$override->setAliasId(10);
		$override->setSignature('old signature');
		$this->delegationAliasSignatureMapper->expects($this->once())
			->method('findForDelegationAndAlias')
			->with(5, 10)
			->willReturn($override);
		$this->delegationAliasSignatureMapper->expects($this->once())
			->method('update')
			->with($override);

		$alias = new Alias();
		$alias->setId(10);
		$this->aliasesService->expects($this->once())
			->method('find')
			->with(10, 'owner')
			->willReturn($alias);

		$result = $this->service->updateAliasSignature(10, 'delegatee', null);

		$this->assertNull($override->getSignature());
		$this->assertNull($result['alias']->getSignature());
	}

	public function testWithEffectiveAliasSignaturesForOwner(): void {
		$alias = new Alias();
		$alias->setId(10);
		$alias->setSignature('owner signature');
		$this->delegationAliasSignatureMapper->expects($this->never())
			->method('findByDelegationId');

		$result = $this->service->withEffectiveAliasSignatures([$alias], 1, 'owner', 'owner');

		$this->assertSame([$alias], $result);
		$this->assertSame('owner signature', $alias->getSignature());
	}

	public function testWithEffectiveAliasSignaturesForDelegatedUser(): void {
		$delegation = new Delegation();
		$delegation->setId(5);
		$this->delegationMapper->expects($this->once())
			->method('find')
			->with(1, 'delegatee')
			->willReturn($delegation);

		$overridden = new DelegationAliasSignature();
		$overridden->setAliasId(10);
		$overridden->setSignature('delegate signature');
		$cleared = new DelegationAliasSignature();
		$cleared->setAliasId(11);
		$cleared->setSignature(null);
		$this->delegationAliasSignatureMapper->expects($this->once())
			->method('findByDelegationId')
			->with(5)
			->willReturn([$overridden, $cleared]);

		$aliasWithOverride = new Alias();
		$aliasWithOverride->setId(10);
		$aliasWithOverride->setSignature('owner signature');
		$aliasWithClear = new Alias();
		$aliasWithClear->setId(11);
		$aliasWithClear->setSignature('owner signature');
		$aliasWithoutOverride = new Alias();
		$aliasWithoutOverride->setId(12);
		$aliasWithoutOverride->setSignature('owner signature');

		$result = $this->service->withEffectiveAliasSignatures(
			[$aliasWithOverride, $aliasWithClear, $aliasWithoutOverride],
			1,
			'delegatee',
			'owner',
		);

		$this->assertSame('delegate signature', $result[0]->getSignature());
		$this->assertNull($result[1]->getSignature());
		$this->assertSame('owner signature', $result[2]->getSignature());
	}

	public function testWithEffectiveAliasSignaturesThrowsWhenDelegationDisappeared(): void {
		$this->delegationMapper->expects($this->once())
			->method('find')
			->with(1, 'delegatee')
			->willThrowException(new DoesNotExistException('Not found'));

		$this->expectException(DelegationForbiddenException::class);

		$this->service->withEffectiveAliasSignatures([], 1, 'delegatee', 'owner');
	}

	public function testUpdateAliasSignatureThrowsWhenNotDelegated(): void {
		$this->aliasMapper->expects($this->once())
			->method('findAccountIdForAlias')
			->with(10)
			->willReturn(1);
		$this->accountService->expects($this->once())
			->method('find')
			->with('stranger', 1)
			->willThrowException(new ClientException('Not found'));
		$this->delegationMapper->expects($this->once())
			->method('findAccountOwnerForDelegatedUser')
			->with(1, 'stranger')
			->willThrowException(new DoesNotExistException('Not found'));

		$this->expectException(ClientException::class);

		$this->service->updateAliasSignature(10, 'stranger', 'signature');
	}
}
