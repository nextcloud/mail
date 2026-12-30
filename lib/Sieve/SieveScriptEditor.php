<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Sieve;

use JsonException;
use OCA\Mail\Exception\FilterParserException;
use OCA\Mail\Exception\OutOfOfficeParserException;
use OCA\Mail\Exception\ServiceException;
use OCA\Mail\Service\MailFilter\FilterBuilder;
use OCA\Mail\Service\MailFilter\FilterParser;
use OCA\Mail\Service\OutOfOffice\OutOfOfficeParser;
use OCA\Mail\Service\OutOfOffice\OutOfOfficeState;

/**
 * Reads and changes the filters and the autoresponder in the text of a sieve script
 *
 * Both are kept in the same script, saving one leaves the other in place. The save
 * methods return the new script, storing it is up to the caller.
 */
class SieveScriptEditor {
	public function __construct(
		private FilterParser $filterParser,
		private FilterBuilder $filterBuilder,
		private OutOfOfficeParser $outOfOfficeParser,
	) {
	}

	/**
	 * @throws ServiceException
	 */
	public function fetchFilters(string $script): array {
		try {
			return $this->filterParser->parseFilterState($script)->getFilters();
		} catch (FilterParserException $e) {
			throw new ServiceException($e->getMessage(), $e->getCode(), $e);
		}
	}

	/**
	 * @param string[] $allowedRecipients addresses the autoresponder replies for
	 *
	 * @throws ServiceException
	 */
	public function saveFilters(string $script, array $filters, array $allowedRecipients): string {
		try {
			$outOfOffice = $this->outOfOfficeParser->parseOutOfOfficeState($script);
			$untouchedScript = $this->filterParser
				->parseFilterState($outOfOffice->getUntouchedSieveScript())
				->getUntouchedSieveScript();
			$newScript = $this->filterBuilder->buildSieveScript($filters, $untouchedScript);

			$state = $outOfOffice->getState();
			if ($state === null) {
				return $newScript;
			}

			return $this->outOfOfficeParser->buildSieveScript($state, $newScript, $allowedRecipients);
		} catch (FilterParserException|OutOfOfficeParserException|JsonException $e) {
			throw new ServiceException($e->getMessage(), $e->getCode(), $e);
		}
	}

	/**
	 * @throws ServiceException
	 */
	public function fetchOutOfOffice(string $script): ?OutOfOfficeState {
		try {
			return $this->outOfOfficeParser->parseOutOfOfficeState($script)->getState();
		} catch (OutOfOfficeParserException $e) {
			throw new ServiceException($e->getMessage(), $e->getCode(), $e);
		}
	}

	/**
	 * @param string[] $allowedRecipients addresses the autoresponder replies for
	 *
	 * @throws ServiceException
	 */
	public function saveOutOfOffice(string $script, OutOfOfficeState $state, array $allowedRecipients): string {
		try {
			$untouchedScript = $this->outOfOfficeParser
				->parseOutOfOfficeState($script)
				->getUntouchedSieveScript();

			return $this->outOfOfficeParser->buildSieveScript($state, $untouchedScript, $allowedRecipients);
		} catch (OutOfOfficeParserException|JsonException $e) {
			throw new ServiceException($e->getMessage(), $e->getCode(), $e);
		}
	}
}
