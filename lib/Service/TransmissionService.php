<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2024 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Service;

use Horde_Mime_Headers;
use Horde_Mime_Headers_Addresses;
use Horde_Mime_Headers_ContentParam_ContentType;
use Horde_Mime_Headers_Date;
use Horde_Mime_Headers_MessageId;
use Horde_Mime_Part;
use OCA\Mail\Account;
use OCA\Mail\Address;
use OCA\Mail\AddressList;
use OCA\Mail\Db\LocalAttachment;
use OCA\Mail\Db\LocalMessage;
use OCA\Mail\Db\Recipient;
use OCA\Mail\Exception\AttachmentNotFoundException;
use OCA\Mail\Exception\ServiceException;
use OCA\Mail\Exception\SmimeEncryptException;
use OCA\Mail\Exception\SmimeSignException;
use OCA\Mail\Service\Attachment\AttachmentService;
use OCP\AppFramework\Db\DoesNotExistException;
use Psr\Log\LoggerInterface;

class TransmissionService {

	public function __construct(
		private GroupsIntegration $groupsIntegration,
		private AttachmentService $attachmentService,
		private LoggerInterface $logger,
		private MimeMessage $mimeMessage,
		private SmimeService $smimeService,
	) {
	}

	/**
	 * @param LocalMessage $message
	 * @param int $type
	 * @param string $userId the user who sends the message
	 * @return AddressList
	 */
	public function getAddressList(LocalMessage $message, int $type, string $userId): AddressList {
		$recipientsForType = array_filter($message->getRecipients(), static fn (Recipient $recipient) => $recipient->getType() === $type);
		$expandedRecipients = array_values($this->groupsIntegration->expand($recipientsForType, $userId));
		$addresses = array_map(static fn (Recipient $recipient) => Address::fromRaw($recipient->getLabel() ?? $recipient->getEmail(), $recipient->getEmail()), $expandedRecipients);
		return new AddressList($addresses);
	}

	/**
	 * @param LocalMessage $message
	 * @return array|array[]
	 */
	public function getAttachments(LocalMessage $message): array {
		if (empty($message->getAttachments())) {
			return [];
		}
		return array_map(static fn (LocalAttachment $attachment)
			// Convert to the untyped nested array used in \OCA\Mail\Controller\AccountsController::send
			=> [
				'type' => 'local',
				'id' => $attachment->getId(),
			], $message->getAttachments());
	}

	/**
	 * @return array{content: string, type: string, name: string, disposition: ?string, contentId: ?string}|null
	 */
	public function getAttachmentContent(Account $account, array $attachmentRef): ?array {
		if (!isset($attachmentRef['id'])) {
			$this->logger->warning('Ignoring local attachment reference without an id', ['ref' => $attachmentRef]);
			return null;
		}

		try {
			[$attachment, $file] = $this->attachmentService->getAttachment($account->getMailAccount()->getUserId(), (int)$attachmentRef['id']);
		} catch (AttachmentNotFoundException $e) {
			$this->logger->warning('Ignoring local attachment because it does not exist', ['exception' => $e]);
			return null;
		}

		return [
			'content' => $file->getContent(),
			'type' => $attachment->getMimeType(),
			'name' => $attachment->getFileName(),
			'disposition' => $attachment->getDisposition(),
			'contentId' => $attachment->getContentId(),
		];
	}

	/**
	 * Headers of a sent message or draft, including Bcc
	 */
	public function buildHeaders(LocalMessage $message, Address $from, AddressList $to, AddressList $cc, AddressList $bcc): Horde_Mime_Headers {
		$headers = new Horde_Mime_Headers();
		$headers->addHeaderOb(Horde_Mime_Headers_Date::create());
		$headers->addHeaderOb(Horde_Mime_Headers_MessageId::create());
		$headers->addHeaderOb(new Horde_Mime_Headers_Addresses('From', $from->toHorde()));
		$headers->addHeaderOb(new Horde_Mime_Headers_Addresses('To', $to->toHorde()));
		if (count($cc) > 0) {
			$headers->addHeaderOb(new Horde_Mime_Headers_Addresses('Cc', $cc->toHorde()));
		}
		if (count($bcc) > 0) {
			$headers->addHeaderOb(new Horde_Mime_Headers_Addresses('Bcc', $bcc->toHorde()));
		}
		if ($message->getSubject() !== null) {
			$headers->addHeader('Subject', $message->getSubject());
		}
		// The table (oc_local_messages) currently only allows for a single reply to message id
		// but we already set the 'references' header for an email so we could support multiple references
		// Get the previous message and then concatenate all its "References" message ids with this one
		if (($inReplyTo = $message->getInReplyToMessageId()) !== null) {
			$headers->addHeader('References', $inReplyTo);
			$headers->addHeader('In-Reply-To', $inReplyTo);
		}
		if ($message->isAiGenerated()) {
			$headers->addHeader(LocalMessage::HEADER_AI_GENERATED, '1');
		}
		return $headers;
	}

