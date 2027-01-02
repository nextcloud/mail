<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\JMAP;

use ChristophWurst\Nextcloud\Testing\TestCase;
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

	public function outOfOfficeProvider(): \Iterator {
		yield 'fetch' => ['fetchOutOfOffice', [], false];
		yield 'fetch with ManageSieve' => ['fetchOutOfOffice', [], true];
		yield 'save' => ['saveOutOfOffice', [new OutOfOfficeState(false, null, null, '', '')], false];
		yield 'save with ManageSieve' => ['saveOutOfOffice', [new OutOfOfficeState(false, null, null, '', '')], true];
	}

	/**
	 * @dataProvider outOfOfficeProvider
	 */
	public function testOutOfOfficeNotSupported(string $method, array $arguments, bool $sieveEnabled): void {
		$this->mailAccount->setSieveEnabled($sieveEnabled);
		$this->manageSieveConnector->expects(self::never())->method($method);

		$this->expectException(ClientException::class);
		$this->connector->$method($this->account, ...$arguments);
	}
}
