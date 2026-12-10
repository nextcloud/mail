<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2017 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Mail\IMAP;

use Horde_Imap_Client;
use Horde_Imap_Client_Exception;
use Horde_Imap_Client_Mailbox;
use Horde_Imap_Client_Socket;
use OCA\Mail\Account;
use OCA\Mail\Exception\ServiceException;
use OCA\Mail\Folder;
use Psr\Log\LoggerInterface;
use function array_filter;
use function array_map;
use function in_array;
use function reset;
use function str_contains;
use function str_starts_with;
use function strlen;
use function strrpos;
use function substr;

/**
 * @psalm-type ImapMailboxListEntry = array{mailbox: Horde_Imap_Client_Mailbox, attributes: string[], delimiter: ?string}
 */
class FolderMapper {

	public function __construct(
		private LoggerInterface $logger,
	) {
	}
	/**
	 * This is a temporary workaround for when the sieve folder is a subfolder of
	 * INBOX. Once "#386 Subfolders and Dovecot" has been resolved, we can go back
	 * to just comparing to 'dovecot.sieve'.
	 */
	private const DOVECOT_SIEVE_FOLDERS = [
		'dovecot.sieve',
		'INBOX.dovecot.sieve'
	];

	/**
	 * @param Account $account
	 * @param Horde_Imap_Client_Socket $client
	 * @param string $pattern
	 *
	 * @return Folder[]
	 * @throws Horde_Imap_Client_Exception
	 */
	public function getFolders(Account $account, Horde_Imap_Client_Socket $client,
		string $pattern = '*'): array {
		$mailboxes = $client->listMailboxes($pattern, Horde_Imap_Client::MBOX_ALL_SUBSCRIBED, [
			'delimiter' => true,
			'attributes' => true,
			'special_use' => true,
		]);
		$ancestors = self::findAncestorNames($mailboxes);
		$toPersist = array_filter($mailboxes, static function (array $mailbox) use ($ancestors) {
			// This is a special folder that must not be shown
			if (self::isDovecotSieveFolder($mailbox)) {
				return false;
			}
			// Sub-mailboxes are shown below their parent, even one without a mailbox of its own, e.g. Dovecot's shared/user@example.com
			return !self::isNonExistent($mailbox) || isset($ancestors[$mailbox['mailbox']->utf8]);
		});
		return array_map(static function (array $mailbox) {
			$attributes = array_map('strtolower', $mailbox['attributes']);
			// \NonExistent implies \NoSelect, but Horde only infers it for LIST-EXTENDED. IMAP4rev2 (RFC 9051) servers send it in a plain LIST, too.
			if (self::isNonExistent($mailbox) && !in_array('\\noselect', $attributes, true)) {
				$attributes[] = '\\noselect';
			}
			return new Folder(
				$mailbox['mailbox'],
				$attributes,
				$mailbox['delimiter'],
				null,
			);
		}, $toPersist);
	}

	/**
	 * @param ImapMailboxListEntry[] $mailboxes
	 * @return array<string, true> the names of all levels above an existing mailbox
	 */
	private static function findAncestorNames(array $mailboxes): array {
		$ancestors = [];
		foreach ($mailboxes as $mailbox) {
			$delimiter = $mailbox['delimiter'];
			if ($delimiter === null || $delimiter === '' || self::isNonExistent($mailbox) || self::isDovecotSieveFolder($mailbox)) {
				continue;
			}
			$name = $mailbox['mailbox']->utf8;
			while (($position = strrpos($name, $delimiter)) !== false) {
				$name = substr($name, 0, $position);
				$ancestors[$name] = true;
			}
		}
		return $ancestors;
	}

	/**
	 * @param ImapMailboxListEntry $mailbox
	 */
	private static function isNonExistent(array $mailbox): bool {
		return in_array('\\nonexistent', array_map('strtolower', $mailbox['attributes']), true);
	}

	/**
	 * @param ImapMailboxListEntry $mailbox
	 */
	private static function isDovecotSieveFolder(array $mailbox): bool {
		return in_array($mailbox['mailbox']->utf8, self::DOVECOT_SIEVE_FOLDERS, true);
	}

	public function createFolder(Horde_Imap_Client_Socket $client, string $name, array $specialUse = []): Folder {
		$client->createMailbox($name, [
			'special_use' => $specialUse,
		]);

		$list = $client->listMailboxes($name, Horde_Imap_Client::MBOX_ALL_SUBSCRIBED, [
			'delimiter' => true,
			'attributes' => true,
			'special_use' => true,
			'status' => Horde_Imap_Client::STATUS_ALL,
		]);
		$mb = reset($list);

		if ($mb === null) {
			throw new ServiceException('Created mailbox does not exist');
		}

		return new Folder(
			$mb['mailbox'],
			$mb['attributes'],
			$mb['delimiter'],
			$mb['status'],
		);
	}

