<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\JMAP;

use Exception;
use Horde_Mime_Headers;
use Horde_Mime_Headers_Addresses;
use Horde_Mime_Headers_Date;
use Horde_Mime_Headers_MessageId;
use Horde_Mime_Part;
use JmapClient\Requests\Mail\MailParameters as MailParametersRequest;
use OCA\Mail\Account;
use OCA\Mail\Address;
use OCA\Mail\AddressList;
use OCA\Mail\Contracts\ITransmissionConnector;
use OCA\Mail\Db\LocalMessage;
use OCA\Mail\Db\Mailbox;
use OCA\Mail\Db\MailboxMapper;
use OCA\Mail\Db\Message;
use OCA\Mail\Db\Recipient;
use OCA\Mail\Exception\ServiceException;
use OCA\Mail\JMAP\Exception\JmapException;
use OCA\Mail\Service\AliasesService;
use OCA\Mail\Service\GovernanceLabelService;
use OCA\Mail\Service\JMAP\JmapOperationsService;
use OCA\Mail\Service\TransmissionService;
use OCP\AppFramework\Db\DoesNotExistException;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;

class JmapTransmissionConnector implements ITransmissionConnector {

	public function __construct(
		private JmapOperationsService $jmapOperationsService,
		private TransmissionService $transmissionService,
		private AliasesService $aliasesService,
		private MailboxMapper $mailboxMapper,
		private LoggerInterface $logger,
		private GovernanceLabelService $governanceLabelService,
	) {
	}

	#[\Override]
	public function sendMessage(Account $account, LocalMessage $message, Mailbox $sentMailbox): void {
		$to = $this->transmissionService->getAddressList($message, Recipient::TYPE_TO, $account->getUserId());
		$cc = $this->transmissionService->getAddressList($message, Recipient::TYPE_CC, $account->getUserId());
		$bcc = $this->transmissionService->getAddressList($message, Recipient::TYPE_BCC, $account->getUserId());

		$senderName = $account->getName();
		$senderAddress = $account->getEMailAddress();

		$aliasId = $message->getAliasId();
		if ($aliasId !== null) {
			try {
				$alias = $this->aliasesService->findForAccount($aliasId, $account->getId());
				$senderName = ($alias->getName() ?? $senderName);
				$senderAddress = $alias->getAlias();
			} catch (DoesNotExistException) {
				$this->logger->debug('The assigned alias no longer exists. Falling back to the default name and email address.', [
					'aliasId' => $message->getAliasId(),
					'accountId' => $account->getId(),
				]);
			}
		}

		$from = Address::fromRaw($senderName, $senderAddress);

		$raw = null;
		if ($message->getSmimeSign() || $message->getSmimeEncrypt()) {
			$previousStatus = $message->getStatus();
			try {
				$raw = $this->buildSmimeMessage($account, $message, $from, $to, $cc, $bcc);
			} catch (ServiceException $e) {
				$this->logger->log(
					$message->getStatus() === $previousStatus ? LogLevel::INFO : LogLevel::ERROR,
					$e->getMessage(),
					['exception' => $e],
				);
				return;
			}
		}

		$sentMailboxRid = $sentMailbox->getRemoteId();
		if ($sentMailboxRid === null) {
			$this->logger->error('Sent mailbox does not have a JMAP remote ID', ['mailboxId' => $sentMailbox->getId()]);
			$message->setStatus(LocalMessage::STATUS_ERROR);
			return;
		}

		$this->jmapOperationsService->connect($account);

		$draftsMailboxRid = $this->resolveDraftsMailboxRid($account);
		if ($draftsMailboxRid === null) {
			$this->logger->error('No Drafts mailbox configured for JMAP send staging', ['accountId' => $account->getId()]);
			$message->setStatus(LocalMessage::STATUS_ERROR);
			return;
		}

		try {
			$identityId = $this->resolveIdentityId($senderAddress);
		} catch (Exception $e) {
			$this->logger->error('Could not resolve JMAP identity for send: ' . $e->getMessage(), ['exception' => $e]);
			$message->setStatus(LocalMessage::STATUS_ERROR);
			return;
		}

		$rcptTo = $this->collectEnvelopeRecipients($to, $cc, $bcc);
		$envelopeFrom = $from->getEmail() ?? $senderAddress;

		try {
			if ($raw !== null) {
				$this->jmapOperationsService->entitySendRaw($identityId, $raw, $draftsMailboxRid, $sentMailboxRid, $envelopeFrom, $rcptTo);
			} else {
				$this->jmapOperationsService->entitySend(
					$identityId,
					$this->buildStructuredMessage($account, $message, $from, $to, $cc, $bcc),
					$draftsMailboxRid,
					$sentMailboxRid,
					$envelopeFrom,
					$rcptTo,
					$this->collectAttachments($account, $message),
				);
			}
			$message->setStatus(LocalMessage::STATUS_PROCESSED);
		} catch (JmapException $e) {
			$this->logger->error('JMAP send failed: ' . $e->getMessage(), ['exception' => $e]);
			$message->setStatus($this->classifyJmapError($e));
		} catch (ServiceException $e) {
			$this->logger->error('JMAP send failed: ' . $e->getMessage(), ['exception' => $e]);
			$message->setStatus(LocalMessage::STATUS_SMPT_SEND_FAIL);
		}
	}

