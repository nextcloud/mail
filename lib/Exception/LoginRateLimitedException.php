<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Exception;

use Horde_Imap_Client_Exception;

/**
 * An IMAP login that the rate limiter refused without asking the server
 */
class LoginRateLimitedException extends Horde_Imap_Client_Exception {
	/**
	 * @param string|null $refusal message of a refusal the limiter counted, null if the cache lost it
	 */
	public function __construct(
		public readonly ?string $refusal,
	) {
		parent::__construct('Too many auth attempts', self::LOGIN_AUTHENTICATIONFAILED);
	}
}
