<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\JMAP;

use ChristophWurst\Nextcloud\Testing\TestCase;
use OCA\Mail\Account;
use OCA\Mail\Db\MailAccount;
use OCA\Mail\Exception\ClientException;
use OCA\Mail\JMAP\JmapAutomationConnector;
use OCA\Mail\Service\OutOfOffice\OutOfOfficeState;

final class JmapAutomationConnectorTest extends TestCase {
	public function operationProvider(): \Iterator {
		yield 'fetch filters' => ['fetchFilters', []];
		yield 'save filters' => ['saveFilters', [[]]];
		yield 'fetch out of office' => ['fetchOutOfOffice', []];
		yield 'save out of office' => ['saveOutOfOffice', [new OutOfOfficeState(false, null, null, '', '')]];
		yield 'fetch script' => ['fetchScript', []];
		yield 'save script' => ['saveScript', ['']];
	}

	/**
	 * @dataProvider operationProvider
	 */
	public function testNotSupported(string $method, array $arguments): void {
		$connector = new JmapAutomationConnector();

		$this->expectException(ClientException::class);
		$connector->$method(new Account(new MailAccount()), ...$arguments);
	}
}
