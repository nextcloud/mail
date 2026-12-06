<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Exception;

class TranslationException extends ServiceException {
	public const UNAVAILABLE = 'unavailable';
	public const UNSUPPORTED_LANGUAGE = 'unsupported_language';
	public const ENCRYPTED = 'encrypted';
	public const EMPTY_BODY = 'empty_body';

	public function __construct(
		public readonly string $reason,
	) {
		parent::__construct($reason);
	}
}
