<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2020 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Mail\Tests\Integration;

use Horde_Imap_Client;
use Horde_Imap_Client_Socket;
use OCA\Mail\Account;
use OCA\Mail\AuditLog\AuditLogger;
use OCA\Mail\Controller\MailboxesController;
use OCA\Mail\Db\MailboxMapper;
use OCA\Mail\Db\Message;
use OCA\Mail\Db\MessageMapper as DbMessageMapper;
use OCA\Mail\Service\AccountService;
use OCA\Mail\Service\DelegationService;
use OCA\Mail\Service\MailManager;
use OCA\Mail\Service\Sync\ImapToDbSynchronizer;
use OCA\Mail\Service\Sync\SyncService;
use OCA\Mail\Tests\Integration\Framework\ImapTest;
use OCA\Mail\Tests\Integration\Framework\ImapTestAccount;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IConfig;
use OCP\IRequest;
use OCP\Server;
use Psr\Log\LoggerInterface;

final class MailboxSynchronizationTest extends TestCase {
	use ImapTest,
		ImapTestAccount;

	/** @var MailboxesController */
	private $foldersController;

	/** @var \OCA\Mail\Db\MailAccount */
	private $account;

	/** @var Horde_Imap_Client_Socket $client */
	private $client;

	protected function setUp(): void {
		parent::setUp();

		$this->foldersController = new MailboxesController(
			'mail',
			Server::get(IRequest::class),
			Server::get(AccountService::class),
			$this->getTestAccountUserId(),
			Server::get(MailManager::class),
			Server::get(SyncService::class),
			Server::get(IConfig::class),
			Server::get(ITimeFactory::class),
			Server::get(DelegationService::class),
			Server::get(AuditLogger::class),
			Server::get(MailboxMapper::class),
			Server::get(LoggerInterface::class),
		);

		$this->account = $this->createTestAccount('user12345');
		$this->client = $this->getClient($this->account);
	}

	public function tearDown(): void {
		parent::tearDown();
		$this->client->logout();
	}

	public function testSyncEmptyMailbox(): void {
		/** @var MailManager $mailManager */
		$mailManager = Server::get(MailManager::class);
		$mailBoxes = $mailManager->getMailboxes(new Account($this->account));
		$inbox = null;
		foreach ($mailBoxes as $mailBox) {
			if ($mailBox->getName() === 'INBOX') {
				$inbox = $mailBox;
				break;
			}
		}
		/** @var SyncService $syncService */
		$syncService = Server::get(SyncService::class);
		$syncService->syncMailbox(
			new Account($this->account),
			$inbox,
			Horde_Imap_Client::SYNC_NEWMSGSUIDS | Horde_Imap_Client::SYNC_FLAGSUIDS | Horde_Imap_Client::SYNC_VANISHEDUIDS,
			false,
			null,
			[]
		);

		$jsonResponse = $this->foldersController->sync(
			$inbox->getId(),
			[],
			null
		);

		$data = $jsonResponse->getData()->jsonSerialize();

		self::assertArrayHasKey('newMessages', $data);
		self::assertArrayHasKey('changedMessages', $data);
		self::assertArrayHasKey('vanishedMessages', $data);
		self::assertEmpty($data['newMessages']);
		self::assertEmpty($data['changedMessages']);
		self::assertEmpty($data['vanishedMessages']);
	}

