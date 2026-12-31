<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2019 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Settings;

use OCA\Mail\AppInfo\Application;
use OCA\Mail\ConfigLexicon;
use OCA\Mail\Integration\GoogleIntegration;
use OCA\Mail\Integration\MicrosoftIntegration;
use OCA\Mail\Integration\OidcIntegration;
use OCA\Mail\Service\AiIntegrations\AiIntegrationsService;
use OCA\Mail\Service\AntiSpamService;
use OCA\Mail\Service\Classification\ClassificationSettingsService;
use OCA\Mail\Service\Provisioning\Manager as ProvisioningManager;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\Defaults;
use OCP\IAppConfig;
use OCP\IL10N;
use OCP\Settings\IDelegatedSettings;
use OCP\TaskProcessing\TaskTypes\TextToText;
use OCP\TaskProcessing\TaskTypes\TextToTextSummary;

class AdminSettings implements IDelegatedSettings {
	public function __construct(
		private IInitialState $initialStateService,
		private ProvisioningManager $provisioningManager,
		private AntiSpamService $antiSpamService,
		private GoogleIntegration $googleIntegration,
		private MicrosoftIntegration $microsoftIntegration,
		private OidcIntegration $oidcIntegration,
		private IAppConfig $appConfig,
		private AiIntegrationsService $aiIntegrationsService,
		private Defaults $themingDefaults,
		private ClassificationSettingsService $classificationSettingsService,
		private IL10N $l10n,
	) {
	}

	#[\Override]
	public function getForm() {
		$this->initialStateService->provideInitialState(
			'provisioning_settings',
			$this->provisioningManager->getConfigs()
		);

		$this->initialStateService->provideInitialState(
			'antispam_setting',
			[
				'spam' => $this->antiSpamService->getSpamEmail(),
				'ham' => $this->antiSpamService->getHamEmail(),
			]
		);

		$this->initialStateService->provideInitialState(
			'allow_new_mail_accounts',
			$this->appConfig->getValueBool(Application::APP_ID, ConfigLexicon::ALLOW_NEW_MAIL_ACCOUNTS, true)
		);

		$this->initialStateService->provideInitialState(
			'layout_message_view',
			$this->appConfig->getValueString(Application::APP_ID, ConfigLexicon::LAYOUT_MESSAGE_VIEW, 'threaded')
		);

		$this->initialStateService->provideInitialState(
			'llm_processing',
			$this->aiIntegrationsService->isLlmProcessingEnabled(),
		);

		$this->initialStateService->provideInitialState(
			'enabled_llm_free_prompt_backend',
			$this->aiIntegrationsService->isLlmAvailable(TextToText::ID)
		);

		$this->initialStateService->provideInitialState(
			'enabled_llm_summary_backend',
			$this->aiIntegrationsService->isLlmAvailable(TextToTextSummary::ID)
		);

		$this->initialStateService->provideInitialState(
			'google_oauth_client_id',
			$this->googleIntegration->getClientId(),
		);
		$this->initialStateService->provideInitialState(
			'google_oauth_redirect_url',
			$this->googleIntegration->getRedirectUrl(),
		);
		$this->initialStateService->provideInitialState(
			'importance_classification_default',
			$this->classificationSettingsService->isClassificationEnabledByDefault(),
		);
		$this->initialStateService->provideInitialState(
			'oidc_providers',
			$this->oidcIntegration->getProviders(),
		);
		$this->initialStateService->provideInitialState(
			'oidc_redirect_url',
			$this->oidcIntegration->getRedirectUrl(),
		);
		$this->initialStateService->provideInitialState(
			'microsoft_oauth_tenant_id',
			$this->microsoftIntegration->getTenantId(),
		);
		$this->initialStateService->provideInitialState(
			'microsoft_oauth_client_id',
			$this->microsoftIntegration->getClientId(),
		);
		$this->initialStateService->provideInitialState(
			'microsoft_oauth_redirect_url',
			$this->microsoftIntegration->getRedirectUrl(),
		);
		$this->initialStateService->provideInitialState(
			'microsoft_oauth_docs',
			$this->themingDefaults->buildDocLinkToKey('admin-groupware-oauth-microsoft'),
		);

		return new TemplateResponse(Application::APP_ID, 'settings-admin');
	}

	#[\Override]
	public function getSection() {
		return 'groupware';
	}

	#[\Override]
	public function getPriority() {
		return 90;
	}

	#[\Override]
	public function getName(): ?string {
		return $this->l10n->t('Mail app');
	}

	#[\Override]
	public function getAuthorizedAppConfig(): array {
		return [];
	}
}
