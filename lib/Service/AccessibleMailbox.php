<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Service;

use OCA\Mail\Account;
use OCA\Mail\Db\Mailbox;

/**
 * A mailbox of an account that the current user owns or that is delegated to them
 */
final readonly class AccessibleMailbox {
	public function __construct(
		public Mailbox $mailbox,
		public Account $account,
		public string $effectiveUserId,
	) {
	}
}
