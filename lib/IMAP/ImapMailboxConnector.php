<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\IMAP;

use Horde_Imap_Client_Exception;
use OCA\Mail\Account;
use OCA\Mail\Contracts\IMailboxConnector;
use OCA\Mail\Db\Mailbox;
use OCA\Mail\Db\MailboxMapper;
use OCA\Mail\Exception\ServiceException;
use OCA\Mail\Protocol\ProtocolFactory;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\DB\Exception;
use Psr\Log\LoggerInterface;

class ImapMailboxConnector implements IMailboxConnector {
	public function __construct(
		private readonly ProtocolFactory $protocolFactory,
		private readonly MailboxSync $mailboxSync,
		private readonly FolderMapper $folderMapper,
		private readonly MailboxMapper $mailboxMapper,
		private readonly LoggerInterface $logger,
	) {
	}

	#[\Override]
	public function syncAll(Account $account, bool $force = false): void {
		$this->mailboxSync->sync($account, $this->logger, $force);
	}

	#[\Override]
	public function syncOne(Account $account, Mailbox $mailbox): void {
		if ($mailbox->getSelectable() === false) {
			return;
		}

		$client = $this->protocolFactory->imapClient($account);
		$this->mailboxSync->syncStats($client, $mailbox);
	}

	#[\Override]
	public function create(Account $account, string $name, array $specialUse = []): Mailbox {
		$client = $this->protocolFactory->imapClient($account);
		try {
			$folder = $this->folderMapper->createFolder($client, $name, $this->toImapSpecialUse($specialUse));
			$this->folderMapper->fetchFolderAcls([$folder], $client);
			$this->folderMapper->detectFolderSpecialUse([$folder], $account->getMailAccount()->getPersonalNamespace());
			$this->mailboxSync->sync($account, $this->logger, true, $client);
		} catch (Horde_Imap_Client_Exception $e) {
			throw new ServiceException(
				'Could not get mailbox status: ' . $e->getMessage(),
				$e->getCode(),
				$e,
			);
		}

		return $this->mailboxMapper->find($account, $name);
	}

	#[\Override]
	public function rename(Account $account, Mailbox $mailbox, string $newName): Mailbox {
		$client = $this->protocolFactory->imapClient($account);
		try {
			$this->folderMapper->renameFolder($client, $mailbox->getName(), $newName);
			$this->mailboxSync->sync($account, $this->logger, true, $client);
		} catch (Horde_Imap_Client_Exception $e) {
			throw new ServiceException(
				'Could not rename mailbox ' . $mailbox->getId() . ' on IMAP: ' . $e->getMessage(),
				$e->getCode(),
				$e,
			);
		}

		try {
			return $this->mailboxMapper->find($account, $newName);
		} catch (DoesNotExistException $e) {
			throw new ServiceException("The renamed mailbox $newName does not exist", 0, $e);
		}
	}

	#[\Override]
	public function delete(Account $account, Mailbox $mailbox): void {
		$client = $this->protocolFactory->imapClient($account);
		$this->folderMapper->delete($client, $mailbox->getName());

		$this->mailboxMapper->delete($mailbox);
		try {
			// The deleted mailbox may have been the last one below a level without a mailbox of its own
			$this->mailboxSync->sync($account, $this->logger, true, $client);
		} catch (ServiceException|Exception $e) {
			$this->logger->info('Could not sync the mailboxes of account ' . $account->getId() . ' after deleting a mailbox', [
				'exception' => $e,
			]);
		}
	}

	#[\Override]
	public function subscribe(Account $account, Mailbox $mailbox, bool $subscribed): Mailbox {
		$client = $this->protocolFactory->imapClient($account);
		try {
			$client->subscribeMailbox($mailbox->getName(), $subscribed);
			$this->mailboxSync->sync($account, $this->logger, true, $client);
		} catch (Horde_Imap_Client_Exception $e) {
			throw new ServiceException(
				'Could not set subscription status for mailbox ' . $mailbox->getId() . ' on IMAP: ' . $e->getMessage(),
				$e->getCode(),
				$e,
			);
		}

		return $this->mailboxMapper->find($account, $mailbox->getName());
	}

	/**
	 * @param string[] $specialUse special-use names such as Mailbox::SPECIAL_USE_DRAFTS
	 * @return string[] RFC 6154 mailbox attributes
	 */
	private function toImapSpecialUse(array $specialUse): array {
		$attributes = [];
		foreach ($specialUse as $use) {
			$attributes[] = '\\' . ucfirst(strtolower(ltrim($use, '\\')));
		}
		return $attributes;
	}
}
