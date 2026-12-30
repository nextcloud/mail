<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\JMAP;

use ChristophWurst\Nextcloud\Testing\TestCase;
use DateTimeImmutable;
use JmapClient\Responses\Mail\MailVacationParameters;
use JmapClient\Responses\Sieve\ScriptParameters;
use OCA\Mail\Account;
use OCA\Mail\Db\MailAccount;
use OCA\Mail\Exception\ClientException;
use OCA\Mail\Exception\ScriptRejectedException;
use OCA\Mail\Exception\ServiceException;
use OCA\Mail\IMAP\ImapAutomationConnector;
use OCA\Mail\JMAP\Exception\JmapException;
use OCA\Mail\JMAP\JmapAutomationConnector;
use OCA\Mail\Service\AllowedRecipientsService;
use OCA\Mail\Service\JMAP\JmapOperationsService;
use OCA\Mail\Service\OutOfOffice\OutOfOfficeState;
use OCA\Mail\Sieve\NamedSieveScript;
use OCA\Mail\Sieve\SieveScriptEditor;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;

final class JmapAutomationConnectorTest extends TestCase {
	private const SERVER_SCRIPT_ID = 'server';

	private JmapOperationsService&MockObject $operations;
	private ImapAutomationConnector&MockObject $manageSieveConnector;
	private SieveScriptEditor&MockObject $scriptEditor;
	private LoggerInterface&MockObject $logger;
	private MailAccount $mailAccount;
	private Account $account;
	private JmapAutomationConnector $connector;

	protected function setUp(): void {
		parent::setUp();

		$this->operations = $this->createMock(JmapOperationsService::class);
		$this->manageSieveConnector = $this->createMock(ImapAutomationConnector::class);
		$this->scriptEditor = $this->createMock(SieveScriptEditor::class);
		$allowedRecipientsService = $this->createMock(AllowedRecipientsService::class);
		$allowedRecipientsService->method('get')->willReturn(['user@example.com']);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->mailAccount = new MailAccount();
		$this->account = new Account($this->mailAccount);

		$this->connector = new JmapAutomationConnector(
			$this->operations,
			$this->manageSieveConnector,
			$this->scriptEditor,
			$allowedRecipientsService,
			$this->logger,
		);
	}

	private function script(string $id, string $name, bool $active): ScriptParameters {
		return new ScriptParameters(['id' => $id, 'name' => $name, 'blobId' => "blob-$id", 'isActive' => $active]);
	}

	/**
	 * @param list<ScriptParameters> $scripts
	 */
	private function serverHasScripts(array $scripts): void {
		$this->operations->expects(self::once())->method('connect')->with($this->account);
		$this->operations->method('scriptSupported')->willReturn(true);
		$this->operations->method('scriptList')->willReturn($scripts);
		$this->operations->method('scriptWritable')
			->willReturnCallback(static fn (string $identifier): bool => $identifier !== self::SERVER_SCRIPT_ID);
		$this->operations->method('scriptFetch')->willReturnCallback(static fn (string $blobId): string => "# $blobId\r\n");
	}

	public function scriptSelectionProvider(): \Iterator {
		yield 'no script' => [[], null, ''];
		yield 'active script' => [
			[$this->script('1', 'nextcloud', false), $this->script('2', 'custom', true)],
			'custom',
			'# blob-2',
		];
		yield 'active script listed first' => [
			[$this->script('2', 'custom', true), $this->script('1', 'nextcloud', false)],
			'custom',
			'# blob-2',
		];
		yield 'own inactive script' => [
			[$this->script('1', 'nextcloud', false), $this->script('2', 'custom', false)],
			'nextcloud',
			'# blob-1',
		];
		yield 'script of the server active' => [
			[$this->script(self::SERVER_SCRIPT_ID, 'managed', true), $this->script('1', 'nextcloud', false)],
			'nextcloud',
			'# blob-1',
		];
		yield 'only the script of the server' => [[$this->script(self::SERVER_SCRIPT_ID, 'managed', true)], null, ''];
		yield 'only inactive scripts of others' => [[$this->script('2', 'custom', false)], null, ''];
	}

