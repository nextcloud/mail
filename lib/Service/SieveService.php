<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2023 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Service;

use Horde\ManageSieve\Exception as ManagesieveException;
use OCA\Mail\AuditLog\AuditLogger;
use OCA\Mail\Exception\ClientException;
use OCA\Mail\Exception\CouldNotConnectException;
use OCA\Mail\Sieve\NamedSieveScript;
use OCA\Mail\Sieve\SieveClientFactory;
use OCA\Mail\Sieve\SieveUtils;

class SieveService {
	public function __construct(
		private SieveClientFactory $sieveClientFactory,
		private AccountService $accountService,
		private AuditLogger $auditLogger,
	) {
	}

	/**
	 * @throws CouldNotConnectException
	 * @throws ClientException
	 * @throws ManagesieveException
	 */
	public function getActiveScript(string $userId, int $accountId): NamedSieveScript {
		$sieve = $this->getClient($userId, $accountId);

		$scriptName = $sieve->getActive();
		if ($scriptName === null) {
			$script = '';
		} else {
			$script = $sieve->getScript($scriptName);
		}

		// Sieve appends the script with a carriage return and line feed (\r\n) each time it's saved.
		// Strip those line feeds to avoid the accumulation of unnecessary white space.
		$script = rtrim($script, SieveUtils::NEWLINE);

		return new NamedSieveScript($scriptName, $script);
	}

	/**
	 * @throws ClientException
	 * @throws CouldNotConnectException
	 * @throws ManagesieveException
	 */
	public function updateActiveScript(string $userId, int $accountId, string $script): void {
		$sieve = $this->getClient($userId, $accountId);

		$scriptName = $sieve->getActive() ?? 'nextcloud';
		$sieve->installScript($scriptName, $this->enforceTrailingNewline($script), true);
		$this->auditLogger->sieveScriptUpdated($accountId, $userId);
	}

	private function enforceTrailingNewline(string $script): string {
		// RFC 5228 terminates every line with CRLF.
		return rtrim($script, SieveUtils::NEWLINE) . SieveUtils::NEWLINE;
	}

	/**
	 * @throws ClientException
	 * @throws CouldNotConnectException
	 */
	private function getClient(string $userId, int $accountId): \Horde\ManageSieve {
		$account = $this->accountService->find($userId, $accountId);

		if (!$account->getMailAccount()->isSieveEnabled()) {
			throw new ClientException('ManageSieve is disabled');
		}

		try {
			$sieve = $this->sieveClientFactory->getClient($account);
		} catch (ManagesieveException $e) {
			throw new CouldNotConnectException($e, 'ManageSieve', $account->getMailAccount()->getSieveHost(), $account->getMailAccount()->getSievePort());
		}

		return $sieve;
	}
}
