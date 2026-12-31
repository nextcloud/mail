<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2016-2024 Nextcloud GmbH and Nextcloud contributors
 * SPDX-FileCopyrightText: 2014-2016 ownCloud, Inc.
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Mail\Controller;

use Horde_Imap_Client;
use OCA\Mail\AppInfo\Application;
use OCA\Mail\AuditLog\AuditLogger;
use OCA\Mail\Contracts\IMailSearch;
use OCA\Mail\Db\MailboxMapper;
use OCA\Mail\Exception\ClientException;
use OCA\Mail\Exception\CouldNotConnectException;
use OCA\Mail\Exception\IncompleteSyncException;
use OCA\Mail\Exception\MailboxNotCachedException;
use OCA\Mail\Exception\NotImplemented;
use OCA\Mail\Exception\ServiceException;
use OCA\Mail\Http\TrapError;
use OCA\Mail\Service\AccountService;
use OCA\Mail\Service\DelegationService;
use OCA\Mail\Service\MailManager;
use OCA\Mail\Service\Sync\SyncService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\OpenAPI;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IConfig;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

#[OpenAPI(scope: OpenAPI::SCOPE_IGNORE)]
class MailboxesController extends Controller {
	public function __construct(
		string $appName,
		IRequest $request,
		private AccountService $accountService,
		private ?string $userId,
		private MailManager $mailManager,
		private SyncService $syncService,
		private readonly IConfig $config,
		private readonly ITimeFactory $timeFactory,
		private DelegationService $delegationService,
		private AuditLogger $auditLogger,
		private MailboxMapper $mailboxMapper,
		private LoggerInterface $logger,
	) {
		parent::__construct($appName, $request);
	}

	/**
	 * @param int $accountId
	 * @param bool $forceSync
	 *
	 * @return JSONResponse
	 *
	 * @throws ClientException
	 * @throws ServiceException
	 */
	#[NoAdminRequired]
	#[TrapError]
	public function index(int $accountId, bool $forceSync = false): JSONResponse {
		if ($this->userId === null) {
			return new JSONResponse([], Http::STATUS_UNAUTHORIZED);
		}

		try {
			$effectiveUserId = $this->delegationService->resolveAccountUserId($accountId, $this->userId);
		} catch (DoesNotExistException $e) {
			return new JSONResponse([], Http::STATUS_FORBIDDEN);
		}
		$account = $this->accountService->find($effectiveUserId, $accountId);

		$mailboxes = $this->mailManager->getMailboxes($account, $forceSync);
		return new JSONResponse([
			'id' => $accountId,
			'email' => $account->getEmail(),
			'mailboxes' => $mailboxes,
			'delimiter' => $mailboxes[0]?->getDelimiter(),
		]);
	}

	/**
	 * @param int $id
	 * @param string $name
	 *
	 * @return JSONResponse
	 */
	#[NoAdminRequired]
	#[TrapError]
	public function patch(int $id,
		?string $name = null,
		?bool $subscribed = null,
		?bool $syncInBackground = null): JSONResponse {
		if ($this->userId === null) {
			return new JSONResponse([], Http::STATUS_UNAUTHORIZED);
		}

		try {
			$effectiveUserId = $this->delegationService->resolveMailboxUserId($id, $this->userId);
		} catch (DoesNotExistException $e) {
			return new JSONResponse([], Http::STATUS_FORBIDDEN);
		}
		$mailbox = $this->mailManager->getMailbox($effectiveUserId, $id);
		$account = $this->accountService->find($effectiveUserId, $mailbox->getAccountId());

		if ($name !== null) {
			$mailbox = $this->mailManager->renameMailbox(
				$account,
				$mailbox,
				$name
			);
			$this->auditLogger->delegatedMailboxRenamed($this->userId, $effectiveUserId, $id, $name);
		}
		if ($subscribed !== null) {
			$mailbox = $this->mailManager->updateSubscription(
				$account,
				$mailbox,
				$subscribed
			);
			$this->auditLogger->delegatedMailboxSubscriptionUpdated($this->userId, $effectiveUserId, $id, $subscribed);

		}
		if ($syncInBackground !== null) {
			$mailbox->setSyncInBackground($syncInBackground);
			$this->mailboxMapper->update($mailbox);
			$this->auditLogger->delegatedMailboxSyncUpdated($this->userId, $effectiveUserId, $id, $syncInBackground);
		}
		return new JSONResponse($mailbox);
	}

