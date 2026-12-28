<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\IMAP;

use ChristophWurst\Nextcloud\Testing\TestCase;
use Horde_Imap_Client;
use Horde_Imap_Client_Data_Capability_Imap;
use Horde_Imap_Client_Exception;
use Horde_Imap_Client_Mailbox;
use Horde_Imap_Client_Socket;
use OCA\Mail\Account;
use OCA\Mail\Db\Mailbox;
use OCA\Mail\Db\Message;
use OCA\Mail\Db\Tag;
use OCA\Mail\Exception\ServiceException;
use OCA\Mail\Folder;
use OCA\Mail\IMAP\FolderMapper;
use OCA\Mail\IMAP\ImapMessageConnector;
use OCA\Mail\IMAP\MessageMapper;
use OCA\Mail\Model\IMAPMessage;
use OCA\Mail\Protocol\ProtocolFactory;
use OCA\Mail\Service\Sync\ImapToDbSynchronizer;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;

/**
 * Every connector method that opens an IMAP client via ProtocolFactory::imapClient()
 * must log it out again even when the underlying operation fails, otherwise the
 * connection to the mail server is leaked (see moveMessages/deleteMessages/flagMessages/
 * tagMessages/isPermflagsEnabled).
 */
final class ImapMessageConnectorTest extends TestCase {
	private ProtocolFactory&MockObject $protocolFactory;
	private ImapToDbSynchronizer&MockObject $synchronizer;
	private FolderMapper&MockObject $imapMailboxMapper;
	private MessageMapper&MockObject $imapMessageMapper;
	private LoggerInterface&MockObject $logger;
	private ImapMessageConnector $connector;
	private Account&MockObject $account;
	private Horde_Imap_Client_Socket&MockObject $client;

