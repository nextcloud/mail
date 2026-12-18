<?php

declare(strict_types=1);

/*
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Events;

use OCA\Mail\Account;
use OCA\Mail\Db\Mailbox;
use OCP\EventDispatcher\Event;

/**
 * Dispatched inside the transaction that clears the cache, so database writes of listeners are committed or rolled back with it.
 * A retried transaction dispatches it again.
 */
class MailboxCacheClearedEvent extends Event {
	public function __construct(
		private Account $account,
		private Mailbox $mailbox,
	) {
		parent::__construct();
	}

	public function getAccount(): Account {
		return $this->account;
	}

	public function getMailbox(): Mailbox {
		return $this->mailbox;
	}
}
