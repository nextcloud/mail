<?php

declare(strict_types=1);

/*
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\Controller;

use ChristophWurst\Nextcloud\Testing\TestCase;
use OCA\Mail\Controller\GovernanceLabelsController;
use OCA\Mail\Http\JsonResponse;
use OCA\Mail\Service\GovernanceLabelService;
use OCP\AppFramework\Http;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;

final class GovernanceLabelsControllerTest extends TestCase {
	private GovernanceLabelService&MockObject $governanceLabelService;

	protected function setUp(): void {
		parent::setUp();

		$this->governanceLabelService = $this->createMock(GovernanceLabelService::class);
	}

	private function createController(?string $userId): GovernanceLabelsController {
		return new GovernanceLabelsController(
			'mail',
			$this->createMock(IRequest::class),
			$this->governanceLabelService,
			$userId,
		);
	}

	public function testIndex(): void {
		$label = [
			'id' => '42',
			'name' => 'Confidential',
			'description' => null,
			'color' => '#ff0000',
			'priority' => 1,
			'reasonRequired' => false,
		];
		$this->governanceLabelService->expects(self::once())
			->method('getAssignableLabels')
			->with('alice')
			->willReturn([$label]);

		$response = $this->createController('alice')->index();

		self::assertEquals(JsonResponse::success([$label]), $response);
	}

	public function testIndexWithoutUser(): void {
		$this->governanceLabelService->expects(self::never())
			->method('getAssignableLabels');

		$response = $this->createController(null)->index();

		self::assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
	}
}
