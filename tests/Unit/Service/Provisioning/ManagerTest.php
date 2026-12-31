<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2019 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\Service\Provisioning;

use ChristophWurst\Nextcloud\Testing\ServiceMockObject;
use ChristophWurst\Nextcloud\Testing\TestCase;
use Exception;
use OCA\Mail\Account;
use OCA\Mail\Db\Alias;
use OCA\Mail\Db\MailAccount;
use OCA\Mail\Db\Provisioning;
use OCA\Mail\Service\Provisioning\Manager;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;
use OCP\IUser;
use OCP\LDAP\ILDAPProvider;
use PHPUnit\Framework\MockObject\MockObject;

final class ManagerTest extends TestCase {
	/** @var ServiceMockObject */
	private $mock;

	/** @var Manager */
	private $manager;

	protected function setUp(): void {
		parent::setUp();

		$this->mock = $this->createServiceMock(Manager::class);
		/** @var MockObject $manager */
		$this->manager = $this->mock->getService();
	}

	public function testProvision(): void {
		$config = new Provisioning();
		$config->setId(1);
		$config->setProvisioningDomain('batman.com');
		$config->setEmailTemplate('%USER%@batman.com');

		$this->mock->getParameter('provisioningMapper')
			->expects($this->once())
			->method('getAll')
			->willReturn([$config]);

		$this->mock->getParameter('userManager')
			->expects($this->once())
			->method('callForAllUsers');

		$this->mock->getParameter('auditLogger')
			->expects($this->once())
			->method('provisioningApplied')
			->with(0);
		$count = $this->manager->provision();

		$this->assertEquals(0, $count);
	}

	public function testProvisionSkipWithoutConfigurations(): void {
		$this->mock->getParameter('userManager')
			->expects($this->never())
			->method('callForAllUsers');

		$this->mock->getParameter('auditLogger')
			->expects($this->never())
			->method('provisioningApplied');
		$count = $this->manager->provision();

		$this->assertEquals(0, $count);
	}

	public function testDisabledAppDoesUnprovision(): void {
		/** @var IUser|MockObject $user */
		$user = $this->createConfiguredMock(IUser::class, [
			'getEmailAddress' => 'bruce.wayne@batman.com',
			'getUID' => 'bruce'
		]);
		$configs = [new Provisioning()];
		$this->mock->getParameter('appManager')
			->expects($this->once())
			->method('isEnabledForUser')
			->willReturn(false);
		$this->mock->getParameter('aliasMapper')
			->expects($this->once())
			->method('deleteProvisionedAliasesByUid')
			->with($user->getUID());
		$this->mock->getParameter('mailAccountMapper')
			->expects($this->once())
			->method('deleteProvisionedAccountsByUid')
			->with($user->getUID());

		$result = $this->manager->provisionSingleUser($configs, $user);
		$this->assertFalse($result);
	}

	public function testUpdateProvisionSingleUser(): void {
		/** @var IUser|MockObject $user */
		$user = $this->createConfiguredMock(IUser::class, [
			'getEmailAddress' => 'bruce.wayne@batman.com',
			'getUID' => 'bruce'
		]);
		$config = new Provisioning();
		$config->setId(1);
		$config->setProvisioningDomain('batman.com');
		$config->setEmailTemplate('%USER%@batman.com');
		$configs = [$config];
		$mailAccount = new MailAccount();
		$mailAccount->setId(1000);
		$this->mock->getParameter('appManager')
			->expects($this->once())
			->method('isEnabledForUser')
			->willReturn(true);
		$this->mock->getParameter('mailAccountMapper')
			->expects($this->once())
			->method('findProvisionedAccount')
			->willReturn($mailAccount);
		$this->mock->getParameter('mailAccountMapper')
			->expects($this->once())
			->method('update')
			->with($mailAccount);

		$result = $this->manager->provisionSingleUser($configs, $user);
		$this->assertTrue($result);
	}

