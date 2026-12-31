<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2019 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\IMAP;

use ChristophWurst\Nextcloud\Testing\TestCase;
use Horde_Imap_Client_Data_Namespace;
use Horde_Imap_Client_Exception;
use Horde_Imap_Client_Namespace_List;
use Horde_Imap_Client_Socket;
use OCA\Mail\Account;
use OCA\Mail\Db\MailAccount;
use OCA\Mail\Db\MailAccountMapper;
use OCA\Mail\Db\Mailbox;
use OCA\Mail\Db\MailboxMapper;
use OCA\Mail\Events\MailboxesSynchronizedEvent;
use OCA\Mail\Exception\CouldNotConnectException;
use OCA\Mail\Folder;
use OCA\Mail\IMAP\FolderMapper;
use OCA\Mail\IMAP\MailboxStats;
use OCA\Mail\IMAP\MailboxSync;
use OCA\Mail\Protocol\ProtocolFactory;
use OCA\Mail\Service\Sync\RecentSync;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\NullLogger;

final class MailboxSyncTest extends TestCase {
	private MailboxMapper&MockObject $mailboxMapper;

	private FolderMapper&MockObject $folderMapper;

	private MailAccountMapper&MockObject $mailAccountMapper;

	private ProtocolFactory&MockObject $protocolFactory;

	private ITimeFactory&MockObject $timeFactory;

	/** @var MailboxSync */
	private $sync;

	private IEventDispatcher&MockObject $dispatcher;
	private IDBConnection&MockObject $dbConnection;
	private RecentSync&MockObject $recentSync;

	protected function setUp(): void {
		parent::setUp();

		$this->mailboxMapper = $this->createMock(MailboxMapper::class);
		$this->folderMapper = $this->createMock(FolderMapper::class);
		$this->mailAccountMapper = $this->createMock(MailAccountMapper::class);
		$this->protocolFactory = $this->createMock(ProtocolFactory::class);
		$this->timeFactory = $this->createMock(ITimeFactory::class);
		$this->dispatcher = $this->createMock(IEventDispatcher::class);
		$this->dbConnection = $this->createMock(IDBConnection::class);
		$this->recentSync = $this->createMock(RecentSync::class);

		$this->sync = new MailboxSync(
			$this->mailboxMapper,
			$this->folderMapper,
			$this->mailAccountMapper,
			$this->protocolFactory,
			$this->timeFactory,
			$this->dispatcher,
			$this->dbConnection,
			$this->recentSync,
		);
	}

	public function testSyncSkipped(): void {
		$account = $this->createMock(Account::class);
		$mailAccount = new MailAccount();
		$mailAccount->setLastMailboxSync(100000 - 100);
		$account->method('getMailAccount')->willReturn($mailAccount);
		$this->timeFactory->method('getTime')->willReturn(100000);
		$this->protocolFactory->expects($this->never())
			->method('imapClient');
		$this->dispatcher->expects($this->never())->method('dispatchTyped');

		$this->sync->sync($account, new NullLogger());
	}

