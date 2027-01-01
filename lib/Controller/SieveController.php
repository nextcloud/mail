<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2021 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Mail\Controller;

use Horde\ManageSieve\Exception as ManagesieveException;
use OCA\Mail\AppInfo\Application;
use OCA\Mail\AuditLog\AuditLogger;
use OCA\Mail\Db\MailAccountMapper;
use OCA\Mail\Exception\ClientException;
use OCA\Mail\Exception\CouldNotConnectException;
use OCA\Mail\Exception\ScriptRejectedException;
use OCA\Mail\Exception\ServiceException;
use OCA\Mail\Http\JsonResponse as MailJsonResponse;
use OCA\Mail\Http\TrapError;
use OCA\Mail\Service\AccountService;
use OCA\Mail\Service\AutomationService;
use OCA\Mail\Service\DelegationService;
use OCA\Mail\Sieve\SieveClientFactory;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\OpenAPI;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\Security\ICrypto;
use OCP\Security\IRemoteHostValidator;
use Psr\Log\LoggerInterface;

#[OpenAPI(scope: OpenAPI::SCOPE_IGNORE)]
class SieveController extends Controller {
	private ICrypto $crypto;
	private IRemoteHostValidator $hostValidator;

	public function __construct(
		IRequest $request,
		private string $userId,
		private MailAccountMapper $mailAccountMapper,
		private SieveClientFactory $sieveClientFactory,
		ICrypto $crypto,
		IRemoteHostValidator $hostValidator,
		private LoggerInterface $logger,
		private AccountService $accountService,
		private AutomationService $automationService,
		private DelegationService $delegationService,
		private AuditLogger $auditLogger,
	) {
		parent::__construct(Application::APP_ID, $request);
		$this->crypto = $crypto;
		$this->hostValidator = $hostValidator;
	}

	/**
	 * @param int $id account id
	 *
	 * @return JSONResponse
	 *
	 * @throws ClientException
	 * @throws ServiceException
	 */
	#[NoAdminRequired]
	#[TrapError]
	public function getActiveScript(int $id): JSONResponse {
		$effectiveUserId = $this->delegationService->resolveAccountUserId($id, $this->userId);
		$activeScript = $this->automationService->fetchScript($this->accountService->find($effectiveUserId, $id));
		return new JSONResponse([
			'scriptName' => $activeScript->getName(),
			'script' => $activeScript->getScript(),
		]);
	}

	/**
	 * @param int $id account id
	 * @param string $script
	 *
	 * @return JSONResponse
	 *
	 * @throws ClientException
	 * @throws ServiceException
	 */
	#[NoAdminRequired]
	#[TrapError]
	public function updateActiveScript(int $id, string $script): JSONResponse {
		$effectiveUserId = $this->delegationService->resolveAccountUserId($id, $this->userId);
		$account = $this->accountService->find($effectiveUserId, $id);
		try {
			$this->automationService->saveScript($account, $script);
		} catch (ScriptRejectedException $e) {
			$this->logger->error('Installing sieve script failed: ' . $e->getMessage(), ['app' => 'mail', 'exception' => $e]);
			return new JSONResponse(data: ['message' => $e->getMessage()], statusCode: Http::STATUS_UNPROCESSABLE_ENTITY);
		}

		return new JSONResponse();
	}

	/**
	 * @param int $id account id
	 * @param bool $sieveEnabled
	 * @param string $sieveHost
	 * @param int $sievePort
	 * @param string $sieveUser
	 * @param string $sievePassword
	 * @param string $sieveSslMode
	 *
	 * @return JSONResponse
	 *
	 * @throws CouldNotConnectException
	 * @throws DoesNotExistException
	 * @throws ClientException
	 */
	#[NoAdminRequired]
	#[TrapError]
	public function updateAccount(int $id,
		bool $sieveEnabled,
		string $sieveHost,
		int $sievePort,
		string $sieveUser,
		string $sievePassword,
		string $sieveSslMode,
	): JSONResponse {
		if (!$this->hostValidator->isValid($sieveHost)) {
			return MailJsonResponse::fail(
				[
					'error' => 'CONNECTION_ERROR',
					'service' => 'ManageSieve',
					'host' => $sieveHost,
					'port' => $sievePort,
				],
				Http::STATUS_UNPROCESSABLE_ENTITY
			);
		}
		$effectiveUserId = $this->delegationService->resolveAccountUserId($id, $this->userId);
		$mailAccount = $this->mailAccountMapper->find($effectiveUserId, $id);

		if ($sieveEnabled === false) {
			$mailAccount->setSieveEnabled(false);
			$mailAccount->setSieveHost(null);
			$mailAccount->setSievePort(null);
			$mailAccount->setSieveSslMode(null);
			$mailAccount->setSieveUser(null);
			$mailAccount->setSievePassword(null);

			$this->mailAccountMapper->save($mailAccount);
			$this->auditLogger->sieveAccountUpdated($mailAccount);
			return new JSONResponse(['sieveEnabled' => $mailAccount->isSieveEnabled()]);
		}

		if (empty($sieveUser) && empty($sievePassword)) {
			$useImapCredentials = true;
			$sieveUser = $mailAccount->getInboundUser();
			/** @psalm-suppress PossiblyNullArgument */
			$sievePassword = $this->crypto->decrypt($mailAccount->getInboundPassword());
		} else {
			$useImapCredentials = false;
		}

		try {
			$this->sieveClientFactory->createClient($sieveHost, $sievePort, $sieveUser, $sievePassword, $sieveSslMode, null);
		} catch (ManagesieveException $e) {
			throw new CouldNotConnectException($e, 'ManageSieve', $sieveHost, $sievePort);
		}

		$mailAccount->setSieveEnabled(true);
		$mailAccount->setSieveHost($sieveHost);
		$mailAccount->setSievePort($sievePort);
		$mailAccount->setSieveSslMode($sieveSslMode);
		if ($useImapCredentials) {
			$mailAccount->setSieveUser(null);
			$mailAccount->setSievePassword(null);
		} else {
			$mailAccount->setSieveUser($sieveUser);
			$mailAccount->setSievePassword($this->crypto->encrypt($sievePassword));
		}

		$this->mailAccountMapper->save($mailAccount);
		$this->auditLogger->sieveAccountUpdated($mailAccount);
		return new JSONResponse(['sieveEnabled' => $mailAccount->isSieveEnabled()]);
	}
}