	public function testUpdateProvisionSingleUserAppliesSaveSentCopy(): void {
		/** @var IUser|MockObject $user */
		$user = $this->createConfiguredMock(IUser::class, [
			'getEmailAddress' => 'bruce.wayne@batman.com',
			'getUID' => 'bruce'
		]);
		$config = new Provisioning();
		$config->setId(1);
		$config->setProvisioningDomain('batman.com');
		$config->setEmailTemplate('%USER%@batman.com');
		$config->setSaveSentCopy(false);
		$mailAccount = new MailAccount();
		$mailAccount->setId(1000);
		$this->mock->getParameter('appManager')
			->method('isEnabledForUser')
			->willReturn(true);
		$this->mock->getParameter('mailAccountMapper')
			->method('findProvisionedAccount')
			->willReturn($mailAccount);
		$this->mock->getParameter('mailAccountMapper')
			->expects($this->once())
			->method('update')
			->with(self::callback(static fn (MailAccount $account): bool => $account->getSaveSentCopy() === false))
			->willReturnArgument(0);

		$result = $this->manager->provisionSingleUser([$config], $user);

		$this->assertTrue($result);
	}

	public function testProvisionSingleUser(): void {
		/** @var IUser|MockObject $user */
		$user = $this->createConfiguredMock(IUser::class, [
			'getEmailAddress' => 'bruce.wayne@batman.com',
			'getUID' => 'bruce'
		]);
		$mailAccount = new MailAccount();
		$mailAccount->setId(1000);
		$config = new Provisioning();
		$config->setId(1);
		$config->setProvisioningDomain('batman.com');
		$config->setEmailTemplate('%USER%@batman.com');
		$configs = [$config];
		$this->mock->getParameter('appManager')
			->expects($this->once())
			->method('isEnabledForUser')
			->willReturn(true);
		$this->mock->getParameter('mailAccountMapper')
			->expects($this->once())
			->method('findProvisionedAccount')
			->willThrowException($this->createMock(DoesNotExistException::class));
		$this->mock->getParameter('accountService')
			->expects($this->once())
			->method('save')
			->willReturn($mailAccount);
		$this->mock->getParameter('tagMapper')
			->expects($this->once())
			->method('createDefaultTags')
			->with($mailAccount);

		$result = $this->manager->provisionSingleUser($configs, $user);
		$this->assertTrue($result);
	}

	public function testUpdateProvisionSingleUserWithWildcard(): void {
		/** @var IUser|MockObject $user */
		$user = $this->createConfiguredMock(IUser::class, [
			'getEmailAddress' => 'bruce.wayne@batman.com',
			'getUID' => 'bruce.wayne'
		]);
		$config = new Provisioning();
		$config->setId(1);
		$config->setProvisioningDomain('*');
		$config->setEmailTemplate('%USER%@batman.com');
		$configs = [$config];
		$mailAccount = new MailAccount();
		$mailAccount->setId(1000);
		$this->mock->getParameter('appManager')
			->expects($this->once())
			->method('isEnabledForUser')
			->willReturn(true);
		$this->mock->getParameter('mailAccountMapper')
			->expects($this->once())
			->method('findProvisionedAccount')
			->willReturn($mailAccount);
		$this->mock->getParameter('mailAccountMapper')
			->expects($this->once())
			->method('update')
			->with($mailAccount);

		$result = $this->manager->provisionSingleUser($configs, $user);
		$this->assertTrue($result);
	}

	public function testProvisionSingleUserWithWildcard(): void {
		/** @var IUser|MockObject $user */
		$user = $this->createConfiguredMock(IUser::class, [
			'getEmailAddress' => 'bruce.wayne@batman.com',
			'getUID' => 'bruce'
		]);
		$mailAccount = new MailAccount();
		$mailAccount->setId(1000);
		$config = new Provisioning();
		$config->setId(1);
		$config->setProvisioningDomain('*');
		$config->setEmailTemplate('%USER%@batman.com');
		$configs = [$config];
		$this->mock->getParameter('appManager')
			->expects($this->once())
			->method('isEnabledForUser')
			->willReturn(true);
		$this->mock->getParameter('mailAccountMapper')
			->expects($this->once())
			->method('findProvisionedAccount')
			->willThrowException($this->createMock(DoesNotExistException::class));
		$this->mock->getParameter('accountService')
			->expects($this->once())
			->method('save')
			->willReturn($mailAccount);
		$this->mock->getParameter('tagMapper')
			->expects($this->once())
			->method('createDefaultTags')
			->with($mailAccount);

		$result = $this->manager->provisionSingleUser($configs, $user);
		$this->assertTrue($result);
	}

