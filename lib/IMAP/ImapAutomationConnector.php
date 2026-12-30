<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\IMAP;

use Horde\ManageSieve;
use Horde\ManageSieve\Exception as ManageSieveException;
use OCA\Mail\Account;
use OCA\Mail\Contracts\IAutomationConnector;
use OCA\Mail\Exception\ClientException;
use OCA\Mail\Exception\CouldNotConnectException;
use OCA\Mail\Exception\ScriptRejectedException;
use OCA\Mail\Exception\ServiceException;
use OCA\Mail\Service\AllowedRecipientsService;
use OCA\Mail\Service\OutOfOffice\OutOfOfficeState;
use OCA\Mail\Sieve\NamedSieveScript;
use OCA\Mail\Sieve\SieveClientFactory;
use OCA\Mail\Sieve\SieveScriptEditor;
use OCA\Mail\Sieve\SieveUtils;
use Psr\Log\LoggerInterface;

/**
 * Keeps the automation in the active script of the account's ManageSieve server
 */
class ImapAutomationConnector implements IAutomationConnector {
	private const DEFAULT_SCRIPT_NAME = 'nextcloud';

	/** Code of the Horde exception for a NO response, there is no class for it */
	private const HORDE_CODE_NO_RESPONSE = 3;

	public function __construct(
		private SieveClientFactory $sieveClientFactory,
		private SieveScriptEditor $scriptEditor,
		private AllowedRecipientsService $allowedRecipientsService,
		private LoggerInterface $logger,
	) {
	}

	#[\Override]
	public function fetchFilters(Account $account): array {
		return $this->scriptEditor->fetchFilters($this->fetchScript($account)->getScript());
	}

	#[\Override]
	public function saveFilters(Account $account, array $filters): void {
		$this->saveGeneratedScript($account, $this->scriptEditor->saveFilters(
			$this->fetchScript($account)->getScript(),
			$filters,
			$this->allowedRecipientsService->get($account->getMailAccount()),
		));
	}

	#[\Override]
	public function fetchOutOfOffice(Account $account): ?OutOfOfficeState {
		return $this->scriptEditor->fetchOutOfOffice($this->fetchScript($account)->getScript());
	}

	#[\Override]
	public function saveOutOfOffice(Account $account, OutOfOfficeState $state): void {
		$this->saveGeneratedScript($account, $this->scriptEditor->saveOutOfOffice(
			$this->fetchScript($account)->getScript(),
			$state,
			$this->allowedRecipientsService->get($account->getMailAccount()),
		));
	}

	#[\Override]
	public function fetchScript(Account $account): NamedSieveScript {
		$client = $this->getClient($account);

		try {
			$name = $client->getActive();
			$script = $name === null ? '' : $client->getScript($name);
		} catch (ManageSieveException $e) {
			throw new ServiceException('Could not read the active sieve script: ' . $e->getMessage(), $e->getCode(), $e);
		}

		// The server sends the script with an extra newline, which would accumulate with each save
		return new NamedSieveScript($name, rtrim($script, SieveUtils::NEWLINE));
	}

	#[\Override]
	public function saveScript(Account $account, string $script): void {
		$client = $this->getClient($account);

		try {
			$name = $client->getActive() ?? self::DEFAULT_SCRIPT_NAME;
		} catch (ManageSieveException $e) {
			throw new ServiceException('Could not find the active sieve script: ' . $e->getMessage(), $e->getCode(), $e);
		}

		// RFC 5228 terminates every line with CRLF
		$script = rtrim($script, SieveUtils::NEWLINE) . SieveUtils::NEWLINE;

		try {
			$client->installScript($name, $script, true);
		} catch (ManageSieveException $e) {
			if ($e->getCode() === self::HORDE_CODE_NO_RESPONSE) {
				throw new ScriptRejectedException($e->getMessage(), $e->getCode(), $e);
			}
			throw new ServiceException('Could not save the sieve script: ' . $e->getMessage(), $e->getCode(), $e);
		}
	}

	/**
	 * @throws ClientException
	 * @throws ServiceException
	 */
	private function saveGeneratedScript(Account $account, string $script): void {
		try {
			$this->saveScript($account, $script);
		} catch (ServiceException $e) {
			$this->logger->error('Failed to save sieve script: ' . $e->getMessage(), [
				'exception' => $e,
				'script' => $script,
			]);
			throw $e;
		}
	}

	/**
	 * @throws ClientException
	 * @throws ServiceException
	 */
	private function getClient(Account $account): ManageSieve {
		$mailAccount = $account->getMailAccount();
		if ($mailAccount->isSieveEnabled() !== true) {
			throw new ClientException('ManageSieve is disabled');
		}

		$host = $mailAccount->getSieveHost();
		$port = $mailAccount->getSievePort();
		if ($host === null || $port === null) {
			throw new ServiceException('ManageSieve host or port is not configured');
		}

		try {
			return $this->sieveClientFactory->getClient($account);
		} catch (ManageSieveException $e) {
			throw new CouldNotConnectException($e, 'ManageSieve', $host, $port);
		}
	}
}
