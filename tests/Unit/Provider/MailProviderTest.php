<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2024 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\Provider;

use ChristophWurst\Nextcloud\Testing\TestCase;
use OCA\Mail\Account;
use OCA\Mail\Db\Alias;
use OCA\Mail\Db\MailAccount;
use OCA\Mail\Exception\ClientException;
use OCA\Mail\Provider\MailProvider;
use OCA\Mail\Provider\MailService;
use OCA\Mail\Service\AccountService;
use OCA\Mail\Service\AliasesService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IL10N;
use OCP\Mail\Provider\Address as MailAddress;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

final class MailProviderTest extends TestCase {

	private ContainerInterface&MockObject $containerInterface;
	private AccountService&MockObject $accountService;
	private AliasesService&MockObject $aliasesService;
	private LoggerInterface $logger;
	private IL10N&MockObject $l10n;

	protected function setUp(): void {
		parent::setUp();

		$this->containerInterface = $this->createMock(ContainerInterface::class);
		$this->accountService = $this->createMock(AccountService::class);
		$this->aliasesService = $this->createMock(AliasesService::class);
		$this->logger = new NullLogger();
		$this->l10n = $this->createMock(IL10N::class);

	}

	public function testId(): void {

		// construct mail provider
		$mailProvider = new MailProvider($this->containerInterface, $this->accountService, $this->logger, $this->l10n, $this->aliasesService);
		// test set by constructor
		$this->assertEquals('mail-application', $mailProvider->id());

	}

	public function testLabel(): void {

		// define l10n return
		$this->l10n->expects(self::once())->method('t')->willReturn('Mail Application');
		// construct mail provider
		$mailProvider = new MailProvider($this->containerInterface, $this->accountService, $this->logger, $this->l10n, $this->aliasesService);
		// test set by constructor
		$this->assertEquals('Mail Application', $mailProvider->label());

	}

	public function testHasServices(): void {

		// construct dummy mail account
		$mailAccount = new Account(new MailAccount([
			'accountId' => 100,
			'accountName' => 'User One',
			'emailAddress' => 'user1@testing.com',
			'imapHost' => '',
			'imapPort' => '',
			'imapSslMode' => false,
			'imapUser' => '',
			'smtpHost' => '',
			'smtpPort' => '',
			'smtpSslMode' => false,
			'smtpUser' => '',
		]));
		// define account services find
		$this->accountService->expects($this->any())->method('findByUserId')
			->willReturnMap(
				[
					['user0', []],
					['user1', [100 => $mailAccount]]
				]
			);
		// construct mail provider
		$mailProvider = new MailProvider($this->containerInterface, $this->accountService, $this->logger, $this->l10n, $this->aliasesService);
		// test result with no services found
		$this->assertFalse($mailProvider->hasServices('user0'));
		// test result with services found
		$this->assertTrue($mailProvider->hasServices('user1'));

	}

	public function testListServices(): void {

		// construct dummy mail account
		$mailAccount = new Account(new MailAccount([
			'accountId' => 100,
			'accountName' => 'User One',
			'emailAddress' => 'user1@testing.com',
			'imapHost' => '',
			'imapPort' => '',
			'imapSslMode' => false,
			'imapUser' => '',
			'smtpHost' => '',
			'smtpPort' => '',
			'smtpSslMode' => false,
			'smtpUser' => '',
		]));
		// construct dummy mail service
		$mailService = new MailService(
			$this->containerInterface,
			'user1',
			'100',
			'User One',
			new MailAddress('user1@testing.com', 'User One')
		);
		// define account services find
		$this->accountService->expects($this->any())->method('findByUserId')
			->willReturnMap(
				[
					['user0', []],
					['user1', [$mailAccount]]
				]
			);
		// construct mail provider
		$mailProvider = new MailProvider($this->containerInterface, $this->accountService, $this->logger, $this->l10n, $this->aliasesService);
		// test result with no services found
		$this->assertEquals([], $mailProvider->listServices('user0'));
		// test result with services found
		$this->assertEquals([100 => $mailService], $mailProvider->listServices('user1'));

	}

	public function testFindServiceById(): void {

		// construct dummy mail account
		$mailAccount = new Account(new MailAccount([
			'accountId' => 100,
			'accountName' => 'User One',
			'emailAddress' => 'user1@testing.com',
			'imapHost' => '',
			'imapPort' => '',
			'imapSslMode' => false,
			'imapUser' => '',
			'smtpHost' => '',
			'smtpPort' => '',
			'smtpSslMode' => false,
			'smtpUser' => '',
		]));
		// construct dummy mail service
		$mailService = new MailService(
			$this->containerInterface,
			'user1',
			'100',
			'User One',
			new MailAddress('user1@testing.com', 'User One')
		);
		// define account services find
		$this->accountService->expects($this->any())->method('find')
			->willReturnCallback(
				fn (string $userId, int $serviceId) => match (true) {
					$userId === 'user1' && $serviceId === 100 => $mailAccount,
					default => throw new ClientException()
				}
			);
		// construct mail provider
		$mailProvider = new MailProvider($this->containerInterface, $this->accountService, $this->logger, $this->l10n, $this->aliasesService);
		// test result with no services found
		$this->assertEquals(null, $mailProvider->findServiceById('user0', '100'));
		// test result with services found
		$this->assertEquals($mailService, $mailProvider->findServiceById('user1', '100'));

	}