	private function buildStructuredMessage(Account $account, LocalMessage $message, Address $from, AddressList $to, AddressList $cc, AddressList $bcc): MailParametersRequest {
		$jMessage = $this->convertLocalMessage($from, $to, $cc, $bcc, $message);
		$jMessage->draft(true)->seen(true);
		$governanceHeader = $this->buildGovernanceHeader($account, $message);
		if ($governanceHeader !== null) {
			// asRaw values start right after the header colon
			$jMessage->headers([GovernanceLabelService::HEADER => ' ' . $governanceHeader]);
		}
		return $jMessage;
	}

	/**
	 * @throws ServiceException when the message could not be signed or encrypted
	 */
	private function buildSmimeMessage(Account $account, LocalMessage $message, Address $from, AddressList $to, AddressList $cc, AddressList $bcc): string {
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
		if (($inReplyTo = $message->getInReplyToMessageId()) !== null) {
			$headers->addHeader('References', $inReplyTo);
			$headers->addHeader('In-Reply-To', $inReplyTo);
		}
		if ($message->isAiGenerated()) {
			$headers->addHeader(LocalMessage::HEADER_AI_GENERATED, '1');
		}
		$governanceHeader = $this->buildGovernanceHeader($account, $message);
		if ($governanceHeader !== null) {
			$headers->addHeader(GovernanceLabelService::HEADER, $governanceHeader);
		}

		$mimePart = $this->transmissionService->buildMimePart(
			$account,
			$message,
			$this->transmissionService->getAttachments($message),
			$message->isPgpMime() === true,
		);
		$mimePart = $this->transmissionService->applySmimeSignature($message, $account, $mimePart);
		$mimePart = $this->transmissionService->applySmimeEncryption($message, $to, $cc, $bcc, $account, $mimePart);

		return $mimePart->toString([
			'canonical' => true,
			'encode' => Horde_Mime_Part::ENCODE_7BIT | Horde_Mime_Part::ENCODE_8BIT,
			'headers' => $headers,
			'stream' => false,
		]);
	}

	private function buildGovernanceHeader(Account $account, LocalMessage $message): ?string {
		$governanceRef = $message->getGovernanceRef();
		if ($message->getGovernanceLabelId() === null || $governanceRef === null) {
			return null;
		}
		return $this->governanceLabelService->buildHeaderValue($governanceRef, $account->getUserId());
	}

	#[\Override]
	public function saveMessage(Account $account, Mailbox $mailbox, LocalMessage $message, array $flags = []): void {
		$remoteId = $mailbox->getRemoteId();
		if ($remoteId === null) {
			throw new ServiceException("Mailbox {$mailbox->getId()} does not have a JMAP remote ID");
		}

		$to = $this->transmissionService->getAddressList($message, Recipient::TYPE_TO, $account->getUserId());
		$cc = $this->transmissionService->getAddressList($message, Recipient::TYPE_CC, $account->getUserId());
		$bcc = $this->transmissionService->getAddressList($message, Recipient::TYPE_BCC, $account->getUserId());
		$from = Address::fromRaw($account->getName(), $account->getEMailAddress());

		$attachments = $this->collectAttachments($account, $message);
		$jMessage = $this->convertLocalMessage($from, $to, $cc, $bcc, $message);
		$jMessage->draft(true)->seen(true);
		$draftHeader = $this->governanceLabelService->buildDraftHeaderValue($message, $account->getUserId());
		if ($draftHeader !== null) {
			// asRaw values start right after the header colon
			$jMessage->headers([GovernanceLabelService::DRAFT_HEADER => ' ' . $draftHeader]);
		}

		$keywords = [];
		foreach ($flags as $flag) {
			$keywords[$flag] = true;
		}
		$jMessage->in($remoteId);
		if ($keywords !== []) {
			$jMessage->keywords($keywords);
		}

		$this->jmapOperationsService->connect($account);
		try {
			$this->jmapOperationsService->entitySave($jMessage, $attachments);
		} catch (Exception $e) {
			throw new ServiceException('Could not save message to JMAP mailbox: ' . $e->getMessage(), 0, $e);
		}
	}

	#[\Override]
	public function sendMdn(Account $account, Mailbox $mailbox, Message $message): void {
		throw new ServiceException('MDN is not supported for JMAP accounts');
	}

