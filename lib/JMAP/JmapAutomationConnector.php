<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\JMAP;

use DateTimeImmutable;
use Html2Text\Html2Text;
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
 * Keeps filters in a sieve script and the autoresponder in the vacation response of the JMAP server
 *
 * A ManageSieve server configured for the account takes precedence for filters and scripts.
 *
 * Only one script can be active. A server that implements the vacation response as a
 * script of its own deactivates ours when the user turns on the autoresponder, so ours
 * includes the script of the server.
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

		$this->connectScripts($account);
		[$current, $serverScriptName] = $this->findScripts();
		$this->storeGeneratedScript($current, $serverScriptName, $this->scriptEditor->saveFilters(
			$this->fetchContent($current),
			$filters,
			$this->allowedRecipientsService->get($account->getMailAccount()),
		));
	}

	#[\Override]
	public function fetchOutOfOffice(Account $account): ?OutOfOfficeState {
		$this->connectVacation($account);
		$state = $this->fetchVacation();
		if ($state?->isEnabled()) {
			return $state;
		}

		$scriptState = $this->scriptEditor->fetchOutOfOffice($this->fetchRunningScript($account));

		return $scriptState?->isEnabled() ? $scriptState : $state;
	}

	#[\Override]
	public function saveOutOfOffice(Account $account, OutOfOfficeState $state): void {
		$this->connectVacation($account);

		if ($this->jmapOperationsService->scriptSupported()) {
			[$previous, $previousServerScriptName] = $this->findScripts();
			$this->saveVacation($state);
			$this->restoreScript($previous, $previousServerScriptName !== null, $state->isEnabled());
		} else {
			$this->saveVacation($state);
		}

		if ($this->usesManageSieve($account)) {
			$script = $this->manageSieveConnector->fetchScript($account)->getScript();
			$newScript = $this->scriptEditor->removeOutOfOffice($script);
			if ($newScript !== $script) {
				$this->manageSieveConnector->saveScript($account, $newScript);
			}
		}
	}

	#[\Override]
	public function fetchScript(Account $account): NamedSieveScript {
		if ($this->usesManageSieve($account)) {
			return $this->manageSieveConnector->fetchScript($account);
		}

		$this->connectScripts($account);
		[$script] = $this->findScripts();

		return new NamedSieveScript($script?->label(), $this->fetchContent($script));
	}

	#[\Override]
	public function saveScript(Account $account, string $script): void {
		if ($this->usesManageSieve($account)) {
			$this->manageSieveConnector->saveScript($account, $script);
			return;
		}

		$this->connectScripts($account);
		[$current, $serverScriptName] = $this->findScripts();
		$this->storeScript($current, $serverScriptName, $script);
	}

	private function usesManageSieve(Account $account): bool {
		return $account->getMailAccount()->isSieveEnabled() === true;
	}

	/**
	 * @throws ClientException
	 * @throws ServiceException
	 */
	private function connectScripts(Account $account): void {
		$this->jmapOperationsService->connect($account);
		if (!$this->jmapOperationsService->scriptSupported()) {
			throw new ClientException('JMAP server does not support sieve scripts');
		}
	}

	/**
	 * @throws ClientException
	 * @throws ServiceException
	 */
	private function connectVacation(Account $account): void {
		$this->jmapOperationsService->connect($account);
		if (!$this->jmapOperationsService->vacationSupported()) {
			throw new ClientException('JMAP server does not support an autoresponder');
		}
	}

	/**
	 * @throws ServiceException
	 */
	private function fetchVacation(): ?OutOfOfficeState {
		$vacation = $this->jmapOperationsService->vacationFetch();
		if ($vacation === null) {
			return null;
		}

		$isEnabled = $vacation->enabled() === true;
		/** @var DateTimeImmutable|null $end */
		$end = $vacation->end();
		$message = $vacation->bodyText();
		$html = $vacation->bodyHtml();
		if ($message === null && $html !== null) {
			$message = trim((new Html2Text($html, ['do_links' => 'none', 'alt_image' => 'hide']))->getText());
		}
		if (!$isEnabled && $vacation->subject() === null && $message === null) {
			return null;
		}

		return new OutOfOfficeState(
			$isEnabled,
			$vacation->start(),
			$end,
			$vacation->subject() ?? OutOfOfficeState::DEFAULT_SUBJECT,
			$message ?? '',
		);
	}

	/**
	 * @throws ServiceException
	 */
	private function saveVacation(OutOfOfficeState $state): void {
		$subject = $state->getSubject() === OutOfOfficeState::DEFAULT_SUBJECT
			? ''
			: $this->removePlaceholder($state->getSubject());
		$message = $this->removePlaceholder($state->getMessage());

		$this->jmapOperationsService->vacationModify(
			$state->isEnabled(),
			$state->isEnabled() ? $state->getStart() : null,
			$state->isEnabled() ? $state->getEnd() : null,
			$subject === '' ? null : $subject,
			$message === '' ? null : $message,
		);
	}

	/**
	 * The vacation response has no placeholder for the subject of the received message
	 */
	private function removePlaceholder(string $text): string {
		return trim(str_replace([' ${subject}', '${subject}'], '', $text));
	}

	/**
	 * Fetch the script that currently processes incoming messages
	 *
	 * An autoresponder in it was set up through ManageSieve, for example by an IMAP account.
	 *
	 * @throws ClientException
	 * @throws ServiceException
	 */
	private function fetchRunningScript(Account $account): string {
		if ($this->usesManageSieve($account)) {
			return $this->manageSieveConnector->fetchScript($account)->getScript();
		}
		if (!$this->jmapOperationsService->scriptSupported()) {
			return '';
		}

		[$script] = $this->findScripts();

		return $script?->active() ? $this->fetchContent($script) : '';
	}

	/**
	 * Keep the script running after the vacation response was changed
	 *
	 * @throws ClientException
	 * @throws ServiceException
	 */
	private function restoreScript(?ScriptParameters $previous, bool $wasReplaced, bool $vacationEnabled): void {
		[$current, $serverScriptName] = $this->findScripts();

		if ($previous === null) {
			if ($vacationEnabled && $serverScriptName !== null) {
				$this->storeGeneratedScript(null, $serverScriptName, '');
			}
			return;
		}
		if (!$previous->active() && !$wasReplaced) {
			return;
		}

		$content = $this->fetchContent($previous);
		$newContent = $this->scriptEditor->removeOutOfOffice($content);
		$isRunning = $current?->active() && $current->id() === $previous->id();
		if (!$isRunning || $newContent !== $content) {
			$this->storeGeneratedScript($previous, $serverScriptName, $newContent);
		}
	}

	/**
	 * Find the active script, or our own if none is active or the active one belongs to the server
	 *
	 * Servers may deactivate our script when the user turns on an autoresponder,
	 * and leave it inactive afterwards.
	 *
	 * @return array{?ScriptParameters, ?string} the script to use and the name of the server's script if that is active
	 *
	 * @throws ServiceException
	 */
	private function findScripts(): array {
		$activeScript = null;
		$ownScript = null;
		foreach ($this->jmapOperationsService->scriptList() as $script) {
			if ($script->active()) {
				$activeScript = $script;
			}
			if ($script->label() === ImapAutomationConnector::DEFAULT_SCRIPT_NAME) {
				$ownScript = $script;
			}
		}

		if ($activeScript === null || $activeScript === $ownScript) {
			return [$ownScript, null];
		}

		$identifier = $activeScript->id();
		$blobId = $activeScript->blob();
		$name = $activeScript->label();
		if ($identifier === null || $blobId === null || $name === null
			|| $this->jmapOperationsService->scriptWritable($identifier, $blobId)) {
			return [$activeScript, null];
		}

		return [$ownScript, $name];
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
	 * @throws ServiceException
	 */
	private function storeGeneratedScript(?ScriptParameters $current, ?string $serverScriptName, string $script): void {
		try {
			$this->storeScript($current, $serverScriptName, $script);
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
	 * @throws ScriptRejectedException
	 * @throws ServiceException
	 */
	private function storeScript(?ScriptParameters $current, ?string $serverScriptName, string $script): void {
		if ($serverScriptName !== null) {
			$script = $this->scriptEditor->saveInclude($script, $serverScriptName);
		}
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