	/**
	 * @param int $id
	 * @param int[] $ids
	 *
	 * @param bool $init
	 * @param string|null $query
	 * @param string|null $view the list view of the client ('singleton' or 'threaded')
	 * @param bool $acceptRecent whether a sync that ran a moment ago is good enough
	 *
	 * @return JSONResponse
	 * @throws ClientException
	 * @throws ServiceException
	 */
	#[NoAdminRequired]
	#[TrapError]
	public function sync(int $id, array $ids = [], ?int $lastMessageTimestamp = null, bool $init = false, string $sortOrder = 'newest', ?string $query = null, ?string $view = null, bool $acceptRecent = false): JSONResponse {
		if ($this->userId === null) {
			return new JSONResponse([], Http::STATUS_UNAUTHORIZED);
		}

		try {
			$effectiveUserId = $this->delegationService->resolveMailboxUserId($id, $this->userId);
		} catch (DoesNotExistException $e) {
			return new JSONResponse([], Http::STATUS_FORBIDDEN);
		}
		$mailbox = $this->mailManager->getMailbox($effectiveUserId, $id);
		$account = $this->accountService->find($effectiveUserId, $mailbox->getAccountId());
		$order = $sortOrder === 'newest' ? IMailSearch::ORDER_NEWEST_FIRST: IMailSearch::ORDER_OLDEST_FIRST;

		$this->config->setUserValue(
			$this->userId,
			Application::APP_ID,
			'ui-heartbeat',
			(string)$this->timeFactory->getTime(),
		);

		try {
			$syncResponse = $this->syncService->syncMailbox(
				$account,
				$mailbox,
				Horde_Imap_Client::SYNC_NEWMSGSUIDS | Horde_Imap_Client::SYNC_FLAGSUIDS | Horde_Imap_Client::SYNC_VANISHEDUIDS,
				!$init,
				$lastMessageTimestamp,
				array_map(static fn ($id) => (int)$id, $ids),
				$order,
				$query,
				$view === IMailSearch::VIEW_THREADED,
				$acceptRecent,
			);
		} catch (MailboxNotCachedException $e) {
			return new JSONResponse([], Http::STATUS_PRECONDITION_REQUIRED);
		} catch (IncompleteSyncException $e) {
			return \OCA\Mail\Http\JsonResponse::fail([], Http::STATUS_ACCEPTED);
		} catch (CouldNotConnectException $e) {
			$this->logger->info($e->getMessage(), [
				'accountId' => $account->getId(),
				'exception' => $e,
			]);
			return \OCA\Mail\Http\JsonResponse::fail([
				'message' => $e->getMessage(),
				'type' => CouldNotConnectException::class,
				'reason' => $e->getReason(),
			], Http::STATUS_SERVICE_UNAVAILABLE);
		}

		return new JSONResponse($syncResponse);
	}

