<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\Cache;

use ChristophWurst\Nextcloud\Testing\TestCase;
use OCA\Mail\Account;
use OCA\Mail\Cache\Cache;
use OCA\Mail\Cache\HordeSyncTokenParser;
use OCA\Mail\Db\MailAccount;
use OCA\Mail\Db\Mailbox;
use OCA\Mail\Db\MailboxMapper;
use OCA\Mail\Db\MessageMapper;
use PHPUnit\Framework\MockObject\MockObject;
use function base64_encode;

final class CacheTest extends TestCase {
	private MessageMapper&MockObject $messageMapper;
	private Cache $cache;

	protected function setUp(): void {
		parent::setUp();

		$mailbox = new Mailbox();
		$mailbox->setSyncNewToken(base64_encode('U10,V1000,H5'));
		$mailboxMapper = $this->createStub(MailboxMapper::class);
		$mailboxMapper->method('find')->willReturn($mailbox);
		$this->messageMapper = $this->createMock(MessageMapper::class);
		$this->cache = new Cache(
			$this->messageMapper,
			$mailboxMapper,
			new HordeSyncTokenParser(),
			new Account(new MailAccount()),
		);
	}

	public function testDoesNotReadTheUidsForAQresyncSelect(): void {
		$this->messageMapper->expects($this->never())->method('findAllUids');

		$uids = $this->cache->getCachedUids('INBOX', null);

		$this->assertSame([], $uids);
	}

	public function testReadsTheUidsOnceForACondstoreSync(): void {
		$this->messageMapper->expects($this->once())->method('findAllUids')->willReturn([1, 2]);
		$this->cache->getMetaData('INBOX', 1000, []);

		$this->cache->getCachedUids('INBOX', 1000);
		$uids = $this->cache->getCachedUids('INBOX', 1000);

		$this->assertSame([1, 2], $uids);
	}

	public function testReadsTheUidsAgainWhenTheUidValidityChanged(): void {
		$this->messageMapper->method('findAllUids')->willReturnOnConsecutiveCalls([1, 2], [3]);
		$this->cache->getCachedUids('INBOX', 1000);
		$this->cache->getMetaData('INBOX', 1000, []);

		$uids = $this->cache->getCachedUids('INBOX', 1001);

		$this->assertSame([3], $uids);
	}

	public function testDeletesOnlyStoredMessages(): void {
		$this->messageMapper->method('findStoredUids')->with($this->isInstanceOf(Mailbox::class), [1, 2, 3])->willReturn([2]);
		$this->messageMapper->expects($this->once())->method('deleteByUid')->with($this->isInstanceOf(Mailbox::class), 2);

		$this->cache->deleteMsgs('INBOX', [1, 2, 3]);
	}
}
