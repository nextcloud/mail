<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2016-2024 Nextcloud GmbH and Nextcloud contributors
 * SPDX-FileCopyrightText: 2014-2016 ownCloud, Inc.
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Mail\Controller;

use OCA\Mail\Account;
use OCA\Mail\AppInfo\Application;
use OCA\Mail\ConfigLexicon;
use OCA\Mail\Db\MailAccount;
use OCA\Mail\Exception\ClientException;
use OCA\Mail\Exception\CouldNotConnectException;
use OCA\Mail\Exception\DuplicateEmailAddress;
use OCA\Mail\Exception\ServiceException;
use OCA\Mail\Http\JsonResponse as MailJsonResponse;
use OCA\Mail\Http\TrapError;
use OCA\Mail\IMAP\MailboxSync;
use OCA\Mail\Service\AccountService;
use OCA\Mail\Service\AliasesService;
use OCA\Mail\Service\DelegationService;
use OCA\Mail\Service\MailManager;
use OCA\Mail\Service\SetupService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\OpenAPI;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\IL10N;
use OCP\IRequest;
use OCP\Security\IRemoteHostValidator;
use Psr\Log\LoggerInterface;

#[OpenAPI(scope: OpenAPI::SCOPE_IGNORE)]
class AccountsController extends Controller {
	private IL10N $l10n;
	private IConfig $config;
	private IRemoteHostValidator $hostValidator;

	public function __construct(
		string $appName,
		IRequest $request,
		private AccountService $accountService,
		private string $userId,
		private LoggerInterface $logger,
		IL10N $l10n,
		private AliasesService $aliasesService,
		private SetupService $setup,
		private MailManager $mailManager,
		IConfig $config,
		IRemoteHostValidator $hostValidator,
		private MailboxSync $mailboxSync,
		private ITimeFactory $timeFactory,
		private DelegationService $delegationService,
		private IAppConfig $appConfig,
	) {
		parent::__construct($appName, $request);
		$this->l10n = $l10n;
		$this->config = $config;
		$this->hostValidator = $hostValidator;
	}

	/**
	 * @return JSONResponse
	 */
	#[NoAdminRequired]
	#[TrapError]
	#[UserRateLimit(limit: 30, period: 60)]
	public function index(): JSONResponse {
		$mailAccounts = $this->accountService->findByUserId($this->userId);

		$json = [];
		foreach ($mailAccounts as $mailAccount) {
			$conf = $mailAccount->jsonSerialize();
			$conf['aliases'] = $this->aliasesService->findAll($conf['accountId'], $this->userId);
			$conf['isDelegated'] = false;
			$json[] = $conf;
		}

		$delegatedAccounts = $this->accountService->findDelegatedAccounts($this->userId);
		foreach ($delegatedAccounts as $delegatedAccount) {
			$conf = $delegatedAccount->jsonSerialize();
			$conf['isDelegated'] = true;
			$conf['signature'] = $this->delegationService->getEffectiveSignature($delegatedAccount, $this->userId);
			$aliases = $this->aliasesService->findAll($delegatedAccount->getId(), $delegatedAccount->getUserId());
			$conf['aliases'] = $this->delegationService->withEffectiveAliasSignatures($aliases, $delegatedAccount->getId(), $this->userId, $delegatedAccount->getUserId());
			$json[] = $conf;
		}
		return new JSONResponse($json);
	}

	/**
	 * @param int $id
	 *
	 * @return JSONResponse
	 * @throws ClientException
	 */
	#[NoAdminRequired]
	#[TrapError]
	public function show(int $id): JSONResponse {
		$effectiveUserId = $this->delegationService->resolveAccountUserId($id, $this->userId);
		$account = $this->accountService->find($effectiveUserId, $id);

		if ($effectiveUserId !== $this->userId) {
			$conf = $account->jsonSerialize();
			$conf['signature'] = $this->delegationService->getEffectiveSignature($account, $this->userId);
			return new JSONResponse($conf);
		}

		return new JSONResponse($account);
	}

