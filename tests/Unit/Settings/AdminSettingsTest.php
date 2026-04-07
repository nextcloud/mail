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
use OCA\Mail\Settings\AdminSettings;
use OCP\AppFramework\Http\TemplateResponse;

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
		$this->serviceMock->getParameter('initialStateService')->expects($this->exactly(17))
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
					'allow_new_mail_aliases',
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
}
