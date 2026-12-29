<?php

declare(strict_types=1);

/*
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\Controller;

use ChristophWurst\Nextcloud\Testing\TestCase;
use OCA\Mail\Account;
use OCA\Mail\Controller\MicrosoftIntegrationController;
use OCA\Mail\Db\MailAccount;
use OCA\Mail\Exception\InvalidOauthStateException;
use OCA\Mail\Http\JsonResponse;
use OCA\Mail\Http\OauthDoneResponse;
use OCA\Mail\Integration\MicrosoftIntegration;
use OCA\Mail\Service\AccountService;
use OCA\Mail\Service\OauthStateService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;

final class MicrosoftIntegrationControllerTest extends TestCase {
	private AccountService&MockObject $accountService;
	private MicrosoftIntegration&MockObject $microsoftIntegration;
	private LoggerInterface&MockObject $logger;
	private OauthStateService&MockObject $oauthStateService;
	private MicrosoftIntegrationController $controller;

	protected function setUp(): void {
		parent::setUp();

		$this->accountService = $this->createMock(AccountService::class);
		$this->microsoftIntegration = $this->createMock(MicrosoftIntegration::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->oauthStateService = $this->createMock(OauthStateService::class);

		$this->controller = $this->createController('alice');
	}

	private function createController(?string $userId): MicrosoftIntegrationController {
		return new MicrosoftIntegrationController(
			$this->createMock(IRequest::class),
			$userId,
			$this->accountService,
			$this->microsoftIntegration,
			$this->logger,
			$this->oauthStateService,
		);
	}

	public function testOauthRedirectProviderErrorIsLoggedAndReportsFailure(): void {
		$this->logger->expects($this->once())
			->method('warning')
			->with($this->stringContains('authorization failed'), [
				'error' => 'invalid_request',
				'description' => 'AADSTS50194: Application is not configured as a multi-tenant application.',
			]);
		$this->oauthStateService->expects($this->never())->method('validateAndConsume');
		$this->microsoftIntegration->expects($this->never())->method('finishConnect');

		$response = $this->controller->oauthRedirect(null, 'the-state', null, 'invalid_request', 'AADSTS50194: Application is not configured as a multi-tenant application.');

		$this->assertOauthDone($response, true);
	}

	public function testOauthRedirectWithoutUserReportsFailure(): void {
		$this->microsoftIntegration->expects($this->never())->method('finishConnect');

		$response = $this->createController(null)->oauthRedirect('the-code', 'the-state', null, null);

		$this->assertOauthDone($response, true);
	}

	public function testOauthRedirectWithoutCodeReportsFailure(): void {
		$this->oauthStateService->expects($this->never())->method('validateAndConsume');

		$response = $this->controller->oauthRedirect(null, null, null, null);

		$this->assertOauthDone($response, true);
	}

	public function testOauthRedirectInvalidStateReportsFailure(): void {
		$this->oauthStateService->method('validateAndConsume')
			->willThrowException(new InvalidOauthStateException());
		$this->microsoftIntegration->expects($this->never())->method('finishConnect');

		$response = $this->controller->oauthRedirect('the-code', 'bad-state', null, null);

		$this->assertOauthDone($response, true);
	}

	public function testOauthRedirectStoresTokens(): void {
		$mailAccount = new MailAccount();
		$account = new Account($mailAccount);
		$this->oauthStateService->method('validateAndConsume')->with('good-state', 'alice')->willReturn(42);
		$this->accountService->method('find')->with('alice', 42)->willReturn($account);
		$this->microsoftIntegration->expects($this->once())
			->method('finishConnect')
			->with($account, 'the-code')
			->willReturn($account);
		$this->accountService->expects($this->once())->method('update')->with($mailAccount);

		$response = $this->controller->oauthRedirect('the-code', 'good-state', null, null);

		$this->assertOauthDone($response, false);
	}

	public function testConfigure(): void {
		$this->microsoftIntegration->expects($this->once())
			->method('configure')
			->with('tenant', 'client-id', 'client-secret');

		$response = $this->controller->configure('tenant', 'client-id', 'client-secret');

		$this->assertEquals(JsonResponse::success(['clientId' => 'client-id']), $response);
	}

	public function testConfigureWithoutClientSecret(): void {
		$this->microsoftIntegration->expects($this->never())->method('configure');

		$response = $this->controller->configure('tenant', 'client-id', '');

		$this->assertEquals(JsonResponse::fail(null, Http::STATUS_UNPROCESSABLE_ENTITY), $response);
	}

	public function testUnlink(): void {
		$this->microsoftIntegration->expects($this->once())->method('unlink');

		$response = $this->controller->unlink();

		$this->assertEquals(JsonResponse::success([]), $response);
	}

	private function assertOauthDone(Response $response, bool $failed): void {
		$this->assertInstanceOf(OauthDoneResponse::class, $response);
		$this->assertSame($failed, $response->getParams()['failed']);
	}
}
