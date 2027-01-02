<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Service;

use DateTimeImmutable;
use InvalidArgumentException;
use OCA\Mail\Account;
use OCA\Mail\AuditLog\AuditLogger;
use OCA\Mail\Exception\ClientException;
use OCA\Mail\Exception\InvalidFilterException;
use OCA\Mail\Exception\ScriptRejectedException;
use OCA\Mail\Exception\ServiceException;
use OCA\Mail\Protocol\ProtocolFactory;
use OCA\Mail\Service\MailFilter\FilterBuilder;
use OCA\Mail\Service\MailFilter\FilterValidator;
use OCA\Mail\Service\OutOfOffice\OutOfOfficeState;
use OCA\Mail\Sieve\NamedSieveScript;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IUser;
use OCP\User\IAvailabilityCoordinator;

class AutomationService {
	public function __construct(
		private ProtocolFactory $protocolFactory,
		private FilterValidator $filterValidator,
		private FilterBuilder $filterBuilder,
		private AuditLogger $auditLogger,
		private ITimeFactory $timeFactory,
		private IAvailabilityCoordinator $availabilityCoordinator,
	) {
	}

	/**
	 * @throws ClientException if the account does not support filters
	 * @throws ServiceException
	 */
	public function fetchFilters(Account $account): array {
		return $this->protocolFactory->automationConnector($account)->fetchFilters($account);
	}

	/**
	 * @throws ClientException if the account does not support filters
	 * @throws InvalidFilterException
	 * @throws ServiceException
	 */
	public function saveFilters(Account $account, array $filters): void {
		$this->filterValidator->validate($filters);

		$this->protocolFactory->automationConnector($account)->saveFilters($account, $filters);

		$this->auditLogger->filtersUpdated(
			$account->getMailAccount(),
			$this->filterBuilder->getRedirectRecipients($filters),
		);
	}

	/**
	 * @throws ClientException if the account does not support an autoresponder
	 * @throws ServiceException
	 */
	public function fetchOutOfOffice(Account $account): ?OutOfOfficeState {
		return $this->protocolFactory->automationConnector($account)->fetchOutOfOffice($account);
	}

	/**
	 * @throws ClientException if the account does not support an autoresponder
	 * @throws ServiceException
	 */
	public function saveOutOfOffice(Account $account, OutOfOfficeState $state): void {
		$this->protocolFactory->automationConnector($account)->saveOutOfOffice($account, $state);
	}

	/**
	 * Save an account's autoresponder from the absence the user has set in Nextcloud
	 *
	 * @return OutOfOfficeState|null the applied state, null if the autoresponder was turned off
	 *
	 * @throws ClientException if the account does not support an autoresponder
	 * @throws InvalidArgumentException if the account does not follow the system settings
	 * @throws ServiceException
	 */
	public function saveOutOfOfficeFromSystem(Account $account, IUser $user): ?OutOfOfficeState {
		if (!$account->getMailAccount()->getOutOfOfficeFollowsSystem()) {
			throw new InvalidArgumentException('The mail account does not follow system out-of-office settings');
		}

		$userId = $user->getUID();
		if ($account->getUserId() !== $userId) {
			throw new ServiceException("Account {$account->getId()} doesn't belong to user $userId");
		}

		$now = $this->timeFactory->getTime();
		$absence = $this->availabilityCoordinator->getCurrentOutOfOfficeData($user);
		if ($absence === null || $absence->getStartDate() > $now || $absence->getEndDate() <= $now) {
			$this->disableOutOfOffice($account);
			return null;
		}

		$state = new OutOfOfficeState(
			true,
			new DateTimeImmutable('@' . $absence->getStartDate()),
			new DateTimeImmutable('@' . $absence->getEndDate()),
			OutOfOfficeState::DEFAULT_SUBJECT,
			$absence->getMessage(),
		);
		$this->saveOutOfOffice($account, $state);

		return $state;
	}

	/**
	 * @throws ClientException if the account does not support scripts
	 * @throws ServiceException
	 */
	public function fetchScript(Account $account): NamedSieveScript {
		return $this->protocolFactory->automationConnector($account)->fetchScript($account);
	}

	/**
	 * @throws ClientException if the account does not support scripts
	 * @throws ScriptRejectedException
	 * @throws ServiceException
	 */
	public function saveScript(Account $account, string $script): void {
		$this->protocolFactory->automationConnector($account)->saveScript($account, $script);

		$this->auditLogger->sieveScriptUpdated($account->getId(), $account->getUserId());
	}

	/**
	 * @throws ClientException
	 * @throws ServiceException
	 */
	private function disableOutOfOffice(Account $account): void {
		$state = $this->fetchOutOfOffice($account);
		if ($state === null || !$state->isEnabled()) {
			return;
		}

		$state->setEnabled(false);
		$this->saveOutOfOffice($account, $state);
	}
}
