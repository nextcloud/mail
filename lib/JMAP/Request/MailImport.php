<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\JMAP\Request;

use JmapClient\Requests\Request;

/**
 * Email/import (RFC 8621 section 4.8), which the JMAP client library does not provide
 */
class MailImport extends Request {
	protected string $_space = 'urn:ietf:params:jmap:mail';
	protected string $_class = 'Email';
	protected string $_method = 'import';

	/**
	 * @param string[] $mailboxIds
	 * @param string[] $keywords
	 */
	public function create(string $id, string $blobId, array $mailboxIds, array $keywords): static {
		$this->_command['emails'][$id] = [
			'blobId' => $blobId,
			'mailboxIds' => array_fill_keys($mailboxIds, true),
			'keywords' => (object)array_fill_keys($keywords, true),
		];
		return $this;
	}
}
