<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Protocol;

use Horde_Imap_Client_Exception;
use Horde_Imap_Client_Socket;
use JmapClient\Client as JmapClient;
use OCA\Mail\Account;
use OCA\Mail\Contracts\IAutomationConnector;
use OCA\Mail\Contracts\IMailboxConnector;
use OCA\Mail\Contracts\IMessageConnector;
use OCA\Mail\Contracts\ITransmissionConnector;
use OCA\Mail\Db\MailAccount;
use OCA\Mail\Exception\ServiceException;
use OCA\Mail\IMAP\ImapAutomationConnector;
use OCA\Mail\IMAP\IMAPClientFactory;
use OCA\Mail\IMAP\ImapMailboxConnector;
use OCA\Mail\IMAP\ImapMessageConnector;
use OCA\Mail\IMAP\ImapTransmissionConnector;
use OCA\Mail\JMAP\Exception\JmapTransportException;
use OCA\Mail\JMAP\JmapAutomationConnector;
use OCA\Mail\JMAP\JmapClientFactory;
use OCA\Mail\JMAP\JmapMailboxConnector;
use OCA\Mail\JMAP\JmapMessageConnector;
use OCA\Mail\JMAP\JmapTransmissionConnector;
use Psr\Container\ContainerInterface;

class ProtocolFactory {

	/**
	 * Maps protocol => connector interface => class name
	 */
	private const CONNECTOR_MAP = [
		MailAccount::PROTOCOL_IMAP => [
			IMailboxConnector::class => ImapMailboxConnector::class,
			IMessageConnector::class => ImapMessageConnector::class,
			ITransmissionConnector::class => ImapTransmissionConnector::class,
			IAutomationConnector::class => ImapAutomationConnector::class,
		],
		MailAccount::PROTOCOL_JMAP => [
			IMailboxConnector::class => JmapMailboxConnector::class,
			IMessageConnector::class => JmapMessageConnector::class,
			ITransmissionConnector::class => JmapTransmissionConnector::class,
			IAutomationConnector::class => JmapAutomationConnector::class,
		],
	];

	public function __construct(
		private ContainerInterface $container,
		private IMAPClientFactory $imapClientFactory,
		private JmapClientFactory $jmapClientFactory,
		private ConnectionPool $connectionPool,
	) {
	}

	/**
	 * Get the account's shared IMAP client
	 *
	 * Callers must not log out; the connection is closed when the account is
	 * released or the process ends.
	 *
	 * @throws ServiceException
	 */
	public function imapClient(Account $account, bool $useCache = true): Horde_Imap_Client_Socket {
		$this->verifyProtocol($account, MailAccount::PROTOCOL_IMAP);
		return $this->connectionPool->imap($account, $useCache);
	}

	/**
	 * Get a new IMAP client that is not shared, the caller must log out
	 *
	 * @throws ServiceException
	 */
	public function newImapClient(Account $account): Horde_Imap_Client_Socket {
		$this->verifyProtocol($account, MailAccount::PROTOCOL_IMAP);
		return $this->imapClientFactory->getClient($account);
	}

	/**
	 * Get the account's shared JMAP client, which may already be connected
	 *
	 * @throws ServiceException
	 */
	public function jmapClient(Account $account): JmapClient {
		$this->verifyProtocol($account, MailAccount::PROTOCOL_JMAP);
		return $this->connectionPool->jmap($account);
	}

	public function releaseClients(Account $account): void {
		$this->connectionPool->release($account);
	}

	/**
	 * @throws ServiceException
	 * @throws Horde_Imap_Client_Exception
	 * @throws JmapTransportException
	 */
	public function testConnection(Account $account): void {
		$protocol = $account->getMailAccount()->getProtocol();

		if ($protocol === MailAccount::PROTOCOL_IMAP) {
			$client = $this->newImapClient($account);
			try {
				$client->login();
			} finally {
				$client->logout();
			}
			return;
		}

		if ($protocol === MailAccount::PROTOCOL_JMAP) {
			$this->jmapClientFactory->getClient($account)->connect();
			return;
		}

		throw new ServiceException("Unsupported protocol $protocol");
	}

	/**
	 * @throws ServiceException
	 */
	private function verifyProtocol(Account $account, string $expected): void {
		$actual = $account->getMailAccount()->getProtocol();
		if ($actual !== $expected) {
			throw new ServiceException("Expected protocol $expected but account uses $actual");
		}
	}

	/**
	 * @throws ServiceException
	 */
	public function mailboxConnector(Account $account): IMailboxConnector {
		return $this->resolveConnector($account, IMailboxConnector::class);
	}

	/**
	 * @throws ServiceException
	 */
	public function messageConnector(Account $account): IMessageConnector {
		return $this->resolveConnector($account, IMessageConnector::class);
	}

	/**
	 * @throws ServiceException
	 */
	public function transmissionConnector(Account $account): ITransmissionConnector {
		return $this->resolveConnector($account, ITransmissionConnector::class);
	}

	/**
	 * @throws ServiceException
	 */
	public function automationConnector(Account $account): IAutomationConnector {
		return $this->resolveConnector($account, IAutomationConnector::class);
	}

	/**
	 * @template T
	 * @param Account $account
	 * @param class-string<T> $interface
	 * @return T
	 * @throws ServiceException
	 */
	private function resolveConnector(Account $account, string $interface): mixed {
		$protocol = $account->getMailAccount()->getProtocol();
		/** @var array<string, array<class-string, class-string>> $map */
		$map = self::CONNECTOR_MAP;
		$class = $map[$protocol][$interface] ?? null;

		if ($class === null) {
			throw new ServiceException("No $interface implementation for protocol $protocol");
		}

		return $this->container->get($class);
	}
}
