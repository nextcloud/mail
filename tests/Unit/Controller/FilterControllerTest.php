<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\Controller;

use ChristophWurst\Nextcloud\Testing\TestCase;
use OCA\Mail\Account;
use OCA\Mail\Controller\FilterController;
use OCA\Mail\Db\MailAccount;
use OCA\Mail\Service\AccountService;
use OCA\Mail\Service\AutomationService;
use OCA\Mail\Service\DelegationService;
use OCP\AppFramework\Http;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;

final class FilterControllerTest extends TestCase {
	private IRequest&MockObject $request;
	private AutomationService&MockObject $automationService;
	private AccountService&MockObject $accountService;
	private DelegationService&MockObject $delegationService;
	private FilterController $controller;
	private string $userId = 'jane';

	protected function setUp(): void {
		parent::setUp();

		$this->request = $this->createMock(IRequest::class);
		$this->automationService = $this->createMock(AutomationService::class);
		$this->accountService = $this->createMock(AccountService::class);
		$this->delegationService = $this->createMock(DelegationService::class);
		$this->delegationService->method('resolveAccountUserId')
			->willReturn($this->userId);

		$this->controller = new FilterController(
			$this->request,
			$this->userId,
			$this->automationService,
			$this->accountService,
			$this->delegationService,
		);
	}

	public function testGetFilters(): void {
		$mailAccount = new MailAccount();
		$mailAccount->setUserId($this->userId);
		$account = new Account($mailAccount);
		$this->accountService->method('findById')->with(42)->willReturn($account);
		$this->automationService->expects(self::once())
			->method('fetchFilters')
			->with($account)
			->willReturn(['filter1']);

		$response = $this->controller->getFilters(42);

		self::assertEquals(Http::STATUS_OK, $response->getStatus());
		self::assertSame(['filter1'], $response->getData());
	}

	public function testGetFiltersNotFound(): void {
		$mailAccount = new MailAccount();
		$mailAccount->setUserId('someone-else');
		$this->accountService->method('findById')->willReturn(new Account($mailAccount));
		$this->automationService->expects(self::never())->method('fetchFilters');

		$response = $this->controller->getFilters(42);

		self::assertEquals(Http::STATUS_NOT_FOUND, $response->getStatus());
	}

	public function testUpdateFilters(): void {
		$accountId = 42;
		$mailAccount = new MailAccount();
		$mailAccount->setUserId($this->userId);
		$account = new Account($mailAccount);
		$this->accountService->expects(self::once())
			->method('findById')
			->with($accountId)
			->willReturn($account);
		$this->automationService->expects(self::once())
			->method('saveFilters')
			->with($account, ['filter1']);

		$response = $this->controller->updateFilters($accountId, ['filter1']);

		self::assertEquals(Http::STATUS_OK, $response->getStatus());
	}

	public function testUpdateFiltersNotFound(): void {
		$accountId = 42;
		$mailAccount = new MailAccount();
		$mailAccount->setUserId('someone-else');
		$account = new Account($mailAccount);
		$this->accountService->expects(self::once())
			->method('findById')
			->with($accountId)
			->willReturn($account);
		$this->automationService->expects(self::never())
			->method('saveFilters');

		$response = $this->controller->updateFilters($accountId, []);

		self::assertEquals(Http::STATUS_NOT_FOUND, $response->getStatus());
	}
}