	public function testProvisionSingleUserNoDomainMatch(): void {
		/** @var IUser|MockObject $user */
		$user = $this->createConfiguredMock(IUser::class, [
			'getEmailAddress' => 'bruce.wayne@batman.com'
		]);
		$config = new Provisioning();
		$config->setId(1);
		$config->setProvisioningDomain('arkham-asylum.com');
		$config->setEmailTemplate('%USER%@batman.com');
		$configs = [$config];
		$this->mock->getParameter('appManager')
			->expects($this->once())
			->method('isEnabledForUser')
			->willReturn(true);
		$this->mock->getParameter('mailAccountMapper')
			->expects($this->never())
			->method('findProvisionedAccount');
		$this->mock->getParameter('mailAccountMapper')
			->expects($this->never())
			->method('update');
		$this->mock->getParameter('accountService')
			->expects($this->never())
			->method('save');
		$this->mock->getParameter('tagMapper')
			->expects($this->never())
			->method('createDefaultTags');

		$result = $this->manager->provisionSingleUser($configs, $user);
		$this->assertFalse($result);
	}

	public function testDeprovision(): void {
		$config = new Provisioning();
		$config->setProvisioningDomain('*');
		$config->setId(1);
		$this->mock->getParameter('mailAccountMapper')
			->expects($this->once())
			->method('deleteProvisionedAccounts');

		$this->mock->getParameter('auditLogger')
			->expects($this->once())
			->method('provisioningConfigDeleted')
			->with($config);
		$this->manager->deprovision($config);
	}

	public function testUpdatePasswordNotProvisioned(): void {
		/** @var IUser|MockObject $user */
		$user = $this->createStub(IUser::class);
		$this->mock->getParameter('mailAccountMapper')
			->expects($this->once())
			->method('findProvisionedAccount')
			->with($user)
			->willThrowException($this->createMock(DoesNotExistException::class));
		$config = new Provisioning();
		$config->setProvisioningDomain(Provisioning::WILDCARD);
		$this->mock->getParameter('mailAccountMapper')
			->expects($this->never())
			->method('update');

		$this->manager->updatePassword($user, '123456', [$config]);
	}

	public static function missingPasswordData(): \Iterator {
		yield 'provisioned without a password' => [1, null, true];
		yield 'provisioned with an empty password' => [1, '', true];
		yield 'provisioned with an empty stored password' => [1, 'encrypted-empty', true];
		yield 'provisioned with a password' => [1, 'encrypted-secret', false];
		yield 'not provisioned without a password' => [null, null, false];
	}

	/** @dataProvider missingPasswordData */
	public function testIsMissingPassword(?int $provisioningId, ?string $inboundPassword, bool $expected): void {
		$mailAccount = new MailAccount();
		$mailAccount->setProvisioningId($provisioningId);
		$mailAccount->setInboundPassword($inboundPassword);
		$this->mock->getParameter('crypto')
			->method('decrypt')
			->willReturnMap([
				['encrypted-empty', '', ''],
				['encrypted-secret', '', 'secret'],
			]);

		$isMissingPassword = $this->manager->isMissingPassword(new Account($mailAccount));

		self::assertSame($expected, $isMissingPassword);
	}

	public function testIsMissingPasswordThatCannotBeDecrypted(): void {
		$mailAccount = new MailAccount();
		$mailAccount->setProvisioningId(1);
		$mailAccount->setInboundPassword('encrypted-with-another-secret');
		$this->mock->getParameter('crypto')
			->method('decrypt')
			->willThrowException(new Exception('HMAC does not match.'));

		$isMissingPassword = $this->manager->isMissingPassword(new Account($mailAccount));

		self::assertTrue($isMissingPassword);
	}

	public function testIsMissingPasswordWithOauth(): void {
		$mailAccount = new MailAccount();
		$mailAccount->setProvisioningId(1);
		$mailAccount->setAuthMethod('xoauth2');

		$isMissingPassword = $this->manager->isMissingPassword(new Account($mailAccount));

		self::assertFalse($isMissingPassword);
	}

	public function testUpdatePasswordKeepsStoredPasswordForEmptyLoginPassword(): void {
		$user = $this->createStub(IUser::class);
		$mailAccount = new MailAccount();
		$mailAccount->setInboundPassword('encrypted-secret');
		$mailAccount->setOutboundPassword('encrypted-secret');
		$this->mock->getParameter('mailAccountMapper')
			->method('findProvisionedAccount')
			->willReturn($mailAccount);
		$config = new Provisioning();
		$config->setProvisioningDomain(Provisioning::WILDCARD);
		$config->setMasterPasswordEnabled(false);
		$this->mock->getParameter('crypto')
			->method('decrypt')
			->with('encrypted-secret')
			->willReturn('secret');
		$this->mock->getParameter('mailAccountMapper')
			->expects($this->never())
			->method('update');

		$this->manager->updatePassword($user, '', [$config]);

		self::assertSame('encrypted-secret', $mailAccount->getInboundPassword());
		self::assertSame('encrypted-secret', $mailAccount->getOutboundPassword());
	}

