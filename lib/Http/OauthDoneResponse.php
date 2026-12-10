<?php

declare(strict_types=1);

/*
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Http;

use OCA\Mail\AppInfo\Application;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\StandaloneTemplateResponse;

/**
 * @template-extends StandaloneTemplateResponse<Http::STATUS_OK, array<string, mixed>>
 */
final class OauthDoneResponse extends StandaloneTemplateResponse {
	public function __construct(bool $failed = false) {
		parent::__construct(
			Application::APP_ID,
			'oauth_done',
			['failed' => $failed],
			'guest',
		);
	}
}
