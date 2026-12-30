<?php

declare(strict_types=1);

/*
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Send;

use OCA\Mail\Account;
use OCA\Mail\Db\LocalMessage;
use OCA\Mail\Exception\ServiceException;
use OCA\Mail\Service\GovernanceLabelService;
use Psr\Log\LoggerInterface;
use function in_array;

/**
 * Assigns the governance label before the mail leaves, so a labelled mail is never delivered without its label.
 *
 * A forward is only sent while it still carries the label of the forwarded mails and that label is
 * assignable by the user, otherwise it fails with STATUS_GOVERNANCE_LABEL_FAIL.
 *
 * The label is assigned as the owner of the account, also for a mail a delegate composed: a delegate acts
 * with the labels of the owner, never their own.
 */
class GovernanceLabelHandler extends AHandler {
	public function __construct(
		private GovernanceLabelService $governanceLabelService,
		private LoggerInterface $logger,
	) {
	}

	#[\Override]
	public function process(
		Account $account,
		LocalMessage $localMessage,
	): LocalMessage {
		$delivered = in_array($localMessage->getStatus(), [LocalMessage::STATUS_PROCESSED, LocalMessage::STATUS_IMAP_SENT_MAILBOX_FAIL], true);
		if ($delivered || $localMessage->getGovernanceLabelId() === null) {
			return $this->processNext($account, $localMessage);
		}

		try {
			$this->governanceLabelService->verifyInheritedLabel($account->getUserId(), $localMessage);
			$this->governanceLabelService->assignLabel($account->getUserId(), $localMessage);
		} catch (ServiceException $e) {
			$this->logger->warning('Could not assign the governance label, the mail is not sent', [
				'exception' => $e,
				'localMessageId' => $localMessage->getId(),
			]);
			$localMessage->setStatus(LocalMessage::STATUS_GOVERNANCE_LABEL_FAIL);
			return $localMessage;
		}

		return $this->processNext($account, $localMessage);
	}
}
