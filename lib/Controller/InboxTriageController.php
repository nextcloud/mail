<?php

declare(strict_types=1);

/*
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Controller;

use OCA\Mail\Http\JsonResponse;
use OCA\Mail\Http\TrapError;
use OCA\Mail\Service\AccountService;
use OCA\Mail\Service\AiIntegrations\InboxTriageService;
use OCA\Mail\Service\MailManager;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\OpenAPI;
use OCP\IRequest;
use function in_array;

#[OpenAPI(scope: OpenAPI::SCOPE_IGNORE)]
class InboxTriageController extends Controller {

	public function __construct(
		string $appName,
		IRequest $request,
		private ?string $userId,
		private InboxTriageService $triageService,
		private MailManager $mailManager,
		private AccountService $accountService,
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

	/**
	 * Move a message to another inbox triage category
	 */
	#[TrapError]
	#[NoAdminRequired]
	public function update(int $id, string $category): JsonResponse {
		if ($this->userId === null) {
			return JsonResponse::fail([], Http::STATUS_UNAUTHORIZED);
		}
		if (!in_array($category, InboxTriageService::CATEGORIES, true)) {
			return JsonResponse::fail(['category' => 'Unknown category'], Http::STATUS_UNPROCESSABLE_ENTITY);
		}
		try {
			$message = $this->mailManager->getMessage($this->userId, $id);
		} catch (DoesNotExistException $e) {
			return JsonResponse::fail([], Http::STATUS_NOT_FOUND);
		}

		$this->triageService->moveMessage($this->userId, $message, $category);
		return JsonResponse::success();
	}

	/**
	 * Write a reply to a message with AI and save it as a draft
	 */
	#[TrapError]
	#[NoAdminRequired]
	public function draft(int $id): JsonResponse {
		if ($this->userId === null) {
			return JsonResponse::fail([], Http::STATUS_UNAUTHORIZED);
		}
		if (!$this->triageService->isAvailable()) {
			return JsonResponse::fail([], Http::STATUS_NOT_FOUND);
		}
		try {
			$message = $this->mailManager->getMessage($this->userId, $id);
		} catch (DoesNotExistException $e) {
			return JsonResponse::fail([], Http::STATUS_NOT_FOUND);
		}
		$mailbox = $this->mailManager->getMailbox($this->userId, $message->getMailboxId());
		$account = $this->accountService->find($this->userId, $mailbox->getAccountId());

		return JsonResponse::success(
			$this->triageService->draftReply($account, $mailbox, $message),
			Http::STATUS_CREATED,
		);
	}
}