	public function testSync(): void {
		$account = $this->createMock(Account::class);
		$mailAccount = new MailAccount();
		$mailAccount->setLastMailboxSync(0);
		$account->method('getMailAccount')->willReturn($mailAccount);
		$this->timeFactory->method('getTime')->willReturn(100000);
		$client = $this->createMock(Horde_Imap_Client_Socket::class);
		$this->protocolFactory->expects($this->once())
			->method('imapClient')
			->with($account)
			->willReturn($client);
		$client->expects($this->once())
			->method('getNamespaces')
			->willThrowException(new Horde_Imap_Client_Exception('', 0));
		$folders = [
			$this->createMock(Folder::class),
			$this->createMock(Folder::class),
			$this->createMock(Folder::class),
		];
		$status = [
			'unseen' => 10,
			'messages' => 42,
		];
		$folders[0]->method('getStatus')->willReturn($status);
		$folders[0]->method('getMailbox')->willReturn('mb1');
		$folders[1]->method('getStatus')->willReturn($status);
		$folders[1]->method('getMailbox')->willReturn('mb2');
		$folders[2]->method('getStatus')->willReturn($status);
		$folders[2]->method('getMailbox')->willReturn('mb3');
		$this->folderMapper->expects($this->once())
			->method('getFolders')
			->with($account, $client)
			->willReturn($folders);
		$this->folderMapper->expects($this->exactly(3))
			->method('getFolderStatus')
			->willReturnCallback(function (Horde_Imap_Client_Socket $c, string $name): ?MailboxStats {
				if ($name === 'mb3') {
					return null;
				}
				return new MailboxStats(1, 2);
			});
		$this->folderMapper->expects($this->once())
			->method('detectFolderSpecialUse')
			->with($folders, null);
		$this->mailboxMapper->expects(self::exactly(3))
			->method('insert')
			->willReturnArgument(0);
		$this->mailboxMapper->expects(self::exactly(3))
			->method('update')
			->willReturnArgument(0);
		$this->dispatcher
			->expects($this->once())
			->method('dispatchTyped')
			->with(new MailboxesSynchronizedEvent($account));

		$this->sync->sync($account, new NullLogger());
	}

	public function testSyncShared(): void {
		$account = $this->createMock(Account::class);
		$mailAccount = new MailAccount();
		$mailAccount->setLastMailboxSync(0);
		$account->method('getMailAccount')->willReturn($mailAccount);
		$this->timeFactory->method('getTime')->willReturn(100000);
		$client = $this->createMock(Horde_Imap_Client_Socket::class);
		$this->protocolFactory->expects($this->once())
			->method('imapClient')
			->with($account)
			->willReturn($client);
		$personal = new Horde_Imap_Client_Data_Namespace();
		$personal->name = '';
		$personal->type = Horde_Imap_Client_Data_Namespace::NS_PERSONAL;
		$shared = new Horde_Imap_Client_Data_Namespace();
		$shared->name = 'Shared/';
		$shared->type = Horde_Imap_Client_Data_Namespace::NS_OTHER;
		$client->expects($this->once())
			->method('getNamespaces')
			->willReturn(new Horde_Imap_Client_Namespace_List([
				$personal,
				$shared,
			]));
		$folders = [
			$this->createMock(Folder::class),
			$this->createMock(Folder::class),
		];
		$status = [
			'unseen' => 10,
			'messages' => 42,
		];
		$folders[0]->method('getStatus')->willReturn($status);
		$folders[1]->method('getStatus')->willReturn($status);
		$folders[0]->method('getMailbox')->willReturn('INBOX');
		$folders[1]->method('getMailbox')->willReturn('Shared/Foo');
		$this->folderMapper->expects($this->once())
			->method('getFolders')
			->with($account, $client)
			->willReturn($folders);
		$inbox = new Mailbox();
		$inbox->setId(101);
		$inbox->setName('INBOX');
		$sharedMailbox = new Mailbox();
		$sharedMailbox->setId(102);
		$sharedMailbox->setName('Shared/Foo');
		$this->mailboxMapper->expects(self::once())
			->method('findAll')
			->with($account)
			->willReturn([$inbox, $sharedMailbox]);
		$this->folderMapper->expects($this->exactly(2))
			->method('getFolderStatus')
			->willReturnMap([
				[$client, $inbox->getName(), new MailboxStats(1, 2)],
				[$client, $sharedMailbox->getName(), new MailboxStats(0, 0)],
			]);
		$this->mailboxMapper->expects(self::exactly(4))
			->method('update')
			->willReturnArgument(0);

		$this->sync->sync($account, new NullLogger());
	}

