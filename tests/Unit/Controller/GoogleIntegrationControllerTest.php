<?php

declare(strict_types=1);

/*
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\Controller;

use ChristophWurst\Nextcloud\Testing\TestCase;
use OCA\Mail\Account;
use OCA\Mail\Controller\GoogleIntegrationController;
use OCA\Mail\Db\MailAccount;
use OCA\Mail\Exception\InvalidOauthStateException;
use OCA\Mail\Http\JsonResponse;
use OCA\Mail\Http\OauthDoneResponse;
use OCA\Mail\IMAP\MailboxSync;
use OCA\Mail\Integration\GoogleIntegration;
use OCA\Mail\Service\AccountService;
use OCA\Mail\Service\OauthStateService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;

final class GoogleIntegrationControllerTest extends TestCase {
	private GoogleIntegration&MockObject $googleIntegration;
	private AccountService&MockObject $accountService;
	private LoggerInterface&MockObject $logger;
	private MailboxSync&MockObject $mailboxSync;
	private OauthStateService&MockObject $oauthStateService;
	private GoogleIntegrationController $controller;

	protected function setUp(): void {
		parent::setUp();

		$this->googleIntegration = $this->createMock(GoogleIntegration::class);
		$this->accountService = $this->createMock(AccountService::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->mailboxSync = $this->createMock(MailboxSync::class);
		$this->oauthStateService = $this->createMock(OauthStateService::class);

		$this->controller = $this->createController('alice');
	}

	private function createController(?string $userId): GoogleIntegrationController {
		return new GoogleIntegrationController(
			$this->createMock(IRequest::class),
			$userId,
			$this->googleIntegration,
			$this->accountService,
			$this->logger,
			$this->mailboxSync,
			$this->oauthStateService,
		);
	}

	public function testOauthRedirectProviderErrorIsLoggedAndReportsFailure(): void {
		$this->logger->expects($this->once())
			->method('warning')
			->with($this->stringContains('authorization failed'), [
				'error' => 'access_denied',
				'description' => '',
			]);
		$this->oauthStateService->expects($this->never())->method('validateAndConsume');
		$this->googleIntegration->expects($this->never())->method('finishConnect');

		$response = $this->controller->oauthRedirect(null, 'the-state', null, 'access_denied');

		$this->assertOauthDone($response, true);
	}

	public function testOauthRedirectWithoutUserReportsFailure(): void {
		$this->googleIntegration->expects($this->never())->method('finishConnect');

		$response = $this->createController(null)->oauthRedirect('the-code', 'the-state', 'the-scope', null);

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
		$this->googleIntegration->expects($this->never())->method('finishConnect');

		$response = $this->controller->oauthRedirect('the-code', 'bad-state', 'the-scope', null);

		$this->assertOauthDone($response, true);
	}

	public function testOauthRedirectStoresTokensAndSyncs(): void {
		$mailAccount = new MailAccount();
		$account = new Account($mailAccount);
		$this->oauthStateService->method('validateAndConsume')->with('good-state', 'alice')->willReturn(42);
		$this->accountService->method('find')->with('alice', 42)->willReturn($account);
		$this->googleIntegration->expects($this->once())
			->method('finishConnect')
			->with($account, 'the-code')
			->willReturn($account);
		$this->accountService->expects($this->once())->method('update')->with($mailAccount);
		$this->mailboxSync->expects($this->once())->method('sync')->with($account, $this->logger);

		$response = $this->controller->oauthRedirect('the-code', 'good-state', 'the-scope', null);

		$this->assertOauthDone($response, false);
	}

	public function testConfigure(): void {
		$this->googleIntegration->expects($this->once())
			->method('configure')
			->with('client-id', 'client-secret');

		$response = $this->controller->configure('client-id', 'client-secret');

		$this->assertEquals(JsonResponse::success(['clientId' => 'client-id']), $response);
	}

	public function testConfigureWithoutClientSecret(): void {
		$this->googleIntegration->expects($this->never())->method('configure');

		$response = $this->controller->configure('client-id', '');

		$this->assertEquals(JsonResponse::fail(null, Http::STATUS_UNPROCESSABLE_ENTITY), $response);
	}

	public function testUnlink(): void {
		$this->googleIntegration->expects($this->once())->method('unlink');

		$response = $this->controller->unlink();

		$this->assertEquals(JsonResponse::success([]), $response);
	}

	private function assertOauthDone(Response $response, bool $failed): void {
		$this->assertInstanceOf(OauthDoneResponse::class, $response);
		$this->assertSame($failed, $response->getParams()['failed']);
	}
}
