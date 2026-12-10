<?php

declare(strict_types=1);

/*
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\BackgroundJob;

use OCA\Mail\Exception\ClientException;
use OCA\Mail\Exception\ServiceException;
use OCA\Mail\Service\AccountService;
use OCA\Mail\Service\AiIntegrations\InboxTriageService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\QueuedJob;
use Psr\Log\LoggerInterface;

class InboxTriageJob extends QueuedJob {

	public const PARAM_USER_ID = 'userId';
	public const PARAM_ACCOUNT_ID = 'accountId';

	public function __construct(
		ITimeFactory $time,
		private LoggerInterface $logger,
		private AccountService $accountService,
		private InboxTriageService $triageService,
	) {
		parent::__construct($time);
	}

	#[\Override]
	public function run($argument): void {
		if (!$this->triageService->isAvailable()) {
			return;
		}

		try {
			$account = $this->accountService->find($argument[self::PARAM_USER_ID], $argument[self::PARAM_ACCOUNT_ID]);
		} catch (ClientException $e) {
			return;
		}
		if (!$account->getMailAccount()->getTriageEnabled()) {
			return;
		}

		try {
			$this->triageService->classify($account);
		} catch (ServiceException $e) {
			$this->logger->warning('Inbox triage failed: ' . $e->getMessage(), [
				'exception' => $e,
				'accountId' => $account->getId(),
			]);
		}
	}
}
