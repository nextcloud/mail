<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\JMAP;

use OCA\Mail\Account;
use OCA\Mail\Contracts\IAutomationConnector;
use OCA\Mail\Exception\ClientException;
use OCA\Mail\Service\OutOfOffice\OutOfOfficeState;
use OCA\Mail\Sieve\NamedSieveScript;

class JmapAutomationConnector implements IAutomationConnector {
	private const NOT_SUPPORTED = 'Automation is not supported for JMAP accounts';

	#[\Override]
	public function fetchFilters(Account $account): array {
		throw new ClientException(self::NOT_SUPPORTED);
	}

	#[\Override]
	public function saveFilters(Account $account, array $filters): void {
		throw new ClientException(self::NOT_SUPPORTED);
	}

	#[\Override]
	public function fetchOutOfOffice(Account $account): ?OutOfOfficeState {
		throw new ClientException(self::NOT_SUPPORTED);
	}

	#[\Override]
	public function saveOutOfOffice(Account $account, OutOfOfficeState $state): void {
		throw new ClientException(self::NOT_SUPPORTED);
	}

	#[\Override]
	public function fetchScript(Account $account): NamedSieveScript {
		throw new ClientException(self::NOT_SUPPORTED);
	}

	#[\Override]
	public function saveScript(Account $account, string $script): void {
		throw new ClientException(self::NOT_SUPPORTED);
	}
}
