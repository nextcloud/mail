<?php

declare(strict_types=1);

/*
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Model;

final readonly class SanitizedHtmlBody {
	/**
	 * @param list<string> $displayedInlineAttachmentIds
	 */
	public function __construct(
		public string $html,
		public array $displayedInlineAttachmentIds,
	) {
	}
}