	protected function setUp(): void {
		parent::setUp();

		$this->protocolFactory = $this->createMock(ProtocolFactory::class);
		$this->synchronizer = $this->createMock(ImapToDbSynchronizer::class);
		$this->imapMailboxMapper = $this->createMock(FolderMapper::class);
		$this->imapMessageMapper = $this->createMock(MessageMapper::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		$this->connector = new ImapMessageConnector(
			$this->protocolFactory,
			$this->synchronizer,
			$this->imapMailboxMapper,
			$this->imapMessageMapper,
			$this->logger,
		);

		$this->account = $this->createMock(Account::class);
		$this->client = $this->createMock(Horde_Imap_Client_Socket::class);
		$this->protocolFactory->method('imapClient')
			->with($this->account)
			->willReturn($this->client);
	}

	public static function bodyLoadingOptions(): \Iterator {
		yield 'without body' => [false];
		yield 'with body' => [true];
	}

	/** @dataProvider bodyLoadingOptions */
	public function testFetchMessagesEnablesPhishingCheck(bool $loadBody): void {
		$this->account->method('getUserId')->willReturn('user');
		$mailbox = new Mailbox();
		$mailbox->setName('INBOX');
		$message = new Message();
		$message->setUid(1);
		$otherMessage = new Message();
		$otherMessage->setUid(2);
		$fetchedMessages = [
			$this->createStub(IMAPMessage::class),
			$this->createStub(IMAPMessage::class),
		];
		$this->imapMessageMapper->expects(self::once())
			->method('findByIds')
			->with($this->client, 'INBOX', [1, 2], 'user', $loadBody, true)
			->willReturn($fetchedMessages);
		$this->client->expects(self::never())->method('logout');

		$result = $this->connector->fetchMessages($this->account, $mailbox, $loadBody, $message, $otherMessage);

		self::assertSame($fetchedMessages, $result);
	}

	public function testMoveMessagesKeepsSharedClientWhenMapperThrows(): void {
		$sourceMailbox = new Mailbox();
		$sourceMailbox->setName('INBOX');
		$targetMailbox = new Mailbox();
		$targetMailbox->setName('Archive');
		$message = new Message();
		$message->setUid(1);

		$this->imapMessageMapper->method('move')
			->willThrowException(new ServiceException('could not move'));
		$this->client->expects(self::never())
			->method('logout');

		$this->expectException(ServiceException::class);

		$this->connector->moveMessages($this->account, $targetMailbox, $sourceMailbox, $message);
	}

	public function testDeleteMessagesKeepsSharedClientWhenMapperThrows(): void {
		$mailbox = new Mailbox();
		$mailbox->setName('INBOX');
		$message = new Message();
		$message->setUid(1);

		$this->imapMessageMapper->method('expunge')
			->willThrowException(new ServiceException('could not expunge'));
		$this->client->expects(self::never())
			->method('logout');

		$this->expectException(ServiceException::class);

		$this->connector->deleteMessages($this->account, $mailbox, $message);
	}

	public function testMoveMessagesMovesAllMessagesInOneCommand(): void {
		$sourceMailbox = new Mailbox();
		$sourceMailbox->setName('INBOX');
		$targetMailbox = new Mailbox();
		$targetMailbox->setId(5);
		$targetMailbox->setName('Archive');
		$message1 = new Message();
		$message1->setUid(1);
		$message2 = new Message();
		$message2->setUid(2);
		$this->imapMessageMapper->expects(self::once())
			->method('move')
			->with($this->client, 'INBOX', [1, 2], 'Archive')
			->willReturn([1 => 101, 2 => 102]);

		$result = $this->connector->moveMessages($this->account, $targetMailbox, $sourceMailbox, $message1, $message2);

		self::assertSame([$message1, $message2], $result);
		self::assertSame(101, $message1->getUid());
		self::assertSame(102, $message2->getUid());
		self::assertSame(5, $message1->getMailboxId());
		self::assertSame(5, $message2->getMailboxId());
	}

	public function testMoveMessagesSkipsMessagesWithoutNewUid(): void {
		$sourceMailbox = new Mailbox();
		$sourceMailbox->setName('INBOX');
		$targetMailbox = new Mailbox();
		$targetMailbox->setId(5);
		$targetMailbox->setName('Archive');
		$message1 = new Message();
		$message1->setUid(1);
		$message2 = new Message();
		$message2->setUid(2);
		$this->imapMessageMapper->method('move')
			->willReturn([1 => 101]);
		$this->logger->expects(self::once())
			->method('debug');

		$result = $this->connector->moveMessages($this->account, $targetMailbox, $sourceMailbox, $message1, $message2);

		self::assertSame([$message1], $result);
		self::assertSame(2, $message2->getUid());
	}

	public function testDeleteMessagesExpungesAllMessagesInOneCommand(): void {
		$mailbox = new Mailbox();
		$mailbox->setName('Trash');
		$message1 = new Message();
		$message1->setUid(1);
		$message2 = new Message();
		$message2->setUid(2);
		$this->imapMessageMapper->expects(self::once())
			->method('expunge')
			->with($this->client, 'Trash', [1, 2]);

		$result = $this->connector->deleteMessages($this->account, $mailbox, $message1, $message2);

		self::assertSame([$message1, $message2], $result);
	}

	public function testFlagMessagesKeepsSharedClientWhenMapperThrows(): void {
		$mailbox = new Mailbox();
		$mailbox->setName('INBOX');
		$message = new Message();
		$message->setUid(1);

		$this->imapMessageMapper->method('addFlag')
			->willThrowException(new Horde_Imap_Client_Exception('store failed'));
		$this->client->expects(self::never())
			->method('logout');

		$this->expectException(ServiceException::class);

		$this->connector->flagMessages($this->account, $mailbox, 'seen', true, $message);
	}

	public function testFlagMessagesKeepsTheFlagWhenTheServerRejectsIt(): void {
		$mailbox = new Mailbox();
		$mailbox->setName('INBOX');
		$message = new Message();
		$message->setUid(1);
		$message->setFlagSeen(false);
		$this->imapMessageMapper->method('addFlag')
			->willThrowException(new Horde_Imap_Client_Exception('store rejected'));

		try {
			$this->connector->flagMessages($this->account, $mailbox, 'seen', true, $message);
			self::fail('A rejected flag change should cause an exception');
		} catch (ServiceException) {
		}

		self::assertFalse($message->getFlagSeen());
	}

	public function testTagMessagesKeepsTheTagsWhenTheServerRejectsThem(): void {
		$mailbox = new Mailbox();
		$mailbox->setName('INBOX');
		$tag = new Tag();
		$tag->setDisplayName('Important');
		$tag->setImapLabel('$important');
		$message = new Message();
		$message->setUid(1);
		$message->setTags([]);
		$this->client->method('status')
			->willReturn(['permflags' => ['\\*']]);
		$this->imapMessageMapper->method('addFlag')
			->willThrowException(new Horde_Imap_Client_Exception('store rejected'));

		try {
			$this->connector->tagMessages($this->account, $mailbox, $tag, true, $message);
			self::fail('A rejected keyword change should cause an exception');
		} catch (ServiceException) {
		}

		self::assertSame([], $message->getTags());
	}

	public function testMarkFolderReadUsesTheClientWithoutCache(): void {
		$protocolFactory = $this->createMock(ProtocolFactory::class);
		$connector = new ImapMessageConnector(
			$protocolFactory,
			$this->synchronizer,
			$this->imapMailboxMapper,
			$this->imapMessageMapper,
			$this->logger,
		);
		$mailbox = new Mailbox();
		$mailbox->setName('INBOX');
		$protocolFactory->expects(self::once())
			->method('imapClient')
			->with($this->account, false)
			->willReturn($this->client);
		$this->imapMessageMapper->expects(self::once())
			->method('markAllRead')
			->with($this->client, 'INBOX');

		$connector->markFolderRead($this->account, $mailbox);
	}

	public function testMarkFolderReadKeepsSharedClientWhenMapperThrows(): void {
		$mailbox = new Mailbox();
		$mailbox->setName('INBOX');
		$this->imapMessageMapper->method('markAllRead')
			->willThrowException(new Horde_Imap_Client_Exception('store failed'));
		$this->client->expects(self::never())
			->method('logout');

		$this->expectException(ServiceException::class);

		$this->connector->markFolderRead($this->account, $mailbox);
	}

	public function testTagMessagesKeepsSharedClientWhenPermflagsCheckThrows(): void {
		$mailbox = new Mailbox();
		$mailbox->setName('INBOX');
		$tag = new Tag();
		$tag->setDisplayName('Important');
		$tag->setImapLabel('$important');
		$message = new Message();
		$message->setUid(1);

		$this->client->method('status')
			->willThrowException(new Horde_Imap_Client_Exception('status failed'));
		$this->client->expects(self::never())
			->method('logout');

		$this->expectException(ServiceException::class);

		$this->connector->tagMessages($this->account, $mailbox, $tag, true, $message);
	}

	public function testTagMessagesKeepsSharedClientWhenPermflagsNotSupported(): void {
		$mailbox = new Mailbox();
		$mailbox->setName('INBOX');
		$tag = new Tag();
		$tag->setDisplayName('Important');
		$tag->setImapLabel('$important');
		$message = new Message();
		$message->setUid(1);

		$this->client->method('status')
			->willReturn(['permflags' => []]);
		$this->client->expects(self::never())
			->method('logout');

		$result = $this->connector->tagMessages($this->account, $mailbox, $tag, true, $message);

		self::assertSame([], $result);
	}

	public function testIsPermflagsEnabledKeepsSharedClientWhenStatusThrows(): void {
		$mailbox = new Mailbox();
		$mailbox->setName('INBOX');

		$this->client->method('status')
			->willThrowException(new Horde_Imap_Client_Exception('status failed'));
		$this->client->expects(self::never())
			->method('logout');

		$this->expectException(ServiceException::class);

		$this->connector->isPermflagsEnabled($this->account, $mailbox);
	}

	public function testIsPermflagsEnabledKeepsSharedClientOnSuccess(): void {
		$mailbox = new Mailbox();
		$mailbox->setName('INBOX');

		$this->client->method('status')
			->willReturn(['permflags' => ['\\*']]);
		$this->client->expects(self::never())
			->method('logout');

		$result = $this->connector->isPermflagsEnabled($this->account, $mailbox);

		self::assertTrue($result);
	}

	public static function qresyncProvider(): \Iterator {
		yield 'with QRESYNC' => [true];
		yield 'without QRESYNC' => [false];
	}

	/** @dataProvider qresyncProvider */
	public function testSyncIsOnlyCompleteWithQresync(bool $qresync): void {
		$capability = $this->createStub(Horde_Imap_Client_Data_Capability_Imap::class);
		$capability->method('isEnabled')->willReturnMap([['QRESYNC', $qresync]]);
		$this->client->expects(self::atLeastOnce())
			->method('__get')
			->willReturnMap([['capability', $capability]]);

		$result = $this->connector->syncMailbox($this->account, new Mailbox(), $this->logger, Horde_Imap_Client::SYNC_ALL, [1, 2]);

		self::assertSame($qresync, $result->complete);
	}

	public function testGetQuotaSkipsNoSelectFolders(): void {
		$this->imapMailboxMapper->method('getFolders')
			->with($this->account, $this->client)
			->willReturn([
				new Folder(new Horde_Imap_Client_Mailbox('INBOX'), [], '/', null),
				new Folder(new Horde_Imap_Client_Mailbox('Shared Folders'), ['\\Noselect'], '/', null),
			]);
		$this->client->expects(self::once())
			->method('getQuotaRoot')
			->with('INBOX')
			->willReturn(['' => ['storage' => ['usage' => 1, 'limit' => 2]]]);
		$this->client->expects(self::never())
			->method('logout');

		$quota = $this->connector->getQuota($this->account);
		$this->assertInstanceOf(\OCA\Mail\Service\Quota::class, $quota);

		self::assertSame(1024, $quota->getUsage());
		self::assertSame(2048, $quota->getLimit());
	}
}