	/**
	 * @dataProvider scriptSelectionProvider
	 */
	public function testFetchScript(array $scripts, ?string $expectedName, string $expectedScript): void {
		$this->serverHasScripts($scripts);

		$script = $this->connector->fetchScript($this->account);

		self::assertSame($expectedName, $script->getName());
		self::assertSame($expectedScript, $script->getScript());
	}

	public function testFetchFilters(): void {
		$filters = [['name' => 'Test']];
		$this->serverHasScripts([$this->script('1', 'nextcloud', true)]);
		$this->scriptEditor->expects(self::once())
			->method('fetchFilters')
			->with('# blob-1')
			->willReturn($filters);

		self::assertSame($filters, $this->connector->fetchFilters($this->account));
	}

	public function testSaveFiltersModifiesScript(): void {
		$filters = [['name' => 'Test']];
		$this->serverHasScripts([$this->script('1', 'nextcloud', false)]);
		$this->scriptEditor->expects(self::once())
			->method('saveFilters')
			->with('# blob-1', $filters, ['user@example.com'])
			->willReturn('keep;');
		$this->operations->expects(self::once())->method('scriptModify')->with('1', "keep;\r\n");
		$this->operations->expects(self::never())->method('scriptCreate');

		$this->connector->saveFilters($this->account, $filters);
	}

	public function testSaveFiltersLogsGeneratedScriptOnFailure(): void {
		$exception = new ServiceException('Server is gone');
		$this->serverHasScripts([$this->script('1', 'nextcloud', true)]);
		$this->scriptEditor->method('saveFilters')->willReturn('keep;');
		$this->operations->method('scriptModify')->willThrowException($exception);
		$this->logger->expects(self::once())
			->method('error')
			->with(self::anything(), ['exception' => $exception, 'script' => 'keep;']);

		$this->expectExceptionObject($exception);
		$this->connector->saveFilters($this->account, []);
	}

	public function testSaveScriptCreatesScript(): void {
		$this->serverHasScripts([$this->script('2', 'custom', false)]);
		$this->operations->expects(self::once())
			->method('scriptCreate')
			->with(ImapAutomationConnector::DEFAULT_SCRIPT_NAME, "keep;\r\n");
		$this->operations->expects(self::never())->method('scriptModify');

		$this->connector->saveScript($this->account, "keep;\r\n\r\n");
	}

	/**
	 * @dataProvider saveBesideServerScriptProvider
	 */
	public function testSaveIncludesActiveScriptOfServer(string $method, array $arguments): void {
		$this->serverHasScripts([
			$this->script(self::SERVER_SCRIPT_ID, 'managed', true),
			$this->script('1', 'nextcloud', false),
		]);
		$this->scriptEditor->method('saveFilters')->willReturn('keep;');
		$this->scriptEditor->expects(self::once())
			->method('saveInclude')
			->with('keep;', 'managed')
			->willReturn('keep; include;');
		$this->operations->expects(self::once())->method('scriptModify')->with('1', "keep; include;\r\n");

		$this->connector->$method($this->account, ...$arguments);
	}

	public function saveBesideServerScriptProvider(): \Iterator {
		yield 'filters' => ['saveFilters', [[['name' => 'Test']]]];
		yield 'script' => ['saveScript', ['keep;']];
	}

	public function rejectionProvider(): \Iterator {
		yield 'read-only script' => ['forbidden', ClientException::class, 'The active sieve script is managed by the mail server and can not be changed'];
		yield 'invalid script' => ['invalidSieve', ScriptRejectedException::class, 'Reason'];
		yield 'script too large' => ['tooLarge', ScriptRejectedException::class, 'Reason'];
		yield 'over quota' => ['overQuota', ScriptRejectedException::class, 'Reason'];
		yield 'other error' => ['serverFail', JmapException::class, 'Reason'];
	}