	/**
	 * @throws ClientException
	 */
	#[NoAdminRequired]
	#[TrapError]
	#[UserRateLimit(limit: 5, period: 60)]
	public function update(int $id,
		string $accountName,
		string $emailAddress,
		string $imapHost,
		int $imapPort,
		string $imapSslMode,
		string $imapUser,
		?string $smtpHost = null,
		?int $smtpPort = null,
		?string $smtpSslMode = null,
		?string $smtpUser = null,
		?string $imapPassword = null,
		?string $smtpPassword = null,
		string $authMethod = 'password',
		?string $path = null): JSONResponse {
		try {
			$effectiveUserId = $this->delegationService->resolveAccountUserId($id, $this->userId);
			$protocol = $this->accountService->find($this->userId, $id)->getMailAccount()->getProtocol();
		} catch (ClientException $e) {
			return new JSONResponse([], Http::STATUS_BAD_REQUEST);
		}
		$invalid = $this->validateServerSettings($protocol, $imapHost, $imapPort, $smtpHost, $smtpPort, $smtpSslMode, $smtpUser, $authMethod);
		if ($invalid !== null) {
			return $invalid;
		}

		try {
			$account = $protocol === MailAccount::PROTOCOL_JMAP
				? $this->setup->createNewJmapAccount($accountName, $emailAddress, $imapHost, $imapPort, $imapSslMode, $imapUser, $imapPassword, $path, $this->userId, $id)
				: $this->setup->createNewImapAccount($accountName, $emailAddress, $imapHost, $imapPort, $imapSslMode, $imapUser, $imapPassword, (string)$smtpHost, (int)$smtpPort, (string)$smtpSslMode, (string)$smtpUser, $smtpPassword, $this->userId, $authMethod, $id);
			$result = MailJsonResponse::success($account);
			$this->delegationService->logDelegatedAction($this->userId, $effectiveUserId, "$this->userId updated account <$id> on behalf of $effectiveUserId");
			return $result;
		} catch (CouldNotConnectException $e) {
			$data = [
				'error' => $e->getReason(),
				'service' => $e->getService(),
				'host' => $e->getHost(),
				'port' => $e->getPort(),
				'rateLimited' => $e->isRateLimited(),
			];

			$this->logger->info('Creating account failed: ' . $e->getMessage(), $data);
			return MailJsonResponse::fail($data);
		} catch (DuplicateEmailAddress $e) {
			$this->logger->info('Trying to create already existing account.');
			return MailJsonResponse::fail([
				'error' => 'ACCOUNT_EXISTS',
			]);
		} catch (ServiceException $e) {
			$this->logger->error('Creating account failed: ' . $e->getMessage(), [
				'exception' => $e,
			]);
			return MailJsonResponse::error('Could not create account');
		}
	}

