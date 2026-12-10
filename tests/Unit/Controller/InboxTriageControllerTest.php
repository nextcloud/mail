<?php

declare(strict_types=1);

/*
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\Controller;

use ChristophWurst\Nextcloud\Testing\TestCase;
use OCA\Mail\Controller\InboxTriageController;
use OCA\Mail\Http\JsonResponse;
use OCA\Mail\Service\AiIntegrations\InboxTriageService;
use OCP\AppFramework\Http;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;

final class InboxTriageControllerTest extends TestCase {

	private InboxTriageService&MockObject $triageService;

	protected function setUp(): void {
		parent::setUp();

		$this->triageService = $this->createMock(InboxTriageService::class);
	}

	private function createController(?string $userId): InboxTriageController {
		return new InboxTriageController('mail', $this->createMock(IRequest::class), $userId, $this->triageService);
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
}
