<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2016-2024 Nextcloud GmbH and Nextcloud contributors
 * SPDX-FileCopyrightText: 2015-2016 ownCloud, Inc.
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Mail\Tests\Unit\Controller;

use ChristophWurst\Nextcloud\Testing\TestCase;
use Horde_Imap_Client_Exception;
use OCA\Mail\Account;
use OCA\Mail\AppInfo\Application;
use OCA\Mail\ConfigLexicon;
use OCA\Mail\Contracts\IUserPreferences;
use OCA\Mail\Controller\PageController;
use OCA\Mail\Db\Mailbox;
use OCA\Mail\Db\OidcProvider;
use OCA\Mail\Db\TagMapper;
use OCA\Mail\Exception\CouldNotConnectException;
use OCA\Mail\Exception\ServiceException;
use OCA\Mail\Integration\MicrosoftIntegration;
use OCA\Mail\Integration\OidcIntegration;
use OCA\Mail\Service\AccountService;
use OCA\Mail\Service\AiIntegrations\AiIntegrationsService;
use OCA\Mail\Service\AliasesService;
use OCA\Mail\Service\Classification\ClassificationSettingsService;
use OCA\Mail\Service\ContextChat\ContextChatSettingsService;
use OCA\Mail\Service\GovernanceLabelService;
use OCA\Mail\Service\InternalAddressService;
use OCA\Mail\Service\MailManager;
use OCA\Mail\Service\OutboxService;
use OCA\Mail\Service\Provisioning\Manager as ProvisioningManager;
use OCA\Mail\Service\QuickActionsService;
use OCA\Mail\Service\SmimeService;
use OCP\App\IAppManager;
use OCP\AppFramework\Http\ContentSecurityPolicy;
use OCP\AppFramework\Http\RedirectResponse;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use OCP\User\IAvailabilityCoordinator;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;
use function urlencode;

final class PageControllerTest extends TestCase {
	/** @var string */
	private $appName;

	/** @var IRequest|MockObject */
	private $request;

	/** @var string */
	private $userId;

	/** @var IURLGenerator|MockObject */
	private $urlGenerator;

	/** @var IConfig|MockObject */
	private $config;

	/** @var IAppConfig|MockObject */
	private $appConfig;

	/** @var AccountService|MockObject */
	private $accountService;

	/** @var AiIntegrationsService|MockObject */
	private $aiIntegrationsService;

	/** @var AliasesService|MockObject */
	private $aliasesService;

	/** @var IUserSession|MockObject */
	private $userSession;

	/** @var IUserManager|MockObject */
	private $userManager;

	/** @var IUserPreferences|MockObject */
	private $preferences;

	/** @var MailManager|MockObject */
	private $mailManager;

	/** @var TagMapper|MockObject */
	private $tagMapper;

	/** @var IInitialState|MockObject */
	private $initialState;

	/** @var LoggerInterface|MockObject */
	private $logger;

	/** @var OutboxService|MockObject */
	private $outboxService;

	/** @var IEventDispatcher|MockObject */
	private $eventDispatcher;

	/** @var PageController */
	private $controller;

	private SmimeService $smimeService;

	/** @var InternalAddressService|MockObject */
	private $internalAddressService;

	private QuickActionsService|MockObject $quickActionsService;

	private IAvailabilityCoordinator&MockObject $availabilityCoordinator;
	private IAppManager $appManager;

	private ContextChatSettingsService $contextChatSettingsService;

	private ClassificationSettingsService|MockObject $classificationSettingsService;

	private OidcIntegration&MockObject $oidcIntegration;
	private GovernanceLabelService|MockObject $governanceLabelService;