	public function testUpdatePasswordReplacesPasswordThatCannotBeDecrypted(): void {
		$user = $this->createStub(IUser::class);
		$mailAccount = new MailAccount();
		$mailAccount->setInboundPassword('encrypted-with-another-secret');
		$mailAccount->setOutboundPassword('encrypted-with-another-secret');
		$this->mock->getParameter('mailAccountMapper')
			->method('findProvisionedAccount')
			->willReturn($mailAccount);
		$config = new Provisioning();
		$config->setProvisioningDomain(Provisioning::WILDCARD);
		$config->setMasterPasswordEnabled(false);
		$this->mock->getParameter('crypto')
			->method('decrypt')
			->willThrowException(new Exception('HMAC does not match.'));
		$this->mock->getParameter('crypto')
			->method('encrypt')
			->with('123456')
			->willReturn('encrypted-123456');
		$this->mock->getParameter('mailAccountMapper')
			->expects($this->once())
			->method('update')
			->with($mailAccount);

		$this->manager->updatePassword($user, '123456', [$config]);

		self::assertSame('encrypted-123456', $mailAccount->getInboundPassword());
		self::assertSame('encrypted-123456', $mailAccount->getOutboundPassword());
	}

	public function testUpdatePasswordWithSeveralProvisionedAccounts(): void {
		$user = $this->createStub(IUser::class);
		$this->mock->getParameter('mailAccountMapper')
			->expects($this->once())
			->method('findProvisionedAccount')
			->willThrowException(new MultipleObjectsReturnedException('two accounts'));
		$config = new Provisioning();
		$config->setProvisioningDomain(Provisioning::WILDCARD);
		$this->mock->getParameter('mailAccountMapper')
			->expects($this->never())
			->method('update');

		$this->manager->updatePassword($user, '123456', [$config]);
	}

	public function testUpdateLoginPassword(): void {
		/** @var IUser|MockObject $user */
		$user = $this->createStub(IUser::class);
		$mailAccount = new MailAccount();
		$mailAccount->setId(1000);
		$this->mock->getParameter('mailAccountMapper')
			->expects($this->once())
			->method('findProvisionedAccount')
			->willReturn($mailAccount);
		$config = new Provisioning();
		$config->setProvisioningDomain(Provisioning::WILDCARD);
		$config->setMasterPasswordEnabled(false);
		$this->mock->getParameter('mailAccountMapper')
			->expects($this->once())
			->method('update')
			->with($mailAccount);

		$this->manager->updatePassword($user, '123456', [$config]);
	}

	public function testUpdateMasterPasswordWithExistingLoginPassword(): void {
		/** @var IUser|MockObject $user */
		$user = $this->createStub(IUser::class);
		$mailAccount = new MailAccount();
		$mailAccount->setId(1000);
		$this->mock->getParameter('mailAccountMapper')
			->expects($this->once())
			->method('findProvisionedAccount')
			->willReturn($mailAccount);
		$config = new Provisioning();
		$config->setProvisioningDomain(Provisioning::WILDCARD);
		$config->setMasterPasswordEnabled(true);
		$config->setMasterPassword('topsecret');
		$this->mock->getParameter('crypto')
			->expects(self::atLeast(1))
			->method('encrypt')
			->with('topsecret')
			->willReturn('tercespot');
		$this->mock->getParameter('mailAccountMapper')
			->expects($this->once())
			->method('update')
			->with($mailAccount);

		$this->manager->updatePassword($user, '123456', [$config]);
	}

