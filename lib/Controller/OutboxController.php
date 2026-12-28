<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2022 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Controller;

use OCA\Mail\AuditLog\AuditLogger;
use OCA\Mail\Db\LocalMessage;
use OCA\Mail\Exception\ClientException;
use OCA\Mail\Http\JsonResponse;
use OCA\Mail\Http\TrapError;
use OCA\Mail\Service\AccountService;
use OCA\Mail\Service\AliasesService;
use OCA\Mail\Service\DelegationService;
use OCA\Mail\Service\DraftsService;
use OCA\Mail\Service\GovernanceLabelService;
use OCA\Mail\Service\OutboxService;
use OCA\Mail\Service\SmimeService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\OpenAPI;
use OCP\IRequest;

#[OpenAPI(scope: OpenAPI::SCOPE_IGNORE)]
class OutboxController extends Controller {
	public function __construct(
		string $appName,
		private string $userId,
		IRequest $request,
		private OutboxService $service,
		private AccountService $accountService,
		private SmimeService $smimeService,
		private DelegationService $delegationService,
		private AuditLogger $auditLogger,
		private AliasesService $aliasesService,
		private GovernanceLabelService $governanceLabelService,
		private DraftsService $draftsService,
	) {
		parent::__construct($appName, $request);
	}

	/**
	 * @return JsonResponse
	 */
	#[NoAdminRequired]
	#[TrapError]
	public function index(): JsonResponse {
		return JsonResponse::success(['messages' => $this->service->getMessages($this->userId)]);
	}

	/**
	 * @param int $id
	 * @return JsonResponse
	 */
	#[NoAdminRequired]
	#[TrapError]
	public function show(int $id): JsonResponse {
		$effectiveUserId = $this->delegationService->resolveLocalMessageUserId($id, $this->userId);
		$message = $this->service->getMessage($id, $effectiveUserId);
		return JsonResponse::success($message);
	}

	/**
	 * @param int $accountId
	 * @param string $subject
	 * @param string $body
	 * @param string $editorBody
	 * @param bool $isHtml
	 * @param array<int, string[]> $to i. e. [['label' => 'Linus', 'email' => 'tent@stardewvalley.com'], ['label' => 'Pierre', 'email' => 'generalstore@stardewvalley.com']]
	 * @param array<int, string[]> $cc
	 * @param array<int, string[]> $bcc
	 * @param array $attachments
	 * @param int|null $draftId
	 * @param int|null $aliasId
	 * @param string|null $inReplyToMessageId
	 * @param int|null $sendAt
	 * @param list<int>|null $forwardedMessageIds database IDs of the forwarded mails
	 *
	 * @return JsonResponse
	 * @throws DoesNotExistException
	 * @throws ClientException
	 */
	#[NoAdminRequired]
	#[TrapError]
	public function create(
		int $accountId,
		string $subject,
		?string $bodyPlain,
		?string $bodyHtml,
		?string $editorBody,
		bool $isHtml,
		bool $smimeSign,
		bool $smimeEncrypt,
		array $to = [],
		array $cc = [],
		array $bcc = [],
		array $attachments = [],
		?int $draftId = null,
		?int $aliasId = null,
		?string $inReplyToMessageId = null,
		?int $smimeCertificateId = null,
		?int $sendAt = null,
		bool $requestMdn = false,
		bool $isPgpMime = false,
		bool $isAiGenerated = false,
		?string $governanceLabelId = null,
		?string $governanceLabelReason = null,
		?array $forwardedMessageIds = null,
	): JsonResponse {
		$effectiveUserId = $this->delegationService->resolveAccountUserId($accountId, $this->userId);
		$this->delegationService->assertAttachmentSourceAccess($attachments, $this->userId);
		$account = $this->accountService->find($effectiveUserId, $accountId);
		if ($aliasId !== null) {
			$this->aliasesService->findForAccount($aliasId, $accountId);
		}

		$message = new LocalMessage();
		if ($draftId !== null) {
			$this->governanceLabelService->restoreDraftLabel($account, $message, $draftId);
			$this->draftsService->handleDraft($account, $draftId);
		}

		$message->setType(LocalMessage::TYPE_OUTGOING);
		$message->setAccountId($accountId);
		$message->setAliasId($aliasId);
		$message->setSubject($subject);
		$message->setBodyPlain($bodyPlain);
		$message->setBodyHtml($bodyHtml);
		$message->setHtml($isHtml);
		$message->setEditorBody($editorBody);
		$message->setInReplyToMessageId($inReplyToMessageId);
		$message->setSendAt($sendAt);
		$message->setPgpMime($isPgpMime);
		$message->setSmimeSign($smimeSign);
		$message->setSmimeEncrypt($smimeEncrypt);
		$message->setRequestMdn($requestMdn);
		$message->setAiGenerated($isAiGenerated);
		$this->governanceLabelService->setRequestedLabel($effectiveUserId, $message, $governanceLabelId, $governanceLabelReason, $forwardedMessageIds, $attachments);

		if (!empty($smimeCertificateId)) {
			$smimeCertificate = $this->smimeService->findCertificate($smimeCertificateId, $effectiveUserId);
			$message->setSmimeCertificateId($smimeCertificate->getId());
		}

		$this->service->saveMessage($account, $message, $to, $cc, $bcc, $attachments);
		$this->auditLogger->delegatedOutboxMessageCreated($this->userId, $effectiveUserId, $accountId);

		return JsonResponse::success($message, Http::STATUS_CREATED);
	}

