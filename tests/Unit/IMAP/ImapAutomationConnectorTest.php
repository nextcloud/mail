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
use Horde\ManageSieve\Exception as ManageSieveException;
use OCA\Mail\Account;
use OCA\Mail\Db\MailAccount;
use OCA\Mail\Exception\ClientException;
use OCA\Mail\Exception\CouldNotConnectException;
use OCA\Mail\Exception\ScriptRejectedException;
use OCA\Mail\Exception\ServiceException;
use OCA\Mail\IMAP\ImapAutomationConnector;
use OCA\Mail\IMAP\ImapFlag;
use OCA\Mail\Service\AllowedRecipientsService;
use OCA\Mail\Service\MailFilter\FilterBuilder;
use OCA\Mail\Service\MailFilter\FilterParser;
use OCA\Mail\Service\OutOfOffice\OutOfOfficeParser;
use OCA\Mail\Service\OutOfOffice\OutOfOfficeState;
use OCA\Mail\Sieve\SieveClientFactory;
use OCA\Mail\Sieve\SieveScriptEditor;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\Test\TestLogger;

final class ImapAutomationConnectorTest extends TestCase {
	private const DATA = __DIR__ . '/../../data/mail-filter/';

	private SieveClientFactory&MockObject $clientFactory;
	private ManageSieve&MockObject $client;
	private TestLogger $logger;
	private MailAccount $mailAccount;
	private Account $account;
	private ImapAutomationConnector $connector;

	protected function setUp(): void {
		parent::setUp();

		$this->clientFactory = $this->createMock(SieveClientFactory::class);
		$this->client = $this->createMock(ManageSieve::class);
		$this->logger = new TestLogger();
		$this->mailAccount = new MailAccount();
		$this->mailAccount->setId(1);
		$this->mailAccount->setSieveEnabled(true);
		$this->mailAccount->setSieveHost('sieve.example.org');
		$this->mailAccount->setSievePort(4190);
		$this->account = new Account($this->mailAccount);
		$allowedRecipientsService = $this->createMock(AllowedRecipientsService::class);
		$allowedRecipientsService->method('get')
			->with($this->mailAccount)
			->willReturn(['alice@mail.internal']);

		$this->connector = new ImapAutomationConnector(
			$this->clientFactory,
			new SieveScriptEditor(
				new FilterParser(),
				new FilterBuilder(new ImapFlag()),
				new OutOfOfficeParser(),
			),
			$allowedRecipientsService,
			$this->logger,
		);
	}

	private function connect(?string $activeName, string $script = ''): void {
		$this->clientFactory->method('getClient')
			->with($this->account)
			->willReturn($this->client);
		$this->client->method('getActive')
			->willReturn($activeName);
		$this->client->method('getScript')
			->with($activeName)
			->willReturn($script);
	}

	private function read(string $file): string {
		return file_get_contents(self::DATA . $file);
	}

	private function state(): OutOfOfficeState {
		return new OutOfOfficeState(true, new DateTimeImmutable('2024-10-08T22:00:00+00:00'), null, 'Away', 'Back soon');
	}

	public function operationProvider(): \Iterator {
		yield 'fetch filters' => [static fn (ImapAutomationConnector $connector, Account $account) => $connector->fetchFilters($account)];
		yield 'save filters' => [static fn (ImapAutomationConnector $connector, Account $account) => $connector->saveFilters($account, [])];
		yield 'fetch out of office' => [static fn (ImapAutomationConnector $connector, Account $account) => $connector->fetchOutOfOffice($account)];
		yield 'save out of office' => [static fn (ImapAutomationConnector $connector, Account $account) => $connector->saveOutOfOffice($account, new OutOfOfficeState(false, null, null, '', ''))];
		yield 'fetch script' => [static fn (ImapAutomationConnector $connector, Account $account) => $connector->fetchScript($account)];
		yield 'save script' => [static fn (ImapAutomationConnector $connector, Account $account) => $connector->saveScript($account, '')];
	}

	/**
	 * @dataProvider operationProvider
	 */
	public function testManageSieveDisabled(callable $operation): void {
		$this->mailAccount->setSieveEnabled(false);
		$this->clientFactory->expects(self::never())
			->method('getClient');

		$this->expectException(ClientException::class);
		$operation($this->connector, $this->account);
	}

	public function testServerNotConfigured(): void {
		$this->mailAccount->setSieveHost(null);
		$this->clientFactory->expects(self::never())
			->method('getClient');

		$this->expectException(ServiceException::class);
		$this->connector->fetchScript($this->account);
	}

	/**
	 * @dataProvider operationProvider
	 */
	public function testConnectionRefused(callable $operation): void {
		$this->clientFactory->method('getClient')
			->willThrowException(new ManageSieveException('Connection refused'));

		try {
			$operation($this->connector, $this->account);
			self::fail('Expected an exception');
		} catch (CouldNotConnectException $e) {
			self::assertSame('ManageSieve', $e->getService());
			self::assertSame('sieve.example.org', $e->getHost());
			self::assertSame(4190, $e->getPort());
		}
	}

	public function testFetchFilters(): void {
		$this->connect('filters', $this->read('service2.sieve'));

		$filters = $this->connector->fetchFilters($this->account);

		self::assertSame(
			['Add flag for emails with subject Hello', 'Add flag for emails with subject World'],
			array_column($filters, 'name'),
		);
	}