	public function testFindServiceByAddress(): void {

		// construct dummy mail account
		$mailAccount = new Account(new MailAccount([
			'accountId' => 100,
			'accountName' => 'User One',
			'emailAddress' => 'user1@testing.com',
			'imapHost' => '',
			'imapPort' => '',
			'imapSslMode' => false,
			'imapUser' => '',
			'smtpHost' => '',
			'smtpPort' => '',
			'smtpSslMode' => false,
			'smtpUser' => '',
		]));
		// construct dummy mail service
		$mailService = new MailService(
			$this->containerInterface,
			'user1',
			'100',
			'User One',
			new MailAddress('user1@testing.com', 'User One')
		);
		// define account services find
		$this->accountService->expects($this->any())->method('findByUserIdAndAddress')
			->willReturnMap(
				[
					['user0', 'user0@testing.com', []],
					['user1', 'user1@testing.com', [$mailAccount]]
				]
			);
		$this->aliasesService->method('findByAlias')
			->willThrowException(new DoesNotExistException('Alias not found'));
		// construct mail provider
		$mailProvider = new MailProvider($this->containerInterface, $this->accountService, $this->logger, $this->l10n, $this->aliasesService);
		// test result with no services found
		$this->assertEquals(null, $mailProvider->findServiceByAddress('user0', 'user0@testing.com'));
		// test result with services found
		$this->assertEquals($mailService, $mailProvider->findServiceByAddress('user1', 'user1@testing.com'));

	}

	public function testFindServiceByAlias(): void {
		$account = new Account(new MailAccount([
			'accountId' => 100,
			'accountName' => 'User One',
			'emailAddress' => 'user1@testing.com',
		]));
		$alias = new Alias();
		$alias->setAccountId(100);
		$alias->setAlias('alias@testing.com');
		$this->accountService->expects(self::once())->method('findByUserIdAndAddress')
			->with('user1', 'alias@testing.com')->willReturn([]);
		$this->aliasesService->expects(self::once())->method('findByAlias')
			->with('alias@testing.com', 'user1')->willReturn($alias);
		$this->accountService->expects(self::once())->method('find')
			->with('user1', 100)->willReturn($account);
		$provider = new MailProvider($this->containerInterface, $this->accountService, $this->logger, $this->l10n, $this->aliasesService);

		$service = $provider->findServiceByAddress('user1', 'alias@testing.com');

		self::assertNotNull($service);
		self::assertSame('100', $service->id());
		self::assertSame('user1@testing.com', $service->getPrimaryAddress()->getAddress());
	}

	public function testPrimaryAddressTakesPrecedenceOverAlias(): void {
		$account = new Account(new MailAccount([
			'accountId' => 100,
			'accountName' => 'User One',
			'emailAddress' => 'user1@testing.com',
		]));
		$this->accountService->method('findByUserIdAndAddress')->willReturn([$account]);
		$this->aliasesService->expects(self::never())->method('findByAlias');
		$provider = new MailProvider($this->containerInterface, $this->accountService, $this->logger, $this->l10n, $this->aliasesService);

		$service = $provider->findServiceByAddress('user1', 'user1@testing.com');

		self::assertNotNull($service);
		self::assertSame('100', $service->id());
	}

	public function testFindServiceByUnknownAlias(): void {
		$this->accountService->method('findByUserIdAndAddress')->willReturn([]);
		$this->aliasesService->expects(self::once())->method('findByAlias')
			->with('unknown@testing.com', 'user1')
			->willThrowException(new DoesNotExistException('Alias not found'));
		$this->accountService->expects(self::never())->method('find');
		$provider = new MailProvider($this->containerInterface, $this->accountService, $this->logger, $this->l10n, $this->aliasesService);

		$service = $provider->findServiceByAddress('user1', 'unknown@testing.com');

		self::assertNull($service);
	}

	public function testFindServiceByAliasOfMissingAccount(): void {
		$alias = new Alias();
		$alias->setAccountId(100);
		$alias->setAlias('alias@testing.com');
		$this->accountService->method('findByUserIdAndAddress')->willReturn([]);
		$this->aliasesService->method('findByAlias')->willReturn($alias);
		$this->accountService->expects(self::once())->method('find')
			->with('user1', 100)
			->willThrowException(new ClientException('Account not found'));
		$provider = new MailProvider($this->containerInterface, $this->accountService, $this->logger, $this->l10n, $this->aliasesService);

		$service = $provider->findServiceByAddress('user1', 'alias@testing.com');

		self::assertNull($service);
	}

}
