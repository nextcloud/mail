<?php

declare(strict_types=1);

/*
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Exception;

use OCP\AppFramework\Http;

/**
 * The requested sensitivity label cannot be assigned to mails sent from the account.
 *
 * The message is translated, it is shown to the user as is.
 */
class GovernanceLabelNotAssignableException extends ClientException {
	#[\Override]
	public function getHttpCode(): int {
		return Http::STATUS_UNPROCESSABLE_ENTITY;
	}
}
