<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2016-2024 Nextcloud GmbH and Nextcloud contributors
 * SPDX-FileCopyrightText: 2016 ownCloud, Inc.
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Mail\Tests\Unit\Controller;

use ChristophWurst\Nextcloud\Testing\TestCase;
use OCA\Mail\Controller\AutoCompleteController;
use OCA\Mail\Service\AutoCompletion\AutoCompleteService;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;

final class AutoCompleteControllerTest extends TestCase {
	private IRequest&MockObject $request;
	private AutoCompleteService&MockObject $service;
	private $controller;

	protected function setUp(): void {
		parent::setUp();

		$this->request = $this->getMockBuilder(IRequest::class)->getMock();
		$this->service = $this->getMockBuilder(AutoCompleteService::class)
			->disableOriginalConstructor()
			->getMock();
		$this->controller = new AutoCompleteController(
			'mail',
			$this->request,
			$this->service,
			'testuser'
		);
	}

	public function testAutoComplete(): void {
		$term = 'john d';
		$result = [
			'id' => 13,
			'label' => 'johne doe',
			'value' => 'johne doe <john@doe.com>',
		];

		$this->service->expects($this->once())
			->method('findMatches')
			->with(
				'testuser',
				$term
			)
			->willReturn($result);

		$response = $this->controller->index($term);

		$this->assertEquals((new JSONResponse($result))->getData(), $response->getData());
	}
}
