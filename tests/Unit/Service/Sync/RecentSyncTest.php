<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\Service\Sync;

use ChristophWurst\Nextcloud\Testing\TestCase;
use OCA\Mail\Db\Mailbox;
use OCA\Mail\Service\Sync\RecentSync;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\ICache;
use OCP\ICacheFactory;
use PHPUnit\Framework\MockObject\MockObject;

final class RecentSyncTest extends TestCase {
	private ICache&MockObject $cache;
	private ITimeFactory&MockObject $timeFactory;
	private RecentSync $recentSync;
	private Mailbox $mailbox;

	protected function setUp(): void {
		parent::setUp();
		$this->cache = $this->createMock(ICache::class);
		$cacheFactory = $this->createMock(ICacheFactory::class);
		$cacheFactory->expects($this->once())
			->method('createDistributed')
			->willReturn($this->cache);
		$this->timeFactory = $this->createMock(ITimeFactory::class);
		$this->recentSync = new RecentSync($cacheFactory, $this->timeFactory);
		$this->mailbox = new Mailbox();
		$this->mailbox->setId(42);
	}

	public function testAgeCountsFromTheStartOfTheSync(): void {
		$this->timeFactory->method('getTime')->willReturn(1010);
		$this->cache->expects($this->once())
			->method('set')
			->with('42', 1000, RecentSync::MAX_AGE - 10);

		$this->recentSync->remember($this->mailbox, 1000);
	}

	public function testDoesNotRememberASyncThatTookTooLong(): void {
		$this->timeFactory->method('getTime')->willReturn(1000 + RecentSync::MAX_AGE);
		$this->cache->expects($this->never())->method('set');

		$this->recentSync->remember($this->mailbox, 1000);
	}

	public static function cacheProvider(): \Iterator {
		yield 'remembered' => [1000, true];
		yield 'expired, forgotten or no memory cache' => [null, false];
	}

	/**
	 * @dataProvider cacheProvider
	 */
	public function testIsRecent(?int $cached, bool $expected): void {
		$this->cache->method('get')->with('42')->willReturn($cached);

		$this->assertSame($expected, $this->recentSync->isRecent($this->mailbox));
	}

	public function testForget(): void {
		$this->cache->expects($this->once())->method('remove')->with('42');

		$this->recentSync->forget($this->mailbox);
	}
}
