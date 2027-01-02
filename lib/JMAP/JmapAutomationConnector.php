<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\JMAP;

use JmapClient\Responses\Sieve\ScriptParameters;
use OCA\Mail\Account;
use OCA\Mail\Contracts\IAutomationConnector;
use OCA\Mail\Exception\ClientException;
use OCA\Mail\Exception\ScriptRejectedException;
use OCA\Mail\Exception\ServiceException;
use OCA\Mail\IMAP\ImapAutomationConnector;
use OCA\Mail\JMAP\Exception\JmapException;
use OCA\Mail\Service\AllowedRecipientsService;
use OCA\Mail\Service\JMAP\JmapOperationsService;
use OCA\Mail\Service\OutOfOffice\OutOfOfficeState;
use OCA\Mail\Sieve\NamedSieveScript;
use OCA\Mail\Sieve\SieveScriptEditor;
use OCA\Mail\Sieve\SieveUtils;
use Psr\Log\LoggerInterface;

/**
 * Keeps filters in a sieve script on the JMAP server
 *
 * A ManageSieve server configured for the account takes precedence.
 */
class JmapAutomationConnector implements IAutomationConnector {
	public function __construct(
		private JmapOperationsService $jmapOperationsService,
		private ImapAutomationConnector $manageSieveConnector,
		private SieveScriptEditor $scriptEditor,
		private AllowedRecipientsService $allowedRecipientsService,
		private LoggerInterface $logger,
	) {
	}

	#[\Override]
	public function fetchFilters(Account $account): array {
		if ($this->usesManageSieve($account)) {
			return $this->manageSieveConnector->fetchFilters($account);
		}

		return $this->scriptEditor->fetchFilters($this->fetchScript($account)->getScript());
	}

	#[\Override]
	public function saveFilters(Account $account, array $filters): void {
		if ($this->usesManageSieve($account)) {
			$this->manageSieveConnector->saveFilters($account, $filters);
			return;
		}

		$this->connect($account);
		$current = $this->findScript();
		$script = $this->scriptEditor->saveFilters(
			$this->fetchContent($current),
			$filters,
			$this->allowedRecipientsService->get($account->getMailAccount()),
		);

		try {
			$this->storeScript($current, $script);
		} catch (ServiceException $e) {
			$this->logger->error('Failed to save sieve script: ' . $e->getMessage(), [
				'exception' => $e,
				'script' => $script,
			]);
			throw $e;
		}
	}

	#[\Override]
	public function fetchOutOfOffice(Account $account): ?OutOfOfficeState {
		throw new ClientException('Autoresponder is not supported for JMAP accounts');
	}

	#[\Override]
	public function saveOutOfOffice(Account $account, OutOfOfficeState $state): void {
		throw new ClientException('Autoresponder is not supported for JMAP accounts');
	}

	#[\Override]
	public function fetchScript(Account $account): NamedSieveScript {
		if ($this->usesManageSieve($account)) {
			return $this->manageSieveConnector->fetchScript($account);
		}

		$this->connect($account);
		$script = $this->findScript();

		return new NamedSieveScript($script?->label(), $this->fetchContent($script));
	}

	#[\Override]
	public function saveScript(Account $account, string $script): void {
		if ($this->usesManageSieve($account)) {
			$this->manageSieveConnector->saveScript($account, $script);
			return;
		}

		$this->connect($account);
		$this->storeScript($this->findScript(), $script);
	}

	private function usesManageSieve(Account $account): bool {
		return $account->getMailAccount()->isSieveEnabled() === true;
	}

	/**
	 * @throws ClientException
	 * @throws ServiceException
	 */
	private function connect(Account $account): void {
		$this->jmapOperationsService->connect($account);
		if (!$this->jmapOperationsService->scriptSupported()) {
			throw new ClientException('JMAP server does not support sieve scripts');
		}
	}

	/**
	 * Find the active script, or our own if none is active
	 *
	 * Servers may deactivate our script when the user turns on an autoresponder,
	 * and leave it inactive afterwards.
	 *
	 * @throws ServiceException
	 */
	private function findScript(): ?ScriptParameters {
		$ownScript = null;
		foreach ($this->jmapOperationsService->scriptList() as $script) {
			if ($script->active()) {
				return $script;
			}
			if ($script->label() === ImapAutomationConnector::DEFAULT_SCRIPT_NAME) {
				$ownScript = $script;
			}
		}

		return $ownScript;
	}

	/**
	 * @throws ServiceException
	 */
	private function fetchContent(?ScriptParameters $script): string {
		$blobId = $script?->blob();
		if ($blobId === null) {
			return '';
		}

		return rtrim($this->jmapOperationsService->scriptFetch($blobId), SieveUtils::NEWLINE);
	}

	/**
	 * @throws ClientException
	 * @throws ScriptRejectedException
	 * @throws ServiceException
	 */
	private function storeScript(?ScriptParameters $current, string $script): void {
		// RFC 5228 terminates every line with CRLF
		$script = rtrim($script, SieveUtils::NEWLINE) . SieveUtils::NEWLINE;
		$identifier = $current?->id();

		try {
			if ($identifier === null) {
				$this->jmapOperationsService->scriptCreate(ImapAutomationConnector::DEFAULT_SCRIPT_NAME, $script);
			} else {
				$this->jmapOperationsService->scriptModify($identifier, $script);
			}
		} catch (JmapException $e) {
			throw match ($e->getType()) {
				// RFC 9661 section 4: the script of the server's autoresponder is read-only
				'forbidden' => new ClientException('The active sieve script is managed by the mail server and can not be changed', 0, $e),
				'invalidSieve', 'tooLarge', 'overQuota' => new ScriptRejectedException($e->getMessage(), 0, $e),
				default => $e,
			};
		}
	}
}