	/**
	 * @param int $id
	 * @param string|null $editorMode
	 * @param int|null $order
	 * @param bool|null $showSubscribedOnly
	 * @param int|null $draftsMailboxId
	 * @param int|null $sentMailboxId
	 * @param int|null $trashMailboxId
	 * @param int|null $archiveMailboxId
	 * @param int|null $snoozeMailboxId
	 * @param bool|null $signatureAboveQuote
	 * @param bool|null $classificationEnabled
	 *
	 * @return JSONResponse
	 *
	 * @throws ClientException
	 */
	#[NoAdminRequired]
	#[TrapError]
	#[UserRateLimit(limit: 30, period: 60)]
	public function patchAccount(int $id,
		?string $editorMode = null,
		?int $order = null,
		?bool $showSubscribedOnly = null,
		?int $draftsMailboxId = null,
		?int $sentMailboxId = null,
		?int $trashMailboxId = null,
		?int $archiveMailboxId = null,
		?int $snoozeMailboxId = null,
		?bool $signatureAboveQuote = null,
		?int $trashRetentionDays = null,
		?int $junkMailboxId = null,
		?bool $searchBody = null,
		?bool $classificationEnabled = null,
		?bool $imipCreate = null,
		?bool $saveSentCopy = null,
	): JSONResponse {
		$effectiveUserId = $this->delegationService->resolveAccountUserId($id, $this->userId);
		$account = $this->accountService->find($effectiveUserId, $id);

		$dbAccount = $account->getMailAccount();

		foreach ([$draftsMailboxId, $sentMailboxId, $trashMailboxId, $archiveMailboxId, $snoozeMailboxId, $junkMailboxId] as $mailboxId) {
			if ($mailboxId !== null) {
				$this->delegationService->assertMailboxAccess($mailboxId, $this->userId);
			}
		}

		if ($draftsMailboxId !== null) {
			$this->mailManager->getMailbox($effectiveUserId, $draftsMailboxId);
			$dbAccount->setDraftsMailboxId($draftsMailboxId);
		}
		if ($sentMailboxId !== null) {
			$this->mailManager->getMailbox($effectiveUserId, $sentMailboxId);
			$dbAccount->setSentMailboxId($sentMailboxId);
		}
		if ($trashMailboxId !== null) {
			$this->mailManager->getMailbox($effectiveUserId, $trashMailboxId);
			$dbAccount->setTrashMailboxId($trashMailboxId);
		}
		if ($archiveMailboxId !== null) {
			$this->mailManager->getMailbox($effectiveUserId, $archiveMailboxId);
			$dbAccount->setarchiveMailboxId($archiveMailboxId);
		}
		if ($snoozeMailboxId !== null) {
			$this->mailManager->getMailbox($effectiveUserId, $snoozeMailboxId);
			$dbAccount->setSnoozeMailboxId($snoozeMailboxId);
		}
		if ($editorMode !== null) {
			$dbAccount->setEditorMode($editorMode);
		}
		if ($order !== null) {
			$dbAccount->setOrder($order);
		}
		if ($showSubscribedOnly !== null) {
			$dbAccount->setShowSubscribedOnly($showSubscribedOnly);
		}
		if ($signatureAboveQuote !== null) {
			$dbAccount->setSignatureAboveQuote($signatureAboveQuote);
		}
		if ($trashRetentionDays !== null) {
			// Passing 0 (or lower) disables retention
			$dbAccount->setTrashRetentionDays($trashRetentionDays <= 0 ? null : $trashRetentionDays);
		}
		if ($junkMailboxId !== null) {
			$this->mailManager->getMailbox($effectiveUserId, $junkMailboxId);
			$dbAccount->setJunkMailboxId($junkMailboxId);
		}
		if ($searchBody !== null) {
			$dbAccount->setSearchBody($searchBody);
		}
		if ($classificationEnabled !== null) {
			$dbAccount->setClassificationEnabled($classificationEnabled);
		}
		if ($imipCreate !== null) {
			$dbAccount->setImipCreate($imipCreate);
		}
		if ($saveSentCopy !== null) {
			$dbAccount->setSaveSentCopy($saveSentCopy);
		}
		$result = new JSONResponse(
			new Account($this->accountService->save($dbAccount))
		);
		$this->delegationService->logDelegatedAction($this->userId, $effectiveUserId, "$this->userId patched account <$id> on behalf of $effectiveUserId");
		return $result;
	}

	/**
	 * @param int $id
	 * @param string|null $signature
	 *
	 * @return JSONResponse
	 *
	 * @throws ClientException
	 * @throws ServiceException
	 */
	#[NoAdminRequired]
	#[TrapError]
	#[UserRateLimit(limit: 30, period: 60)]
	public function updateSignature(int $id, ?string $signature = null): JSONResponse {
		$effectiveUserId = $this->delegationService->updateSignature($id, $this->userId, $signature);
		$this->delegationService->logDelegatedAction($this->userId, $effectiveUserId, "$this->userId updated signature for account <$id> on behalf of $effectiveUserId");
		return new JSONResponse();
	}

