<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * @psalm-api
 */
class Version6000Date20261210000000 extends SimpleMigrationStep {

	/**
	 * @param Closure(): ISchemaWrapper $schemaClosure
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		$accountsTable = $schema->getTable('mail_accounts');
		if (!$accountsTable->hasColumn('triage_enabled')) {
			$accountsTable->addColumn('triage_enabled', Types::BOOLEAN, [
				'default' => false,
				'notnull' => false,
			]);
		}
		$messagesTable = $schema->getTable('mail_messages');
		if (!$messagesTable->hasColumn('triage_category')) {
			$messagesTable->addColumn('triage_category', Types::STRING, [
				'length' => 16,
				'notnull' => false,
			]);
		}
		return $schema;
	}
}