	public function testSyncNewMessage(): void {
		/** @var SyncService $syncService */
		$syncService = Server::get(SyncService::class);
		/** @var MailManager $mailManager */
		$mailManager = Server::get(MailManager::class);
		$mailBoxes = $mailManager->getMailboxes(new Account($this->account));
		$inbox = null;
		foreach ($mailBoxes as $mailBox) {
			if ($mailBox->getName() === 'INBOX') {
				$inbox = $mailBox;
				break;
			}
		}
		$syncService->syncMailbox(
			new Account($this->account),
			$inbox,
			Horde_Imap_Client::SYNC_NEWMSGSUIDS | Horde_Imap_Client::SYNC_FLAGSUIDS | Horde_Imap_Client::SYNC_VANISHEDUIDS,
			false,
			null,
			[]
		);
		// Second, put a new message into the mailbox
		$message = $this->getMessageBuilder()
			->from('ralph@buffington@domain.tld')
			->to('user@domain.tld')
			->finish();
		$newUid = $this->saveMessage($inbox->getName(), $message, $this->account);

		$jsonResponse = $this->foldersController->sync(
			$inbox->getId(),
			[],
			null
		);

		$syncJson = $jsonResponse->getData()->jsonSerialize();

		self::assertCount(1, $syncJson['newMessages']);
		self::assertEquals($newUid, $syncJson['newMessages'][0]->getUid());
		self::assertCount(0, $syncJson['changedMessages']);
		self::assertCount(0, $syncJson['vanishedMessages']);
	}

	public function testSyncChangedMessage(): void {
		/** @var SyncService $syncService */
		$syncService = Server::get(SyncService::class);
		$mailbox = 'INBOX';
		$message = $this->getMessageBuilder()
			->from('ralph@buffington@domain.tld')
			->to('user@domain.tld')
			->finish();
		$uid = $this->saveMessage($mailbox, $message, $this->account);
		$unchangedUid = $this->saveMessage($mailbox, $message, $this->account);
		/** @var MailManager $mailManager */
		$mailManager = Server::get(MailManager::class);
		$mailBoxes = $mailManager->getMailboxes(new Account($this->account));
		$inbox = null;
		foreach ($mailBoxes as $mailBox) {
			if ($mailBox->getName() === 'INBOX') {
				$inbox = $mailBox;
				break;
			}
		}
		$syncService->syncMailbox(
			new Account($this->account),
			$inbox,
			Horde_Imap_Client::SYNC_NEWMSGSUIDS | Horde_Imap_Client::SYNC_FLAGSUIDS | Horde_Imap_Client::SYNC_VANISHEDUIDS,
			false,
			null,
			[]
		);
		$id = $mailManager->getMessageIdForUid($inbox, $uid);
		$knownIds = [$id, $mailManager->getMessageIdForUid($inbox, $unchangedUid)];
		$syncedAt = $this->foldersController->sync($inbox->getId(), $knownIds)->getData()->jsonSerialize()['syncedAt'];
		$this->flagMessage($mailbox, $uid, $this->account);

		$jsonResponse = $this->foldersController->sync($inbox->getId(), $knownIds, changedSince: $syncedAt);
		$syncJson = $jsonResponse->getData()->jsonSerialize();

		self::assertCount(0, $syncJson['newMessages']);
		self::assertSame([$id], array_map(static fn (Message $message): int => $message->getId(), $syncJson['changedMessages']));
		self::assertCount(0, $syncJson['vanishedMessages']);
	}

	public function testSyncVanishedMessage(): void {
		$mailbox = 'INBOX';
		$message = $this->getMessageBuilder()
			->from('ralph@buffington@domain.tld')
			->to('user@domain.tld')
			->finish();
		$uid = $this->saveMessage($mailbox, $message, $this->account);
		/** @var MailManager $mailManager */
		$mailManager = Server::get(MailManager::class);
		$mailBoxes = $mailManager->getMailboxes(new Account($this->account));
		$inbox = null;
		foreach ($mailBoxes as $mailBox) {
			if ($mailBox->getName() === 'INBOX') {
				$inbox = $mailBox;
				break;
			}
		}
		/** @var SyncService $syncService */
		$syncService = Server::get(SyncService::class);
		$syncService->syncMailbox(
			new Account($this->account),
			$inbox,
			Horde_Imap_Client::SYNC_NEWMSGSUIDS | Horde_Imap_Client::SYNC_FLAGSUIDS | Horde_Imap_Client::SYNC_VANISHEDUIDS,
			false,
			null,
			[]
		);
		$this->deleteMessage($mailbox, $uid, $this->account);

		$jsonResponse = $this->foldersController->sync(
			$inbox->getId(),
			[
				$uid // This will only work if UID and database ID are equal (1 on a clean setup), otherwise this fails
			],
			null);
		$syncJson = $jsonResponse->getData()->jsonSerialize();

		self::assertCount(0, $syncJson['newMessages']);
		// TODO: deleted messages are flagged as changed? could be a testing-only issue
		// self::assertCount(0, $syncJson['changedMessages']);
		//		self::assertCount(1, $syncJson['vanishedMessages'], 'Message does not show as vanished, possibly because UID and ID are mixed up above.');
	}

