<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2019 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Mail\Service\Provisioning;

use Horde_Mail_Rfc822_Address;
use OCA\Mail\Account;
use OCA\Mail\AppInfo\Application;
use OCA\Mail\AuditLog\Operation;
use OCA\Mail\Db\Alias;
use OCA\Mail\Db\AliasMapper;
use OCA\Mail\Db\MailAccount;
use OCA\Mail\Db\MailAccountMapper;
use OCA\Mail\Db\Provisioning;
use OCA\Mail\Db\ProvisioningMapper;
use OCA\Mail\Db\TagMapper;
use OCA\Mail\Exception\ValidationException;
use OCA\Mail\Service\AccountService;
use OCA\Mail\Service\Classification\ClassificationSettingsService;
use OCP\App\IAppManager;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;
use OCP\DB\Exception;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\ICacheFactory;
use OCP\IUser;
use OCP\IUserManager;
use OCP\LDAP\ILDAPProviderFactory;
use OCP\Log\Audit\CriticalActionPerformedEvent;
use OCP\Security\ICrypto;
use Psr\Log\LoggerInterface;

class Manager {
	public const MAIL_PROVISIONINGS = 'mail_provisionings';
	/** @var IAppManager */
	private $appManager;

	/** @var IUserManager */
	private $userManager;

	/** @var ICrypto */
	private $crypto;

	/** @var ILDAPProviderFactory */
	private $ldapProviderFactory;

	/** @var ICacheFactory */
	private $cacheFactory;

	public function __construct(
		IAppManager $appManager,
		IUserManager $userManager,
		private ProvisioningMapper $provisioningMapper,
		private MailAccountMapper $mailAccountMapper,
		ICrypto $crypto,
		ILDAPProviderFactory $ldapProviderFactory,
		private AliasMapper $aliasMapper,
		private LoggerInterface $logger,
		private TagMapper $tagMapper,
		ICacheFactory $cacheFactory,
		private AccountService $accountService,
		private ClassificationSettingsService $classificationSettingsService,
		private IEventDispatcher $eventDispatcher,
	) {
		$this->appManager = $appManager;
		$this->userManager = $userManager;
		$this->crypto = $crypto;
		$this->ldapProviderFactory = $ldapProviderFactory;
		$this->cacheFactory = $cacheFactory;
	}

	public function getConfigById(int $provisioningId): ?Provisioning {
		return $this->provisioningMapper->get($provisioningId);
	}

	/**
	 * A provisioned account gets its password from the login or the master password
	 */
	public function isMissingPassword(Account $account): bool {
		$mailAccount = $account->getMailAccount();
		if ($mailAccount->getProvisioningId() === null || $mailAccount->getAuthMethod() === 'xoauth2') {
			return false;
		}

		return $this->decryptPassword($mailAccount, $mailAccount->getInboundPassword()) === '';
	}

	/**
	 * @return string empty if there is no password or it can't be decrypted
	 */
	private function decryptPassword(MailAccount $account, ?string $encrypted): string {
		if ($encrypted === null || $encrypted === '') {
			return '';
		}

		try {
			return $this->crypto->decrypt($encrypted);
		} catch (\Exception $e) {
			$this->logger->warning('Could not decrypt the password of provisioned account ' . $account->getId(), [
				'exception' => $e,
			]);
			return '';
		}
	}

	public function getConfigs(): array {
		$cache = null;
		if ($this->cacheFactory->isAvailable()) {
			$cache = $this->cacheFactory->createDistributed(self::MAIL_PROVISIONINGS);
			$cached = $cache->get('provisionings_all');
			if ($cached !== null) {
				return unserialize($cached, ['allowed_classes' => [Provisioning::class]]);
			}
		}

		$provisionings = $this->provisioningMapper->getAll();
		// let's cache the provisionings for 5 minutes
		if ($cache !== null) {
			$cache->set('provisionings_all', serialize($provisionings), 60 * 5);
		}
		return $provisionings;
	}

	public function provision(): int {
		$counter = 0;

		$configs = $this->getConfigs();
		if (count($configs) === 0) {
			return $counter;
		}

		$this->userManager->callForAllUsers(function (IUser $user) use ($configs, &$counter) {
			if ($this->provisionSingleUser($configs, $user)) {
				$counter++;
			}
		});
		$this->eventDispatcher->dispatchTyped(new CriticalActionPerformedEvent(
			'%s mail accounts were created or updated from the provisioning configurations',
			['accountCount' => $counter],
			false,
			Operation::ProvisioningApplied->value,
		));

		return $counter;
	}