	/**
	 * Build a MailParametersRequest from a LocalMessage.
	 *
	 * Uses the JMAP client parameter builders so the generated payload stays aligned
	 * with the request classes used elsewhere in the integration.
	 */
	private function convertLocalMessage(Address $from, AddressList $to, AddressList $cc, AddressList $bcc, LocalMessage $lMessage): MailParametersRequest {
		$jMessage = new MailParametersRequest();
		$jMessage->from($from->getEmail() ?? '', $from->getLabel() ?? '');

		foreach ($to->iterate() as $address) {
			$jMessage->to($address->getEmail() ?? '', $address->getLabel() ?? '');
		}

		foreach ($cc->iterate() as $address) {
			$jMessage->cc($address->getEmail() ?? '', $address->getLabel() ?? '');
		}

		foreach ($bcc->iterate() as $address) {
			$jMessage->bcc($address->getEmail() ?? '', $address->getLabel() ?? '');
		}

		if (($inReplyTo = $lMessage->getInReplyToMessageId()) !== null) {
			$jMessage->inReplyTo($inReplyTo);
			$jMessage->references($inReplyTo);
		}

		$jMessage->subject($lMessage->getSubject() ?? '');

		if ($lMessage->isAiGenerated()) {
			// asRaw values start right after the header colon
			$jMessage->headers([LocalMessage::HEADER_AI_GENERATED => ' 1']);
		}

		$bodyPlain = $lMessage->getBodyPlain();
		$bodyHtml = $lMessage->getBodyHtml();

		$bodyPart = $jMessage->bodyPartStructure();
		$bodyPart->type('multipart/mixed');

		if (!empty($bodyPlain) && !empty($bodyHtml)) {
			$textPart = $bodyPart->addPart();
			$textPart->type('multipart/alternative');

			$textPart->addPart()
				->id('text-plain')
				->type('text/plain');
			$textPart->addPart()
				->id('text-html')
				->type('text/html');
			$jMessage->bodyPartValue('text-plain', $bodyPlain);
			$jMessage->bodyPartValue('text-html', $bodyHtml);
		} elseif (!empty($bodyHtml)) {
			$bodyPart->addPart()
				->id('text-html')
				->type('text/html');
			$jMessage->bodyPartValue('text-html', $bodyHtml);
		} else {
			$bodyPart->addPart()
				->id('text-plain')
				->type('text/plain');
			$jMessage->bodyPartValue('text-plain', $bodyPlain ?? '');
		}

		return $jMessage;
	}

	/**
	 * Resolve a message's local attachments into their raw content, skipping any
	 * that no longer exist. JmapOperationsService uploads this content and wires
	 * the resulting blob into the email.
	 *
	 * @return array<array{content: string, type: string, name: string, disposition: ?string, contentId: ?string}>
	 */
	private function collectAttachments(Account $account, LocalMessage $message): array {
		$attachments = [];
		foreach ($this->transmissionService->getAttachments($message) as $attachmentRef) {
			$content = $this->transmissionService->getAttachmentContent($account, $attachmentRef);
			if ($content === null) {
				continue;
			}
			$attachments[] = $content;
		}
		return $attachments;
	}

	/**
	 * Collect bare email addresses for the SMTP envelope from To, Cc, Bcc lists.
	 *
	 * @return string[]
	 */
	private function collectEnvelopeRecipients(AddressList $to, AddressList $cc, AddressList $bcc): array {
		$recipients = [];
		foreach ([$to, $cc, $bcc] as $list) {
			foreach ($list->iterate() as $address) {
				$email = $address->getEmail();
				if ($email !== null) {
					$recipients[] = $email;
				}
			}
		}
		return array_unique($recipients);
	}

	/**
	 * Find the JMAP identity ID whose email address matches the given address.
	 *
	 * Falls back to the first available identity if no exact match.
	 *
	 * @throws Exception when no identities are found on the server
	 */
	private function resolveIdentityId(string $emailAddress): string {
		$identities = $this->jmapOperationsService->identityFetch();
		if ($identities === []) {
			throw new Exception('No JMAP identities found on server');
		}
		foreach ($identities as $identity) {
			if (strtolower($identity->address() ?? '') === strtolower($emailAddress)) {
				return $identity->id();
			}
		}
		return $identities[0]->id();
	}

	/**
	 * Get the JMAP remote ID of the configured Drafts mailbox.
	 */
	private function resolveDraftsMailboxRid(Account $account): ?string {
		$draftsMailboxId = $account->getMailAccount()->getDraftsMailboxId();
		if ($draftsMailboxId === null) {
			return null;
		}
		try {
			$mailbox = $this->mailboxMapper->findById($draftsMailboxId);
			return $mailbox->getRemoteId();
		} catch (DoesNotExistException) {
			return null;
		}
	}

	/**
	 * Only transient errors are retried, anything else would fail again on every outbox run.
	 *
	 * @return LocalMessage::STATUS_*
	 */
	private function classifyJmapError(JmapException $e): int {
		if ($e->isOutcomeUncertain()) {
			return LocalMessage::STATUS_ERROR;
		}
		if ($e->getType() === 'rateLimit') {
			return LocalMessage::STATUS_RATELIMIT;
		}
		if ($e->getType() === 'tooManyRecipients') {
			return LocalMessage::STATUS_TOO_MANY_RECIPIENTS;
		}
		return $e->isTransient() ? LocalMessage::STATUS_SMPT_SEND_FAIL : LocalMessage::STATUS_ERROR;
	}
}
