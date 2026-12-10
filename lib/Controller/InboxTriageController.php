<?php

declare(strict_types=1);

/*
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Controller;

use OCA\Mail\Http\JsonResponse;
use OCA\Mail\Http\TrapError;
use OCA\Mail\Service\AiIntegrations\InboxTriageService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\OpenAPI;
use OCP\IRequest;

#[OpenAPI(scope: OpenAPI::SCOPE_IGNORE)]
class InboxTriageController extends Controller {

	public function __construct(
		string $appName,
		IRequest $request,
		private ?string $userId,
		private InboxTriageService $triageService,
	) {
		parent::__construct($appName, $request);
	}

	#[TrapError]
	#[NoAdminRequired]
	public function index(): JsonResponse {
		if ($this->userId === null) {
			return JsonResponse::fail([], Http::STATUS_UNAUTHORIZED);
		}
		if (!$this->triageService->isAvailable()) {
			return JsonResponse::fail([], Http::STATUS_NOT_FOUND);
		}

		return JsonResponse::success($this->triageService->getTriage($this->userId));
	}
}