	public function testUpdateMasterPasswordWithoutLoginPassword(): void {
		/** @var IUser|MockObject $user */
		$user = $this->createStub(IUser::class);
		$mailAccount = new MailAccount();
		$mailAccount->setId(1000);
		$this->mock->getParameter('mailAccountMapper')
			->expects($this->once())
			->method('findProvisionedAccount')
			->willReturn($mailAccount);
		$config = new Provisioning();
		$config->setProvisioningDomain(Provisioning::WILDCARD);
		$config->setMasterPasswordEnabled(true);
		$config->setMasterPassword('topsecret');
		$this->mock->getParameter('crypto')
			->expects(self::atLeast(1))
			->method('encrypt')
			->with('topsecret')
			->willReturn('tercespot');
		$this->mock->getParameter('mailAccountMapper')
			->expects($this->once())
			->method('update')
			->with($mailAccount);

		$this->manager->updatePassword($user, null, [$config]);
	}

	public function testUpdateProvisioning(): void {
		$config = new Provisioning();
		$config->setId(3);
		$this->mock->getParameter('provisioningMapper')
			->expects($this->once())
			->method('validate')
			->with(['id' => 3])
			->willReturn($config);
		$this->mock->getParameter('provisioningMapper')
			->expects($this->once())
			->method('update')
			->with($config);
		$this->mock->getParameter('auditLogger')
			->expects($this->once())
			->method('provisioningConfigUpdated')
			->with($config);

		$this->manager->updateProvisioning(['id' => 3]);
	}

	public function testNewProvisioning(): void {
		$config = new Provisioning();
		$this->mock->getParameter('provisioningMapper')
			->expects($this->once())
			->method('validate')
			->willReturn($config);
		$this->mock->getParameter('provisioningMapper')
			->expects($this->once())
			->method('insert')
			->willReturn($config);

		$this->mock->getParameter('auditLogger')
			->expects($this->once())
			->method('provisioningConfigCreated')
			->with($config);
		$result = $this->manager->newProvisioning([
			'active' => true,
			'email' => '%USERID%@domain.com',
			'imapUser' => '%USERID%@domain.com',
			'imapHost' => 'mx.domain.com',
			'imapPort' => 993,
			'imapSslMode' => 'ssl',
			'smtpUser' => '%USERID%@domain.com',
			'smtpHost' => 'mx.domain.com',
			'smtpPort' => 567,
			'smtpSslMode' => 'tls',
			'sieveEnabled' => false,
			'sieveUser' => '',
			'sieveHost' => '',
			'sievePort' => 0,
			'sieveSslMode' => 'tls'
		]);

		self::assertInstanceOf(Provisioning::class, $result);
	}

	private function ldapPlaceholderConfig(): Provisioning {
		$config = new Provisioning();
		$config->setId(1);
		$config->setProvisioningDomain('*');
		$config->setEmailTemplate('%LDAP:sAMAccountName%@batman.com');
		$config->setImapUser('%LDAP:sAMAccountName%');
		$config->setSmtpUser('%LDAP:sAMAccountName%');
		return $config;
	}

	public function testProvisionSingleUserResolvesLdapPlaceholders(): void {
		/** @var IUser|MockObject $user */
		$user = $this->createConfiguredMock(IUser::class, [
			'getEmailAddress' => 'bruce.wayne@batman.com',
			'getUID' => 'bruce',
			'getBackendClassName' => 'LDAP',
		]);
		$configs = [$this->ldapPlaceholderConfig()];
		$mailAccount = new MailAccount();
		$mailAccount->setId(1000);
		$ldapProvider = $this->createMock(ILDAPProvider::class);
		$ldapProvider->expects($this->once())
			->method('getUserAttribute')
			->with('bruce', 'sAMAccountName')
			->willReturn('BWAYNE');
		$this->mock->getParameter('ldapProviderFactory')
			->method('isAvailable')
			->willReturn(true);
		$this->mock->getParameter('ldapProviderFactory')
			->method('getLDAPProvider')
			->willReturn($ldapProvider);
		$this->mock->getParameter('appManager')
			->expects($this->once())
			->method('isEnabledForUser')
			->willReturn(true);
		$this->mock->getParameter('mailAccountMapper')
			->expects($this->once())
			->method('findProvisionedAccount')
			->willReturn($mailAccount);
		$this->mock->getParameter('mailAccountMapper')
			->expects($this->once())
			->method('update')
			->with($this->callback(static fn (MailAccount $account) => $account->getEmail() === 'BWAYNE@batman.com'
					&& $account->getInboundUser() === 'BWAYNE'
					&& $account->getOutboundUser() === 'BWAYNE'))
			->willReturn($mailAccount);

		$result = $this->manager->provisionSingleUser($configs, $user);

		$this->assertTrue($result);
	}

