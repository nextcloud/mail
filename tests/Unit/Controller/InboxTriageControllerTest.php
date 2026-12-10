<?php

declare(strict_types=1);

/*
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\Controller;

use ChristophWurst\Nextcloud\Testing\TestCase;
use OCA\Mail\Controller\InboxTriageController;
use OCA\Mail\Db\Message;
use OCA\Mail\Http\JsonResponse;
use OCA\Mail\Service\AiIntegrations\InboxTriageService;
use OCA\Mail\Service\MailManager;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;

final class InboxTriageControllerTest extends TestCase {

	private InboxTriageService&MockObject $triageService;
	private MailManager&MockObject $mailManager;

	protected function setUp(): void {
		parent::setUp();

		$this->triageService = $this->createMock(InboxTriageService::class);
		$this->mailManager = $this->createMock(MailManager::class);
	}

	private function createController(?string $userId): InboxTriageController {
		return new InboxTriageController('mail', $this->createMock(IRequest::class), $userId, $this->triageService, $this->mailManager);
	}

	public function testIndex(): void {
		$triage = ['pending' => true, 'messages' => []];
		$this->triageService->method('isAvailable')->willReturn(true);
		$this->triageService->expects(self::once())
			->method('getTriage')
			->with('alice')
			->willReturn($triage);

		$response = $this->createController('alice')->index();

		self::assertEquals(JsonResponse::success($triage), $response);
	}

	public function testIndexUnavailable(): void {
		$this->triageService->method('isAvailable')->willReturn(false);
		$this->triageService->expects(self::never())->method('getTriage');

		$response = $this->createController('alice')->index();

		self::assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
	}

	public function testIndexWithoutUser(): void {
		$this->triageService->expects(self::never())->method('getTriage');

		$response = $this->createController(null)->index();

		self::assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
	}

	public function testUpdate(): void {
		$message = new Message();
		$this->mailManager->method('getMessage')->with('alice', 12)->willReturn($message);
		$this->triageService->expects(self::once())
			->method('moveMessage')
			->with('alice', $message, 'invoice');

		$response = $this->createController('alice')->update(12, 'invoice');

		self::assertSame(Http::STATUS_OK, $response->getStatus());
	}

	public function testUpdateUnknownCategory(): void {
		$this->triageService->expects(self::never())->method('moveMessage');

		$response = $this->createController('alice')->update(12, 'spam');

		self::assertSame(Http::STATUS_UNPROCESSABLE_ENTITY, $response->getStatus());
	}

	public function testUpdateForeignMessage(): void {
		$this->mailManager->method('getMessage')->willThrowException(new DoesNotExistException(''));
		$this->triageService->expects(self::never())->method('moveMessage');

		$response = $this->createController('alice')->update(12, 'invoice');

		self::assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
	}

	public function testUpdateWithoutUser(): void {
		$this->triageService->expects(self::never())->method('moveMessage');

		$response = $this->createController(null)->update(12, 'invoice');

		self::assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
	}
}