	/**
	 * @param int $id
	 *
	 * @return JSONResponse
	 *
	 * @throws ClientException
	 */
	#[NoAdminRequired]
	#[TrapError]
	#[UserRateLimit(limit: 30, period: 60)]
	public function destroy(int $id): JSONResponse {
		$this->accountService->delete($this->userId, $id);
		return new JSONResponse();
	}

	#[NoAdminRequired]
	#[TrapError]
	#[UserRateLimit(limit: 5, period: 60)]
	public function create(string $accountName,
		string $emailAddress,
		string $imapHost,
		int $imapPort,
		string $imapSslMode,
		string $imapUser,
		?string $smtpHost = null,
		?int $smtpPort = null,
		?string $smtpSslMode = null,
		?string $smtpUser = null,
		?string $imapPassword = null,
		?string $smtpPassword = null,
		string $authMethod = 'password',
		?bool $classificationEnabled = null,
		string $protocol = MailAccount::PROTOCOL_IMAP,
		?string $path = null): JSONResponse {
		if (!$this->appConfig->getValueBool(Application::APP_ID, ConfigLexicon::ALLOW_NEW_MAIL_ACCOUNTS, true)) {
			$this->logger->info('Creating account disabled by admin.');
			return MailJsonResponse::error('Could not create account');
		}
		$invalid = $this->validateServerSettings($protocol, $imapHost, $imapPort, $smtpHost, $smtpPort, $smtpSslMode, $smtpUser, $authMethod);
		if ($invalid !== null) {
			return $invalid;
		}
		try {
			$account = $protocol === MailAccount::PROTOCOL_JMAP
				? $this->setup->createNewJmapAccount($accountName, $emailAddress, $imapHost, $imapPort, $imapSslMode, $imapUser, $imapPassword, $path, $this->userId, null, $classificationEnabled)
				: $this->setup->createNewImapAccount($accountName, $emailAddress, $imapHost, $imapPort, $imapSslMode, $imapUser, $imapPassword, (string)$smtpHost, (int)$smtpPort, (string)$smtpSslMode, (string)$smtpUser, $smtpPassword, $this->userId, $authMethod, null, $classificationEnabled);
			// Set initial heartbeat
			$this->config->setUserValue(
				$account->getUserId(),
				Application::APP_ID,
				'ui-heartbeat',
				(string)$this->timeFactory->getTime(),
			);
		} catch (CouldNotConnectException $e) {
			$data = [
				'error' => $e->getReason(),
				'service' => $e->getService(),
				'host' => $e->getHost(),
				'port' => $e->getPort(),
				'rateLimited' => $e->isRateLimited(),
			];

			$this->logger->info('Creating account failed: ' . $e->getMessage(), $data);
			return MailJsonResponse::fail($data);
		} catch (DuplicateEmailAddress $e) {
			$this->logger->info('Trying to create already existing account.');
			return MailJsonResponse::fail([
				'error' => 'ACCOUNT_EXISTS',
			]);
		} catch (ServiceException $e) {
			$this->logger->error('Creating account failed: ' . $e->getMessage(), [
				'exception' => $e,
			]);
			return MailJsonResponse::error('Could not create account');
		}
		if ($authMethod != 'xoauth2' && $protocol === MailAccount::PROTOCOL_IMAP) {
			try {
				$this->mailboxSync->sync($account, $this->logger);
			} catch (ServiceException $e) {
				$this->logger->error('Failed syncing the newly created account' . $e->getMessage(), [
					'exception' => $e,
				]);
			}
		}
		return MailJsonResponse::success(
			$account, Http::STATUS_CREATED
		);
	}

