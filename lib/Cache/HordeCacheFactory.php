<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2024 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Cache;

use OCA\Mail\Account;
use OCA\Mail\Db\MailboxMapper;
use OCA\Mail\Db\MessageMapper;
use OCA\Mail\Service\Sync\RecentSync;

class HordeCacheFactory {
	public function __construct(
		private MailboxMapper $mailboxMapper,
		private MessageMapper $messageMapper,
		private HordeSyncTokenParser $syncTokenParser,
		private RecentSync $recentSync,
	) {
	}

	public function newCache(Account $account): Cache {
		return new Cache(
			$this->messageMapper,
			$this->mailboxMapper,
			$this->syncTokenParser,
			$account,
			$this->recentSync,
		);
	}
}
