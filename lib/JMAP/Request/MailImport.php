<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\JMAP\Request;

use JmapClient\Requests\Request;
use function array_filter;

/**
 * JMAP Email/import request (RFC 8621 section 4.8).
 */
class MailImport extends Request {
	protected string $_space = 'urn:ietf:params:jmap:mail';
	protected string $_class = 'Email';
	protected string $_method = 'import';

	/**
	 * Add an email entry to be imported into a target mailbox.
	 *
	 * @param array<string, bool> $keywords
	 */
	public function email(
		string $creationId,
		string $blobId,
		string $mailboxId,
		array $keywords = [],
		?\DateTimeInterface $receivedAt = null,
	): static {
		$entry = [
			'blobId' => $blobId,
			'mailboxIds' => (object)[$mailboxId => true],
		];
		$activeKeywords = array_filter($keywords, static fn (mixed $value): bool => $value === true);
		if ($activeKeywords !== []) {
			$entry['keywords'] = (object)$activeKeywords;
		}
		if ($receivedAt !== null) {
			$entry['receivedAt'] = \DateTimeImmutable::createFromInterface($receivedAt)
				->setTimezone(new \DateTimeZone('UTC'))
				->format('Y-m-d\TH:i:s\Z');
		}
		$this->_command['emails'][$creationId] = $entry;

		return $this;
	}
}