	/**
	 * Delete orphaned aliases for the given account.
	 *
	 * A alias is orphaned if not listed in newAliases anymore
	 * (=> the provisioning configuration does contain it anymore)
	 *
	 * @throws \OCP\DB\Exception
	 */
	private function deleteOrphanedAliases(string $userId, int $accountId, array $newAliases): void {
		$existingAliases = $this->aliasMapper->findAll($accountId, $userId);
		foreach ($existingAliases as $existingAlias) {
			if (!in_array($existingAlias->getAlias(), $newAliases, true)) {
				$this->aliasMapper->delete($existingAlias);
			}
		}
	}

	/**
	 * Create new aliases for the given account.
	 *
	 * @throws \OCP\DB\Exception
	 */
	private function createNewAliases(string $userId, int $accountId, array $newAliases, string $displayName, string $accountEmail): void {
		foreach ($newAliases as $newAlias) {
			if ($newAlias === $accountEmail) {
				continue; // skip alias when identical to account email
			}

			try {
				$this->aliasMapper->findByAlias($newAlias, $userId);
			} catch (DoesNotExistException $e) {
				$alias = new Alias();
				$alias->setAccountId($accountId);
				$alias->setName($displayName);
				$alias->setAlias($newAlias);
				$this->aliasMapper->insert($alias);
			}
		}
	}

	/**
	 * @throws \Exception if user id was not found in LDAP
	 *
	 * @TODO: Remove psalm-suppress once Mail requires Nextcloud 22 or above
	 */
	public function ldapAliasesIntegration(Provisioning $provisioning, IUser $user): Provisioning {
		if ($user->getBackendClassName() !== 'LDAP' || $provisioning->getLdapAliasesProvisioning() === false || empty($provisioning->getLdapAliasesAttribute())) {
			return $provisioning;
		}

		/** @psalm-suppress UndefinedInterfaceMethod */
		if ($this->ldapProviderFactory->isAvailable() === false) {
			$this->logger->debug('Request to provision mail aliases but LDAP not available');
			return $provisioning;
		}

		$ldapProvider = $this->ldapProviderFactory->getLDAPProvider();
		/** @psalm-suppress UndefinedInterfaceMethod */
		$provisioning->setAliases($ldapProvider->getMultiValueUserAttribute($user->getUID(), $provisioning->getLdapAliasesAttribute()));

		return $provisioning;
	}

	/**
	 * Delete all provisioned aliases and accounts for
	 * a specific user UID.
	 *
	 * @param string $userUid
	 * @return void
	 */
	public function unprovisionSingleUser(string $userUid) : void {
		try {
			$this->aliasMapper->deleteProvisionedAliasesByUid($userUid);
			$this->mailAccountMapper->deleteProvisionedAccountsByUid($userUid);
		} catch (Exception $e) {
			$this->logger->warning(
				"Error during deletion of mail provisioning profile for user with UID {$userUid}",
				['exception' => $e]
			);
		}
	}

	/**
	 * @param Provisioning[] $provisionings
	 */
	public function provisionSingleUser(array $provisionings, IUser $user): bool {
		if (!$this->appManager->isEnabledForUser(Application::APP_ID, $user)) {
			$this->unprovisionSingleUser($user->getUID());

			return false;
		}

		$provisioning = $this->findMatchingConfig($provisionings, $user);

		if ($provisioning === null) {
			return false;
		}

		$ldapValues = $this->resolveLdapPlaceholders($provisioning, $user);
		if ($ldapValues === null) {
			// Persisting the raw templates would break an already working account
			return false;
		}

		try {
			// TODO: match by UID only, catch multiple objects returned below and delete all those accounts
			$mailAccount = $this->mailAccountMapper->findProvisionedAccount($user);

			$mailAccount = $this->mailAccountMapper->update(
				$this->updateAccount($user, $mailAccount, $provisioning, $ldapValues)
			);
		} catch (DoesNotExistException|MultipleObjectsReturnedException $e) {
			if ($e instanceof MultipleObjectsReturnedException) {
				// This is unlikely to happen but not impossible.
				// Let's wipe any existing accounts and start fresh
				$this->unprovisionSingleUser($user->getUID());
			}

			// Fine, then we create a new one
			$mailAccount = new MailAccount();
			$mailAccount->setUserId($user->getUID());
			$mailAccount->setClassificationEnabled($this->classificationSettingsService->isClassificationEnabledByDefault());
			$mailAccount = $this->mailAccountMapper->insert(
				$this->updateAccount($user, $mailAccount, $provisioning, $ldapValues)
			);

			$this->accountService->scheduleBackgroundJobs($mailAccount->getId());
			$this->tagMapper->createDefaultTags($mailAccount);
		}

		try {
			$provisioning = $this->ldapAliasesIntegration($provisioning, $user);
		} catch (\Throwable $e) {
			$this->logger->warning('Request to provision mail aliases failed', ['exception' => $e]);
			// return here to avoid provisioning of aliases.
			return true;
		}

		try {
			$this->deleteOrphanedAliases($user->getUID(), $mailAccount->getId(), $provisioning->getAliases());
		} catch (\Throwable $e) {
			$this->logger->warning('Deleting orphaned aliases failed', ['exception' => $e]);
		}

		try {
			$this->createNewAliases($user->getUID(), $mailAccount->getId(), $provisioning->getAliases(), $this->userManager->getDisplayName($user->getUID()), $mailAccount->getEmail());
		} catch (\Throwable $e) {
			$this->logger->warning('Creating new aliases failed', ['exception' => $e]);
		}

		return true;
	}

