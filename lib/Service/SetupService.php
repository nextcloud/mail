<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2017 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Service;

use Horde_Imap_Client_Exception;
use Horde_Mail_Exception;
use Horde_Mail_Transport_Smtphorde;
use InvalidArgumentException;
use JmapClient\Exceptions\RequestException;
use JmapClient\Exceptions\TransportException;
use OCA\Mail\Account;
use OCA\Mail\AuditLog\Operation;
use OCA\Mail\Db\MailAccount;
use OCA\Mail\Db\TagMapper;
use OCA\Mail\Exception\CouldNotConnectException;
use OCA\Mail\Exception\DuplicateEmailAddress;
use OCA\Mail\Exception\ServiceException;
use OCA\Mail\JMAP\Exception\JmapTransportException;
use OCA\Mail\Protocol\ProtocolFactory;
use OCA\Mail\SMTP\SmtpClientFactory;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\Log\Audit\CriticalActionPerformedEvent;
use OCP\Security\ICrypto;
use Psr\Log\LoggerInterface;
use function in_array;

class SetupService {
	/** @var ICrypto */
	private $crypto;

	public function __construct(
		private AccountService $accountService,
		ICrypto $crypto,
		private SmtpClientFactory $smtpClientFactory,
		private ProtocolFactory $protocolFactory,
		private LoggerInterface $logger,
		private TagMapper $tagMapper,
		private IEventDispatcher $eventDispatcher,
	) {
		$this->crypto = $crypto;
	}

	/**
	 * @throws CouldNotConnectException
	 * @throws ServiceException
	 *
	 * @return Account
	 */
	public function createNewImapAccount(string $accountName,
		string $emailAddress,
		string $imapHost,
		int $imapPort,
		string $imapSslMode,
		string $imapUser,
		?string $imapPassword,
		string $smtpHost,
		int $smtpPort,
		string $smtpSslMode,
		string $smtpUser,
		?string $smtpPassword,
		string $uid,
		string $authMethod,
		?int $accountId = null,
		?bool $classificationEnabled = null): Account {
		$this->logger->info('Setting up manually configured account');

		$existing = $this->accountService->findByUserIdAndAddress($uid, $emailAddress);
		foreach ($existing as $exists) {
			if ($exists->getId() != $accountId) {
				throw new DuplicateEmailAddress('Account already exists: ' . $emailAddress);
			}
		}

		$newAccount = new MailAccount([
			'accountId' => $accountId,
			'accountName' => $accountName,
			'emailAddress' => $emailAddress,
			'imapHost' => $imapHost,
			'imapPort' => $imapPort,
			'imapSslMode' => $imapSslMode,
			'imapUser' => $imapUser,
			'smtpHost' => $smtpHost,
			'smtpPort' => $smtpPort,
			'smtpSslMode' => $smtpSslMode,
			'smtpUser' => $smtpUser,
			'classificationEnabled' => $classificationEnabled,
		]);
		$newAccount->setUserId($uid);

		if (!in_array($authMethod, ['password', 'xoauth2'], true)) {
			throw new InvalidArgumentException('Invalid auth method ' . $authMethod);
		}
		$newAccount->setAuthMethod($authMethod);

		if ($authMethod === 'password') {
			if ($imapPassword !== null) {
				$newAccount->setInboundPassword($this->crypto->encrypt($imapPassword));
			}
			if ($smtpPassword !== null) {
				$newAccount->setOutboundPassword($this->crypto->encrypt($smtpPassword));
			}

			if ($imapPassword !== null && $smtpPassword !== null) {
				$account = new Account($newAccount);
				$this->logger->debug('Connecting to account {account}', ['account' => $newAccount->getEmail()]);
				$this->testConnectivity($account);
			}
		}

		$this->accountService->save($newAccount);
		$this->logger->debug("account created {$newAccount->getId()}");
		$this->eventDispatcher->dispatchTyped(new CriticalActionPerformedEvent(
			$accountId === null ? 'Mail account %s of "%s" was created' : 'Mail account %s of "%s" was updated',
			[
				'accountId' => $newAccount->getId(),
				'owner' => $uid,
				'emailAddress' => $emailAddress,
				'imapHost' => $imapHost,
				'smtpHost' => $smtpHost,
				'authMethod' => $authMethod,
			],
			false,
			($accountId === null ? Operation::AccountCreated : Operation::AccountUpdated)->value,
		));

		$this->tagMapper->createDefaultTags($newAccount);

		return $this->accountService->findById($newAccount->getId());
	}

	/**
	 * @throws CouldNotConnectException
	 * @throws DuplicateEmailAddress
	 * @throws ServiceException
	 */
	public function createNewJmapAccount(string $accountName,
		string $emailAddress,
		string $host,
		int $port,
		string $sslMode,
		string $user,
		?string $password,
		?string $path,
		string $uid,
		?int $accountId = null,
		?bool $classificationEnabled = null): Account {
		$this->logger->info('Setting up manually configured JMAP account');

		foreach ($this->accountService->findByUserIdAndAddress($uid, $emailAddress) as $existing) {
			if ($existing->getId() !== $accountId) {
				throw new DuplicateEmailAddress('Account already exists: ' . $emailAddress);
			}
		}

		$newAccount = new MailAccount([
			'accountId' => $accountId,
			'accountName' => $accountName,
			'emailAddress' => $emailAddress,
			'imapHost' => $host,
			'imapPort' => $port,
			'imapSslMode' => $sslMode,
			'imapUser' => $user,
		]);
		$newAccount->setUserId($uid);
		$newAccount->setProtocol(MailAccount::PROTOCOL_JMAP);
		$newAccount->setAuthMethod('password');
		$newAccount->setPath($path);
		if ($classificationEnabled !== null) {
			$newAccount->setClassificationEnabled($classificationEnabled);
		}

		if ($password !== null) {
			$newAccount->setInboundPassword($this->crypto->encrypt($password));
			$this->logger->debug('Connecting to account {account}', ['account' => $newAccount->getEmail()]);
			try {
				$this->protocolFactory->testConnection(new Account($newAccount));
			} catch (RequestException|TransportException|JmapTransportException $e) {
				throw new CouldNotConnectException($e, 'JMAP', $host, $port);
			}
		}

		$this->accountService->save($newAccount);
		$this->logger->debug("account created {$newAccount->getId()}");

		$this->tagMapper->createDefaultTags($newAccount);

		return $this->accountService->findById($newAccount->getId());
	}

	/**
	 * @param Account $account
	 * @throws CouldNotConnectException
	 */
	protected function testConnectivity(Account $account): void {
		$mailAccount = $account->getMailAccount();

		$imapClient = $this->protocolFactory->newImapClient($account);
		try {
			$imapClient->login();
		} catch (Horde_Imap_Client_Exception $e) {
			throw new CouldNotConnectException($e, 'IMAP', $mailAccount->getInboundHost(), $mailAccount->getInboundPort());
		} finally {
			$imapClient->logout();
		}

		$transport = $this->smtpClientFactory->create($account);
		if ($transport instanceof Horde_Mail_Transport_Smtphorde) {
			try {
				$transport->getSMTPObject();
			} catch (Horde_Mail_Exception $e) {
				throw new CouldNotConnectException($e, 'SMTP', $mailAccount->getOutboundHost(), $mailAccount->getOutboundPort());
			}
		}
	}
}
