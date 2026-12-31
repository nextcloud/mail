<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2019 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\Controller;

use ChristophWurst\Nextcloud\Testing\ServiceMockObject;
use OCA\Mail\AppInfo\Application;
use OCA\Mail\ConfigLexicon;
use OCA\Mail\Controller\SettingsController;
use OCA\Mail\Db\Provisioning;
use OCA\Mail\Exception\ValidationException;
use OCA\Mail\Http\JsonResponse as HttpJsonResponse;
use OCA\Mail\Tests\Integration\TestCase;
use OCP\AppFramework\Http\JSONResponse;

final class SettingsControllerTest extends TestCase {
	/** @var ServiceMockObject */
	private $mock;

	/** @var SettingsController */
	private $controller;

	protected function setUp(): void {
		parent::setUp();

		$this->mock = $this->createServiceMock(SettingsController::class);
		$this->controller = $this->mock->getService();
	}

	public function testProvisioning(): void {
		$this->mock->getParameter('provisioningManager')
			->expects($this->once())
			->method('provision')
			->with();

		$response = $this->controller->provision();

		$this->assertInstanceOf(JSONResponse::class, $response);
	}

	public function testCreateProvisioning(): void {
		$provisioning = new Provisioning();
		$this->mock->getParameter('provisioningManager')
			->expects(self::once())
			->method('newProvisioning')
			->willReturn($provisioning);

		$response = $this->controller->createProvisioning([]);

		self::assertEquals(new JSONResponse($provisioning), $response);
	}

	public function testDeprovision(): void {
		$provisioning = new Provisioning();
		$this->mock->getParameter('provisioningManager')
			->expects($this->once())
			->method('getConfigById')
			->willReturn($provisioning);
		$this->mock->getParameter('provisioningManager')
			->expects($this->once())
			->method('deprovision')
			->with($provisioning);
		$response = $this->controller->deprovision(1);

		$this->assertInstanceOf(JSONResponse::class, $response);
	}

	public function testSetAntiSpamEmail(): void {
		$this->mock->getParameter('antiSpamService')
			->expects(self::once())
			->method('setSpamEmail')
			->with('spam@example.com');
		$this->mock->getParameter('antiSpamService')
			->expects(self::once())
			->method('setHamEmail')
			->with('ham@example.com');
		$this->mock->getParameter('auditLogger')
			->expects(self::once())
			->method('antispamConfigUpdated')
			->with('spam@example.com', 'ham@example.com');

		$response = $this->controller->setAntiSpamEmail('spam@example.com', 'ham@example.com');

		self::assertEquals(new JSONResponse([]), $response);
	}

	public function testDeleteAntiSpamEmail(): void {
		$this->mock->getParameter('antiSpamService')
			->expects(self::once())
			->method('deleteConfig');
		$this->mock->getParameter('auditLogger')
			->expects(self::once())
			->method('antispamConfigDeleted');

		$response = $this->controller->deleteAntiSpamEmail();

		self::assertEquals(new JSONResponse([]), $response);
	}

	public function testSetAllowNewMailAccounts(): void {
		$this->mock->getParameter('appConfig')
			->expects(self::once())
			->method('setValueBool')
			->with(Application::APP_ID, ConfigLexicon::ALLOW_NEW_MAIL_ACCOUNTS, false);
		$this->mock->getParameter('auditLogger')
			->expects(self::once())
			->method('allowNewAccountsUpdated')
			->with(false);

		$this->controller->setAllowNewMailAccounts(false);
	}

	public function testSetEnabledLlmProcessing(): void {
		$this->mock->getParameter('appConfig')
			->expects(self::once())
			->method('setValueBool')
			->with(Application::APP_ID, ConfigLexicon::LLM_PROCESSING, true);
		$this->mock->getParameter('auditLogger')
			->expects(self::once())
			->method('llmProcessingUpdated')
			->with(true);

		$response = $this->controller->setEnabledLlmProcessing(true);

		self::assertEquals(new JSONResponse([]), $response);
	}

	public function testIndex(): void {
		$provisionings = [new Provisioning()];
		$this->mock->getParameter('provisioningManager')
			->expects(self::once())
			->method('getConfigs')
			->willReturn($provisionings);

		$response = $this->controller->index();

		self::assertEquals(new JSONResponse($provisionings), $response);
	}

	public function testUpdateProvisioning(): void {
		$this->mock->getParameter('provisioningManager')
			->expects(self::once())
			->method('updateProvisioning')
			->with(['provisioningDomain' => 'example.com', 'id' => 3]);

		$response = $this->controller->updateProvisioning(3, ['provisioningDomain' => 'example.com']);

		self::assertEquals(new JSONResponse([]), $response);
	}

	public function testUpdateProvisioningWithInvalidData(): void {
		$exception = new ValidationException();
		$exception->setField('imapHost', false);
		$this->mock->getParameter('provisioningManager')
			->expects(self::once())
			->method('updateProvisioning')
			->willThrowException($exception);

		$response = $this->controller->updateProvisioning(3, []);

		self::assertEquals(HttpJsonResponse::fail([['imapHost' => false]]), $response);
	}

	public function testUpdateProvisioningWithFailure(): void {
		$this->mock->getParameter('provisioningManager')
			->expects(self::once())
			->method('updateProvisioning')
			->willThrowException(new \Exception('boom'));

		$response = $this->controller->updateProvisioning(3, []);

		self::assertEquals(HttpJsonResponse::fail(['boom']), $response);
	}

	public function testSetLayoutMessageView(): void {
		$this->mock->getParameter('appConfig')
			->expects(self::once())
			->method('setValueString')
			->with(Application::APP_ID, ConfigLexicon::LAYOUT_MESSAGE_VIEW, 'singleton');

		$response = $this->controller->setLayoutMessageView('singleton');

		self::assertEquals(new JSONResponse([]), $response);
	}

	public function testSetImportanceClassificationEnabledByDefault(): void {
		$this->mock->getParameter('classificationSettingsService')
			->expects(self::once())
			->method('setClassificationEnabledByDefault')
			->with(false);

		$response = $this->controller->setImportanceClassificationEnabledByDefault(false);

		self::assertEquals(new JSONResponse([]), $response);
	}
}