	public function testSyncPassesPersonalNamespaceToSpecialUseDetection(): void {
		$account = $this->createMock(Account::class);
		$mailAccount = new MailAccount();
		$mailAccount->setLastMailboxSync(0);
		$account->method('getMailAccount')->willReturn($mailAccount);
		$this->timeFactory->method('getTime')->willReturn(100000);
		$client = $this->createMock(Horde_Imap_Client_Socket::class);
		$this->protocolFactory->method('imapClient')
			->with($account)
			->willReturn($client);
		$personal = new Horde_Imap_Client_Data_Namespace();
		$personal->name = 'INBOX.';
		$personal->type = Horde_Imap_Client_Data_Namespace::NS_PERSONAL;
		$client->method('getNamespaces')
			->willReturn(new Horde_Imap_Client_Namespace_List([$personal]));
		$folder = $this->createMock(Folder::class);
		$folder->method('getMailbox')->willReturn('INBOX.Sent');
		$folder->method('getStatus')->willReturn(['unseen' => 10, 'messages' => 42]);
		$folders = [$folder];
		$this->folderMapper->method('getFolders')
			->with($account, $client)
			->willReturn($folders);
		$this->folderMapper->expects(self::once())
			->method('detectFolderSpecialUse')
			->with($folders, 'INBOX.');
		$this->folderMapper->method('getFolderStatus')
			->willReturn(new MailboxStats(1, 2));
		$this->mailboxMapper->method('findAll')
			->with($account)
			->willReturn([]);
		$this->mailboxMapper->method('insert')
			->willReturnArgument(0);
		$this->mailboxMapper->method('update')
			->willReturnArgument(0);

		$this->sync->sync($account, new NullLogger());
	}

	public static function provideSharedNamespaceData(): \Iterator {
		yield 'namespace without prefix' => ['', 'INBOX', false];
		yield 'root of a namespace with prefix' => ['shared/', 'shared', true];
	}

	/** @dataProvider provideSharedNamespaceData */
	public function testSyncSharedNamespace(string $prefix, string $mailboxName, bool $expectedShared): void {
		$account = $this->createMock(Account::class);
		$mailAccount = new MailAccount();
		$mailAccount->setLastMailboxSync(0);
		$account->method('getMailAccount')->willReturn($mailAccount);
		$this->timeFactory->method('getTime')->willReturn(100000);
		$client = $this->createMock(Horde_Imap_Client_Socket::class);
		$this->protocolFactory->method('imapClient')
			->with($account)
			->willReturn($client);
		$personal = new Horde_Imap_Client_Data_Namespace();
		$personal->name = '';
		$personal->type = Horde_Imap_Client_Data_Namespace::NS_PERSONAL;
		$shared = new Horde_Imap_Client_Data_Namespace();
		$shared->name = $prefix;
		$shared->delimiter = '/';
		$shared->type = Horde_Imap_Client_Data_Namespace::NS_SHARED;
		$client->method('getNamespaces')
			->willReturn(new Horde_Imap_Client_Namespace_List([
				$personal,
				$shared,
			]));
		$folder = $this->createMock(Folder::class);
		$folder->method('getMailbox')->willReturn($mailboxName);
		$this->folderMapper->method('getFolders')
			->with($account, $client)
			->willReturn([$folder]);
		$mailbox = new Mailbox();
		$mailbox->setId(101);
		$mailbox->setName($mailboxName);
		$this->mailboxMapper->method('findAll')
			->with($account)
			->willReturn([$mailbox]);
		$this->mailboxMapper->method('update')
			->willReturnArgument(0);

		$this->sync->sync($account, new NullLogger());

		$this->assertSame($expectedShared, $mailbox->isShared());
	}