	/**
	 * @return MailJsonResponse|null a failure response, null if the settings are valid
	 */
	private function validateServerSettings(string $protocol,
		string $inboundHost,
		int $inboundPort,
		?string $smtpHost,
		?int $smtpPort,
		?string $smtpSslMode,
		?string $smtpUser,
		string $authMethod): ?MailJsonResponse {
		if ($protocol !== MailAccount::PROTOCOL_IMAP && $protocol !== MailAccount::PROTOCOL_JMAP) {
			return MailJsonResponse::fail(['error' => 'INVALID_PROTOCOL'], Http::STATUS_UNPROCESSABLE_ENTITY);
		}
		if ($protocol === MailAccount::PROTOCOL_JMAP && $authMethod !== 'password') {
			return MailJsonResponse::fail(['error' => 'INVALID_AUTH_METHOD'], Http::STATUS_UNPROCESSABLE_ENTITY);
		}
		if ($protocol === MailAccount::PROTOCOL_IMAP && ($smtpHost === null || $smtpPort === null || $smtpSslMode === null || $smtpUser === null)) {
			return MailJsonResponse::fail(['error' => 'SMTP_REQUIRED'], Http::STATUS_UNPROCESSABLE_ENTITY);
		}

		$service = $protocol === MailAccount::PROTOCOL_JMAP ? 'JMAP' : 'IMAP';
		if (!$this->hostValidator->isValid($inboundHost)) {
			$this->logger->debug("Prevented access to invalid $service host", [
				'host' => $inboundHost,
			]);
			return MailJsonResponse::fail([
				'error' => 'CONNECTION_ERROR',
				'service' => $service,
				'host' => $inboundHost,
				'port' => $inboundPort,
			]);
		}
		if ($smtpHost !== null && $protocol === MailAccount::PROTOCOL_IMAP && !$this->hostValidator->isValid($smtpHost)) {
			$this->logger->debug('Prevented access to invalid SMTP host', [
				'host' => $smtpHost,
			]);
			return MailJsonResponse::fail([
				'error' => 'CONNECTION_ERROR',
				'service' => 'SMTP',
				'host' => $smtpHost,
				'port' => $smtpPort,
			]);
		}
		return null;
	}

	/**
	 * @param int $id
	 *
	 * @return JSONResponse
	 * @throws ClientException
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 30, period: 60)]
	public function getQuota(int $id): JSONResponse {
		$effectiveUserId = $this->delegationService->resolveAccountUserId($id, $this->userId);
		$account = $this->accountService->find($effectiveUserId, $id);

		$quota = $this->mailManager->getQuota($account);
		if ($quota === null) {
			return MailJsonResponse::fail([], Http::STATUS_NOT_IMPLEMENTED);
		}
		return MailJsonResponse::success($quota)->cacheFor(5 * 60, false, true);
	}

	/**
	 * @param int $id Account id
	 * @param ?int $smimeCertificateId
	 * @return JSONResponse
	 *
	 * @throws ClientException
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 30, period: 60)]
	public function updateSmimeCertificate(int $id, ?int $smimeCertificateId = null) {
		$effectiveUserId = $this->delegationService->resolveAccountUserId($id, $this->userId);
		$account = $this->accountService->find($effectiveUserId, $id)->getMailAccount();
		$account->setSmimeCertificateId($smimeCertificateId);
		$this->accountService->update($account);
		$this->delegationService->logDelegatedAction($this->userId, $effectiveUserId, "$this->userId updated S/MIME certificate for account <$id> on behalf of $effectiveUserId");
		return MailJsonResponse::success();
	}

	/**
	 * @param int $id Account id
	 * @return JSONResponse
	 *
	 * @throws ClientException
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 30, period: 60)]
	public function testAccountConnection(int $id) {
		$effectiveUserId = $this->delegationService->resolveAccountUserId($id, $this->userId);
		return new JSONResponse([
			'data' => $this->accountService->testAccountConnection($effectiveUserId, $id),
		]);
	}

}
