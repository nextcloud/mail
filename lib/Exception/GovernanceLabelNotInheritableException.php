<?php

declare(strict_types=1);

/*
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Exception;

use OCP\AppFramework\Http;

/**
 * The sensitivity label of the forwarded mails cannot be carried over to the forward.
 *
 * The message is translated, it is shown to the user as is.
 */
class GovernanceLabelNotInheritableException extends ClientException {
	#[\Override]
	public function getHttpCode(): int {
		return Http::STATUS_UNPROCESSABLE_ENTITY;
	}
}
