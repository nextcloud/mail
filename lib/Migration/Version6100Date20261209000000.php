<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Migration;

use Closure;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\DB\ISchemaWrapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\DB\Types;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;
use Override;

class Version6100Date20261209000000 extends SimpleMigrationStep {

	public function __construct(
		private IDBConnection $connection,
		private ITimeFactory $timeFactory,
	) {
	}

	/**
	 * @param IOutput $output
	 * @param Closure(): ISchemaWrapper $schemaClosure
	 * @param array $options
	 * @return null|ISchemaWrapper
	 */
	#[Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();

		if (!$schema->hasTable('mail_messages_imip')) {
			$table = $schema->createTable('mail_messages_imip');
			$table->addColumn('id', Types::BIGINT, [
				'autoincrement' => false,
				'notnull' => true,
			]);
			$table->addColumn('error', Types::BOOLEAN, [
				'notnull' => true,
				'default' => false,
			]);
			$table->addColumn('processed_at', Types::INTEGER, [
				'notnull' => false,
				'default' => null,
			]);
			// Oracle treats an empty string as NULL, so a NOT NULL column with an
			// empty default would make every insert fail.
			$table->addColumn('error_message', Types::STRING, [
				'notnull' => false,
				'default' => null,
			]);
			$table->setPrimaryKey(['id']);
			$table->addIndex(['error', 'processed_at'], 'mail_msg_imip_unproc_idx');

			if ($schema->hasTable('mail_messages')) {
				$table->addForeignKeyConstraint(
					$schema->getTable('mail_messages'),
					['id'],
					['id'],
					[
						'onDelete' => 'CASCADE',
					]
				);
			}
		}

		return $schema;
	}

	/**
	 * Copy unprocessed invitations the background job will still pick up,
	 * matching its 14 day window and filters. Processed history is not copied.
	 */
	#[Override]
	public function postSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
		$schema = $schemaClosure();
		if (!$schema->hasTable('mail_messages') || !$schema->hasTable('mail_messages_imip')) {
			return;
		}

		$messagesTable = $schema->getTable('mail_messages');
		if (!$messagesTable->hasColumn('imip_message')
			|| !$messagesTable->hasColumn('imip_processed')
			|| !$messagesTable->hasColumn('imip_error')) {
			return;
		}

		$cutoff = $this->timeFactory->getTime() - 60 * 60 * 24 * 14;
		$select = $this->connection->getQueryBuilder();
		$select->select('m.id')
			->from('mail_messages', 'm')
			->leftJoin('m', 'mail_messages_imip', 'i', $select->expr()->eq('i.id', 'm.id'))
			->where(
				$select->expr()->eq('m.imip_message', $select->createNamedParameter(true, IQueryBuilder::PARAM_BOOL), IQueryBuilder::PARAM_BOOL),
				$select->expr()->eq('m.imip_processed', $select->createNamedParameter(false, IQueryBuilder::PARAM_BOOL), IQueryBuilder::PARAM_BOOL),
				$select->expr()->eq('m.imip_error', $select->createNamedParameter(false, IQueryBuilder::PARAM_BOOL), IQueryBuilder::PARAM_BOOL),
				$select->expr()->eq('m.flag_junk', $select->createNamedParameter(false, IQueryBuilder::PARAM_BOOL), IQueryBuilder::PARAM_BOOL),
				$select->expr()->gt('m.sent_at', $select->createNamedParameter($cutoff, IQueryBuilder::PARAM_INT)),
				$select->expr()->isNull('i.id'),
			);

		$result = $select->executeQuery();
		while (($row = $result->fetch()) !== false) {
			$insert = $this->connection->getQueryBuilder();
			$insert->insert('mail_messages_imip')
				->values([
					'id' => $insert->createNamedParameter((int)$row['id'], IQueryBuilder::PARAM_INT),
					'error' => $insert->createNamedParameter(false, IQueryBuilder::PARAM_BOOL),
					'processed_at' => $insert->createNamedParameter(null, IQueryBuilder::PARAM_NULL),
				]);
			$insert->executeStatement();
		}
		$result->closeCursor();
	}
}
