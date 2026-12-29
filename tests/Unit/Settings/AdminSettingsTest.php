<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2019 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\Settings;

use ChristophWurst\Nextcloud\Testing\ServiceMockObject;
use ChristophWurst\Nextcloud\Testing\TestCase;
use OCA\Mail\AppInfo\Application;
use OCA\Mail\Controller\GoogleIntegrationController;
use OCA\Mail\Controller\MicrosoftIntegrationController;
use OCA\Mail\Controller\OidcIntegrationController;
use OCA\Mail\Controller\SettingsController;
use OCA\Mail\Settings\AdminSettings;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\Settings\IDelegatedSettings;
use ReflectionMethod;

final class AdminSettingsTest extends TestCase {
	/** @var ServiceMockObject */
	private $serviceMock;

	/** @var AdminSettings */
	private $settings;

	protected function setUp(): void {
		parent::setUp();

		$this->serviceMock = $this->createServiceMock(AdminSettings::class);

		$this->settings = $this->serviceMock->getService();
	}

	public function testGetSection(): void {
		$section = $this->settings->getSection();

		$this->assertSame('groupware', $section);
	}

	public function testGetForm(): void {
		$this->serviceMock->getParameter('initialStateService')->expects($this->exactly(16))
			->method('provideInitialState')
			->withConsecutive(
				[
					'provisioning_settings',
					$this->anything()
				],
				[
					'antispam_setting',
					$this->anything()
				],
				[
					'allow_new_mail_accounts',
					$this->anything()
				],
				[
					'layout_message_view',
					$this->anything()
				],
				[
					'llm_processing',
					$this->anything()
				],
				[
					'enabled_llm_free_prompt_backend',
					$this->anything()
				],
				[
					'enabled_llm_summary_backend',
					$this->anything()
				],
				[
					'google_oauth_client_id',
					$this->anything()
				],
				[
					'google_oauth_redirect_url',
					$this->anything()
				],
				[
					'importance_classification_default',
					$this->anything()
				],
				[
					'oidc_providers',
					$this->anything()
				],
				[
					'oidc_redirect_url',
					$this->anything()
				],
				[
					'microsoft_oauth_tenant_id',
					$this->anything()
				],
				[
					'microsoft_oauth_client_id',
					$this->anything()
				],
				[
					'microsoft_oauth_redirect_url',
					$this->anything()
				],
				[
					'microsoft_oauth_docs',
					$this->anything()
				],
			);
		$expected = new TemplateResponse(Application::APP_ID, 'settings-admin');

		$form = $this->settings->getForm();

		$this->assertEquals($expected, $form);
	}

	public function testGetPriority(): void {
		$priority = $this->settings->getPriority();

		$this->assertIsInt($priority);
	}

	public function testCanBeDelegated(): void {
		$this->assertInstanceOf(IDelegatedSettings::class, $this->settings);
	}

	public function testGetName(): void {
		$this->serviceMock->getParameter('l10n')->expects($this->once())
			->method('t')
			->with('Mail app')
			->willReturn('Mail App');

		$name = $this->settings->getName();

		$this->assertSame('Mail App', $name);
	}

	public function testGetAuthorizedAppConfig(): void {
		$config = $this->settings->getAuthorizedAppConfig();

		$this->assertSame([], $config);
	}

	public static function adminEndpointProvider(): array {
		$endpoints = [
			SettingsController::class => [
				'index',
				'provision',
				'createProvisioning',
				'updateProvisioning',
				'deprovision',
				'setAntiSpamEmail',
				'deleteAntiSpamEmail',
				'setAllowNewMailAccounts',
				'setEnabledLlmProcessing',
				'setLayoutMessageView',
				'setImportanceClassificationEnabledByDefault',
			],
			GoogleIntegrationController::class => ['configure', 'unlink'],
			MicrosoftIntegrationController::class => ['configure', 'unlink'],
			OidcIntegrationController::class => ['index', 'create', 'update', 'destroy'],
		];

		$cases = [];
		foreach ($endpoints as $controller => $methods) {
			foreach ($methods as $method) {
				$cases[$controller . '::' . $method] = [$controller, $method];
			}
		}
		return $cases;
	}

	/**
	 * @dataProvider adminEndpointProvider
	 */
	public function testDelegatedAdminCanCallEndpoint(string $controller, string $method): void {
		$reflection = new ReflectionMethod($controller, $method);

		$attributes = $reflection->getAttributes(AuthorizedAdminSetting::class);

		$this->assertCount(1, $attributes);
		$this->assertSame(AdminSettings::class, $attributes[0]->newInstance()->getSettings());
		$this->assertCount(0, $reflection->getAttributes(NoAdminRequired::class));
	}

	public static function userEndpointProvider(): \Iterator {
		yield [GoogleIntegrationController::class, 'oauthRedirect'];
		yield [MicrosoftIntegrationController::class, 'oauthRedirect'];
		yield [OidcIntegrationController::class, 'oauthRedirect'];
		yield [OidcIntegrationController::class, 'authorize'];
	}

	/**
	 * @dataProvider userEndpointProvider
	 */
	public function testUserEndpointIsNotAnAdminSetting(string $controller, string $method): void {
		$reflection = new ReflectionMethod($controller, $method);

		$this->assertCount(0, $reflection->getAttributes(AuthorizedAdminSetting::class));
		$this->assertCount(1, $reflection->getAttributes(NoAdminRequired::class));
	}
}
