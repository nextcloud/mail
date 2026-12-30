<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Service\HtmlPurify;

use HTMLPurifier_URIScheme;

/**
 * Links into the HCL Notes desktop client
 */
class NotesURIScheme extends HTMLPurifier_URIScheme {
	/** Not browsable, so the scheme is rejected for embedded resources like images */
	public $browsable = false;
	public $hierarchical = true;
	/** Notes addresses the current server as notes:/// */
	public $may_omit_host = true;

	#[\Override]
	public function doValidate(&$uri, $config, $context) {
		return true;
	}
}
