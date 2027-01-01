<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2024 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Controller;

use OCA\Mail\AppInfo\Application;
use OCA\Mail\Http\TrapError;
use OCA\Mail\Service\AccountService;
use OCA\Mail\Service\AutomationService;
use OCA\Mail\Service\DelegationService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\Route;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

class FilterController extends Controller {
	public function __construct(
		IRequest $request,
		private string $userId,
		private AutomationService $automationService,
		private AccountService $accountService,
		private DelegationService $delegationService,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * @psalm-return JSONResponse<200|404, array, array<never, never>>
	 */
	#[Route(Route::TYPE_FRONTPAGE, verb: 'GET', url: '/api/filter/{accountId}', requirements: ['accountId' => '[\d]+'])]
	#[NoAdminRequired]
	public function getFilters(int $accountId): JSONResponse {
		$effectiveUserId = $this->delegationService->resolveAccountUserId($accountId, $this->userId);
		$account = $this->accountService->findById($accountId);

		if ($account->getUserId() !== $effectiveUserId) {
			return new JSONResponse([], Http::STATUS_NOT_FOUND);
		}
		return new JSONResponse($this->automationService->fetchFilters($account));
	}

	/**
	 * @psalm-return JSONResponse<200|404, array<never, never>, array<never, never>>
	 */
	#[Route(Route::TYPE_FRONTPAGE, verb: 'PUT', url: '/api/filter/{accountId}', requirements: ['accountId' => '[\d]+'])]
	#[NoAdminRequired]
	#[TrapError]
	public function updateFilters(int $accountId, array $filters): JSONResponse {
		$effectiveUserId = $this->delegationService->resolveAccountUserId($accountId, $this->userId);
		$account = $this->accountService->findById($accountId);

		if ($account->getUserId() !== $effectiveUserId) {
			return new JSONResponse([], Http::STATUS_NOT_FOUND);
		}

		$this->automationService->saveFilters($account, $filters);

		return new JSONResponse([]);
	}
}