	public function testLdapAliasesIntegrationNormalizesProxyAddresses(): void {
		$user = $this->createConfiguredMock(IUser::class, [
			'getUID' => 'bruce',
			'getBackendClassName' => 'LDAP',
		]);
		$config = new Provisioning();
		$config->setLdapAliasesProvisioning(true);
		$config->setLdapAliasesAttribute('proxyAddresses');
		$ldapProvider = $this->createMock(ILDAPProvider::class);
		$ldapProvider->expects($this->once())
			->method('getMultiValueUserAttribute')
			->with('bruce', 'proxyAddresses')
			->willReturn([
				'SMTP:bruce@batman.com',
				'smtp:wayne@batman.com',
				'Smtp: spaced@batman.com ',
				'sip:call@batman.com',
				'x500:/o=Wayne/cn=bruce',
				'smtp:not-an-address',
				'plain@batman.com',
				'not-an-address',
				'',
			]);
		$this->mock->getParameter('ldapProviderFactory')
			->method('isAvailable')
			->willReturn(true);
		$this->mock->getParameter('ldapProviderFactory')
			->method('getLDAPProvider')
			->willReturn($ldapProvider);

		$result = $this->manager->ldapAliasesIntegration($config, $user);

		$this->assertSame(
			['bruce@batman.com', 'wayne@batman.com', 'spaced@batman.com', 'plain@batman.com'],
			$result->getAliases()
		);
	}

	private function expectNoAccountWrite(): void {
		$this->mock->getParameter('mailAccountMapper')
			->expects($this->never())
			->method('findProvisionedAccount');
		$this->mock->getParameter('mailAccountMapper')
			->expects($this->never())
			->method('update');
		$this->mock->getParameter('accountService')
			->expects($this->never())
			->method('save');
	}

	public function provideUnresolvableLdapValues(): \Iterator {
		yield 'empty' => [''];
		yield 'control characters' => ["BWAYNE\r\nX"];
		yield 'invalid UTF-8' => ["BWAYNE\xFF"];
		yield 'space' => ['Bruce Wayne'];
		yield 'unicode line separator' => ["BWAYNE\u{2028}X"];
		yield 'trailing newline' => ["BWAYNE\n"];
		yield 'trailing carriage return' => ["BWAYNE\r"];
		yield 'comma escaping the domain' => ['ceo@evil.example,x'];
		yield 'angle brackets escaping the domain' => ['a@b.com<c@d.com>'];
		yield 'longer than the account column' => [str_repeat('a', 65)];
	}

	/**
	 * @dataProvider provideUnresolvableLdapValues
	 */
	public function testProvisionSingleUserSkipsUnusableLdapValue(string $ldapValue): void {
		/** @var IUser|MockObject $user */
		$user = $this->createConfiguredMock(IUser::class, [
			'getEmailAddress' => 'bruce.wayne@batman.com',
			'getUID' => 'bruce',
			'getBackendClassName' => 'LDAP',
		]);
		$configs = [$this->ldapPlaceholderConfig()];
		$ldapProvider = $this->createMock(ILDAPProvider::class);
		$ldapProvider->expects($this->once())
			->method('getUserAttribute')
			->willReturn($ldapValue);
		$this->mock->getParameter('ldapProviderFactory')
			->method('isAvailable')
			->willReturn(true);
		$this->mock->getParameter('ldapProviderFactory')
			->method('getLDAPProvider')
			->willReturn($ldapProvider);
		$this->mock->getParameter('logger')
			->expects($this->atLeastOnce())
			->method('warning');
		$this->mock->getParameter('appManager')
			->expects($this->once())
			->method('isEnabledForUser')
			->willReturn(true);
		$this->expectNoAccountWrite();

		$result = $this->manager->provisionSingleUser($configs, $user);

		$this->assertFalse($result);
	}

	public function testProvisionSingleUserSkipsWhenLdapThrows(): void {
		/** @var IUser|MockObject $user */
		$user = $this->createConfiguredMock(IUser::class, [
			'getEmailAddress' => 'bruce.wayne@batman.com',
			'getUID' => 'bruce',
			'getBackendClassName' => 'LDAP',
		]);
		$configs = [$this->ldapPlaceholderConfig()];
		$ldapProvider = $this->createMock(ILDAPProvider::class);
		$ldapProvider->expects($this->once())
			->method('getUserAttribute')
			->willThrowException(new \Exception('User id not found in LDAP'));
		$this->mock->getParameter('ldapProviderFactory')
			->method('isAvailable')
			->willReturn(true);
		$this->mock->getParameter('ldapProviderFactory')
			->method('getLDAPProvider')
			->willReturn($ldapProvider);
		$this->mock->getParameter('logger')
			->expects($this->atLeastOnce())
			->method('warning');
		$this->mock->getParameter('appManager')
			->expects($this->once())
			->method('isEnabledForUser')
			->willReturn(true);
		$this->expectNoAccountWrite();

		$result = $this->manager->provisionSingleUser($configs, $user);

		$this->assertFalse($result);
	}

