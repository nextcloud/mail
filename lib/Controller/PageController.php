<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2016-2024 Nextcloud GmbH and Nextcloud contributors
 * SPDX-FileCopyrightText: 2014-2016 ownCloud, Inc.
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Mail\Controller;

use OCA\Contacts\Event\LoadContactsOcaApiEvent;
use OCA\Mail\AppInfo\Application;
use OCA\Mail\ConfigLexicon;
use OCA\Mail\Contracts\IUserPreferences;
use OCA\Mail\Db\OidcProvider;
use OCA\Mail\Db\SmimeCertificate;
use OCA\Mail\Db\TagMapper;
use OCA\Mail\Exception\CouldNotConnectException;
use OCA\Mail\Integration\MicrosoftIntegration;
use OCA\Mail\Integration\OidcIntegration;
use OCA\Mail\Service\AccountService;
use OCA\Mail\Service\AiIntegrations\AiIntegrationsService;
use OCA\Mail\Service\AliasesService;
use OCA\Mail\Service\Classification\ClassificationSettingsService;
use OCA\Mail\Service\ContextChat\ContextChatSettingsService;
use OCA\Mail\Service\DelegationService;
use OCA\Mail\Service\GovernanceLabelService;
use OCA\Mail\Service\InternalAddressService;
use OCA\Mail\Service\MailManager;
use OCA\Mail\Service\OutboxService;
use OCA\Mail\Service\Provisioning\Manager as ProvisioningManager;
use OCA\Mail\Service\QuickActionsService;
use OCA\Mail\Service\SmimeService;
use OCA\Viewer\Event\LoadViewer;
use OCP\App\IAppManager;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\OpenAPI;
use OCP\AppFramework\Http\ContentSecurityPolicy;
use OCP\AppFramework\Http\RedirectResponse;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\Collaboration\Reference\RenderReferenceEvent;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\IUserManager;
use OCP\IUserSession;
use OCP\TaskProcessing\TaskTypes\TextToText;
use OCP\TaskProcessing\TaskTypes\TextToTextSummary;
use OCP\User\IAvailabilityCoordinator;
use Psr\Log\LoggerInterface;
use Throwable;
use function class_exists;
use function http_build_query;
use function json_decode;

#[OpenAPI(scope: OpenAPI::SCOPE_IGNORE)]
class PageController extends Controller {
	private IURLGenerator $urlGenerator;
	private IConfig $config;
	private IUserSession $userSession;
	private IInitialState $initialStateService;
	private IEventDispatcher $dispatcher;
	private IUserManager $userManager;
	private IAvailabilityCoordinator $availabilityCoordinator;

	public function __construct(
		string $appName,
		IRequest $request,
		IURLGenerator $urlGenerator,
		IConfig $config,
		private AccountService $accountService,
		private AliasesService $aliasesService,
		private DelegationService $delegationService,
		private ?string $userId,
		IUserSession $userSession,
		private IUserPreferences $preferences,
		private MailManager $mailManager,
		private TagMapper $tagMapper,
		IInitialState $initialStateService,
		private LoggerInterface $logger,
		private OutboxService $outboxService,
		IEventDispatcher $dispatcher,
		private SmimeService $smimeService,
		private AiIntegrationsService $aiIntegrationsService,
		IUserManager $userManager,
		private InternalAddressService $internalAddressService,
		IAvailabilityCoordinator $availabilityCoordinator,
		private QuickActionsService $quickActionsService,
		private IAppManager $appManager,
		private ContextChatSettingsService $contextChatSettingsService,
		private ClassificationSettingsService $classificationSettingsService,
		private IAppConfig $appConfig,
		private OidcIntegration $oidcIntegration,
		private GovernanceLabelService $governanceLabelService,
		private MicrosoftIntegration $microsoftIntegration,
		private ProvisioningManager $provisioningManager,
	) {
		parent::__construct($appName, $request);

		$this->urlGenerator = $urlGenerator;
		$this->config = $config;
		$this->userSession = $userSession;
		$this->initialStateService = $initialStateService;
		$this->dispatcher = $dispatcher;
		$this->userManager = $userManager;
		$this->availabilityCoordinator = $availabilityCoordinator;
	}

