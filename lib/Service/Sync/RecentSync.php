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

/**
 * Remembers for a short time that a mailbox was synchronized completely
 *
 * Without a distributed cache no mailbox is ever recent.
 */
class RecentSync {
	/**
	 * Has to be shorter than the interval of the inbox poll in src/App.vue. A
	 * single client then never reuses its own previous sync.
	 */
	public const MAX_AGE = 25;

	private ICache $cache;

	public function __construct(
		ICacheFactory $cacheFactory,
		private ITimeFactory $timeFactory,
	) {
		$this->cache = $cacheFactory->createDistributed('mail_recent_sync');
	}

	public function isRecent(Mailbox $mailbox): bool {
		return $this->cache->get((string)$mailbox->getId()) !== null;
	}

	/**
	 * @param int $startedAt when the sync started, because later changes might be missing
	 */
	public function remember(Mailbox $mailbox, int $startedAt): void {
		$ttl = $startedAt + self::MAX_AGE - $this->timeFactory->getTime();
		if ($ttl > 0) {
			$this->cache->set((string)$mailbox->getId(), $startedAt, $ttl);
		}
	}

	public function forget(Mailbox $mailbox): void {
		$this->cache->remove((string)$mailbox->getId());
	}
}
