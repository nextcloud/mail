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
use OCA\Mail\Db\Mailbox;
use OCA\Mail\Db\MailboxMapper;
use OCA\Mail\Db\MessageMapper;
use OCA\Mail\Service\Sync\RecentSync;

final class CacheTest extends TestCase {
	public function testVanishedMessagesForgetTheRecentSync(): void {
		$account = $this->createStub(Account::class);
		$mailbox = new Mailbox();
		$mailboxMapper = $this->createMock(MailboxMapper::class);
		$mailboxMapper->method('find')->with($account, 'INBOX')->willReturn($mailbox);
		$messageMapper = $this->createMock(MessageMapper::class);
		$messageMapper->expects($this->once())
			->method('deleteByUid')
			->with($mailbox, 1, 2);
		$recentSync = $this->createMock(RecentSync::class);
		$recentSync->expects($this->once())
			->method('forget')
			->with($mailbox);
		$cache = new Cache($messageMapper, $mailboxMapper, new HordeSyncTokenParser(), $account, $recentSync);

		$cache->deleteMsgs('INBOX', [1, 2]);
	}
}
