<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\Listener;

use ChristophWurst\Nextcloud\Testing\TestCase;
use DateTimeImmutable;
use OCA\Mail\Account;
use OCA\Mail\Db\MailAccount;
use OCA\Mail\Exception\ServiceException;
use OCA\Mail\Listener\OutOfOfficeListener;
use OCA\Mail\Service\AccountService;
use OCA\Mail\Service\AutomationService;
use OCA\Mail\Service\OutOfOffice\OutOfOfficeState;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IUser;
use OCP\User\Events\OutOfOfficeChangedEvent;
use OCP\User\Events\OutOfOfficeClearedEvent;
use OCP\User\Events\OutOfOfficeEndedEvent;
use OCP\User\Events\OutOfOfficeScheduledEvent;
use OCP\User\Events\OutOfOfficeStartedEvent;
use OCP\User\IOutOfOfficeData;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;

final class OutOfOfficeListenerTest extends TestCase {
	private const START = 1000;
	private const END = 2000;

	private AccountService&MockObject $accountService;
	private AutomationService&MockObject $automationService;
	private LoggerInterface&MockObject $logger;
	private ITimeFactory&MockObject $timeFactory;
	private OutOfOfficeListener $listener;

	protected function setUp(): void {
		parent::setUp();

		$this->accountService = $this->createMock(AccountService::class);
		$this->automationService = $this->createMock(AutomationService::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->timeFactory = $this->createMock(ITimeFactory::class);

		$this->listener = new OutOfOfficeListener(
			$this->accountService,
			$this->automationService,
			$this->logger,
			$this->timeFactory,
		);
	}

	private function account(bool $followsSystem): Account {
		$mailAccount = new MailAccount();
		$mailAccount->setUserId('user');
		$mailAccount->setOutOfOfficeFollowsSystem($followsSystem);

		return new Account($mailAccount);
	}

	private function absence(): IOutOfOfficeData {
		$user = $this->createStub(IUser::class);
		$user->method('getUID')->willReturn('user');
		$data = $this->createStub(IOutOfOfficeData::class);
		$data->method('getUser')->willReturn($user);
		$data->method('getStartDate')->willReturn(self::START);
		$data->method('getEndDate')->willReturn(self::END);
		$data->method('getMessage')->willReturn('Back soon');

		return $data;
	}

	public function eventProvider(): \Iterator {
		yield 'started' => [OutOfOfficeStartedEvent::class, self::START - 1, true];
		yield 'ended' => [OutOfOfficeEndedEvent::class, self::END - 1, false];
		yield 'cleared' => [OutOfOfficeClearedEvent::class, self::START, false];
		yield 'scheduled for later' => [OutOfOfficeScheduledEvent::class, self::START - 1, false];
		yield 'changed while running' => [OutOfOfficeChangedEvent::class, self::START, true];
		yield 'changed when over' => [OutOfOfficeChangedEvent::class, self::END, false];
	}

	/**
	 * @dataProvider eventProvider
	 */
	public function testSavesAbsence(string $eventClass, int $now, bool $expectedEnabled): void {
		$following = $this->account(true);
		$this->timeFactory->method('getTime')->willReturn($now);
		$this->accountService->method('findByUserId')->with('user')->willReturn([$this->account(false), $following]);
		$this->automationService->expects(self::once())
			->method('saveOutOfOffice')
			->with($following, new OutOfOfficeState(
				$expectedEnabled,
				new DateTimeImmutable('@' . self::START),
				new DateTimeImmutable('@' . self::END),
				OutOfOfficeState::DEFAULT_SUBJECT,
				'Back soon',
			));

		$this->listener->handle(new $eventClass($this->absence()));
	}

	public function testContinuesAfterFailure(): void {
		$this->accountService->method('findByUserId')->willReturn([$this->account(true), $this->account(true)]);
		$this->automationService->expects(self::exactly(2))
			->method('saveOutOfOffice')
			->willThrowException(new ServiceException('Server is gone'));
		$this->logger->expects(self::exactly(2))->method('error');

		$this->listener->handle(new OutOfOfficeStartedEvent($this->absence()));
	}
}