	/**
	 * @param Folder[] $folders
	 */
	public function fetchFolderAcls(array $folders,
		Horde_Imap_Client_Socket $client): void {
		$hasAcls = $client->capability->query('ACL');

		foreach ($folders as $folder) {
			$acls = null;
			if ($hasAcls && !in_array('\\noselect', array_map('strtolower', $folder->getAttributes()), true)) {
				try {
					$acls = (string)$client->getMyACLRights($folder->getMailbox());
				} catch (Horde_Imap_Client_Exception $e) {
					// FolderMapper::getFolders may return mailboxes that could not be accessed.
					$this->logger->debug('Unable to fetch acls for mailbox ' . $folder->getMailbox(), [
						'exception' => $e,
					]);
				}
			}
			$folder->setMyAcls($acls);
		}
	}

	public function getFolderStatus(Horde_Imap_Client_Socket $client, string $mailbox): ?MailboxStats {
		try {
			$status = $client->status($mailbox, Horde_Imap_Client::STATUS_MESSAGES | Horde_Imap_Client::STATUS_UNSEEN);
			if (isset($status['messages'], $status['unseen'])) {
				return new MailboxStats($status['messages'], $status['unseen']);
			}
		} catch (Horde_Imap_Client_Exception $e) {
			$this->logger->debug('Unable to fetch status for mailbox ' . $mailbox, [
				'exception' => $e,
			]);
		}
		return null;
	}

	/**
	 * @param Horde_Imap_Client_Socket $client
	 * @param string $oldName
	 * @param string $newName
	 *
	 * @throws Horde_Imap_Client_Exception
	 */
	public function renameFolder(Horde_Imap_Client_Socket $client,
		string $oldName,
		string $newName): void {
		$client->renameMailbox($oldName, $newName);
	}

	/**
	 * @param Folder[] $folders
	 * @param string|null $personalNamespace prefix of the personal namespace including the delimiter, e.g. "INBOX."
	 */
	public function detectFolderSpecialUse(array $folders, ?string $personalNamespace): void {
		foreach ($folders as $folder) {
			$this->detectSpecialUse($folder, $personalNamespace);
		}
	}

	/**
	 * Get the special use of the mailbox
	 *
	 * This method reads the attributes sent by the server
	 *
	 * @param Folder $folder
	 *
	 * @return void
	 */
	protected function detectSpecialUse(Folder $folder, ?string $personalNamespace): void {
		/*
		 * @todo: support multiple attributes on same folder
		 * "any given server or  message store may support
		 *  any combination of the attributes"
		 *  https://tools.ietf.org/html/rfc6154
		 */
		/* Convert attributes to lowercase, because gmail
		 * returns them as lowercase (eg. \trash and not \Trash)
		 */
		$specialUseAttributes = [
			strtolower(Horde_Imap_Client::SPECIALUSE_ALL),
			strtolower(Horde_Imap_Client::SPECIALUSE_ARCHIVE),
			strtolower(Horde_Imap_Client::SPECIALUSE_DRAFTS),
			strtolower(Horde_Imap_Client::SPECIALUSE_FLAGGED),
			strtolower(Horde_Imap_Client::SPECIALUSE_JUNK),
			strtolower(Horde_Imap_Client::SPECIALUSE_SENT),
			strtolower(Horde_Imap_Client::SPECIALUSE_TRASH)
		];

		$attributes = array_map(static fn ($n) => strtolower($n), $folder->getAttributes());

		foreach ($specialUseAttributes as $attr) {
			if (in_array($attr, $attributes)) {
				$folder->addSpecialUse(ltrim($attr, '\\'));
			}
		}

		// A level of the hierarchy that happens to be named "Archive" holds no messages
		if (empty($folder->getSpecialUse()) && !in_array('\\noselect', $attributes, true)) {
			$this->guessSpecialUse($folder, $personalNamespace);
		}
	}

	/**
	 * Assign a special use based on the name
	 *
	 * Only top-level mailboxes are considered; the personal namespace prefix is not counted as a level.
	 *
	 * @param Folder $folder
	 * @param string|null $personalNamespace
	 *
	 * @return void
	 */
	protected function guessSpecialUse(Folder $folder, ?string $personalNamespace): void {
		$specialFoldersDict = [
			'inbox' => ['inbox'],
			'sent' => ['sent', 'sent items', 'sent messages', 'sent-mail', 'sentmail'],
			'drafts' => ['draft', 'drafts'],
			'archive' => ['archive', 'archives'],
			'trash' => ['deleted messages', 'trash'],
			'junk' => ['junk', 'spam', 'bulk mail'],
		];

		$name = $folder->getMailbox();
		if ($personalNamespace !== null && str_starts_with($name, $personalNamespace)) {
			$name = substr($name, strlen($personalNamespace));
		}
		$delimiter = $folder->getDelimiter();
		if ($delimiter !== null && $delimiter !== '' && str_contains($name, $delimiter)) {
			return;
		}
		$lowercaseId = strtolower($name);

		foreach ($specialFoldersDict as $specialRole => $specialNames) {
			if (in_array($lowercaseId, $specialNames, true)) {
				$folder->addSpecialUse($specialRole);
			}
		}
	}

	/**
	 * @param Horde_Imap_Client_Socket $client
	 * @param string $folderId
	 * @throws ServiceException
	 */
	public function delete(Horde_Imap_Client_Socket $client, string $folderId): void {
		try {
			$client->deleteMailbox($folderId);
		} catch (Horde_Imap_Client_Exception $e) {
			throw new ServiceException('Could not delete mailbox: ' . $e->getMessage(), 0, $e);
		}
	}
}
