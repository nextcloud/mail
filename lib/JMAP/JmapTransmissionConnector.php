<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\JMAP;

use Exception;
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
		$attachments = $this->collectAttachments($account, $message);
		$jMessage = $this->convertLocalMessage($from, $to, $cc, $bcc, $message);
		$jMessage->draft(true)->seen(true);
		$governanceRef = $message->getGovernanceRef();
		if ($message->getGovernanceLabelId() !== null && $governanceRef !== null) {
			// asRaw values start right after the header colon
			$jMessage->headers([GovernanceLabelService::HEADER => ' ' . $this->governanceLabelService->buildHeaderValue($governanceRef, $account->getUserId())]);
		}

		try {
			$this->jmapOperationsService->entitySend(
				$identityId,
				$jMessage,
				$draftsMailboxRid,
				$sentMailboxRid,
				$from->getEmail() ?? $senderAddress,
				$rcptTo,
				$attachments,
			);
			$message->setStatus(LocalMessage::STATUS_PROCESSED);
		} catch (JmapException $e) {
			$this->logger->error('JMAP send failed: ' . $e->getMessage(), ['exception' => $e]);
			$message->setStatus($this->classifyJmapError($e));
		} catch (ServiceException $e) {
			$this->logger->error('JMAP send failed: ' . $e->getMessage(), ['exception' => $e]);
			$message->setStatus(LocalMessage::STATUS_SMPT_SEND_FAIL);
		}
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
		$remoteId = $message->getRemoteId();
		if ($remoteId === null) {
			throw new ServiceException("Message {$message->getId()} does not have a JMAP remote ID");
		}

		$this->jmapOperationsService->connect($account);

		// Falling back to another identity could disclose an unrelated address to the sender
		$identityId = $this->resolveIdentityId($account->getEMailAddress(), requireMatch: true);

		try {
			$this->jmapOperationsService->entitySendMdn($identityId, $remoteId);
		} catch (JmapException $e) {
			// Sent by another client, the local flag is outdated
			if ($e->getType() !== 'mdnAlreadySent') {
				throw $e;
			}
		}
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
			// JMAP takes Message-IDs without angle brackets, see RFC 8621, section 4.1.2.5
			$inReplyTo = trim(trim($inReplyTo), '<>');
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
	 * Falls back to the first available identity if no exact match, unless a match is required.
	 *
	 * @throws ServiceException when no identities are found on the server or a required match is missing
	 */
	private function resolveIdentityId(string $emailAddress, bool $requireMatch = false): string {
		$identities = $this->jmapOperationsService->identityFetch();
		if ($identities === []) {
			throw new ServiceException('No JMAP identities found on server');
		}
		foreach ($identities as $identity) {
			if (strtolower($identity->address() ?? '') === strtolower($emailAddress)) {
				return $identity->id();
			}
		}
		if ($requireMatch) {
			throw new ServiceException('No JMAP identity matches the email address');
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
		if ($e->getType() === 'tooLarge') {
			return LocalMessage::STATUS_MESSAGE_TOO_LARGE;
		}
		return $e->isTransient() ? LocalMessage::STATUS_SMPT_SEND_FAIL : LocalMessage::STATUS_ERROR;
	}
}
