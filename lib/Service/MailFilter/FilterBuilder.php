<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2024 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Service\MailFilter;

use OCA\Mail\Exception\ImapFlagEncodingException;
use OCA\Mail\IMAP\ImapFlag;
use OCA\Mail\Sieve\SieveUtils;

class FilterBuilder {
	public const OPERATOR_ALL = 'allof';
	public const OPERATOR_ANY = 'anyof';
	public const OPERATOR_TRUE = 'true';

	private const NEGATED_OPERATOR_MATCH_TYPES = [
		'not_is' => 'is',
		'not_contains' => 'contains',
		'not_matches' => 'matches',
	];

	private const SEPARATOR = '### Nextcloud Mail: Filters ### DON\'T EDIT ###';
	private const DATA_MARKER = '# FILTER: ';
	/** @deprecated use SieveUtils::NEWLINE */
	private const SIEVE_NEWLINE = "\r\n";

	public function __construct(
		private ImapFlag $imapFlag,
	) {
	}

	public function buildSieveScript(array $filters, string $untouchedScript): string {
		$commands = [];
		$extensions = [];

		foreach ($filters as $filter) {
			if ($filter['enable'] === false) {
				continue;
			}

			$commands[] = '# ' . $filter['name'];

			$tests = $this->buildTests($filter);
			if (count($tests) === 0) {
				// skip filter without tests
				$commands[] = '# No valid tests found';
				continue;
			}

			$actions = [];
			foreach ($filter['actions'] as $action) {
				if ($action['type'] === 'fileinto') {
					$extensions[] = 'fileinto';
					$actions[] = sprintf(
						'fileinto "%s";',
						SieveUtils::escapeString($action['mailbox'])
					);
				}
				if ($action['type'] === 'addflag' || $action['type'] === 'addsystemflag') {
					$extensions[] = 'imap4flags';
					if ($this->isSystemFlag($action['flag'])) {
						$flag = SieveUtils::escapeString($action['flag']);
					} else {
						$flag = SieveUtils::escapeString($this->sanitizeFlag($action['flag']));
					}
					$actions[] = sprintf('addflag "%s";', $flag);
				}
				if ($action['type'] === 'keep') {
					$actions[] = 'keep;';
				}
				if ($action['type'] === 'stop') {
					$actions[] = 'stop;';
				}
				if ($this->isRedirectWithRecipient($action)) {
					$extensions[] = 'copy';
					// :copy leaves the implicit keep in place, which a plain redirect would cancel
					$actions[] = sprintf(
						'redirect :copy "%s";',
						SieveUtils::escapeString($action['recipient'])
					);
				}
			}

			if (count($tests) > 1) {
				$ifTest = sprintf('%s (%s)', $filter['operator'], implode(', ', $tests));
			} else {
				$ifTest = $tests[0];
			}

			$actions = array_map(
				static fn ($action) => "\t" . $action,
				$actions
			);

			$ifBlock = sprintf(
				"if %s {\r\n%s\r\n}",
				$ifTest,
				implode(self::SIEVE_NEWLINE, $actions)
			);

			$commands[] = $ifBlock;
		}

		$lines = [];

		$extensions = array_unique($extensions);
		if (count($extensions) > 0) {
			$lines[] = self::SEPARATOR;
			$lines[] = 'require ' . SieveUtils::stringList($extensions) . ';';
			$lines[] = self::SEPARATOR;
		}

		if (strlen($untouchedScript) !== 0) {
			/*
			 * Using implode("\r\n", $lines) may introduce an extra newline if the original script already ends with one.
			 * There may be a cleaner solution, but I couldn't find one that works seamlessly with Filter and Autoresponder.
			 * Feel free to give it a try!
			 */
			if (str_ends_with($untouchedScript, self::SIEVE_NEWLINE . self::SIEVE_NEWLINE)) {
				$untouchedScript = substr($untouchedScript, 0, -2);
			}
			$lines[] = $untouchedScript;
		}

		if (count($filters) > 0) {
			$lines[] = self::SEPARATOR;
			$lines[] = self::DATA_MARKER . json_encode($this->sanitizeDefinition($filters), JSON_THROW_ON_ERROR);
			array_push($lines, ...$commands);
			$lines[] = self::SEPARATOR;
		}

		return implode(self::SIEVE_NEWLINE, $lines);
	}

	/**
	 * @return list<string>
	 */
	public function getRedirectRecipients(array $filters): array {
		$recipients = [];
		foreach ($filters as $filter) {
			if ($filter['enable'] === false || $this->buildTests($filter) === []) {
				continue;
			}

			foreach ($filter['actions'] as $action) {
				if ($this->isRedirectWithRecipient($action)) {
					$recipients[] = $action['recipient'];
				}
			}
		}

		return array_values(array_unique($recipients));
	}

	/**
	 * @return list<string>
	 */
	private function buildTests(array $filter): array {
		$tests = [];
		foreach ($filter['tests'] as $test) {
			if ($test['values'] === []) {
				continue;
			}
			$matchType = self::NEGATED_OPERATOR_MATCH_TYPES[$test['operator']] ?? $test['operator'];
			$negation = $matchType === $test['operator'] ? '' : 'not ';
			$format = match ($test['field']) {
				'subject' => 'header :%s "Subject" %s',
				'to' => 'address :%s :all "To" %s',
				'from' => 'address :%s :all "From" %s',
			};
			$tests[] = $negation . sprintf(
				$format,
				$matchType,
				SieveUtils::stringList($test['values']),
			);
		}

		if ($filter['operator'] === self::OPERATOR_TRUE) {
			$tests[] = 'true';
		}

		return $tests;
	}

	private function isRedirectWithRecipient(array $action): bool {
		return $action['type'] === 'redirect' && !empty($action['recipient']);
	}

	private function sanitizeFlag(string $flag): string {
		try {
			return $this->imapFlag->create($flag);
		} catch (ImapFlagEncodingException) {
			return 'placeholder_for_invalid_label';
		}
	}

	private function sanitizeDefinition(array $filters): array {
		return array_map(static function ($filter) {
			unset($filter['accountId'], $filter['id']);
			$filter['tests'] = array_map(static function ($test) {
				unset($test['id']);
				return $test;
			}, $filter['tests']);
			$filter['actions'] = array_map(static function ($action) {
				unset($action['id']);
				return $action;
			}, $filter['actions']);
			$filter['priority'] = (int)$filter['priority'];
			return $filter;
		}, $filters);
	}

	private function isSystemFlag(string $flag): bool {
		$flags = [
			\Horde_Imap_Client::FLAG_ANSWERED,
			\Horde_Imap_Client::FLAG_DELETED,
			\Horde_Imap_Client::FLAG_DRAFT,
			\Horde_Imap_Client::FLAG_FLAGGED,
			\Horde_Imap_Client::FLAG_RECENT,
			\Horde_Imap_Client::FLAG_SEEN,
		];

		// Check is done in lowercase to keep the notation from the RFC (e.g. \Seen)
		return in_array(strtolower($flag), $flags, true);
	}
}