	/**
	 * @return JsonResponse
	 */
	#[NoAdminRequired]
	#[TrapError]
	public function createFromDraft(int $id, int $sendAt): JsonResponse {
		$effectiveUserId = $this->delegationService->resolveLocalMessageUserId($id, $this->userId);
		$draftMessage = $this->draftsService->getMessage($id, $effectiveUserId);
		// Locate the account to check authorization
		$this->accountService->find($effectiveUserId, $draftMessage->getAccountId());

		$outboxMessage = $this->service->convertDraft($draftMessage, $sendAt);
		$this->auditLogger->delegatedOutboxMessageCreatedFromDraft($this->userId, $effectiveUserId, $id);

		return JsonResponse::success(
			$outboxMessage,
			Http::STATUS_CREATED,
		);
	}

	/**
	 * @param int $id
	 * @param int $accountId
	 * @param string $subject
	 * @param string $body
	 * @param string $editorBody
	 * @param bool $isHtml
	 * @param array $to i. e. [['label' => 'Linus', 'email' => 'tent@stardewvalley.com'], ['label' => 'Pierre', 'email' => 'generalstore@stardewvalley.com']]
	 * @param array $cc
	 * @param array $bcc
	 * @param array $attachments
	 * @param int|null $aliasId
	 * @param string|null $inReplyToMessageId
	 * @param int|null $sendAt
	 * @param list<int>|null $forwardedMessageIds database IDs of the forwarded mails
	 * @return JsonResponse
	 */
	#[NoAdminRequired]
	#[TrapError]
	public function update(
		int $id,
		int $accountId,
		string $subject,
		?string $bodyPlain,
		?string $bodyHtml,
		?string $editorBody,
		bool $isHtml,
		bool $smimeSign,
		bool $smimeEncrypt,
		array $to = [],
		array $cc = [],
		array $bcc = [],
		array $attachments = [],
		?int $aliasId = null,
		?string $inReplyToMessageId = null,
		?int $smimeCertificateId = null,
		?int $sendAt = null,
		bool $requestMdn = false,
		bool $isPgpMime = false,
		bool $isAiGenerated = false,
		?string $governanceLabelId = null,
		?string $governanceLabelReason = null,
		?array $forwardedMessageIds = null,
	): JsonResponse {
		$effectiveUserId = $this->delegationService->resolveLocalMessageUserId($id, $this->userId);
		$message = $this->service->getMessage($id, $effectiveUserId);
		if ($message->getStatus() === LocalMessage::STATUS_PROCESSED) {
			return JsonResponse::error('Cannot modify already sent message', Http::STATUS_FORBIDDEN, [$message]);
		}

		$this->delegationService->assertAccountAccess($accountId, $this->userId);
		$this->delegationService->assertAttachmentSourceAccess($attachments, $this->userId);
		$account = $this->accountService->find($effectiveUserId, $accountId);
		if ($aliasId !== null) {
			$this->aliasesService->findForAccount($aliasId, $accountId);
		}

		$message->setAccountId($accountId);
		$message->setAliasId($aliasId);
		$message->setSubject($subject);
		$message->setBodyPlain($bodyPlain);
		$message->setBodyHtml($bodyHtml);
		$message->setHtml($isHtml);
		$message->setEditorBody($editorBody);
		$message->setInReplyToMessageId($inReplyToMessageId);
		$message->setSendAt($sendAt);
		$message->setPgpMime($isPgpMime);
		$message->setSmimeSign($smimeSign);
		$message->setSmimeEncrypt($smimeEncrypt);
		$message->setRequestMdn($requestMdn);
		$message->setAiGenerated($isAiGenerated);
		$this->governanceLabelService->setRequestedLabel($effectiveUserId, $message, $governanceLabelId, $governanceLabelReason, $forwardedMessageIds, $attachments);

		// Reset the status to make it retryable.
		$message->setFailed(false);
		$message->setStatus(LocalMessage::STATUS_RAW);

		if (!empty($smimeCertificateId)) {
			$smimeCertificate = $this->smimeService->findCertificate($smimeCertificateId, $effectiveUserId);
			$message->setSmimeCertificateId($smimeCertificate->getId());
		}

		$message = $this->service->updateMessage($account, $message, $to, $cc, $bcc, $attachments);
		$this->auditLogger->delegatedOutboxMessageUpdated($this->userId, $effectiveUserId, $id, $accountId);

		return JsonResponse::success($message, Http::STATUS_ACCEPTED);
	}

	/**
	 * @param int $id
	 * @return JsonResponse
	 */
	#[NoAdminRequired]
	#[TrapError]
	public function send(int $id): JsonResponse {
		$effectiveUserId = $this->delegationService->resolveLocalMessageUserId($id, $this->userId);
		$message = $this->service->getMessage($id, $effectiveUserId);
		$account = $this->accountService->find($effectiveUserId, $message->getAccountId());

		$message = $this->service->sendMessage($message, $account);
		$status = $message->getStatus();
		$this->auditLogger->delegatedOutboxMessageSendAttempted($this->userId, $effectiveUserId, $id, $status);

		if ($status !== LocalMessage::STATUS_PROCESSED) {
			return JsonResponse::error('Could not send message', Http::STATUS_INTERNAL_SERVER_ERROR, [$message]);
		}
		return JsonResponse::success(
			'Message sent', Http::STATUS_ACCEPTED
		);
	}

	/**
	 * @param int $id
	 * @return JsonResponse
	 */
	#[NoAdminRequired]
	#[TrapError]
	public function destroy(int $id): JsonResponse {
		$effectiveUserId = $this->delegationService->resolveLocalMessageUserId($id, $this->userId);
		$message = $this->service->getMessage($id, $effectiveUserId);
		$this->service->deleteMessage($effectiveUserId, $message);
		$this->auditLogger->delegatedOutboxMessageDeleted($this->userId, $effectiveUserId, $id);
		return JsonResponse::success('Message deleted', Http::STATUS_ACCEPTED);
	}
}