	public function testSyncWithClient(): void {
		$account = $this->createMock(Account::class);
		$mailAccount = new MailAccount();
		$mailAccount->setLastMailboxSync(0);
		$account->method('getMailAccount')->willReturn($mailAccount);
		$this->timeFactory->method('getTime')->willReturn(100000);
		$client = $this->createMock(Horde_Imap_Client_Socket::class);
		$personal = new Horde_Imap_Client_Data_Namespace();
		$personal->name = '';
		$personal->type = Horde_Imap_Client_Data_Namespace::NS_PERSONAL;
		$client->method('getNamespaces')
			->willReturn(new Horde_Imap_Client_Namespace_List([$personal]));
		$this->folderMapper->method('getFolders')
			->with($account, $client)
			->willReturn([]);
		$this->mailboxMapper->method('findAll')
			->with($account)
			->willReturn([]);

		$this->protocolFactory->expects($this->never())
			->method('imapClient');
		$client->expects($this->never())
			->method('logout');

		$this->sync->sync($account, new NullLogger(), false, $client);
	}

	public function testSyncForgetsRecentPolls(): void {
		$account = $this->createStub(Account::class);
		$account->method('getMailAccount')->willReturn(new MailAccount());
		$client = $this->createStub(Horde_Imap_Client_Socket::class);
		$client->method('getNamespaces')->willThrowException(new Horde_Imap_Client_Exception());
		$folder = $this->createStub(Folder::class);
		$folder->method('getMailbox')->willReturn('INBOX');
		$this->folderMapper->method('getFolders')->willReturn([$folder]);
		$inbox = new Mailbox();
		$inbox->setName('INBOX');
		$this->mailboxMapper->method('findAll')->willReturn([$inbox]);
		$this->mailboxMapper->method('update')->willReturnArgument(0);
		$this->recentSync->expects($this->once())
			->method('forget')
			->with($inbox);

		$this->sync->sync($account, new NullLogger(), true, $client);
	}

	public static function statsProvider(): \Iterator {
		yield 'updated unread count' => [new MailboxStats(2, 1), 0];
		yield 'unknown unread count' => [null, 1];
	}

	/** @dataProvider statsProvider */
	public function testSyncStatsForgetsRecentPollsWithoutAnUnreadCount(?MailboxStats $stats, int $forgotten): void {
		$mailbox = new Mailbox();
		$mailbox->setName('INBOX');
		$this->folderMapper->method('getFolderStatus')->willReturn($stats);
		$this->recentSync->expects($this->exactly($forgotten))
			->method('forget')
			->with($mailbox);

		$this->sync->syncStats($this->createStub(Horde_Imap_Client_Socket::class), $mailbox);
	}

	public static function provideNonSelectableMailboxData(): \Iterator {
		yield 'INBOX' => ['INBOX', false];
		yield 'mailbox synced in background' => ['Projects', true];
	}

	/** @dataProvider provideNonSelectableMailboxData */
	public function testSyncSkipsStatusOfNonSelectableMailbox(string $name, bool $syncInBackground): void {
		$account = $this->createMock(Account::class);
		$mailAccount = new MailAccount();
		$mailAccount->setLastMailboxSync(0);
		$account->method('getMailAccount')->willReturn($mailAccount);
		$this->timeFactory->method('getTime')->willReturn(100000);
		$client = $this->createMock(Horde_Imap_Client_Socket::class);
		$personal = new Horde_Imap_Client_Data_Namespace();
		$personal->name = '';
		$personal->type = Horde_Imap_Client_Data_Namespace::NS_PERSONAL;
		$client->method('getNamespaces')
			->willReturn(new Horde_Imap_Client_Namespace_List([$personal]));
		$folder = $this->createMock(Folder::class);
		$folder->method('getMailbox')->willReturn($name);
		$folder->method('getAttributes')->willReturn(['\\noselect']);
		$this->folderMapper->method('getFolders')
			->with($account, $client)
			->willReturn([$folder]);
		$mailbox = new Mailbox();
		$mailbox->setId(101);
		$mailbox->setName($name);
		$mailbox->setSyncInBackground($syncInBackground);
		$this->mailboxMapper->method('findAll')
			->with($account)
			->willReturn([$mailbox]);
		$this->mailboxMapper->method('update')
			->willReturnArgument(0);
		$this->folderMapper->expects(self::never())
			->method('getFolderStatus');

		$this->sync->sync($account, new NullLogger(), false, $client);
	}

