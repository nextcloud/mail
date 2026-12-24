<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\JMAP;

use JmapClient\Requests\Mail\MailParameters;
use JmapClient\Requests\Request;
use stdClass;

/**
 * Email/import (RFC 8621 section 4.8), which the JMAP client library does not provide
 */
class JmapMailImportRequest extends Request {
	protected string $_space = 'urn:ietf:params:jmap:mail';
	protected string $_class = 'Email';
	protected string $_method = 'import';

	public function create(string $id, string $blobId, MailParameters $email): static {
		$this->_command['emails'] ??= new stdClass();
		$email->bind($this->_command['emails']->{$id});
		$this->_command['emails']->{$id}->blobId = $blobId;
		return $this;
	}
}
