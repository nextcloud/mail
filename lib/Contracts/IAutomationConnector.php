<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Contracts;

use OCA\Mail\Account;
use OCA\Mail\Exception\ClientException;
use OCA\Mail\Exception\ScriptRejectedException;
use OCA\Mail\Exception\ServiceException;
use OCA\Mail\Service\OutOfOffice\OutOfOfficeState;
use OCA\Mail\Sieve\NamedSieveScript;

/**
 * Access to the server-side automation of an account
 *
 * Every method throws a ClientException if the account does not support it.
 */
interface IAutomationConnector {

	/**
	 * Fetch all filters.
	 *
	 * @return array filters in the format of FilterParser and FilterBuilder
	 *
	 * @throws ClientException
	 * @throws ServiceException
	 */
	public function fetchFilters(Account $account): array;

	/**
	 * Save the filters, replacing all existing ones.
	 *
	 * @param array $filters valid filters in the format of FilterParser and FilterBuilder
	 *
	 * @throws ClientException
	 * @throws ServiceException
	 */
	public function saveFilters(Account $account, array $filters): void;

	/**
	 * Fetch the autoresponder settings.
	 *
	 * @return OutOfOfficeState|null null if the autoresponder was never configured
	 *
	 * @throws ClientException
	 * @throws ServiceException
	 */
	public function fetchOutOfOffice(Account $account): ?OutOfOfficeState;

	/**
	 * Save the autoresponder settings.
	 *
	 * @throws ClientException
	 * @throws ServiceException
	 */
	public function saveOutOfOffice(Account $account, OutOfOfficeState $state): void;

	/**
	 * Fetch the active script.
	 *
	 * @return NamedSieveScript the active script, without a name and empty if there is none
	 *
	 * @throws ClientException
	 * @throws ServiceException
	 */
	public function fetchScript(Account $account): NamedSieveScript;

	/**
	 * Save the active script, creating one if there is none.
	 *
	 * @throws ClientException
	 * @throws ScriptRejectedException
	 * @throws ServiceException
	 */
	public function saveScript(Account $account, string $script): void;
}