	public function testSyncWithoutClient(): void {
		$account = $this->createMock(Account::class);
		$mailAccount = new MailAccount();
		$mailAccount->setLastMailboxSync(0);
		$account->method('getMailAccount')->willReturn($mailAccount);
		$this->timeFactory->method('getTime')->willReturn(100000);
		$client = $this->createMock(Horde_Imap_Client_Socket::class);
		$personal = new Horde_Imap_Client_Data_Namespace();
		$personal->name = '';
		$personal->type = Horde_Imap_Client_Data_Namespace::NS_PERSONAL;
		$client->method('getNamespaces')
			->willReturn(new Horde_Imap_Client_Namespace_List([$personal]));
		$this->folderMapper->method('getFolders')
			->with($account, $client)
			->willReturn([]);
		$this->mailboxMapper->method('findAll')
			->with($account)
			->willReturn([]);

		$this->protocolFactory->expects($this->once())
			->method('imapClient')
			->with($account)
			->willReturn($client);
		$client->expects($this->never())
			->method('logout');

		$this->sync->sync($account, new NullLogger(), false);
	}

	public function testSyncReportsAFailedLogin(): void {
		$account = $this->createMock(Account::class);
		$mailAccount = new MailAccount();
		$mailAccount->setLastMailboxSync(0);
		$mailAccount->setInboundHost('imap.mail.test');
		$mailAccount->setInboundPort(993);
		$account->method('getMailAccount')->willReturn($mailAccount);
		$this->timeFactory->method('getTime')->willReturn(100000);
		$loginError = new Horde_Imap_Client_Exception(
			'Authentication failed.',
			Horde_Imap_Client_Exception::LOGIN_AUTHENTICATIONFAILED,
		);
		$client = $this->createMock(Horde_Imap_Client_Socket::class);
		$client->method('login')->willThrowException($loginError);
		$this->protocolFactory->method('imapClient')
			->with($account)
			->willReturn($client);
		$this->folderMapper->expects($this->never())
			->method('getFolders');

		$exception = null;
		try {
			$this->sync->sync($account, new NullLogger());
		} catch (CouldNotConnectException $e) {
			$exception = $e;
		}

		$this->assertInstanceOf(CouldNotConnectException::class, $exception);
		$this->assertSame('imap.mail.test', $exception->getHost());
		$this->assertSame(993, $exception->getPort());
		$this->assertSame($loginError, $exception->getPrevious());
	}

	public function testSyncStats(): void {
		$client = $this->createStub(Horde_Imap_Client_Socket::class);
		$stats = new MailboxStats(42, 10, null);
		$mailbox = new Mailbox();
		$mailbox->setName('mailbox');
		$this->folderMapper->expects($this->once())
			->method('getFolderStatus')
			->with($client, $mailbox->getName())
			->willReturn($stats);
		$this->mailboxMapper->expects($this->once())
			->method('update')
			->with($mailbox);

		$this->sync->syncStats($client, $mailbox);

		$this->assertEquals(42, $mailbox->getMessages());
		$this->assertEquals(10, $mailbox->getUnseen());
	}

	public function testSyncStatsWithNoStats(): void {
		$client = $this->createStub(Horde_Imap_Client_Socket::class);
		$mailbox = new Mailbox();
		$mailbox->setMessages(10);
		$mailbox->setUnseen(6);
		$mailbox->setName('mailbox');
		$this->folderMapper->expects(self::once())
			->method('getFolderStatus')
			->with($client, $mailbox->getName())
			->willReturn(null);
		$this->mailboxMapper->expects(self::never())
			->method('update');

		$this->sync->syncStats($client, $mailbox);

		$this->assertEquals(10, $mailbox->getMessages());
		$this->assertEquals(6, $mailbox->getUnseen());
	}
}