	/**
	 * @throws ValidationException
	 * @throws \OCP\DB\Exception
	 */
	public function newProvisioning(array $data): Provisioning {
		$provisioning = $this->provisioningMapper->validate($data);
		$provisioning = $this->provisioningMapper->insert($provisioning);
		if ($this->cacheFactory->isAvailable()) {
			$cache = $this->cacheFactory->createDistributed(self::MAIL_PROVISIONINGS);
			$cache->clear();
		}
		$this->logProvisioningChange($provisioning, 'created', Operation::ProvisioningConfigCreated);
		return $provisioning;
	}

	/**
	 * @throws ValidationException
	 * @throws \OCP\DB\Exception
	 */
	public function updateProvisioning(array $data): void {
		$provisioning = $this->provisioningMapper->validate($data);
		$this->provisioningMapper->update($provisioning);
		if ($this->cacheFactory->isAvailable()) {
			$cache = $this->cacheFactory->createDistributed(self::MAIL_PROVISIONINGS);
			$cache->clear();
		}
		$this->logProvisioningChange($provisioning, 'updated', Operation::ProvisioningConfigUpdated);
	}

	/**
	 * Resolved values become login names and the account email address. Commas and
	 * angle brackets would let the directory value break out of the templated domain,
	 * spaces and control characters yield a login that can never authenticate, and 64
	 * is the narrowest account column.
	 */
	private const LDAP_VALUE_REGEX = '/^[A-Za-z0-9._+@-]{1,64}$/D';

	/**
	 * Resolve the %LDAP:attr% placeholders of a config for a user.
	 *
	 * @return array<string, string>|null the token => value map, or null if a
	 *                                    placeholder could not be resolved
	 */
	private function resolveLdapPlaceholders(Provisioning $config, IUser $user): ?array {
		$attributes = $config->ldapAttributesInTemplates();
		if ($attributes === []) {
			return [];
		}

		if ($user->getBackendClassName() !== 'LDAP') {
			// Expected in mixed setups, where a wildcard config also matches local users
			$this->logger->debug('Provisioning config uses LDAP placeholders but user ' . $user->getUID() . ' is not an LDAP user');
			return null;
		}

		if ($this->ldapProviderFactory->isAvailable() === false) {
			$this->logger->warning('Provisioning config uses LDAP placeholders but LDAP is not available');
			return null;
		}

		try {
			$provider = $this->ldapProviderFactory->getLDAPProvider();
		} catch (\Throwable $e) {
			$this->logger->warning('LDAP provider unavailable for mail provisioning placeholders', ['exception' => $e]);
			return null;
		}

		$fetched = [];
		$values = [];
		foreach ($attributes as $attribute) {
			$key = strtolower($attribute);
			if (!array_key_exists($key, $fetched)) {
				try {
					$fetched[$key] = $provider->getUserAttribute($user->getUID(), $attribute);
				} catch (\Throwable $e) {
					$this->logger->warning('Could not read LDAP attribute ' . $attribute . ' of user ' . $user->getUID() . ', skipping provisioning', ['exception' => $e]);
					return null;
				}
			}
			$value = $fetched[$key];
			if ($value === null || $value === '') {
				$this->logger->warning('LDAP attribute ' . $attribute . ' of user ' . $user->getUID() . ' is empty, skipping provisioning');
				return null;
			}
			if (preg_match(self::LDAP_VALUE_REGEX, $value) !== 1) {
				$this->logger->warning('LDAP attribute ' . $attribute . ' of user ' . $user->getUID() . ' contains unsupported characters or is too long, skipping provisioning');
				return null;
			}
			$values['%LDAP:' . $attribute . '%'] = $value;
		}
		return $values;
	}

