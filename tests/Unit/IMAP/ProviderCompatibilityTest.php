<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\IMAP;

use ChristophWurst\Nextcloud\Testing\TestCase;
use OCA\Mail\IMAP\ProviderCompatibility;
use OCP\App\IAppManager;

final class ProviderCompatibilityTest extends TestCase {
	public static function hostsData(): \Iterator {
		$id = ['id' => ['name' => 'Nextcloud Mail', 'version' => '1.2.3']];
		yield '163.com' => ['imap.163.com', $id];
		yield '126.com' => ['imap.126.com', $id];
		yield 'yeah.net' => ['imap.yeah.net', $id];
		yield 'mixed case' => ['IMAP.163.com', $id];
		yield 'other provider' => ['imap.domain.tld', []];
		yield 'lookalike' => ['imap.163.com.domain.tld', []];
	}

	/**
	 * @dataProvider hostsData
	 */
	public function testGetClientParams(string $host, array $expected): void {
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('getAppVersion')
			->with('mail')
			->willReturn('1.2.3');
		$compatibility = new ProviderCompatibility($appManager);

		$params = $compatibility->getClientParams($host);

		$this->assertSame($expected, $params);
	}
}