	public function buildMimePart(Account $account, LocalMessage $message, array $attachments, bool $isPgpMime): Horde_Mime_Part {
		$attachmentParts = [];
		foreach ($attachments as $attachment) {
			$part = $this->buildAttachmentMimePart($account, $attachment);
			if ($part !== null) {
				$attachmentParts[] = $part;
			}
		}

		return $this->mimeMessage->build(
			$message->getBodyPlain(),
			$message->getBodyHtml(),
			$isPgpMime,
			$attachmentParts,
		);
	}

	private function buildAttachmentMimePart(Account $account, array $attachment): ?Horde_Mime_Part {
		if (!isset($attachment['id'])) {
			$this->logger->warning('ignoring local attachment because its id is unknown');
			return null;
		}

		try {
			[$localAttachment, $file] = $this->attachmentService->getAttachment($account->getMailAccount()->getUserId(), (int)$attachment['id']);
			$part = new Horde_Mime_Part();
			$part->setCharset('us-ascii');
			$part->setHeaderCharset('UTF-8');

			if ($localAttachment->isDispositionAttachmentOrInline()) {
				$part->setDisposition($localAttachment->getDisposition());
				/*
				 * Setting a name implicitly adds a Content-Disposition header in Horde,
				 * which would override the intentional omission. Only set it for attachment/inline dispositions.
				 */
				$part->setName($localAttachment->getFileName());
			}

			if ($localAttachment->getContentId() !== null) {
				$part->setContentId($localAttachment->getContentId());
			}

			$part->setContents($file->getContent());
			/*
			 * Horde_Mime_Part.setType takes the mimetype (e.g. text/calendar)
			 * and discards additional parameters (like method=REQUEST).
			 *
			 * $part->setType('text/calendar; method=REQUEST')
			 * $part->getType() => text/calendar
			 */
			$contentTypeHeader = Horde_Mime_Headers_ContentParam_ContentType::create();
			$contentTypeHeader->decode($localAttachment->getMimeType());

			$part->setType($contentTypeHeader->value);
			foreach ($contentTypeHeader->params as $label => $data) {
				$part->setContentTypeParameter($label, $data);
			}

			return $part;
		} catch (AttachmentNotFoundException $e) {
			$this->logger->warning('Ignoring local attachment because it does not exist', ['exception' => $e]);
			return null;
		}
	}

	/**
	 * @throws ServiceException
	 */
	public function applySmimeSignature(LocalMessage $localMessage, Account $account, Horde_Mime_Part $mimePart): Horde_Mime_Part {
		if ($localMessage->getSmimeSign()) {
			$certificateId = $localMessage->getSmimeCertificateId();
			if ($certificateId === null) {
				$localMessage->setStatus(LocalMessage::STATUS_SMIME_SIGN_NO_CERT_ID);
				throw new ServiceException('Could not send message: Requested S/MIME signature without certificate id');
			}

			try {
				$certificate = $this->smimeService->findCertificate(
					$certificateId,
					$account->getUserId(),
				);
				$mimePart = $this->smimeService->signMimePart($mimePart, $certificate);
			} catch (DoesNotExistException $e) {
				$localMessage->setStatus(LocalMessage::STATUS_SMIME_SIGN_CERT);
				throw new ServiceException(
					'Could not send message: Certificate does not exist: ' . $e->getMessage(),
					$e->getCode(),
					$e,
				);
			} catch (SmimeSignException|ServiceException $e) {
				$localMessage->setStatus(LocalMessage::STATUS_SMIME_SIGN_FAIL);
				throw new ServiceException(
					'Could not send message: Failed to sign MIME part: ' . $e->getMessage(),
					$e->getCode(),
					$e,
				);
			}
		}
		return $mimePart;
	}

	/**
	 * @throws ServiceException
	 */
	public function applySmimeEncryption(LocalMessage $localMessage, AddressList $to, AddressList $cc, AddressList $bcc, Account $account, Horde_Mime_Part $mimePart): Horde_Mime_Part {
		if ($localMessage->getSmimeEncrypt()) {
			$certificateId = $localMessage->getSmimeCertificateId();
			if ($certificateId === null) {
				$localMessage->setStatus(LocalMessage::STATUS_SMIME_ENCRYPT_NO_CERT_ID);
				throw new ServiceException('Could not send message: Requested S/MIME signature without certificate id');
			}

			try {
				$addressList = $to
					->merge($cc)
					->merge($bcc);
				$certificates = $this->smimeService->findCertificatesByAddressList($addressList, $account->getUserId());

				$senderCertificate = $this->smimeService->findCertificate($certificateId, $account->getUserId());
				$certificates[] = $senderCertificate;

				$mimePart = $this->smimeService->encryptMimePart($mimePart, $certificates);
			} catch (DoesNotExistException $e) {
				$localMessage->setStatus(LocalMessage::STATUS_SMIME_ENCRYPT_CERT);
				throw new ServiceException(
					'Could not send message: Certificate does not exist: ' . $e->getMessage(),
					$e->getCode(),
					$e,
				);
			} catch (SmimeEncryptException|ServiceException $e) {
				$localMessage->setStatus(LocalMessage::STATUS_SMIME_ENCRYT_FAIL);
				throw new ServiceException(
					'Could not send message: Failed to encrypt MIME part: ' . $e->getMessage(),
					$e->getCode(),
					$e,
				);
			}
		}
		return $mimePart;
	}
}
