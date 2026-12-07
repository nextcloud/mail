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
class Version6000Date20261207000000 extends SimpleMigrationStep {

	/**
	 * @param Closure(): ISchemaWrapper $schemaClosure
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		if ($schema->hasTable('mail_message_tag_changes')) {
			return null;
		}

		$table = $schema->createTable('mail_message_tag_changes');
		$table->addColumn('id', Types::BIGINT, [
			'autoincrement' => true,
			'notnull' => true,
		]);
		$table->addColumn('user_id', Types::STRING, [
			'notnull' => true,
			'length' => 64,
		]);
		$table->addColumn('message_id', Types::STRING, [
			'notnull' => true,
			'length' => 1023,
		]);
		$table->addColumn('changed_at', Types::INTEGER, [
			'notnull' => true,
		]);
		$table->setPrimaryKey(['id']);
		$table->addIndex(['user_id', 'changed_at'], 'mail_msg_tag_chg_user_idx');
		$table->addIndex(['changed_at'], 'mail_msg_tag_chg_time_idx');
		return $schema;
	}
}
