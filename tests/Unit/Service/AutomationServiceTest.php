<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\Service;

use ChristophWurst\Nextcloud\Testing\TestCase;
use DateTimeImmutable;
use InvalidArgumentException;
use OCA\Mail\Account;
use OCA\Mail\AuditLog\AuditLogger;
use OCA\Mail\Contracts\IAutomationConnector;
use OCA\Mail\Db\MailAccount;
use OCA\Mail\Exception\InvalidFilterException;
use OCA\Mail\Exception\ScriptRejectedException;
use OCA\Mail\Exception\ServiceException;
use OCA\Mail\IMAP\ImapFlag;
use OCA\Mail\Protocol\ProtocolFactory;
use OCA\Mail\Service\AutomationService;
use OCA\Mail\Service\MailFilter\FilterBuilder;
use OCA\Mail\Service\MailFilter\FilterValidator;
use OCA\Mail\Service\OutOfOffice\OutOfOfficeState;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IUser;
use OCP\User\IAvailabilityCoordinator;
use OCP\User\IOutOfOfficeData;
use PHPUnit\Framework\MockObject\MockObject;

final class AutomationServiceTest extends TestCase {
	private const NOW = 1500;

	private IAutomationConnector&MockObject $connector;
	private AuditLogger&MockObject $auditLogger;
	private IAvailabilityCoordinator&MockObject $availabilityCoordinator;
	private IUser&MockObject $user;
	private MailAccount $mailAccount;
	private Account $account;
	private AutomationService $service;

	protected function setUp(): void {
		parent::setUp();

		$this->connector = $this->createMock(IAutomationConnector::class);
		$this->auditLogger = $this->createMock(AuditLogger::class);
		$this->availabilityCoordinator = $this->createMock(IAvailabilityCoordinator::class);
		$timeFactory = $this->createMock(ITimeFactory::class);
		$timeFactory->method('getTime')
			->willReturn(self::NOW);
		$this->user = $this->createMock(IUser::class);
		$this->user->method('getUID')
			->willReturn('alice');
		$this->mailAccount = new MailAccount();
		$this->mailAccount->setId(1);
		$this->mailAccount->setUserId('alice');
		$this->mailAccount->setOutOfOfficeFollowsSystem(true);
		$this->account = new Account($this->mailAccount);
		$protocolFactory = $this->createMock(ProtocolFactory::class);
		$protocolFactory->method('automationConnector')
			->with($this->account)
			->willReturn($this->connector);

		$this->service = new AutomationService(
			$protocolFactory,
			new FilterValidator(),
			new FilterBuilder(new ImapFlag()),
			$this->auditLogger,
			$timeFactory,
			$this->availabilityCoordinator,
		);
	}

	private function absence(int $start, int $end): IOutOfOfficeData {
		$absence = $this->createMock(IOutOfOfficeData::class);
		$absence->method('getStartDate')->willReturn($start);
		$absence->method('getEndDate')->willReturn($end);
		$absence->method('getMessage')->willReturn('Back soon');
		return $absence;
	}

	public function testSaveFilters(): void {
		$filters = json_decode(file_get_contents(__DIR__ . '/../../data/mail-filter/builder9.json'), true);
		$this->connector->expects(self::once())
			->method('saveFilters')
			->with($this->account, $filters);
		$this->auditLogger->expects(self::once())
			->method('filtersUpdated')
			->with($this->mailAccount, ['alice@example.org']);

		$this->service->saveFilters($this->account, $filters);
	}

	public function testSaveInvalidFilters(): void {
		$this->connector->expects(self::never())
			->method('saveFilters');
		$this->auditLogger->expects(self::never())
			->method('filtersUpdated');

		$this->expectException(InvalidFilterException::class);
		$this->service->saveFilters($this->account, [['name' => 'Marketing']]);
	}

	public function testSaveFiltersRejected(): void {
		$this->connector->method('saveFilters')
			->willThrowException(new ScriptRejectedException('syntax error'));
		$this->auditLogger->expects(self::never())
			->method('filtersUpdated');

		$this->expectException(ScriptRejectedException::class);
		$this->service->saveFilters($this->account, []);
	}