	public function testProvisionSingleUserSkipsWhenLdapUnavailable(): void {
		/** @var IUser|MockObject $user */
		$user = $this->createConfiguredMock(IUser::class, [
			'getEmailAddress' => 'bruce.wayne@batman.com',
			'getUID' => 'bruce',
			'getBackendClassName' => 'LDAP',
		]);
		$configs = [$this->ldapPlaceholderConfig()];
		$this->mock->getParameter('ldapProviderFactory')
			->method('isAvailable')
			->willReturn(false);
		$this->mock->getParameter('ldapProviderFactory')
			->expects($this->never())
			->method('getLDAPProvider');
		$this->mock->getParameter('appManager')
			->expects($this->once())
			->method('isEnabledForUser')
			->willReturn(true);
		$this->expectNoAccountWrite();

		$result = $this->manager->provisionSingleUser($configs, $user);

		$this->assertFalse($result);
	}

	public function testProvisionSingleUserNonLdapBackendSkipsLookup(): void {
		/** @var IUser|MockObject $user */
		$user = $this->createConfiguredMock(IUser::class, [
			'getEmailAddress' => 'bruce.wayne@batman.com',
			'getUID' => 'bruce',
			'getBackendClassName' => 'Database',
		]);
		$configs = [$this->ldapPlaceholderConfig()];
		$this->mock->getParameter('ldapProviderFactory')
			->method('isAvailable')
			->willReturn(true);
		$this->mock->getParameter('ldapProviderFactory')
			->expects($this->never())
			->method('getLDAPProvider');
		$this->mock->getParameter('appManager')
			->expects($this->once())
			->method('isEnabledForUser')
			->willReturn(true);
		$this->expectNoAccountWrite();

		$result = $this->manager->provisionSingleUser($configs, $user);

		$this->assertFalse($result);
	}

	public function testProvisionSingleUserWithoutLdapTokensSkipsFactory(): void {
		/** @var IUser|MockObject $user */
		$user = $this->createConfiguredMock(IUser::class, [
			'getEmailAddress' => 'bruce.wayne@batman.com',
			'getUID' => 'bruce',
			'getBackendClassName' => 'LDAP',
		]);
		$config = new Provisioning();
		$config->setId(1);
		$config->setProvisioningDomain('*');
		$config->setEmailTemplate('%USERID%@batman.com');
		$configs = [$config];
		$mailAccount = new MailAccount();
		$mailAccount->setId(1000);
		$this->mock->getParameter('ldapProviderFactory')
			->expects($this->never())
			->method('isAvailable');
		$this->mock->getParameter('appManager')
			->expects($this->once())
			->method('isEnabledForUser')
			->willReturn(true);
		$this->mock->getParameter('mailAccountMapper')
			->expects($this->once())
			->method('findProvisionedAccount')
			->willReturn($mailAccount);
		$this->mock->getParameter('mailAccountMapper')
			->expects($this->once())
			->method('update')
			->willReturn($mailAccount);

		$result = $this->manager->provisionSingleUser($configs, $user);

		$this->assertTrue($result);
	}