	public function testSaveFilters(): void {
		$this->connect('filters', $this->read('service1.sieve'));
		$this->client->expects(self::once())
			->method('installScript')
			->with('filters', $this->read('service1_new.sieve'), true);

		$this->connector->saveFilters($this->account, json_decode($this->read('service1.json'), true));
	}

	public function testFetchOutOfOffice(): void {
		$this->connect('filters', $this->read('service1.sieve'));

		$state = $this->connector->fetchOutOfOffice($this->account);

		self::assertNotNull($state);
		self::assertSame('Thanks for your message!', $state->getSubject());
	}

	public function testSaveOutOfOffice(): void {
		$this->connect(null);
		$this->client->expects(self::once())
			->method('installScript')
			->with(
				'nextcloud',
				self::stringContains('vacation :days 4 :subject "Away" :addresses ["alice@mail.internal"] "Back soon"'),
				true,
			);

		$this->connector->saveOutOfOffice($this->account, $this->state());
	}

	public function scriptProvider(): \Iterator {
		yield 'no trailing newline' => ['# foo bar', '# foo bar'];
		yield 'one trailing newline' => ["# foo bar\r\n", '# foo bar'];
		yield 'many trailing newlines' => ["# foo bar\r\n\r\n", '# foo bar'];
		yield 'leading newline' => ["\r\n# foo bar", "\r\n# foo bar"];
		yield 'trailing spaces' => ['# foo bar  ', '# foo bar  '];
	}

	/**
	 * @dataProvider scriptProvider
	 */
	public function testFetchScript(string $script, string $expected): void {
		$this->connect('filters', $script);

		$result = $this->connector->fetchScript($this->account);

		self::assertSame('filters', $result->getName());
		self::assertSame($expected, $result->getScript());
	}

	public function testFetchScriptWithoutActiveScript(): void {
		$this->connect(null);
		$this->client->expects(self::never())
			->method('getScript');

		$result = $this->connector->fetchScript($this->account);

		self::assertNull($result->getName());
		self::assertSame('', $result->getScript());
	}

	public function testFetchScriptFailure(): void {
		$previous = new ManageSieveException('Failed to read from socket');
		$this->client->method('getActive')
			->willThrowException($previous);
		$this->connect(null);

		try {
			$this->connector->fetchScript($this->account);
			self::fail('Expected an exception');
		} catch (ServiceException $e) {
			self::assertSame($previous, $e->getPrevious());
		}
	}

	public function savedScriptProvider(): \Iterator {
		yield 'active script' => ['filters', '# foo bar', 'filters'];
		yield 'no active script' => [null, '# foo bar', 'nextcloud'];
		yield 'trailing newlines' => ['filters', "# foo bar\r\n\r\n\r\n", 'filters'];
	}

	/**
	 * @dataProvider savedScriptProvider
	 */
	public function testSaveScript(?string $activeName, string $script, string $expectedName): void {
		$this->connect($activeName);
		$this->client->expects(self::once())
			->method('installScript')
			->with($expectedName, "# foo bar\r\n", true);

		$this->connector->saveScript($this->account, $script);
	}

	/**
	 * @dataProvider generatedScriptProvider
	 */
	public function testGeneratedScriptRejected(callable $operation): void {
		$this->connect('filters');
		$this->client->method('installScript')
			->willThrowException(new ManageSieveException('line 1: syntax error', 3));

		try {
			$operation($this->connector, $this->account);
			self::fail('Expected an exception');
		} catch (ScriptRejectedException) {
			self::assertTrue($this->logger->hasErrorThatContains('line 1: syntax error'));
		}
	}

	public function generatedScriptProvider(): \Iterator {
		foreach ($this->operationProvider() as $name => $operation) {
			if (in_array($name, ['save filters', 'save out of office'], true)) {
				yield $name => $operation;
			}
		}
	}

	public function testScriptRejected(): void {
		$this->connect('filters');
		$this->client->method('installScript')
			->willThrowException(new ManageSieveException('line 1: syntax error', 3));

		$this->expectException(ScriptRejectedException::class);
		$this->expectExceptionMessage('line 1: syntax error');
		$this->connector->saveScript($this->account, 'foo');
	}

	public function testConnectionLostWhileSaving(): void {
		$this->connect('filters');
		$this->client->method('installScript')
			->willThrowException(new ManageSieveException('Failed to write to socket: connection lost'));

		try {
			$this->connector->saveScript($this->account, '# foo bar');
			self::fail('Expected an exception');
		} catch (ServiceException $e) {
			self::assertNotInstanceOf(ScriptRejectedException::class, $e);
		}
	}

	public function testNameLookupRefusedWhileSaving(): void {
		$this->client->method('getActive')
			->willThrowException(new ManageSieveException('Try again later', 3));
		$this->connect(null);
		$this->client->expects(self::never())
			->method('installScript');

		try {
			$this->connector->saveScript($this->account, '# foo bar');
			self::fail('Expected an exception');
		} catch (ServiceException $e) {
			self::assertNotInstanceOf(ScriptRejectedException::class, $e);
		}
	}
}