	/**
	 * @param int $id
	 *
	 * @return JSONResponse
	 * @throws ClientException
	 * @throws ServiceException
	 */
	#[NoAdminRequired]
	#[TrapError]
	public function clearCache(int $id): JSONResponse {
		if ($this->userId === null) {
			return new JSONResponse([], Http::STATUS_UNAUTHORIZED);
		}

		try {
			$effectiveUserId = $this->delegationService->resolveMailboxUserId($id, $this->userId);
		} catch (DoesNotExistException $e) {
			return new JSONResponse([], Http::STATUS_FORBIDDEN);
		}
		$mailbox = $this->mailManager->getMailbox($effectiveUserId, $id);
		$account = $this->accountService->find($effectiveUserId, $mailbox->getAccountId());

		$this->syncService->clearCache($account, $mailbox);
		return new JSONResponse([]);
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
	public function markAllAsRead(int $id): JSONResponse {
		if ($this->userId === null) {
			return new JSONResponse([], Http::STATUS_UNAUTHORIZED);
		}

		try {
			$effectiveUserId = $this->delegationService->resolveMailboxUserId($id, $this->userId);
		} catch (DoesNotExistException $e) {
			return new JSONResponse([], Http::STATUS_FORBIDDEN);
		}
		$mailbox = $this->mailManager->getMailbox($effectiveUserId, $id);
		$account = $this->accountService->find($effectiveUserId, $mailbox->getAccountId());

		$this->mailManager->markFolderAsRead($account, $mailbox);

		$this->auditLogger->delegatedMailboxMarkedRead($this->userId, $effectiveUserId, $id);

		return new JSONResponse([]);
	}

	/**
	 * @param int $id
	 *
	 * @return JSONResponse
	 *
	 * @throws ClientException
	 * @throws ServiceException
	 */
	#[NoAdminRequired]
	#[TrapError]
	public function stats(int $id): JSONResponse {
		if ($this->userId === null) {
			return new JSONResponse([], Http::STATUS_UNAUTHORIZED);
		}

		try {
			$effectiveUserId = $this->delegationService->resolveMailboxUserId($id, $this->userId);
		} catch (DoesNotExistException $e) {
			return new JSONResponse([], Http::STATUS_FORBIDDEN);
		}
		$mailbox = $this->mailManager->getMailbox($effectiveUserId, $id);
		return new JSONResponse($mailbox->getStats());
	}

	/**
	 * @return never
	 */
	#[NoAdminRequired]
	#[TrapError]
	public function show() {
		throw new NotImplemented();
	}

	/**
	 * @return never
	 */
	#[NoAdminRequired]
	#[TrapError]
	public function update() {
		throw new NotImplemented();
	}

	/**
	 * @return JSONResponse
	 * @throws ServiceException
	 * @throws ClientException
	 */
	#[NoAdminRequired]
	#[TrapError]
	public function create(int $accountId, string $name): JSONResponse {
		if ($this->userId === null) {
			return new JSONResponse([], Http::STATUS_UNAUTHORIZED);
		}

		try {
			$effectiveUserId = $this->delegationService->resolveAccountUserId($accountId, $this->userId);
		} catch (DoesNotExistException $e) {
			return new JSONResponse([], Http::STATUS_FORBIDDEN);
		}
		$account = $this->accountService->find($effectiveUserId, $accountId);
		$mailbox = $this->mailManager->createMailbox($account, $name);
		$this->auditLogger->delegatedMailboxCreated($this->userId, $effectiveUserId, $mailbox->getId());

		return new JSONResponse($mailbox);
	}

	/**
	 * @param int $id
	 *
	 * @return JSONResponse
	 * @throws ClientException
	 * @throws ServiceException
	 */
	#[NoAdminRequired]
	#[TrapError]
	public function destroy(int $id): JSONResponse {
		if ($this->userId === null) {
			return new JSONResponse([], Http::STATUS_UNAUTHORIZED);
		}

		try {
			$effectiveUserId = $this->delegationService->resolveMailboxUserId($id, $this->userId);
		} catch (DoesNotExistException $e) {
			return new JSONResponse([], Http::STATUS_FORBIDDEN);
		}
		$mailbox = $this->mailManager->getMailbox($effectiveUserId, $id);
		$account = $this->accountService->find($effectiveUserId, $mailbox->getAccountId());

		$this->mailManager->deleteMailbox($account, $mailbox);

		return new JSONResponse();
	}

	/**
	 * @param int $id
	 *
	 * @return JSONResponse
	 * @throws ClientException
	 * @throws ServiceException
	 * @throws \OCP\AppFramework\Db\DoesNotExistException
	 */
	#[NoAdminRequired]
	#[TrapError]
	public function clearMailbox(int $id): JSONResponse {
		if ($this->userId === null) {
			return new JSONResponse([], Http::STATUS_UNAUTHORIZED);
		}

		try {
			$effectiveUserId = $this->delegationService->resolveMailboxUserId($id, $this->userId);
		} catch (DoesNotExistException $e) {
			return new JSONResponse([], Http::STATUS_FORBIDDEN);
		}
		$mailbox = $this->mailManager->getMailbox($effectiveUserId, $id);
		$account = $this->accountService->find($effectiveUserId, $mailbox->getAccountId());

		$this->mailManager->clearMailbox($account, $mailbox);
		return new JSONResponse();
	}

	/**
	 * Delete all vanished mails that are still cached.
	 */
	#[TrapError]
	#[NoAdminRequired]
	#[UserRateLimit(limit: 10, period: 600)]
	public function repair(int $id): JSONResponse {
		if ($this->userId === null) {
			return new JSONResponse([], Http::STATUS_FORBIDDEN);
		}

		try {
			$effectiveUserId = $this->delegationService->resolveMailboxUserId($id, $this->userId);
		} catch (DoesNotExistException $e) {
			return new JSONResponse([], Http::STATUS_FORBIDDEN);
		}
		$mailbox = $this->mailManager->getMailbox($effectiveUserId, $id);
		$account = $this->accountService->find($effectiveUserId, $mailbox->getAccountId());

		$this->syncService->repairSync($account, $mailbox);
		$this->auditLogger->delegatedMailboxRepaired($this->userId, $effectiveUserId, $id);

		return new JsonResponse();
	}
}