	public function testProvisionSingleUserSkipsAliasMatchingAccountEmailIgnoringCase(): void {
		/** @var IUser|MockObject $user */
		$user = $this->createConfiguredMock(IUser::class, [
			'getEmailAddress' => 'bruce.wayne@batman.com',
			'getUID' => 'bruce',
			'getBackendClassName' => 'LDAP',
		]);
		$config = new Provisioning();
		$config->setId(1);
		$config->setProvisioningDomain('batman.com');
		$config->setEmailTemplate('%EMAIL%');
		$config->setLdapAliasesProvisioning(true);
		$config->setLdapAliasesAttribute('mailLocalAddress');
		$configs = [$config];
		$mailAccount = new MailAccount();
		$mailAccount->setId(1000);
		$mailAccount->setEmail('bruce.wayne@batman.com');
		$ldapProvider = $this->createMock(ILDAPProvider::class);
		$ldapProvider->expects($this->once())
			->method('getMultiValueUserAttribute')
			->with('bruce', 'mailLocalAddress')
			->willReturn(['Bruce.Wayne@batman.com', 'bruce@batman.com']);
		$this->mock->getParameter('ldapProviderFactory')
			->method('isAvailable')
			->willReturn(true);
		$this->mock->getParameter('ldapProviderFactory')
			->method('getLDAPProvider')
			->willReturn($ldapProvider);
		$this->mock->getParameter('appManager')
			->expects($this->once())
			->method('isEnabledForUser')
			->willReturn(true);
		$this->mock->getParameter('mailAccountMapper')
			->expects($this->once())
			->method('findProvisionedAccount')
			->willReturn($mailAccount);
		$this->mock->getParameter('mailAccountMapper')
			->expects($this->once())
			->method('update')
			->willReturn($mailAccount);
		$this->mock->getParameter('userManager')
			->method('getDisplayName')
			->with('bruce')
			->willReturn('Bruce Wayne');
		$this->mock->getParameter('aliasMapper')
			->method('findAll')
			->willReturn([]);
		$this->mock->getParameter('aliasMapper')
			->expects($this->never())
			->method('delete');
		$this->mock->getParameter('aliasMapper')
			->method('findByAlias')
			->willThrowException(new DoesNotExistException(''));
		// The account address must not be provisioned as alias, whatever its casing.
		$this->mock->getParameter('aliasMapper')
			->expects($this->once())
			->method('insert')
			->with($this->callback(static fn (Alias $alias) => $alias->getAlias() === 'bruce@batman.com'));

		$result = $this->manager->provisionSingleUser($configs, $user);

		$this->assertTrue($result);
	}

	public function testProvisionSingleUserRemovesAliasOfAccountAddress(): void {
		/** @var IUser|MockObject $user */
		$user = $this->createConfiguredMock(IUser::class, [
			'getEmailAddress' => 'bruce.wayne@batman.com',
			'getUID' => 'bruce',
			'getBackendClassName' => 'LDAP',
		]);
		$config = new Provisioning();
		$config->setId(1);
		$config->setProvisioningDomain('batman.com');
		$config->setEmailTemplate('%EMAIL%');
		$config->setLdapAliasesProvisioning(true);
		$config->setLdapAliasesAttribute('mailLocalAddress');
		$mailAccount = new MailAccount();
		$mailAccount->setId(1000);
		$mailAccount->setEmail('bruce.wayne@batman.com');
		$duplicate = new Alias();
		$duplicate->setId(42);
		$duplicate->setAccountId(1000);
		$duplicate->setName('Bruce Wayne');
		$duplicate->setAlias('Bruce.Wayne@batman.com');
		$ldapProvider = $this->createMock(ILDAPProvider::class);
		$ldapProvider->expects($this->once())
			->method('getMultiValueUserAttribute')
			->with('bruce', 'mailLocalAddress')
			->willReturn(['Bruce.Wayne@batman.com']);
		$this->mock->getParameter('ldapProviderFactory')
			->method('isAvailable')
			->willReturn(true);
		$this->mock->getParameter('ldapProviderFactory')
			->method('getLDAPProvider')
			->willReturn($ldapProvider);
		$this->mock->getParameter('appManager')
			->expects($this->once())
			->method('isEnabledForUser')
			->willReturn(true);
		$this->mock->getParameter('mailAccountMapper')
			->expects($this->once())
			->method('findProvisionedAccount')
			->willReturn($mailAccount);
		$this->mock->getParameter('mailAccountMapper')
			->expects($this->once())
			->method('update')
			->willReturn($mailAccount);
		$this->mock->getParameter('userManager')
			->method('getDisplayName')
			->with('bruce')
			->willReturn('Bruce Wayne');
		$this->mock->getParameter('aliasMapper')
			->method('findAll')
			->willReturn([$duplicate]);
		$this->mock->getParameter('aliasMapper')
			->expects($this->once())
			->method('delete')
			->with($duplicate);
		$this->mock->getParameter('aliasMapper')
			->expects($this->never())
			->method('insert');

		$result = $this->manager->provisionSingleUser([$config], $user);

		$this->assertTrue($result);
	}
}
