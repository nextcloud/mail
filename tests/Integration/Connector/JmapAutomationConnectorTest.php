<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Integration\Connector;

use ChristophWurst\Nextcloud\Testing\DatabaseTransaction;
use DateTimeImmutable;
use OCA\Mail\Account;
use OCA\Mail\Exception\ScriptRejectedException;
use OCA\Mail\JMAP\JmapAutomationConnector;
use OCA\Mail\Service\OutOfOffice\OutOfOfficeState;
use OCA\Mail\Tests\Integration\Framework\JmapTestAccount;
use OCA\Mail\Tests\Integration\TestCase;
use OCP\Server;

final class JmapAutomationConnectorTest extends TestCase {
	use DatabaseTransaction;
	use JmapTestAccount;

	private JmapAutomationConnector $connector;
	private Account $account;

	protected function setUp(): void {
		parent::setUp();

		$this->connector = Server::get(JmapAutomationConnector::class);
		$this->account = new Account($this->createTestAccount());
		$this->connector->saveScript($this->account, '');
	}

	protected function tearDown(): void {
		$this->connector->saveOutOfOffice($this->account, new OutOfOfficeState(false, null, null, '', ''));
		$this->connector->saveScript($this->account, '');

		parent::tearDown();
	}

	public function testFiltersAreKeptBesideOtherRules(): void {
		$filters = json_decode(file_get_contents(__DIR__ . '/../../data/mail-filter/service2.json'), true, 512, JSON_THROW_ON_ERROR);
		$this->connector->saveScript($this->account, "# Custom rule\r\nkeep;");

		$this->connector->saveFilters($this->account, $filters);

		self::assertEquals($filters, $this->connector->fetchFilters($this->account));
		self::assertStringContainsString("# Custom rule\r\nkeep;", $this->connector->fetchScript($this->account)->getScript());
	}

	public function testInvalidScriptKeepsCurrentScript(): void {
		$this->connector->saveScript($this->account, 'keep;');

		try {
			$this->connector->saveScript($this->account, 'not a script {');
			self::fail('The server accepted an invalid script');
		} catch (ScriptRejectedException) {
		}

		self::assertSame('keep;', $this->connector->fetchScript($this->account)->getScript());
	}

	public function testOutOfOfficeKeepsFilters(): void {
		$filters = json_decode(file_get_contents(__DIR__ . '/../../data/mail-filter/service2.json'), true, 512, JSON_THROW_ON_ERROR);
		$state = new OutOfOfficeState(
			true,
			new DateTimeImmutable('2026-12-01T00:00:00Z'),
			null,
			OutOfOfficeState::DEFAULT_SUBJECT,
			'Back soon',
		);
		$this->connector->saveFilters($this->account, $filters);

		$this->connector->saveOutOfOffice($this->account, $state);
		$this->connector->saveFilters($this->account, [...$filters, ...$filters]);

		self::assertEquals($state, $this->connector->fetchOutOfOffice($this->account));
		self::assertCount(2 * count($filters), $this->connector->fetchFilters($this->account));
	}
}