	/**
	 * @param array<string, string> $ldapValues
	 */
	private function updateAccount(IUser $user, MailAccount $account, Provisioning $config, array $ldapValues): MailAccount {
		// Set the ID to make sure it reflects when the account switches from one config to another
		$account->setProvisioningId($config->getId());

		$account->setEmail($config->buildEmail($user, $ldapValues));
		$account->setName($this->userManager->getDisplayName($user->getUID()));
		$account->setInboundUser($config->buildImapUser($user, $ldapValues));
		$account->setInboundHost($config->getImapHost());
		$account->setInboundPort($config->getImapPort());
		$account->setInboundSslMode($config->getImapSslMode());
		$account->setOutboundUser($config->buildSmtpUser($user, $ldapValues));
		$account->setOutboundHost($config->getSmtpHost());
		$account->setOutboundPort($config->getSmtpPort());
		$account->setOutboundSslMode($config->getSmtpSslMode());
		$account->setSaveSentCopy($config->getSaveSentCopy());
		$account->setSieveEnabled($config->getSieveEnabled());

		if ($config->getSieveEnabled()) {
			$account->setSieveUser($config->buildSieveUser($user, $ldapValues));
			$account->setSieveHost($config->getSieveHost());
			$account->setSievePort($config->getSievePort());
			$account->setSieveSslMode($config->getSieveSslMode());
		} else {
			$account->setSieveUser(null);
			$account->setSieveHost(null);
			$account->setSievePort(null);
			$account->setSieveSslMode(null);
		}

		return $account;
	}

	public function deprovision(Provisioning $provisioning): void {
		$this->mailAccountMapper->deleteProvisionedAccounts($provisioning->getId());
		$this->provisioningMapper->delete($provisioning);
		if ($this->cacheFactory->isAvailable()) {
			$cache = $this->cacheFactory->createDistributed(self::MAIL_PROVISIONINGS);
			$cache->clear();
		}
		$this->logProvisioningChange($provisioning, 'deleted with its provisioned accounts', Operation::ProvisioningConfigDeleted);
	}

	private function logProvisioningChange(Provisioning $provisioning, string $change, Operation $operation): void {
		$this->eventDispatcher->dispatchTyped(new CriticalActionPerformedEvent(
			'Mail provisioning configuration %s for domain "%s" was ' . $change,
			[
				'provisioningId' => $provisioning->getId(),
				'provisioningDomain' => $provisioning->getProvisioningDomain(),
			],
			false,
			$operation->value,
		));
	}

	/**
	 * @param Provisioning[] $provisionings
	 */
	public function updatePassword(IUser $user, ?string $password, array $provisionings): void {
		$provisioning = $this->findMatchingConfig($provisionings, $user);
		if ($provisioning === null) {
			return;
		}

		if ($provisioning->getMasterPasswordEnabled() === true && ($provisioning->getMasterPassword() ?? '') !== '') {
			$password = $provisioning->getMasterPassword();
			$this->logger->debug('Password set to master password for ' . $user->getUID());
		} elseif ($password === null || $password === '') {
			// The password is empty instead of null for a WebAuthn login
			$this->logger->debug('No password set for ' . $user->getUID());
			return;
		}

		try {
			$account = $this->mailAccountMapper->findProvisionedAccount($user);

			if ($this->decryptPassword($account, $account->getInboundPassword()) === $password
				&& $this->decryptPassword($account, $account->getOutboundPassword()) === $password) {
				$this->logger->debug('Password of provisioned account is up to date');
				return;
			}

			$account->setInboundPassword($this->crypto->encrypt($password));
			$account->setOutboundPassword($this->crypto->encrypt($password));
			$this->mailAccountMapper->update($account);

			$this->logger->debug('Provisioned account password updated');
		} catch (DoesNotExistException|MultipleObjectsReturnedException $e) {
			// Nothing to update
		}
	}

	/**
	 * @param Provisioning[] $provisionings
	 */
	private function findMatchingConfig(array $provisionings, IUser $user): ?Provisioning {
		foreach ($provisionings as $provisioning) {
			if ($provisioning->getProvisioningDomain() === Provisioning::WILDCARD) {
				return $provisioning;
			}

			$email = $user->getEMailAddress();
			if ($email === null) {
				continue;
			}
			$rfc822Address = new Horde_Mail_Rfc822_Address($email);
			if ($rfc822Address->matchDomain($provisioning->getProvisioningDomain())) {
				return $provisioning;
			}
		}

		return null;
	}
}
