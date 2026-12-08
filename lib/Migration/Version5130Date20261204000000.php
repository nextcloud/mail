<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * @psalm-api
 */
class Version5130Date20261204000000 extends SimpleMigrationStep {
	private const LOGIN_COLUMNS = ['inbound_user', 'outbound_user', 'sieve_user'];
	private const LOGIN_LENGTH = 255;

	/**
	 * @param Closure(): ISchemaWrapper $schemaClosure
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		$accounts = $schema->getTable('mail_accounts');
		foreach (self::LOGIN_COLUMNS as $name) {
			$column = $accounts->getColumn($name);
			$length = $column->getLength();
			if ($length !== null && $length < self::LOGIN_LENGTH) {
				$column->setLength(self::LOGIN_LENGTH);
			}
		}
		return $schema;
	}
}
