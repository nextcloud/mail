<?php

declare(strict_types=1);

/*
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\BackgroundJob;

use ChristophWurst\Nextcloud\Testing\TestCase;
use OCA\Mail\Account;
use OCA\Mail\BackgroundJob\InboxTriageJob;
use OCA\Mail\Db\MailAccount;
use OCA\Mail\Exception\ClientException;
use OCA\Mail\Exception\ServiceException;
use OCA\Mail\Service\AccountService;
use OCA\Mail\Service\AiIntegrations\InboxTriageService;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;

final class InboxTriageJobTest extends TestCase {

	private const ARGUMENT = [
		InboxTriageJob::PARAM_USER_ID => 'alice',
		InboxTriageJob::PARAM_ACCOUNT_ID => 1,
	];

	private LoggerInterface&MockObject $logger;
	private AccountService&MockObject $accountService;
	private InboxTriageService&MockObject $triageService;
	private InboxTriageJob $job;

	protected function setUp(): void {
		parent::setUp();

		$this->logger = $this->createMock(LoggerInterface::class);
		$this->accountService = $this->createMock(AccountService::class);
		$this->triageService = $this->createMock(InboxTriageService::class);
		$this->job = new InboxTriageJob(
			$this->createMock(ITimeFactory::class),
			$this->logger,
			$this->accountService,
			$this->triageService,
		);
	}

	private function createAccount(bool $triageEnabled): Account {
		$mailAccount = new MailAccount();
		$mailAccount->setTriageEnabled($triageEnabled);
		return new Account($mailAccount);
	}

	public function testRun(): void {
		$account = $this->createAccount(true);
		$this->triageService->method('isAvailable')->willReturn(true);
		$this->accountService->method('find')->with('alice', 1)->willReturn($account);
		$this->triageService->expects(self::once())->method('classify')->with($account);

		$this->job->run(self::ARGUMENT);
	}

	public function testRunWhenUnavailable(): void {
		$this->triageService->method('isAvailable')->willReturn(false);
		$this->accountService->expects(self::never())->method('find');
		$this->triageService->expects(self::never())->method('classify');

		$this->job->run(self::ARGUMENT);
	}

	public function testRunForDeletedAccount(): void {
		$this->triageService->method('isAvailable')->willReturn(true);
		$this->accountService->method('find')->willThrowException(new ClientException());
		$this->triageService->expects(self::never())->method('classify');

		$this->job->run(self::ARGUMENT);
	}

	public function testRunWhenTriageWasDisabled(): void {
		$this->triageService->method('isAvailable')->willReturn(true);
		$this->accountService->method('find')->willReturn($this->createAccount(false));
		$this->triageService->expects(self::never())->method('classify');

		$this->job->run(self::ARGUMENT);
	}

	public function testRunLogsFailure(): void {
		$this->triageService->method('isAvailable')->willReturn(true);
		$this->accountService->method('find')->willReturn($this->createAccount(true));
		$this->triageService->method('classify')->willThrowException(new ServiceException('No output'));
		$this->logger->expects(self::once())->method('warning');

		$this->job->run(self::ARGUMENT);
	}
}
