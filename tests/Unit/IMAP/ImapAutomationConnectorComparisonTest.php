<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\IMAP;

use ChristophWurst\Nextcloud\Testing\TestCase;
use DateTimeImmutable;
use Horde\ManageSieve;
use OCA\Mail\Account;
use OCA\Mail\AuditLog\AuditLogger;
use OCA\Mail\Db\MailAccount;
use OCA\Mail\IMAP\ImapAutomationConnector;
use OCA\Mail\IMAP\ImapFlag;
use OCA\Mail\Service\AccountService;
use OCA\Mail\Service\AllowedRecipientsService;
use OCA\Mail\Service\FilterService;
use OCA\Mail\Service\MailFilter\FilterBuilder;
use OCA\Mail\Service\MailFilter\FilterParser;
use OCA\Mail\Service\MailFilter\FilterValidator;
use OCA\Mail\Service\OutOfOffice\OutOfOfficeParser;
use OCA\Mail\Service\OutOfOffice\OutOfOfficeState;
use OCA\Mail\Service\OutOfOfficeService;
use OCA\Mail\Service\SieveService;
use OCA\Mail\Sieve\SieveClientFactory;
use OCA\Mail\Sieve\SieveScriptEditor;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\User\IAvailabilityCoordinator;
use Psr\Log\NullLogger;

/**
 * The connector must save the same scripts as the services it replaces
 */
final class ImapAutomationConnectorComparisonTest extends TestCase {
	private const DATA = __DIR__ . '/../../data/';

	private Account $account;
	private FilterService $filterService;
	private OutOfOfficeService $outOfOfficeService;
	private ImapAutomationConnector $connector;
	/** @var list<array{string, string, bool}> */
	private array $saved = [];

	protected function setUp(): void {
		parent::setUp();

		$mailAccount = new MailAccount();
		$mailAccount->setId(1);
		$mailAccount->setUserId('alice');
		$mailAccount->setSieveEnabled(true);
		$mailAccount->setSieveHost('sieve.example.org');
		$mailAccount->setSievePort(4190);
		$this->account = new Account($mailAccount);
	}

	private function activate(string $scriptFile): void {
		$client = $this->createMock(ManageSieve::class);
		$client->method('getActive')
			->willReturn('test');
		$client->method('getScript')
			->willReturn(file_get_contents($scriptFile));
		$client->method('installScript')
			->willReturnCallback(function (string $name, string $script, bool $activate): void {
				$this->saved[] = [$name, $script, $activate];
			});
		$clientFactory = $this->createMock(SieveClientFactory::class);
		$clientFactory->method('getClient')
			->willReturn($client);
		$accountService = $this->createMock(AccountService::class);
		$accountService->method('find')
			->willReturn($this->account);
		$allowedRecipientsService = $this->createMock(AllowedRecipientsService::class);
		$allowedRecipientsService->method('get')
			->willReturn(['alice@mail.internal', 'alias@mail.internal']);
		$filterParser = new FilterParser();
		$filterBuilder = new FilterBuilder(new ImapFlag());
		$outOfOfficeParser = new OutOfOfficeParser();
		$logger = new NullLogger();
		$sieveService = new SieveService($clientFactory, $accountService);

		$this->filterService = new FilterService(
			$allowedRecipientsService,
			$outOfOfficeParser,
			$filterParser,
			$filterBuilder,
			new FilterValidator(),
			$sieveService,
			$logger,
			$this->createMock(AuditLogger::class),
		);
		$this->outOfOfficeService = new OutOfOfficeService(
			$outOfOfficeParser,
			$sieveService,
			$logger,
			$this->createMock(ITimeFactory::class),
			$allowedRecipientsService,
			$this->createMock(IAvailabilityCoordinator::class),
		);
		$this->connector = new ImapAutomationConnector(
			$clientFactory,
			new SieveScriptEditor($filterParser, $filterBuilder, $outOfOfficeParser),
			$allowedRecipientsService,
			$logger,
		);
	}

	/**
	 * @return list<array{string, string, bool}> scripts saved since the last call
	 */
	private function takeSaved(): array {
		$saved = $this->saved;
		$this->saved = [];
		return $saved;
	}

	public function scriptProvider(): \Iterator {
		foreach (['', 'mail-filter/'] as $directory) {
			foreach (glob(self::DATA . $directory . '*.sieve') as $file) {
				yield $directory . basename($file) => [$file];
			}
		}
	}

	/**
	 * @dataProvider scriptProvider
	 */
	public function testFilters(string $scriptFile): void {
		$this->activate($scriptFile);
		$mailAccount = $this->account->getMailAccount();

		self::assertSame(
			$this->filterService->parse($mailAccount)->getFilters(),
			$this->connector->fetchFilters($this->account),
		);

		$filterSets = [[]];
		foreach (glob(self::DATA . 'mail-filter/*.json') as $file) {
			$filterSets[] = json_decode(file_get_contents($file), true);
		}
		foreach ($filterSets as $filters) {
			$this->filterService->update($mailAccount, $filters);
			$expected = $this->takeSaved();
			$this->connector->saveFilters($this->account, $filters);

			self::assertCount(1, $expected);
			self::assertSame($expected, $this->takeSaved());
		}
	}

	/**
	 * @dataProvider scriptProvider
	 */
	public function testOutOfOffice(string $scriptFile): void {
		$this->activate($scriptFile);
		$mailAccount = $this->account->getMailAccount();

		self::assertEquals(
			$this->outOfOfficeService->parseState($mailAccount)->getState(),
			$this->connector->fetchOutOfOffice($this->account),
		);

		$start = new DateTimeImmutable('2024-10-08T22:00:00+02:00');
		$end = new DateTimeImmutable('2024-10-12T22:00:00+02:00');
		$states = [
			new OutOfOfficeState(true, $start, $end, 'Away', 'Back "soon"'),
			new OutOfOfficeState(true, $start, null, 'Re: ${subject}', 'Back soon'),
			new OutOfOfficeState(false, $start, $end, 'Away', 'Back soon'),
		];
		foreach ($states as $state) {
			$this->outOfOfficeService->update($mailAccount, clone $state);
			$expected = $this->takeSaved();
			$this->connector->saveOutOfOffice($this->account, clone $state);

			self::assertCount(1, $expected);
			self::assertSame($expected, $this->takeSaved());
		}
	}
}
