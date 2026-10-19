<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2024 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Controller;

use OCA\Mail\AppInfo\Application;
use OCA\Mail\AuditLog\Operation;
use OCA\Mail\Http\TrapError;
use OCA\Mail\Service\AccountService;
use OCA\Mail\Service\DelegationService;
use OCA\Mail\Service\FilterService;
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
		private FilterService $mailFilterService,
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
		$result = $this->mailFilterService->parse($account->getMailAccount());

		return new JSONResponse($result->getFilters());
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

		$this->mailFilterService->update($account->getMailAccount(), $filters);
		$this->delegationService->logDelegatedAction($this->userId, $effectiveUserId, Operation::DelegatedFiltersUpdated, "%s updated account: %s 's filters  on behalf of %s", ['accountId' => $accountId]);

		return new JSONResponse([]);
	}
}
