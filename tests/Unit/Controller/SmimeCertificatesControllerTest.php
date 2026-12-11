<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\Controller;

use ChristophWurst\Nextcloud\Testing\TestCase;
use OCA\Mail\Controller\SmimeCertificatesController;
use OCA\Mail\Db\SmimeCertificate;
use OCA\Mail\Model\EnrichedSmimeCertificate;
use OCA\Mail\Service\SmimeService;
use OCP\AppFramework\Http;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;

final class SmimeCertificatesControllerTest extends TestCase {
	private SmimeService&MockObject $certificateService;

	private SmimeCertificatesController $controller;

	protected function setUp(): void {
		parent::setUp();

		$this->certificateService = $this->createMock(SmimeService::class);
		$this->controller = new SmimeCertificatesController(
			'mail',
			$this->createMock(IRequest::class),
			'user',
			$this->certificateService,
		);
	}

	private function createStoredCertificate(): SmimeCertificate {
		$certificate = new SmimeCertificate();
		$certificate->setId(42);
		$certificate->setUserId('user');
		$certificate->setEmailAddress('user@imap.localhost');
		$certificate->setCertificate('bogus');
		return $certificate;
	}

	public function testIndexReturnsErrorStateForUnreadableCertificate(): void {
		$certificate = $this->createStoredCertificate();
		$this->certificateService->expects(self::once())
			->method('findAllCertificates')
			->with('user')
			->willReturn([$certificate]);
		$this->certificateService->expects(self::once())
			->method('enrichCertificateOrError')
			->with($certificate)
			->willReturn(new EnrichedSmimeCertificate($certificate, null, 'Could not parse certificate'));

		$response = $this->controller->index();

		self::assertEquals(Http::STATUS_OK, $response->getStatus());
		$data = $response->getData()['data'];
		self::assertCount(1, $data);
		self::assertNull($data[0]->getInfo());
		self::assertSame('Could not parse certificate', $data[0]->getError());
		$json = $data[0]->jsonSerialize();
		self::assertNull($json['info']);
		self::assertSame('Could not parse certificate', $json['error']);
	}

	public function testDestroyDeletesUnreadableCertificate(): void {
		$this->certificateService->expects(self::once())
			->method('deleteCertificate')
			->with(42, 'user');

		$response = $this->controller->destroy(42);

		self::assertEquals(Http::STATUS_OK, $response->getStatus());
	}

	public function testIndexNullUser(): void {
		$serviceMock = $this->createServiceMock(SmimeCertificatesController::class, [
			'appName' => 'mail',
			'userId' => null,
		]);

		$response = $serviceMock->getService()->index();

		self::assertEquals(Http::STATUS_UNAUTHORIZED, $response->getStatus());
	}

	public function testDestroyNullUser(): void {
		$serviceMock = $this->createServiceMock(SmimeCertificatesController::class, [
			'appName' => 'mail',
			'userId' => null,
		]);

		$response = $serviceMock->getService()->destroy(1);

		self::assertEquals(Http::STATUS_UNAUTHORIZED, $response->getStatus());
	}

	public function testCreateNullUser(): void {
		$serviceMock = $this->createServiceMock(SmimeCertificatesController::class, [
			'appName' => 'mail',
			'userId' => null,
		]);

		$response = $serviceMock->getService()->create();

		self::assertEquals(Http::STATUS_UNAUTHORIZED, $response->getStatus());
	}
}