	/**
	 * @dataProvider rejectionProvider
	 */
	public function testSaveScriptRefused(string $type, string $expectedException, string $expectedMessage): void {
		$this->serverHasScripts([$this->script('1', 'nextcloud', true)]);
		$this->operations->method('scriptModify')->willThrowException(new JmapException('Reason', $type));

		$this->expectException($expectedException);
		$this->expectExceptionMessage($expectedMessage);
		$this->connector->saveScript($this->account, 'keep;');
	}

	public function operationProvider(): \Iterator {
		yield 'fetch filters' => ['fetchFilters', [], [['name' => 'Test']]];
		yield 'save filters' => ['saveFilters', [[['name' => 'Test']]], null];
		yield 'fetch script' => ['fetchScript', [], new NamedSieveScript('custom', 'keep;')];
		yield 'save script' => ['saveScript', ['keep;'], null];
	}

	/**
	 * @dataProvider operationProvider
	 */
	public function testUnsupportedByServer(string $method, array $arguments): void {
		$this->operations->method('scriptSupported')->willReturn(false);
		$this->operations->expects(self::never())->method('scriptList');

		$this->expectException(ClientException::class);
		$this->expectExceptionMessage('JMAP server does not support sieve scripts');
		$this->connector->$method($this->account, ...$arguments);
	}

	/**
	 * @dataProvider operationProvider
	 */
	public function testPrefersConfiguredManageSieve(string $method, array $arguments, mixed $result): void {
		$this->mailAccount->setSieveEnabled(true);
		$this->operations->expects(self::never())->method('connect');
		$invocation = $this->manageSieveConnector->expects(self::once())
			->method($method)
			->with($this->account, ...$arguments);
		if ($result !== null) {
			$invocation->willReturn($result);
		}

		self::assertSame($result, $this->connector->$method($this->account, ...$arguments));
	}

	public function testOutOfOfficeUnsupportedByServer(): void {
		$this->operations->method('vacationSupported')->willReturn(false);
		$this->operations->expects(self::never())->method('vacationFetch');

		$this->expectException(ClientException::class);
		$this->connector->fetchOutOfOffice($this->account);
	}

	private function serverHasVacation(array $vacation): void {
		$this->operations->method('vacationSupported')->willReturn(true);
		$this->operations->method('vacationFetch')->willReturn(new MailVacationParameters($vacation));
	}

	public function vacationProvider(): \Iterator {
		yield 'never configured' => [['isEnabled' => false], null];
		yield 'enabled' => [
			[
				'isEnabled' => true,
				'fromDate' => '2026-12-01T00:00:00Z',
				'toDate' => '2026-12-31T00:00:00Z',
				'subject' => 'Away',
				'textBody' => 'Back soon',
				'htmlBody' => '<p>Ignored</p>',
			],
			new OutOfOfficeState(
				true,
				new DateTimeImmutable('2026-12-01T00:00:00Z'),
				new DateTimeImmutable('2026-12-31T00:00:00Z'),
				'Away',
				'Back soon',
			),
		];
		yield 'enabled without details' => [
			['isEnabled' => true],
			new OutOfOfficeState(true, null, null, OutOfOfficeState::DEFAULT_SUBJECT, ''),
		];
		yield 'disabled' => [
			['isEnabled' => false, 'textBody' => 'Back soon'],
			new OutOfOfficeState(false, null, null, OutOfOfficeState::DEFAULT_SUBJECT, 'Back soon'),
		];
		yield 'HTML only' => [
			['isEnabled' => true, 'htmlBody' => '<p>Back <b>soon</b></p>'],
			new OutOfOfficeState(true, null, null, OutOfOfficeState::DEFAULT_SUBJECT, 'Back SOON'),
		];
	}

	/**
	 * @dataProvider vacationProvider
	 */
	public function testFetchOutOfOffice(array $vacation, ?OutOfOfficeState $expected): void {
		$this->serverHasVacation($vacation);

		self::assertEquals($expected, $this->connector->fetchOutOfOffice($this->account));
	}