	private MicrosoftIntegration&MockObject $microsoftIntegration;
	private ProvisioningManager&MockObject $provisioningManager;
	protected function setUp(): void {
		parent::setUp();

		$this->appName = 'mail';
		$this->userId = 'jane';
		$this->request = $this->createMock(IRequest::class);
		$this->urlGenerator = $this->createMock(IURLGenerator::class);
		$this->config = $this->createMock(IConfig::class);
		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->accountService = $this->createMock(AccountService::class);
		$this->aiIntegrationsService = $this->createMock(AiIntegrationsService::class);
		$this->aliasesService = $this->createMock(AliasesService::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->preferences = $this->createMock(IUserPreferences::class);
		$this->mailManager = $this->createMock(MailManager::class);
		$this->tagMapper = $this->createMock(TagMapper::class);
		$this->initialState = $this->createMock(IInitialState::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->outboxService = $this->createMock(OutboxService::class);
		$this->eventDispatcher = $this->createMock(IEventDispatcher::class);
		$this->smimeService = $this->createMock(SmimeService::class);
		$this->userManager = $this->createMock(IUserManager::class);
		$this->internalAddressService = $this->createMock(InternalAddressService::class);
		$this->availabilityCoordinator = $this->createMock(IAvailabilityCoordinator::class);
		$this->quickActionsService = $this->createMock(QuickActionsService::class);
		$this->appManager = $this->createMock(IAppManager::class);
		$this->appManager->method('getAppVersion')->willReturn('0.0.1-dev.0');
		$this->contextChatSettingsService = $this->createMock(ContextChatSettingsService::class);
		$this->oidcIntegration = $this->createMock(OidcIntegration::class);
		$this->microsoftIntegration = $this->createMock(MicrosoftIntegration::class);
		$this->provisioningManager = $this->createMock(ProvisioningManager::class);
		$this->contextChatSettingsService->method('isIndexingEnabled')->willReturn(true);

		$this->classificationSettingsService = $this->createMock(ClassificationSettingsService::class);
		$this->governanceLabelService = $this->createMock(GovernanceLabelService::class);
		$this->controller = new PageController(
			$this->appName,
			$this->request,
			$this->urlGenerator,
			$this->config,
			$this->accountService,
			$this->aliasesService,
			$this->userId,
			$this->userSession,
			$this->preferences,
			$this->mailManager,
			$this->tagMapper,
			$this->initialState,
			$this->logger,
			$this->outboxService,
			$this->eventDispatcher,
			$this->smimeService,
			$this->aiIntegrationsService,
			$this->userManager,
			$this->internalAddressService,
			$this->availabilityCoordinator,
			$this->quickActionsService,
			$this->appManager,
			$this->contextChatSettingsService,
			$this->classificationSettingsService,
			$this->appConfig,
			$this->oidcIntegration,
			$this->governanceLabelService,
			$this->microsoftIntegration,
			$this->provisioningManager,
		);
	}

	public function testIndex(): void {
		$account1 = $this->createMock(Account::class);
		$account2 = $this->createMock(Account::class);
		$mailbox = $this->createStub(Mailbox::class);
		$oidcProvider = new OidcProvider();
		$oidcProvider->setId(7);
		$oidcProvider->setName('IdP');
		$oidcProvider->setEmailDomain('example.com');
		$oidcProvider->setImapHost('imap.example.com');
		$oidcProvider->setImapPort(993);
		$oidcProvider->setImapSslMode('ssl');
		$oidcProvider->setSmtpHost('smtp.example.com');
		$oidcProvider->setSmtpPort(587);
		$oidcProvider->setSmtpSslMode('tls');
		$this->oidcIntegration->method('getProviders')->willReturn([$oidcProvider]);
		$this->urlGenerator->method('linkToRouteAbsolute')
			->willReturnCallback(static fn (string $route): string => match ($route) {
				'mail.oidcIntegration.authorize' => 'https://cloud.example.com/apps/mail/integration/oidc-authorize',
				default => '',
			});
		$this->preferences->expects($this->exactly(17))
			->method('getPreference')
			->willReturnMap([
				[$this->userId, 'account-settings', '[]', json_encode([])],
				[$this->userId, 'sort-order', 'newest', 'newest'],
				[$this->userId, 'external-avatars', 'true', 'true'],
				[$this->userId, 'reply-mode', 'top', 'bottom'],
				[$this->userId, 'collect-data', 'true', 'true'],
				[$this->userId, 'search-priority-body', 'false', 'false'],
				[$this->userId, 'start-mailbox-id', null, '123'],
				[$this->userId, 'layout-mode', 'vertical-split', 'vertical-split'],
				[$this->userId, 'layout-message-view', 'threaded', 'threaded'],
				[$this->userId, 'follow-up-reminders', 'true', 'true'],
				[$this->userId, 'internal-addresses', 'false', 'false'],
				[$this->userId, 'smime-sign-aliases', '[]', '[]'],
				[$this->userId, 'sort-favorites', 'false', 'false'],
				[$this->userId, 'compact-mode', 'false', 'false'],
				[$this->userId, 'thread-order', 'oldest', 'oldest'],
				[$this->userId, 'auto-mark-as-read', '3000', '3000'],
				[$this->userId, 'always-show-external-images', 'false', 'false'],
			]);
		$this->accountService->expects($this->once())
			->method('findByUserId')
			->with($this->userId)
			->willReturn([
				$account1,
				$account2,
			]);
		$this->accountService->expects($this->once())
			->method('findDelegatedAccounts')
			->with($this->userId)
			->willReturn([]);
		$this->mailManager->expects($this->once())
			->method('getMailboxes')
			->with($account1)
			->willReturn([$mailbox]);
		$this->provisioningManager->expects($this->exactly(2))
			->method('isMissingPassword')
			->willReturnMap([
				[$account1, false],
				[$account2, true],
			]);
		$account1->expects($this->once())
			->method('jsonSerialize')
			->willReturn([
				'accountId' => 1,
			]);
		$account1->expects($this->once())
			->method('getId')
			->willReturn(1);
		$account2->expects($this->once())
			->method('jsonSerialize')
			->willReturn([
				'accountId' => 2,
			]);
		$account2->expects($this->once())
			->method('getId')
			->willReturn(2);
		$this->aliasesService->expects($this->exactly(2))
			->method('findAll')
			->willReturnMap([
				[1, $this->userId, ['a11', 'a12']],
				[2, $this->userId, ['a21', 'a22']],
			]);
		$accountsJson = [
			[
				'accountId' => 1,
				'aliases' => [
					'a11',
					'a12',
				],
				'mailboxes' => [
					$mailbox,
				],
				'isDelegated' => false,
				'isDisabled' => false,
			],
			[
				'accountId' => 2,
				'aliases' => [
					'a21',
					'a22',
				],
				'mailboxes' => [],
				'isDelegated' => false,
				'isDisabled' => true,
			],
		];

		$user = $this->createMock(IUser::class);
		$this->userSession->expects($this->once())
			->method('getUser')
			->willReturn($user);
		$this->config
			->method('getSystemValue')
			->willReturnMap([
				['debug', false, true],
				['version', '0.0.0', '26.0.0'],
				['app.mail.attachment-size-limit', 0, 123],
			]);
		$this->config->expects($this->exactly(2))
			->method('getAppValue')
			->withConsecutive(
				['mail', 'installed_version'],
				['core', 'backgroundjobs_mode', 'ajax'],
			)->willReturnOnConsecutiveCalls(
				'1.2.3',
				'cron',
			);
		$this->appConfig->expects($this->exactly(3))
			->method('getValueString')
			->withConsecutive(
				[Application::APP_ID, ConfigLexicon::LAYOUT_MESSAGE_VIEW, 'threaded'],
				[Application::APP_ID, ConfigLexicon::GOOGLE_OAUTH_CLIENT_ID],
				[Application::APP_ID, ConfigLexicon::MICROSOFT_OAUTH_CLIENT_ID],
			)->willReturnOnConsecutiveCalls(
				'threaded',
				'',
				'',
			);
		$this->appConfig->expects($this->once())
			->method('getValueBool')
			->with(Application::APP_ID, ConfigLexicon::ALLOW_NEW_MAIL_ACCOUNTS, true)
			->willReturn(true);
		$this->aiIntegrationsService->expects(self::exactly(4))
			->method('isLlmProcessingEnabled')
			->willReturn(false);

		$user->method('getUID')
			->willReturn('jane');
		$this->userManager->expects($this->once())
			->method('getDisplayName')
			->with('jane')
			->willReturn('Jane Doe');
		$this->config->expects($this->once())
			->method('getUserValue')
			->with('jane', 'settings',
				'email', '')
			->willReturn('jane@doe.cz');

		$this->appManager->method('isEnabledForUser')->willReturn(true);

		$this->availabilityCoordinator->expects(self::once())
			->method('isEnabled')
			->willReturn(true);

		$this->quickActionsService->expects(self::once())
			->method('findAll')
			->with($this->userId)
			->willReturn([]);
		$this->classificationSettingsService->expects(($this->once()))
			->method(('isClassificationEnabledByDefault'))
			->willReturn(true);
		$this->governanceLabelService->expects($this->once())
			->method('isGovernanceAvailable')
			->willReturn(false);
		$this->initialState->expects($this->exactly(28))
			->method('provideInitialState')
			->withConsecutive(
				['debug', true],
				['ncVersion', '26.0.0'],
				['mailVersion', '0.0.1-dev.0'],
				['governance-labels-available', false],
				['accounts', $accountsJson],
				['account-settings', []],
				['tags', []],
				['internal-addresses-list', []],
				['internal-addresses', false],
				['smime-sign-aliases',[]],
				['sort-order', 'newest'],
				['preferences', [
					'attachment-size-limit' => 123,
					'external-avatars' => 'true',
					'reply-mode' => 'bottom',
					'app-version' => '1.2.3',
					'collect-data' => 'true',
					'start-mailbox-id' => '123',
					'search-priority-body' => 'false',
					'layout-mode' => 'vertical-split',
					'layout-message-view' => 'threaded',
					'follow-up-reminders' => 'true',
					'sort-favorites' => 'false',
					'index-context-chat' => 'true',
					'compact-mode' => 'false',
					'thread-order' => 'oldest',
					'auto-mark-as-read' => '3000',
					'always-show-external-images' => 'false',
				]],
				['prefill_displayName', 'Jane Doe'],
				['importance_classification_default', true],
				['prefill_email', 'jane@doe.cz'],
				['outbox-messages', []],
				['quick-actions', []],
				['oidc_providers', [[
					'name' => 'IdP',
					'emailDomain' => 'example.com',
					'imapHost' => 'imap.example.com',
					'imapPort' => 993,
					'imapSslMode' => 'ssl',
					'smtpHost' => 'smtp.example.com',
					'smtpPort' => 587,
					'smtpSslMode' => 'tls',
					'authorizeUrl' => 'https://cloud.example.com/apps/mail/integration/oidc-authorize?providerId=7&state=_state_',
				]]],
				['disable-scheduled-send', false],
				['disable-snooze', false],
				['allow-new-accounts', true],
				['llm_summaries_available', false],
				['llm_translation_enabled', false],
				['llm_freeprompt_available', false],
				['llm_followup_available', false],
				['context_chat_available', true],
				['smime-certificates', []],
				['enable-system-out-of-office', true],
			);

		$expected = new TemplateResponse($this->appName, 'index');
		$csp = new ContentSecurityPolicy();
		$csp->addAllowedFrameDomain('\'self\'');
		$expected->setContentSecurityPolicy($csp);

		$response = $this->controller->index();

		$this->assertEquals($expected, $response);
	}

	public function testIndexProvidesMicrosoftOauthUrlWithTenantFromIntegration(): void {
		$states = [];
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($this->userId);
		$this->userSession->method('getUser')->willReturn($user);
		$this->preferences->method('getPreference')
			->willReturnCallback(static fn (string $userId, string $key, $default = null) => $default);
		$this->config->method('getSystemValue')
			->willReturnCallback(static fn (string $key, $default = '') => $default);
		$this->config->method('getAppValue')
			->willReturnCallback(static fn (string $app, string $key, string $default = ''): string => $default);
		$this->appConfig->method('getValueString')
			->willReturnCallback(static fn (string $app, string $key, string $default = ''): string => match ($key) {
				ConfigLexicon::MICROSOFT_OAUTH_CLIENT_ID => 'client-id',
				default => $default,
			});
		$this->microsoftIntegration->expects($this->once())
			->method('getTenantId')
			->willReturn('my-tenant');
		$this->initialState->method('provideInitialState')
			->willReturnCallback(static function (string $key, mixed $data) use (&$states): void {
				$states[$key] = $data;
			});

		$this->controller->index();

		$url = $states['microsoft-oauth-url'] ?? null;
		$this->assertIsString($url);
		$this->assertStringStartsWith('https://login.microsoftonline.com/my-tenant/oauth2/v2.0/authorize?', $url);
		$this->assertStringContainsString('client_id=client-id', $url);
	}

	public function testIndexNamesWhyAnAccountCannotConnect(): void {
		$refused = $this->createAccount(1);
		$failed = $this->createAccount(2);
		$unreachable = $this->createAccount(3);
		$this->accountService->method('findByUserId')->willReturn([$refused, $failed]);
		$this->accountService->method('findDelegatedAccounts')->willReturn([$unreachable]);
		$this->mailManager->method('getMailboxes')
			->willReturnCallback(static fn (Account $account) => throw match ($account) {
				$refused => self::couldNotConnect(Horde_Imap_Client_Exception::LOGIN_AUTHENTICATIONFAILED),
				$failed => new ServiceException('IMAP error synchronizing account 2'),
				$unreachable => self::couldNotConnect(Horde_Imap_Client_Exception::SERVER_CONNECT),
			});
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($this->userId);
		$this->userSession->method('getUser')->willReturn($user);
		$this->preferences->method('getPreference')->willReturnArgument(2);
		$initialState = [];
		$this->initialState->method('provideInitialState')
			->willReturnCallback(static function (string $key, mixed $data) use (&$initialState): void {
				$initialState[$key] = $data;
			});

		$this->controller->index();

		$accounts = array_column($initialState['accounts'], null, 'accountId');
		$this->assertTrue($accounts[1]['error']);
		$this->assertSame('AUTHENTICATION_WRONG_PASSWORD', $accounts[1]['errorReason']);
		$this->assertTrue($accounts[2]['error']);
		$this->assertArrayNotHasKey('errorReason', $accounts[2]);
		$this->assertTrue($accounts[3]['error']);
		$this->assertSame('CONNECTION_ERROR', $accounts[3]['errorReason']);
	}

	public function testIndexLogsUnreachableAccountsAtInfo(): void {
		$own = $this->createAccount(1);
		$delegated = $this->createAccount(2);
		$this->accountService->method('findByUserId')->willReturn([$own]);
		$this->accountService->method('findDelegatedAccounts')->willReturn([$delegated]);
		$this->mailManager->method('getMailboxes')
			->willReturnCallback(static fn (Account $account) => throw match ($account) {
				$own => self::couldNotConnect(Horde_Imap_Client_Exception::SERVER_CONNECT),
				$delegated => self::couldNotConnect(Horde_Imap_Client_Exception::LOGIN_AUTHENTICATIONFAILED),
			});
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($this->userId);
		$this->userSession->method('getUser')->willReturn($user);
		$this->preferences->method('getPreference')->willReturnArgument(2);
		$logged = [];
		$contexts = [];
		$this->logger->expects($this->exactly(2))
			->method('info')
			->willReturnCallback(static function (string $message, array $context) use (&$logged, &$contexts): void {
				$logged[] = $message;
				$contexts[] = array_keys($context);
			});
		$this->logger->expects($this->never())
			->method('critical');

		$this->controller->index();

		$this->assertSame([['exception'], ['exception']], $contexts);
		$this->assertSame([
			'Could not load account mailboxes: Connection to IMAP at imap.mail.test:993 failed. Connection failed.',
			'Could not load delegated account mailboxes: Connection to IMAP at imap.mail.test:993 failed. Authentication failed.',
		], $logged);
	}

	public function testIndexLogsOtherMailboxFailuresAsCritical(): void {
		$account = $this->createAccount(1);
		$this->accountService->method('findByUserId')->willReturn([$account]);
		$this->accountService->method('findDelegatedAccounts')->willReturn([]);
		$exception = new ServiceException('IMAP error synchronizing account 1');
		$this->mailManager->method('getMailboxes')->willThrowException($exception);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($this->userId);
		$this->userSession->method('getUser')->willReturn($user);
		$this->preferences->method('getPreference')->willReturnArgument(2);
		$this->logger->expects($this->once())
			->method('critical')
			->with('Could not load account mailboxes: IMAP error synchronizing account 1', ['exception' => $exception]);
		$this->logger->expects($this->never())
			->method('info');

		$this->controller->index();
	}

	private function createAccount(int $id): Account&MockObject {
		$account = $this->createMock(Account::class);
		$account->method('getId')->willReturn($id);
		$account->method('getUserId')->willReturn($this->userId);
		$account->method('jsonSerialize')->willReturn(['accountId' => $id]);
		return $account;
	}

	private static function couldNotConnect(int $code): CouldNotConnectException {
		$message = $code === Horde_Imap_Client_Exception::LOGIN_AUTHENTICATIONFAILED ? 'Authentication failed.' : 'Connection failed.';
		return new CouldNotConnectException(new Horde_Imap_Client_Exception($message, $code), 'IMAP', 'imap.mail.test', 993);
	}

	public function testComposeSimple(): void {
		$address = 'user@example.com';
		$uri = "mailto:$address";

		$expected = new RedirectResponse('?to=' . urlencode($address));

		$response = $this->controller->compose($uri);

		$this->assertEquals($expected, $response);
	}

	public function testComposeWithSubject(): void {
		$address = 'user@example.com';
		$subject = 'hello there';
		$uri = "mailto:$address?subject=$subject";

		$expected = new RedirectResponse('?to=' . urlencode($address)
			. '&subject=' . urlencode($subject));

		$response = $this->controller->compose($uri);

		$this->assertEquals($expected, $response);
	}

	public function testComposeWithCc(): void {
		$address = 'user@example.com';
		$cc = 'other@example.com';
		$uri = "mailto:$address?cc=$cc";

		$expected = new RedirectResponse('?to=' . urlencode($address)
			. '&cc=' . urlencode($cc));

		$response = $this->controller->compose($uri);

		$this->assertEquals($expected, $response);
	}

	public function testComposeBcc(): void {
		$bcc = 'blind@example.com';
		$uri = "mailto:?bcc=$bcc";

		$expected = new RedirectResponse('?bcc=' . urlencode($bcc));

		$response = $this->controller->compose($uri);

		$this->assertEquals($expected, $response);
	}

	public function testComposeWithBcc(): void {
		$address = 'user@example.com';
		$bcc = 'blind@example.com';
		$uri = "mailto:$address?bcc=$bcc";

		$expected = new RedirectResponse('?to=' . urlencode($address)
			. '&bcc=' . urlencode($bcc));

		$response = $this->controller->compose($uri);

		$this->assertEquals($expected, $response);
	}

	public function testComposeWithMultilineBody(): void {
		$address = 'user@example.com';
		$body = 'Hi!\nWhat\'s up?\nAnother line';
		$uri = "mailto:$address?body=$body";

		$expected = new RedirectResponse('?to=' . urlencode($address)
			. '&body=' . urlencode($body));

		$response = $this->controller->compose($uri);

		$this->assertEquals($expected, $response);
	}
}
