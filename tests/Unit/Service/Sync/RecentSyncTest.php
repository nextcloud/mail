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
use OCP\IConfig;
use PHPUnit\Framework\MockObject\MockObject;

final class RecentSyncTest extends TestCase {
	private ICache&MockObject $cache;
	private ICacheFactory&MockObject $cacheFactory;
	private ITimeFactory&MockObject $timeFactory;
	private RecentSync $recentSync;
	private Mailbox $mailbox;
	private int $now = 1000;
	/** @var array<string, int> */
	private array $cached = [];

	protected function setUp(): void {
		parent::setUp();
		$this->cache = $this->createMock(ICache::class);
		$this->cache->method('get')
			->willReturnCallback(fn (string $key): ?int => $this->cached[$key] ?? null);
		$this->cacheFactory = $this->createMock(ICacheFactory::class);
		$this->cacheFactory->method('createDistributed')->willReturn($this->cache);
		$this->timeFactory = $this->createMock(ITimeFactory::class);
		$this->timeFactory->method('getTime')->willReturnCallback(fn (): int => $this->now);
		$this->recentSync = $this->createRecentSync('\OC\Memcache\Redis');
		$this->mailbox = new Mailbox();
		$this->mailbox->setId(42);
	}

	private function createRecentSync(string $distributedCache): RecentSync {
		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValueString')
			->with('memcache.distributed')
			->willReturn($distributedCache);
		return new RecentSync($this->cacheFactory, $this->timeFactory, $config);
	}

	private function storeInCache(): void {
		$this->cache->method('set')
			->willReturnCallback(function (string $key, int $value): bool {
				$this->cached[$key] = $value;
				return true;
			});
	}

	public function testAgeCountsFromTheStartOfTheSync(): void {
		$this->now = 1010;
		$this->cache->expects($this->once())
			->method('set')
			->with($this->anything(), 1000, RecentSync::MAX_AGE - 10);

		$this->recentSync->remember($this->mailbox, 1000);
	}

	public function testDoesNotRememberASyncThatTookTooLong(): void {
		$this->now = 1000 + RecentSync::MAX_AGE;
		$this->cache->expects($this->never())->method('set');

		$this->recentSync->remember($this->mailbox, 1000);
	}

	public function testRemembersOneMailbox(): void {
		$this->storeInCache();
		$otherMailbox = new Mailbox();
		$otherMailbox->setId(43);

		$this->recentSync->remember($this->mailbox, 1000);

		$this->assertTrue($this->recentSync->isRecent($this->mailbox));
		$this->assertFalse($this->recentSync->isRecent($otherMailbox));
	}

	public static function changeProvider(): \Iterator {
		yield 'before the sync' => [999, true];
		yield 'in the second the sync started' => [1000, false];
		yield 'while the sync was running' => [1002, false];
	}

	/**
	 * @dataProvider changeProvider
	 */
	public function testForgetsASyncThatMightMissTheChange(int $changedAt, bool $expected): void {
		$this->storeInCache();

		$this->now = $changedAt;
		$this->recentSync->forget($this->mailbox);
		$this->now = 1005;
		$this->recentSync->remember($this->mailbox, 1000);

		$this->assertSame($expected, $this->recentSync->isRecent($this->mailbox));
	}

	public function testForgetsAFinishedSync(): void {
		$this->storeInCache();

		$this->recentSync->remember($this->mailbox, 1000);
		$this->now = 1005;
		$this->recentSync->forget($this->mailbox);

		$this->assertFalse($this->recentSync->isRecent($this->mailbox));
	}

	public function testKeepsAChangeLongerThanASyncOfTheSameSecond(): void {
		$ttls = [];
		$this->cache->method('set')
			->willReturnCallback(static function (string $key, int $value, int $ttl) use (&$ttls): bool {
				$ttls[] = $ttl;
				return true;
			});

		$this->recentSync->remember($this->mailbox, $this->now);
		$this->recentSync->forget($this->mailbox);

		[$syncTtl, $changeTtl] = $ttls;
		$this->assertGreaterThan($syncTtl, $changeTtl);
	}

	public static function localCacheProvider(): \Iterator {
		yield 'fallback to the local cache' => [''];
		yield 'APCu' => ['\OC\Memcache\APCu'];
		yield 'APCu without a leading backslash' => ['OC\Memcache\APCu'];
	}

	/**
	 * @dataProvider localCacheProvider
	 */
	public function testDoesNotUseALocalCache(string $distributedCache): void {
		$this->cacheFactory->expects($this->never())->method('createDistributed');
		$this->cacheFactory->expects($this->once())
			->method('createInMemory')
			->willReturn($this->createStub(ICache::class));

		$recentSync = $this->createRecentSync($distributedCache);

		$this->assertFalse($recentSync->isRecent($this->mailbox));
	}
}
