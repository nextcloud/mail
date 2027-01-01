<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2023 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Unit\Controller;

use ChristophWurst\Nextcloud\Testing\ServiceMockObject;
use ChristophWurst\Nextcloud\Testing\TestCase;
use DateTimeImmutable;
use OCA\Mail\Account;
use OCA\Mail\Controller\OutOfOfficeController;
use OCA\Mail\Db\MailAccount;
use OCA\Mail\Http\JsonResponse;
use OCA\Mail\Service\OutOfOffice\OutOfOfficeState;
use OCP\AppFramework\Http;
use OCP\IUser;
use OCP\User\IAvailabilityCoordinator;

final class OutOfOfficeControllerTest extends TestCase {
	private ServiceMockObject $serviceMock;
	private OutOfOfficeController $outOfOfficeController;

	protected function setUp(): void {
		parent::setUp();

		$this->serviceMock = $this->createServiceMock(OutOfOfficeController::class, [
			'userId' => 'user',
		]);
		$this->outOfOfficeController = $this->serviceMock->getService();
	}

	public function followSystemDataProvider(): \Iterator {
		yield [false];
		yield [true];
	}

	/**
	 * @dataProvider followSystemDataProvider
	 */
	public function testFollowSystem(bool $followSystem): void {
		if (!interface_exists(IAvailabilityCoordinator::class)) {
			$this->markTestSkipped('Out-of-office feature is not available');
			return;
		}

		$container = $this->serviceMock->getParameter('container');
		$container->expects(self::once())
			->method('has')
			->with(IAvailabilityCoordinator::class)
			->willReturn(true);

		$user = $this->createStub(IUser::class);
		$user->method('getUID')->willReturn('user');
		$state = $this->createStub(OutOfOfficeState::class);

		$mailAccount = new MailAccount();
		$mailAccount->setId(1);
		$mailAccount->setUserId('user');
		$mailAccount->setOutOfOfficeFollowsSystem($followSystem);
		$account = new Account($mailAccount);

		$userSession = $this->serviceMock->getParameter('userSession');
		$userSession->expects(self::once())
			->method('getUser')
			->willReturn($user);
		$accountService = $this->serviceMock->getParameter('accountService');
		$accountService->expects(self::once())
			->method('findById')
			->with(1)
			->willReturn($account);
		$automationService = $this->serviceMock->getParameter('automationService');
		$automationService->expects(self::once())
			->method('saveOutOfOfficeFromSystem')
			->with($account, $user)
			->willReturn($state);

		$response = $this->outOfOfficeController->followSystem(1);
		self::assertEquals($response, JsonResponse::success($state));

		self::assertTrue($mailAccount->getOutOfOfficeFollowsSystem());
	}

	public function testFollowSystemWithoutOutOfOfficeFeature(): void {
		$container = $this->serviceMock->getParameter('container');
		$container->expects(self::once())
			->method('has')
			->with(IAvailabilityCoordinator::class)
			->willReturn(false);

		$response = $this->outOfOfficeController->followSystem(1);
		self::assertEquals($response, JsonResponse::fail([], Http::STATUS_NOT_IMPLEMENTED));
	}

	private function accountOf(string $userId): Account {
		$user = $this->createStub(IUser::class);
		$user->method('getUID')->willReturn('user');
		$this->serviceMock->getParameter('userSession')->method('getUser')->willReturn($user);
		$mailAccount = new MailAccount();
		$mailAccount->setId(1);
		$mailAccount->setUserId($userId);
		$account = new Account($mailAccount);
		$this->serviceMock->getParameter('accountService')->method('findById')->with(1)->willReturn($account);

		return $account;
	}

	public function stateProvider(): \Iterator {
		yield 'never configured' => [null];
		yield 'configured' => [new OutOfOfficeState(true, new DateTimeImmutable('2026-12-01'), null, 'Away', 'Back soon')];
	}

	/**
	 * @dataProvider stateProvider
	 */
	public function testGetState(?OutOfOfficeState $state): void {
		$this->serviceMock->getParameter('automationService')
			->expects(self::once())
			->method('fetchOutOfOffice')
			->with($this->accountOf('user'))
			->willReturn($state);

		$response = $this->outOfOfficeController->getState(1);

		self::assertEquals(JsonResponse::success(['state' => $state]), $response);
	}

	public function testGetStateOfOtherUser(): void {
		$this->accountOf('someone-else');
		$this->serviceMock->getParameter('automationService')->expects(self::never())->method('fetchOutOfOffice');

		$response = $this->outOfOfficeController->getState(1);

		self::assertEquals(Http::STATUS_NOT_FOUND, $response->getStatus());
	}

	public function testUpdateStopsFollowingSystem(): void {
		$account = $this->accountOf('user');
		$account->getMailAccount()->setOutOfOfficeFollowsSystem(true);
		$state = new OutOfOfficeState(true, new DateTimeImmutable('2026-12-01'), null, 'Away', 'Back soon');
		$automationService = $this->serviceMock->getParameter('automationService');
		$automationService->expects(self::once())->method('saveOutOfOffice')->with($account, $state);
		$automationService->method('fetchOutOfOffice')->willReturn($state);

		$response = $this->outOfOfficeController->update(1, true, '2026-12-01', null, 'Away', 'Back soon');

		self::assertEquals(JsonResponse::success(['state' => $state]), $response);
		self::assertFalse($account->getMailAccount()->getOutOfOfficeFollowsSystem());
	}
}