	public function scriptStateProvider(): \Iterator {
		$enabled = new OutOfOfficeState(true, null, null, 'Script', 'Script');
		$disabled = new OutOfOfficeState(false, null, null, 'Script', 'Script');
		yield 'active script' => [true, false, $enabled, 'Script'];
		yield 'inactive script' => [false, false, $enabled, 'Vacation'];
		yield 'ManageSieve script' => [false, true, $enabled, 'Script'];
		yield 'disabled in script' => [true, false, $disabled, 'Vacation'];
	}

	/**
	 * @dataProvider scriptStateProvider
	 */
	public function testFetchOutOfOfficeFindsAutoresponderInScript(bool $active, bool $manageSieve, OutOfOfficeState $scriptState, string $expectedSubject): void {
		$this->mailAccount->setSieveEnabled($manageSieve);
		$this->serverHasVacation(['isEnabled' => false, 'subject' => 'Vacation']);
		$this->serverHasScripts([$this->script('1', 'nextcloud', $active)]);
		$this->manageSieveConnector->method('fetchScript')->willReturn(new NamedSieveScript('nextcloud', '# manage sieve'));
		$this->scriptEditor->method('fetchOutOfOffice')
			->willReturnCallback(static fn (string $script): ?OutOfOfficeState => match ($script) {
				'# blob-1', '# manage sieve' => $scriptState,
				default => null,
			});

		self::assertSame($expectedSubject, $this->connector->fetchOutOfOffice($this->account)?->getSubject());
	}

	public function testFetchOutOfOfficePrefersEnabledVacation(): void {
		$this->serverHasVacation(['isEnabled' => true, 'subject' => 'Vacation']);
		$this->operations->expects(self::never())->method('scriptList');

		self::assertSame('Vacation', $this->connector->fetchOutOfOffice($this->account)?->getSubject());
	}

	public function placeholderProvider(): \Iterator {
		yield 'default subject' => ['Re: ${subject}', 'Back soon', null, 'Back soon'];
		yield 'placeholder only' => ['${subject}', 'Back soon', null, 'Back soon'];
		yield 'in custom subject' => ['Away: ${subject}', 'Back soon', 'Away:', 'Back soon'];
		yield 'in message' => ['Away', 'Your mail ${subject} was received', 'Away', 'Your mail was received'];
		yield 'empty' => ['', '', null, null];
	}

	/**
	 * @dataProvider placeholderProvider
	 */
	public function testSaveOutOfOfficeRemovesPlaceholder(string $subject, string $message, ?string $expectedSubject, ?string $expectedMessage): void {
		$start = new DateTimeImmutable('2026-12-01');
		$end = new DateTimeImmutable('2026-12-31');
		$this->operations->method('vacationSupported')->willReturn(true);
		$this->operations->expects(self::once())
			->method('vacationModify')
			->with(true, $start, $end, $expectedSubject, $expectedMessage);

		$this->connector->saveOutOfOffice($this->account, new OutOfOfficeState(true, $start, $end, $subject, $message));
	}

	public function testSaveDisabledOutOfOfficeClearsDates(): void {
		$this->operations->method('vacationSupported')->willReturn(true);
		$this->operations->expects(self::once())
			->method('vacationModify')
			->with(false, null, null, 'Away', 'Back soon');

		$this->connector->saveOutOfOffice($this->account, new OutOfOfficeState(
			false,
			new DateTimeImmutable('2026-12-01'),
			new DateTimeImmutable('2026-12-31'),
			'Away',
			'Back soon',
		));
	}