	public function testUnsolicitedVanishedMessage(): void {
		$mailbox = 'INBOX';
		$message = $this->getMessageBuilder()
			->from('ralph@buffington@domain.tld')
			->to('user@domain.tld')
			->subject('Msg 1')
			->finish();
		$uid1 = $this->saveMessage($mailbox, $message, $this->account);
		$message = $this->getMessageBuilder()
			->from('ralph@buffington@domain.tld')
			->to('user@domain.tld')
			->subject('Msg 2')
			->finish();
		$uid2 = $this->saveMessage($mailbox, $message, $this->account);
		/** @var MailManager $mailManager */
		$mailManager = Server::get(MailManager::class);
		$mailBoxes = $mailManager->getMailboxes(new Account($this->account));
		$inbox = null;
		foreach ($mailBoxes as $mailBox) {
			if ($mailBox->getName() === 'INBOX') {
				$inbox = $mailBox;
				break;
			}
		}
		/** @var SyncService $syncService */
		$syncService = Server::get(SyncService::class);
		$syncService->syncMailbox(
			new Account($this->account),
			$inbox,
			Horde_Imap_Client::SYNC_NEWMSGSUIDS | Horde_Imap_Client::SYNC_FLAGSUIDS | Horde_Imap_Client::SYNC_VANISHEDUIDS,
			false,
			null,
			[]
		);

		// Trigger partial sync to warm the cache.
		$synchronizer = Server::get(ImapToDbSynchronizer::class);
		$synchronizer->syncAccount(
			new Account($this->account),
			Server::get(LoggerInterface::class),
		);

		// Assert that there are 2 messages and nothing changes when deleting a message externally
		$dbMessageMapper = Server::get(DbMessageMapper::class);
		self::assertCount(2, $dbMessageMapper->findAllUids($inbox));
		$this->deleteMessagesExternally($mailbox, [$uid1]);
		self::assertCount(2, $dbMessageMapper->findAllUids($inbox));

		// Receive unsolicited vanished uid
		$message = $dbMessageMapper->findByUids($inbox, [$uid2])[0];
		$mailManager->getSource(
			new Account($this->account),
			$inbox,
			$message,
		);

		// Assert that the unsolicited change was synced to the db
		self::assertCount(1, $dbMessageMapper->findAllUids($inbox));
	}

	public function testMarkAllAsReadUpdatesTheUnreadCountOfAnUncachedMailbox(): void {
		$message = $this->getMessageBuilder()
			->from('ralph@buffington@domain.tld')
			->to('user@domain.tld')
			->finish();
		$this->saveMessage('INBOX', $message, $this->account);
		/** @var MailManager $mailManager */
		$mailManager = Server::get(MailManager::class);
		$inbox = null;
		foreach ($mailManager->getMailboxes(new Account($this->account)) as $mailbox) {
			if ($mailbox->getName() === 'INBOX') {
				$inbox = $mailbox;
				break;
			}
		}
		self::assertNotNull($inbox);
		self::assertFalse($inbox->isCached());
		/** @var MailboxMapper $mailboxMapper */
		$mailboxMapper = Server::get(MailboxMapper::class);
		$inbox->setUnseen(1);
		$mailboxMapper->update($inbox);

		$this->foldersController->markAllAsRead($inbox->getId());

		self::assertSame(0, $mailboxMapper->findById($inbox->getId())->getUnseen());
	}
}
