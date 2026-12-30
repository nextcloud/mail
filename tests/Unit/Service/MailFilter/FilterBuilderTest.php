<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2024 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\Service\MailFilter;

use ChristophWurst\Nextcloud\Testing\TestCase;
use OCA\Mail\IMAP\ImapFlag;
use OCA\Mail\Service\MailFilter\FilterBuilder;

final class FilterBuilderTest extends TestCase {
	private FilterBuilder $builder;

	public function setUp(): void {
		parent::setUp();
		$this->builder = new FilterBuilder(new ImapFlag());
	}

	/**
	 * @dataProvider dataBuild
	 */
	public function testBuild(string $testName): void {
		$untouchedScript = '# Hello, this is a test';

		$filters = json_decode(
			file_get_contents(self::getTestFolder() . $testName . '.json'),
			true,
			512,
			JSON_THROW_ON_ERROR
		);

		$script = $this->builder->buildSieveScript($filters, $untouchedScript);

		// the .sieve files have \r\n line endings
		$script .= "\r\n";

		$this->assertStringEqualsFile(
			self::getTestFolder() . $testName . '.sieve',
			$script
		);
	}

	public function dataBuild(): array {
		$files = glob(self::getTestFolder() . 'builder*.json');
		$tests = [];

		foreach ($files as $file) {
			$filename = pathinfo($file, PATHINFO_FILENAME);
			$tests[$filename] = [$filename];
		}

		return $tests;
	}

	/**
	 * @dataProvider dataBuildWithEmptyUntouchedScript
	 */
	public function testBuildWithEmptyUntouchedScript(array $filters, string $expected): void {
		$script = $this->builder->buildSieveScript($filters, '');

		$this->assertSame($expected, $script);
	}

	public function dataBuildWithEmptyUntouchedScript(): \Iterator {
		$separator = "### Nextcloud Mail: Filters ### DON'T EDIT ###";

		$keepFilter = [
			'name' => 'Keep all',
			'enable' => true,
			'operator' => 'true',
			'tests' => [],
			'actions' => [
				['type' => 'keep'],
			],
			'priority' => 10,
		];
		$fileintoFilter = [
			'name' => 'File into Test',
			'enable' => true,
			'operator' => 'allof',
			'tests' => [
				[
					'operator' => 'is',
					'values' => ['alice@example.org'],
					'field' => 'from',
				],
			],
			'actions' => [
				[
					'type' => 'fileinto',
					'mailbox' => 'Test',
				],
			],
			'priority' => 10,
		];

		yield 'no filters' => [
			[],
			'',
		];

		yield 'without require' => [
			[$keepFilter],
			implode("\r\n", [
				$separator,
				'# FILTER: ' . json_encode([$keepFilter], JSON_THROW_ON_ERROR),
				'# Keep all',
				'if true {',
				"\tkeep;",
				'}',
				$separator,
			]),
		];

		yield 'with require' => [
			[$fileintoFilter],
			implode("\r\n", [
				$separator,
				'require ["fileinto"];',
				$separator,
				$separator,
				'# FILTER: ' . json_encode([$fileintoFilter], JSON_THROW_ON_ERROR),
				'# File into Test',
				'if address :is :all "From" ["alice@example.org"] {',
				"\tfileinto \"Test\";",
				'}',
				$separator,
			]),
		];
	}

	/**
	 * @dataProvider dataGetRedirectRecipients
	 */
	public function testGetRedirectRecipients(array $filters, array $expected): void {
		$recipients = $this->builder->getRedirectRecipients($filters);

		$this->assertSame($expected, $recipients);
	}

	public static function dataGetRedirectRecipients(): \Iterator {
		$redirectFilter = static fn (string $recipient, array $overrides = []): array => array_merge([
			'name' => 'Redirect',
			'enable' => true,
			'operator' => FilterBuilder::OPERATOR_ALL,
			'tests' => [
				[
					'operator' => 'is',
					'values' => ['bob@example.org'],
					'field' => 'to',
				],
			],
			'actions' => [
				['type' => 'fileinto', 'mailbox' => 'Archive'],
				['type' => 'redirect', 'recipient' => $recipient],
			],
			'priority' => 10,
		], $overrides);

		yield 'no filters' => [[], []];
		yield 'redirect' => [[$redirectFilter('alice@example.org')], ['alice@example.org']];
		yield 'redirect without recipient' => [[$redirectFilter('')], []];
		yield 'disabled filter' => [[$redirectFilter('alice@example.org', ['enable' => false])], []];
		yield 'filter without test values' => [
			[$redirectFilter('alice@example.org', ['tests' => [['operator' => 'is', 'values' => [], 'field' => 'to']]])],
			[],
		];
		yield 'filter for all messages' => [
			[$redirectFilter('alice@example.org', ['operator' => FilterBuilder::OPERATOR_TRUE, 'tests' => []])],
			['alice@example.org'],
		];
		yield 'several filters' => [
			[
				$redirectFilter('alice@example.org'),
				$redirectFilter('carol@example.org'),
				$redirectFilter('alice@example.org'),
			],
			['alice@example.org', 'carol@example.org'],
		];
	}

	public static function getTestFolder(): string {
		return __DIR__ . '/../../../data/mail-filter/';
	}
}