	public function testSaveScript(): void {
		$this->connector->expects(self::once())
			->method('saveScript')
			->with($this->account, '# foo bar');
		$this->auditLogger->expects(self::once())
			->method('sieveScriptUpdated')
			->with(1, 'alice');

		$this->service->saveScript($this->account, '# foo bar');
	}

	public function testSaveScriptRejected(): void {
		$this->connector->method('saveScript')
			->willThrowException(new ScriptRejectedException('syntax error'));
		$this->auditLogger->expects(self::never())
			->method('sieveScriptUpdated');

		$this->expectException(ScriptRejectedException::class);
		$this->service->saveScript($this->account, 'foo');
	}

	public function runningAbsenceProvider(): \Iterator {
		yield 'in the middle' => [1000, 2000];
		yield 'starts now' => [self::NOW, 2000];
	}

	/**
	 * @dataProvider runningAbsenceProvider
	 */
	public function testSaveFromSystemDuringAbsence(int $start, int $end): void {
		$this->availabilityCoordinator->method('getCurrentOutOfOfficeData')
			->with($this->user)
			->willReturn($this->absence($start, $end));
		$expected = new OutOfOfficeState(
			true,
			new DateTimeImmutable("@$start"),
			new DateTimeImmutable("@$end"),
			'Re: ${subject}',
			'Back soon',
		);
		$this->connector->expects(self::once())
			->method('saveOutOfOffice')
			->with($this->account, $expected);

		$state = $this->service->saveOutOfOfficeFromSystem($this->account, $this->user);

		self::assertEquals($expected, $state);
	}

	public function noRunningAbsenceProvider(): \Iterator {
		yield 'none' => [null];
		yield 'over' => [[1000, 1250]];
		yield 'ends now' => [[1000, self::NOW]];
		yield 'not started' => [[1750, 2000]];
	}

	/**
	 * @dataProvider noRunningAbsenceProvider
	 */
	public function testSaveFromSystemWithoutRunningAbsence(?array $dates): void {
		$this->availabilityCoordinator->method('getCurrentOutOfOfficeData')
			->willReturn($dates === null ? null : $this->absence(...$dates));
		$this->connector->method('fetchOutOfOffice')
			->with($this->account)
			->willReturn(new OutOfOfficeState(true, null, null, 'Away', 'Back soon'));
		$this->connector->expects(self::once())
			->method('saveOutOfOffice')
			->with($this->account, new OutOfOfficeState(false, null, null, 'Away', 'Back soon'));

		$state = $this->service->saveOutOfOfficeFromSystem($this->account, $this->user);

		self::assertNull($state);
	}

	public function inactiveStateProvider(): \Iterator {
		yield 'never configured' => [null];
		yield 'already disabled' => [new OutOfOfficeState(false, null, null, 'Away', 'Back soon')];
	}

	/**
	 * @dataProvider inactiveStateProvider
	 */
	public function testSaveFromSystemWithNothingToDisable(?OutOfOfficeState $state): void {
		$this->connector->method('fetchOutOfOffice')
			->willReturn($state);
		$this->connector->expects(self::never())
			->method('saveOutOfOffice');

		$result = $this->service->saveOutOfOfficeFromSystem($this->account, $this->user);

		self::assertNull($result);
	}

	public function testSaveFromSystemWhenNotFollowing(): void {
		$this->mailAccount->setOutOfOfficeFollowsSystem(false);
		$this->connector->expects(self::never())
			->method(self::anything());

		$this->expectException(InvalidArgumentException::class);
		$this->service->saveOutOfOfficeFromSystem($this->account, $this->user);
	}

	public function testSaveFromSystemOfAnotherUser(): void {
		$this->mailAccount->setUserId('bob');
		$this->connector->expects(self::never())
			->method(self::anything());

		$this->expectException(ServiceException::class);
		$this->service->saveOutOfOfficeFromSystem($this->account, $this->user);
	}
}
