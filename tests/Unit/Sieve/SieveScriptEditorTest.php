<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\Sieve;

use ChristophWurst\Nextcloud\Testing\TestCase;
use DateTimeImmutable;
use OCA\Mail\Exception\ServiceException;
use OCA\Mail\IMAP\ImapFlag;
use OCA\Mail\Service\MailFilter\FilterBuilder;
use OCA\Mail\Service\MailFilter\FilterParser;
use OCA\Mail\Service\OutOfOffice\OutOfOfficeParser;
use OCA\Mail\Service\OutOfOffice\OutOfOfficeState;
use OCA\Mail\Sieve\SieveScriptEditor;

final class SieveScriptEditorTest extends TestCase {
	private const DATA = __DIR__ . '/../../data/mail-filter/';
	private const RECIPIENTS = ['alice@mail.internal'];
	private const BROKEN_FILTERS = "### Nextcloud Mail: Filters ### DON'T EDIT ###\r\n# FILTER: {";
	private const BROKEN_OUT_OF_OFFICE = "### Nextcloud Mail: Vacation Responder ### DON'T EDIT ###\r\n# DATA: {";

	private SieveScriptEditor $editor;

	protected function setUp(): void {
		parent::setUp();

		$this->editor = new SieveScriptEditor(
			new FilterParser(),
			new FilterBuilder(new ImapFlag()),
			new OutOfOfficeParser(),
		);
	}

	private function read(string $file): string {
		return file_get_contents(self::DATA . $file);
	}

	private function state(bool $enabled, ?string $start): OutOfOfficeState {
		return new OutOfOfficeState(
			$enabled,
			$start === null ? null : new DateTimeImmutable($start),
			null,
			'Away',
			'Back soon',
		);
	}

	public function filterUpdateProvider(): \Iterator {
		yield 'add a filter' => ['service1'];
		yield 'remove a filter' => ['service2'];
	}

	/**
	 * @dataProvider filterUpdateProvider
	 */
	public function testSaveFiltersKeepsOutOfOffice(string $fixture): void {
		$filters = json_decode($this->read("$fixture.json"), true);

		$script = $this->editor->saveFilters($this->read("$fixture.sieve"), $filters, self::RECIPIENTS);

		self::assertSame($this->read("{$fixture}_new.sieve"), $script . "\r\n");
		self::assertSame($filters, $this->editor->fetchFilters($script));
	}

	public function testSaveFiltersWithoutOutOfOffice(): void {
		$script = $this->editor->saveFilters('# foo bar', [], self::RECIPIENTS);

		self::assertSame('# foo bar', $script);
		self::assertNull($this->editor->fetchOutOfOffice($script));
	}

	public function testSaveOutOfOfficeKeepsFilters(): void {
		$original = $this->read('service2.sieve');

		$script = $this->editor->saveOutOfOffice($original, $this->state(true, '2024-10-08T22:00:00+00:00'), self::RECIPIENTS);

		self::assertCount(2, $this->editor->fetchFilters($script));
		self::assertSame($this->editor->fetchFilters($original), $this->editor->fetchFilters($script));
		self::assertStringContainsString('addflag "$test_456";', $script);
		self::assertStringContainsString('fileinto "Community";', $script);
		self::assertSame('Away', $this->editor->fetchOutOfOffice($script)?->getSubject());
		self::assertStringNotContainsString('Thanks for your message!', $script);
	}

	public function testSaveOutOfOfficeWithDisabled(): void {
		$script = $this->editor->saveOutOfOffice($this->read('service1.sieve'), $this->state(false, null), self::RECIPIENTS);

		self::assertFalse($this->editor->fetchOutOfOffice($script)?->isEnabled());
		self::assertStringNotContainsString('vacation :days', $script);
	}

	public function testSaveOutOfOfficeWithoutStart(): void {
		$this->expectException(ServiceException::class);

		$this->editor->saveOutOfOffice('', $this->state(true, null), self::RECIPIENTS);
	}

	public function testFetchFiltersOfBrokenScript(): void {
		$this->expectException(ServiceException::class);

		$this->editor->fetchFilters(self::BROKEN_FILTERS);
	}

	public function testFetchOutOfOfficeOfBrokenScript(): void {
		$this->expectException(ServiceException::class);

		$this->editor->fetchOutOfOffice(self::BROKEN_OUT_OF_OFFICE);
	}

	public function brokenScriptProvider(): \Iterator {
		yield 'filters' => [self::BROKEN_FILTERS];
		yield 'out of office' => [self::BROKEN_OUT_OF_OFFICE];
	}

	/**
	 * @dataProvider brokenScriptProvider
	 */
	public function testSaveFiltersOfBrokenScript(string $script): void {
		$this->expectException(ServiceException::class);

		$this->editor->saveFilters($script, [], self::RECIPIENTS);
	}

	private const INCLUDE_REQUIRE = "### Nextcloud Mail: Server Script ### DON'T EDIT ###\r\nrequire \"include\";\r\n### Nextcloud Mail: Server Script ### DON'T EDIT ###";
	private const INCLUDE_COMMAND = "### Nextcloud Mail: Server Script ### DON'T EDIT ###\r\ninclude :personal :optional \"managed\";\r\n### Nextcloud Mail: Server Script ### DON'T EDIT ###";

	public function testSaveInclude(): void {
		$script = $this->editor->saveInclude("require \"fileinto\";\r\nkeep;", 'managed');

		self::assertSame(self::INCLUDE_REQUIRE . "\r\nrequire \"fileinto\";\r\nkeep;\r\n" . self::INCLUDE_COMMAND, $script);
	}

	public function testSaveIncludeReplacesInclude(): void {
		$script = $this->editor->saveInclude($this->editor->saveInclude('keep;', 'old "name"'), 'managed');

		self::assertSame($this->editor->saveInclude('keep;', 'managed'), $script);
	}

	public function testSaveIncludeInEmptyScript(): void {
		self::assertSame(self::INCLUDE_REQUIRE . "\r\n" . self::INCLUDE_COMMAND, $this->editor->saveInclude('', 'managed'));
	}

	public function testSaveFiltersKeepsIncludeAtTheEnd(): void {
		$filters = json_decode($this->read('service1.json'), true);
		$script = $this->editor->saveInclude('keep;', 'managed');

		$first = $this->editor->saveFilters($script, $filters, self::RECIPIENTS);
		$second = $this->editor->saveFilters($first, $filters, self::RECIPIENTS);

		self::assertStringStartsWith(self::INCLUDE_REQUIRE, $first);
		self::assertStringEndsWith(self::INCLUDE_COMMAND, $first);
		self::assertSame($filters, $this->editor->fetchFilters($first));
		self::assertSame($first, $second);
	}

	public function testRemoveOutOfOffice(): void {
		$script = $this->editor->saveOutOfOffice('keep;', $this->state(true, '2026-12-01'), self::RECIPIENTS);

		$newScript = $this->editor->removeOutOfOffice($script);

		self::assertSame('keep;', $newScript);
		self::assertSame("keep;\nstop;", $this->editor->removeOutOfOffice("keep;\nstop;"));
	}

	public function testRemoveOutOfOfficeFromBrokenScript(): void {
		$this->expectException(ServiceException::class);
		$this->editor->removeOutOfOffice(self::BROKEN_OUT_OF_OFFICE);
	}
}
