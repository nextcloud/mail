<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2022 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Controller;

use OCA\Mail\AppInfo\Application;
use OCA\Mail\Exception\ClientException;
use OCA\Mail\Exception\InvalidOauthStateException;
use OCA\Mail\Exception\ServiceException;
use OCA\Mail\Http\JsonResponse;
use OCA\Mail\Http\OauthDoneResponse;
use OCA\Mail\IMAP\MailboxSync;
use OCA\Mail\Integration\GoogleIntegration;
use OCA\Mail\Service\AccountService;
use OCA\Mail\Service\OauthStateService;
use OCA\Mail\Settings\AdminSettings;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\OpenAPI;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

#[OpenAPI(scope: OpenAPI::SCOPE_IGNORE)]
class GoogleIntegrationController extends Controller {
	public function __construct(
		IRequest $request,
		private ?string $userId,
		private GoogleIntegration $googleIntegration,
		private AccountService $accountService,
		private LoggerInterface $logger,
		private MailboxSync $mailboxSync,
		private OauthStateService $oauthStateService,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * @param string $clientId
	 * @param string $clientSecret
	 *
	 * @return JsonResponse
	 */
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	public function configure(string $clientId, string $clientSecret): JsonResponse {
		if (empty($clientId) || empty($clientSecret)) {
			return JsonResponse::fail(null, Http::STATUS_UNPROCESSABLE_ENTITY);
		}

		$this->googleIntegration->configure(
			$clientId,
			$clientSecret,
		);

		return JsonResponse::success([
			'clientId' => $clientId,
		]);
	}

	/*
	 * @return JsonResponse
	 */
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	public function unlink(): JsonResponse {
		$this->googleIntegration->unlink();

		return JsonResponse::success([]);
	}

	/**
	 * @return Response
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function oauthRedirect(?string $code, ?string $state, ?string $scope, ?string $error, ?string $error_description = null): Response {
		if ($this->userId === null) {
			// TODO: redirect to main nextcloud page
			return new OauthDoneResponse(failed: true);
		}

		if ($error !== null) {
			$this->logger->warning('Cannot link Google account: authorization failed with {error}: {description}', [
				'error' => $error,
				'description' => $error_description ?? '',
			]);
			return new OauthDoneResponse(failed: true);
		}

		if (!isset($code, $state, $scope)) {
			return new OauthDoneResponse(failed: true);
		}
		try {
			$accountId = $this->oauthStateService->validateAndConsume($state, $this->userId);
			$account = $this->accountService->find($this->userId, $accountId);
		} catch (InvalidOauthStateException|ClientException $e) {
			$this->logger->warning('Cannot link Google account: invalid OAuth state', [
				'exception' => $e,
			]);
			// TODO: redirect to main nextcloud page
			return new OauthDoneResponse(failed: true);
		}

		$updated = $this->googleIntegration->finishConnect(
			$account,
			$code,
		);
		$this->accountService->update($updated->getMailAccount());
		try {
			$this->mailboxSync->sync($account, $this->logger);
		} catch (ServiceException $e) {
			$this->logger->error('Failed syncing the newly created account' . $e->getMessage(), [
				'exception' => $e,
			]);
		}
		return new OauthDoneResponse();
	}
}