	/**
	 * @return TemplateResponse renders the index page
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function index(): TemplateResponse {
		if ($this->userId === null) {
			// This should not happen as the route requires authentication,
			// but handle it defensively.
			return new TemplateResponse($this->appName, 'index');
		}

		$user = $this->userSession->getUser();
		if ($user === null) {
			return new TemplateResponse($this->appName, 'index');
		}

		if (class_exists(LoadViewer::class)) {
			$this->dispatcher->dispatchTyped(new LoadViewer());
		}

		$this->initialStateService->provideInitialState(
			'debug',
			$this->config->getSystemValue('debug', false)
		);

		// A delegate labels a mail with the labels of the account owner, never their own, so they can do
		// exactly what the owner can. The label is assigned as the owner when the mail is sent.
		$labelsByOwner = [$this->userId => $this->governanceLabelService->getAssignableLabels($this->userId)];
		$governanceLabels = [];

		$mailAccounts = $this->accountService->findByUserId($this->userId);
		$accountsJson = [];
		foreach ($mailAccounts as $mailAccount) {
			$json = $mailAccount->jsonSerialize();
			$json['isDelegated'] = false;
			$json['isDisabled'] = $this->provisioningManager->isMissingPassword($mailAccount);
			$governanceLabels[$mailAccount->getId()] = $labelsByOwner[$this->userId];
			$json['aliases'] = $this->aliasesService->findAll($mailAccount->getId(),
				$this->userId);
			try {
				$mailboxes = $json['isDisabled'] ? [] : $this->mailManager->getMailboxes($mailAccount);
				$json['mailboxes'] = $mailboxes;
			} catch (Throwable $ex) {
				$this->logMailboxLoadFailure('Could not load account mailboxes', $ex);
				$json['mailboxes'] = [];
				$json['error'] = true;
				if ($ex instanceof CouldNotConnectException) {
					$json['errorReason'] = $ex->getReason();
				}
			}
			$accountsJson[] = $json;
		}

		$delegatedAccounts = $this->accountService->findDelegatedAccounts($this->userId);
		foreach ($delegatedAccounts as $delegatedAccount) {
			$json = $delegatedAccount->jsonSerialize();
			$json['isDelegated'] = true;
			$ownerId = $delegatedAccount->getUserId();
			$labelsByOwner[$ownerId] ??= $this->governanceLabelService->getAssignableLabels($ownerId);
			$governanceLabels[$delegatedAccount->getId()] = $labelsByOwner[$ownerId];
			$json['signature'] = $this->delegationService->getEffectiveSignature($delegatedAccount, $this->userId);
			$aliases = $this->aliasesService->findAll($delegatedAccount->getId(),
				$delegatedAccount->getUserId());
			$json['aliases'] = $this->delegationService->withEffectiveAliasSignatures($aliases, $delegatedAccount->getId(), $this->userId, $delegatedAccount->getUserId());
			try {
				$mailboxes = $this->mailManager->getMailboxes($delegatedAccount);
				$json['mailboxes'] = $mailboxes;
			} catch (Throwable $ex) {
				$this->logMailboxLoadFailure('Could not load delegated account mailboxes', $ex);
				$json['mailboxes'] = [];
				$json['error'] = true;
				if ($ex instanceof CouldNotConnectException) {
					$json['errorReason'] = $ex->getReason();
				}
			}
			$accountsJson[] = $json;
		}

		$this->initialStateService->provideInitialState(
			'accounts',
			$accountsJson
		);
		$this->initialStateService->provideInitialState(
			'governance-labels',
			$governanceLabels,
		);
		$this->initialStateService->provideInitialState(
			'account-settings',
			json_decode($this->preferences->getPreference($this->userId, 'account-settings', '[]'), true, 512, JSON_THROW_ON_ERROR) ?? []
		);
		$this->initialStateService->provideInitialState(
			'tags',
			$this->tagMapper->getAllTagsForUser($this->userId)
		);

		$this->initialStateService->provideInitialState(
			'internal-addresses-list',
			$this->internalAddressService->getInternalAddresses($this->userId)
		);

		$this->initialStateService->provideInitialState(
			'internal-addresses',
			$this->preferences->getPreference($this->userId, 'internal-addresses', false)
		);

		$this->initialStateService->provideInitialState(
			'smime-sign-aliases',
			json_decode($this->preferences->getPreference($this->userId, 'smime-sign-aliases', '[]'), true, 512, JSON_THROW_ON_ERROR) ?? []
		);

		$this->initialStateService->provideInitialState(
			'sort-order',
			$this->preferences->getPreference($this->userId, 'sort-order', 'newest')
		);

		$response = new TemplateResponse($this->appName, 'index');
		$this->initialStateService->provideInitialState('preferences', [
			'attachment-size-limit' => $this->config->getSystemValue('app.mail.attachment-size-limit', 0),
			'external-avatars' => $this->preferences->getPreference($this->userId, 'external-avatars', 'true'),
			'layout-mode' => $this->preferences->getPreference($this->userId, 'layout-mode', 'vertical-split'),
			'layout-message-view' => $this->preferences->getPreference($this->userId, 'layout-message-view', $this->appConfig->getValueString(Application::APP_ID, ConfigLexicon::LAYOUT_MESSAGE_VIEW, 'threaded')),
			'reply-mode' => $this->preferences->getPreference($this->userId, 'reply-mode', 'top'),
			'collect-data' => $this->preferences->getPreference($this->userId, 'collect-data', 'true'),
			'search-priority-body' => $this->preferences->getPreference($this->userId, 'search-priority-body', 'false'),
			'start-mailbox-id' => $this->preferences->getPreference($this->userId, 'start-mailbox-id'),
			'follow-up-reminders' => $this->preferences->getPreference($this->userId, 'follow-up-reminders', 'true'),
			'sort-favorites' => $this->preferences->getPreference($this->userId, 'sort-favorites', 'false'),
			'priority-inbox' => $this->preferences->getPreference($this->userId, 'priority-inbox', 'true'),
			'index-context-chat' => $this->contextChatSettingsService->isIndexingEnabled($this->userId) ? 'true' : 'false',
			'compact-mode' => $this->preferences->getPreference($this->userId, 'compact-mode', 'false'),
			'thread-order' => $this->preferences->getPreference($this->userId, 'thread-order', 'oldest'),
			'auto-mark-as-read' => $this->preferences->getPreference($this->userId, 'auto-mark-as-read', '3000'),
			'always-show-external-images' => $this->preferences->getPreference($this->userId, 'always-show-external-images', 'false'),
			'modal-size' => $this->preferences->getPreference($this->userId, 'modal-size', 'normal'),
		]);
		$this->initialStateService->provideInitialState(
			'prefill_displayName',
			$this->userManager->getDisplayName($this->userId) ?? '',
		);
		$this->initialStateService->provideInitialState(
			'importance_classification_default',
			$this->classificationSettingsService->isClassificationEnabledByDefault(),
		);
		$this->initialStateService->provideInitialState(
			'prefill_email',
			$this->config->getUserValue($user->getUID(), 'settings', 'email', '')
		);

		$this->initialStateService->provideInitialState(
			'outbox-messages',
			$this->outboxService->getMessages($user->getUID())
		);
		$this->initialStateService->provideInitialState(
			'quick-actions',
			$this->quickActionsService->findAll($this->userId),
		);
		$googleOauthclientId = $this->appConfig->getValueString(Application::APP_ID, ConfigLexicon::GOOGLE_OAUTH_CLIENT_ID);
		if (!empty($googleOauthclientId)) {
			$this->initialStateService->provideInitialState(
				'google-oauth-url',
				'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query([
					'client_id' => $googleOauthclientId,
					'redirect_uri' => $this->urlGenerator->linkToRouteAbsolute('mail.googleIntegration.oauthRedirect'),
					'response_type' => 'code',
					'prompt' => 'consent',
					'state' => '_state_', // Replaced by frontend
					'scope' => 'https://mail.google.com/',
					'access_type' => 'offline',
					'login_hint' => '_email_', // Replaced by frontend
				]),
			);
		}
		$microsoftOauthClientId = $this->appConfig->getValueString(Application::APP_ID, ConfigLexicon::MICROSOFT_OAUTH_CLIENT_ID);
		if (!empty($microsoftOauthClientId)) {
			$microsoftOauthTenantId = $this->microsoftIntegration->getTenantId();
			$this->initialStateService->provideInitialState(
				'microsoft-oauth-url',
				"https://login.microsoftonline.com/$microsoftOauthTenantId/oauth2/v2.0/authorize?" . http_build_query([
					'client_id' => $microsoftOauthClientId,
					'redirect_uri' => $this->urlGenerator->linkToRouteAbsolute('mail.microsoftIntegration.oauthRedirect'),
					'response_type' => 'code',
					'response_mode' => 'query',
					'state' => '_state_', // Replaced by frontend
					'scope' => 'offline_access https://outlook.office.com/IMAP.AccessAsUser.All https://outlook.office.com/SMTP.Send',
					'access_type' => 'offline',
					'login_hint' => '_email_', // Replaced by frontend
				]),
			);
		}

		$oidcAuthorizeUrl = $this->urlGenerator->linkToRouteAbsolute('mail.oidcIntegration.authorize');
		$this->initialStateService->provideInitialState(
			'oidc_providers',
			array_map(static fn (OidcProvider $provider): array => [
				'name' => $provider->getName(),
				'emailDomain' => $provider->getEmailDomain(),
				'imapHost' => $provider->getImapHost(),
				'imapPort' => $provider->getImapPort(),
				'imapSslMode' => $provider->getImapSslMode(),
				'smtpHost' => $provider->getSmtpHost(),
				'smtpPort' => $provider->getSmtpPort(),
				'smtpSslMode' => $provider->getSmtpSslMode(),
				'authorizeUrl' => $oidcAuthorizeUrl . '?providerId=' . $provider->getId() . '&state=_state_',
			], $this->oidcIntegration->getProviders()),
		);

		// Disable snooze and scheduled send in frontend if ajax cron is used because it is unreliable
		$cronMode = $this->config->getAppValue('core', 'backgroundjobs_mode', 'ajax');
		$this->initialStateService->provideInitialState(
			'disable-scheduled-send',
			$cronMode === 'ajax',
		);
		$this->initialStateService->provideInitialState(
			'disable-snooze',
			$cronMode === 'ajax',
		);

		$this->initialStateService->provideInitialState(
			'allow-new-accounts',
			$this->appConfig->getValueBool(Application::APP_ID, ConfigLexicon::ALLOW_NEW_MAIL_ACCOUNTS, true)
		);

		$this->initialStateService->provideInitialState(
			'llm_summaries_available',
			$this->aiIntegrationsService->isLlmProcessingEnabled() && $this->aiIntegrationsService->isLlmAvailable(TextToTextSummary::ID)
		);

		$this->initialStateService->provideInitialState(
			'llm_translation_enabled',
			$this->aiIntegrationsService->isLlmProcessingEnabled() && $this->aiIntegrationsService->isTaskAvailable('core:text2text:translate')
		);

		$this->initialStateService->provideInitialState(
			'llm_freeprompt_available',
			$this->aiIntegrationsService->isLlmProcessingEnabled() && $this->aiIntegrationsService->isLlmAvailable(TextToText::ID)
		);

		$this->initialStateService->provideInitialState(
			'llm_followup_available',
			$this->aiIntegrationsService->isLlmProcessingEnabled()
			&& $this->aiIntegrationsService->isLlmAvailable(TextToText::ID)
		);

		$this->initialStateService->provideInitialState(
			'context_chat_available',
			$this->appManager->isEnabledForUser('context_chat')
		);

		$this->initialStateService->provideInitialState(
			'smime-certificates',
			array_map(
				fn (SmimeCertificate $certificate) => $this->smimeService->enrichCertificateOrError($certificate),
				$this->smimeService->findAllCertificates($user->getUID()),
			),
		);

		$this->initialStateService->provideInitialState(
			'enable-system-out-of-office',
			$this->availabilityCoordinator->isEnabled(),
		);

		$csp = new ContentSecurityPolicy();
		$csp->addAllowedFrameDomain('\'self\'');
		$response->setContentSecurityPolicy($csp);
		$this->dispatcher->dispatchTyped(new RenderReferenceEvent());

		if (class_exists(LoadContactsOcaApiEvent::class)) {
			$this->dispatcher->dispatchTyped(new LoadContactsOcaApiEvent());
		}

		return $response;
	}

	/**
	 * @return TemplateResponse
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function setup(): TemplateResponse {
		return $this->index();
	}

	/**
	 * @return TemplateResponse
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function mailbox(int $id): TemplateResponse {
		return $this->index();
	}

	/**
	 * @return TemplateResponse
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function mailboxStarred(int $id): TemplateResponse {
		return $this->index();
	}

	/**
	 * @return TemplateResponse
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function thread(int $mailboxId, int $id): TemplateResponse {
		return $this->index();
	}

	/**
	 * @return TemplateResponse
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function filteredThread(string $filter, int $mailboxId, int $id): TemplateResponse {
		return $this->index();
	}

	/**
	 * @return TemplateResponse
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function outbox(): TemplateResponse {
		return $this->index();
	}

	/**
	 * @return TemplateResponse
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function outboxMessage(int $messageId): TemplateResponse {
		return $this->index();
	}

	/**
	 * @return TemplateResponse
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function draft(int $mailboxId, int $draftId): TemplateResponse {
		return $this->index();
	}

	/**
	 * @return TemplateResponse
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function filteredDraft(string $filter, int $mailboxId, int $draftId): TemplateResponse {
		return $this->index();
	}

	/**
	 * @param string $uri
	 *
	 * @return RedirectResponse
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function compose(string $uri): RedirectResponse {
		$parts = parse_url($uri);
		$params = [];
		if (is_array($parts) && isset($parts['path'])) {
			$params['to'] = $parts['path'];
		}
		if (is_array($parts) && isset($parts['query'])) {
			$queryParts = explode('&', $parts['query']);
			foreach ($queryParts as $part) {
				$pair = explode('=', $part, 2);
				$params[strtolower($pair[0])] = urldecode($pair[1] ?? '');
			}
		}

		array_walk($params,
			static function (&$value, $key) {
				$value = "$key=" . urlencode($value);
			});
		$name = '?' . implode('&', $params);
		$baseUrl = $this->urlGenerator->linkToRoute('mail.page.mailto');
		return new RedirectResponse($baseUrl . $name);
	}
	/**
	 * @return TemplateResponse
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function mailto(): TemplateResponse {
		return $this->index();
	}

	private function logMailboxLoadFailure(string $message, Throwable $ex): void {
		if ($ex instanceof CouldNotConnectException) {
			$this->logger->info($message . ': ' . $ex->getMessage(), [
				'exception' => $ex,
			]);
			return;
		}

		$this->logger->critical($message . ': ' . $ex->getMessage(), [
			'exception' => $ex,
		]);
	}
}