	public function restoreProvider(): \Iterator {
		$server = $this->script(self::SERVER_SCRIPT_ID, 'managed', true);
		$inactiveServer = $this->script(self::SERVER_SCRIPT_ID, 'managed', false);
		$own = $this->script('1', 'nextcloud', true);
		$inactiveOwn = $this->script('1', 'nextcloud', false);
		$custom = $this->script('2', 'custom', true);
		$inactiveCustom = $this->script('2', 'custom', false);

		yield 'own script replaced' => [true, [$own], [$server, $inactiveOwn], ['1', "# blob-1 +managed\r\n"]];
		yield 'custom script replaced' => [true, [$custom, $inactiveOwn], [$server, $inactiveCustom, $inactiveOwn], ['2', "# blob-2 +managed\r\n"]];
		yield 'replaced earlier' => [true, [$server, $inactiveOwn], [$server, $inactiveOwn], ['1', "# blob-1 +managed\r\n"]];
		yield 'replaced earlier, now off' => [false, [$server, $inactiveOwn], [$inactiveServer, $inactiveOwn], ['1', "# blob-1\r\n"]];
		yield 'still running' => [true, [$own, $inactiveServer], [$own, $inactiveServer], null];
		yield 'was not running' => [true, [$inactiveOwn], [$server, $inactiveOwn], null];
		yield 'no script' => [true, [], [$server], ['new', "+managed\r\n"]];
		yield 'no script, off' => [false, [], [$server], null];
	}

	/**
	 * @dataProvider restoreProvider
	 */
	public function testSaveOutOfOfficeKeepsScriptRunning(bool $enabled, array $before, array $after, ?array $expected): void {
		$scripts = $before;
		$saved = null;
		$this->operations->method('vacationSupported')->willReturn(true);
		$this->operations->method('scriptSupported')->willReturn(true);
		$this->operations->method('scriptList')->willReturnCallback(static function () use (&$scripts): array {
			return $scripts;
		});
		$this->operations->method('scriptWritable')
			->willReturnCallback(static fn (string $identifier): bool => $identifier !== self::SERVER_SCRIPT_ID);
		$this->operations->method('scriptFetch')->willReturnCallback(static fn (string $blobId): string => "# $blobId\r\n");
		$this->operations->expects(self::once())
			->method('vacationModify')
			->willReturnCallback(static function () use (&$scripts, $after): void {
				$scripts = $after;
			});
		$this->operations->method('scriptModify')->willReturnCallback(static function (string $identifier, string $script) use (&$saved): void {
			$saved = [$identifier, $script];
		});
		$this->operations->method('scriptCreate')->willReturnCallback(static function (string $name, string $script) use (&$saved): void {
			$saved = ['new', $script];
		});
		$this->scriptEditor->method('removeOutOfOffice')->willReturnArgument(0);
		$this->scriptEditor->method('saveInclude')
			->willReturnCallback(static fn (string $script, string $name): string => ltrim("$script +$name"));

		$this->connector->saveOutOfOffice($this->account, new OutOfOfficeState($enabled, null, null, 'Away', 'Back soon'));

		self::assertSame($expected, $saved);
	}

	public function testSaveOutOfOfficeRemovesAutoresponderFromScript(): void {
		$this->operations->method('vacationSupported')->willReturn(true);
		$this->serverHasScripts([$this->script('1', 'nextcloud', true)]);
		$this->scriptEditor->method('removeOutOfOffice')->with('# blob-1')->willReturn('keep;');
		$this->operations->expects(self::once())->method('scriptModify')->with('1', "keep;\r\n");

		$this->connector->saveOutOfOffice($this->account, new OutOfOfficeState(true, null, null, 'Away', 'Back soon'));
	}

	public function manageSieveScriptProvider(): \Iterator {
		yield 'with autoresponder' => ['keep;', 1];
		yield 'without autoresponder' => ['# script', 0];
	}

	/**
	 * @dataProvider manageSieveScriptProvider
	 */
	public function testSaveOutOfOfficeRemovesAutoresponderFromManageSieveScript(string $newScript, int $expectedSaves): void {
		$this->mailAccount->setSieveEnabled(true);
		$this->operations->method('vacationSupported')->willReturn(true);
		$this->operations->expects(self::once())->method('vacationModify');
		$this->manageSieveConnector->method('fetchScript')->willReturn(new NamedSieveScript('nextcloud', '# script'));
		$this->scriptEditor->method('removeOutOfOffice')->with('# script')->willReturn($newScript);
		$this->manageSieveConnector->expects(self::exactly($expectedSaves))->method('saveScript')->with($this->account, $newScript);

		$this->connector->saveOutOfOffice($this->account, new OutOfOfficeState(true, null, null, 'Away', 'Back soon'));
	}
}
