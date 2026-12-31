<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Service\Sync;

use OCA\Mail\Db\Mailbox;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\ICache;
use OCP\ICacheFactory;
use OCP\IConfig;

/**
 * Remembers for a short time that a poll synchronized a mailbox completely
 *
 * Without a distributed cache no mailbox is ever recent.
 */
class RecentSync {
	/**
	 * Has to be shorter than the interval of the inbox poll in src/App.vue. A
	 * single client then never reuses its own previous poll.
	 */
	public const MAX_AGE = 25;

	private ICache $cache;

	public function __construct(
		ICacheFactory $cacheFactory,
		private ITimeFactory $timeFactory,
		IConfig $config,
	) {
		// The distributed cache can be APCu or fall back to the local cache, which other servers and cron can't invalidate
		$distributedCache = ltrim($config->getSystemValueString('memcache.distributed'), '\\');
		$this->cache = in_array($distributedCache, ['', 'OC\Memcache\APCu'], true)
			? $cacheFactory->createInMemory()
			: $cacheFactory->createDistributed('mail_recent_sync');
	}

	public function isRecent(Mailbox $mailbox): bool {
		$startedAt = $this->cache->get('synced-' . $mailbox->getId());
		return $startedAt !== null
			&& $startedAt > ($this->cache->get('changed-' . $mailbox->getId()) ?? 0);
	}

	/**
	 * @param int $startedAt when the sync started, because later changes might be missing
	 */
	public function remember(Mailbox $mailbox, int $startedAt): void {
		$ttl = $startedAt + self::MAX_AGE - $this->timeFactory->getTime();
		if ($ttl > 0) {
			$this->cache->set('synced-' . $mailbox->getId(), $startedAt, $ttl);
		}
	}

	/**
	 * For changes that don't update the messages and the unread count of the mailbox together
	 *
	 * Also applies to a sync that is still running. The change is kept a second
	 * longer than a sync that started in the same second.
	 */
	public function forget(Mailbox $mailbox): void {
		$this->cache->set('changed-' . $mailbox->getId(), $this->timeFactory->getTime(), self::MAX_AGE + 1);
	}
}
