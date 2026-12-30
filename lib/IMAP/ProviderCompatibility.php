<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\IMAP;

use OCP\App\IAppManager;
use function strtolower;

class ProviderCompatibility {
	public function __construct(
		private IAppManager $appManager,
	) {
	}

	/**
	 * Get the additional Horde client parameters a provider needs
	 *
	 * @return array{id?: array<string, string>}
	 */
	public function getClientParams(string $host): array {
		return match (strtolower($host)) {
			// NetEase fails with "Unsafe Login" on SELECT without a non-empty ID (RFC 2971)
			'imap.163.com',
			'imap.126.com',
			'imap.yeah.net' => [
				'id' => [
					'name' => 'Nextcloud Mail',
					'version' => $this->appManager->getAppVersion('mail'),
				],
			],
			default => [],
		};
	}
}
