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

class Version6000Date20261209000000 extends SimpleMigrationStep {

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
	 * Copy the iMIP state of messages that were flagged before this migration
	 * so invitations that are still unprocessed keep being picked up.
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

		$existing = [];
		$selectExisting = $this->connection->getQueryBuilder();
		$selectExisting->select('id')->from('mail_messages_imip');
		$result = $selectExisting->executeQuery();
		while (($id = $result->fetchOne()) !== false) {
			$existing[(int)$id] = true;
		}
		$result->closeCursor();

		$select = $this->connection->getQueryBuilder();
		$select->select('id', 'imip_error', 'imip_processed')
			->from('mail_messages')
			->where(
				$select->expr()->eq('imip_message', $select->createNamedParameter(true, IQueryBuilder::PARAM_BOOL), IQueryBuilder::PARAM_BOOL)
			);

		$result = $select->executeQuery();
		$now = $this->timeFactory->getTime();
		while (($row = $result->fetch()) !== false) {
			$id = (int)$row['id'];
			if (isset($existing[$id])) {
				continue;
			}

			$insert = $this->connection->getQueryBuilder();
			$insert->insert('mail_messages_imip')
				->values([
					'id' => $insert->createNamedParameter($id, IQueryBuilder::PARAM_INT),
					'error' => $insert->createNamedParameter((bool)$row['imip_error'], IQueryBuilder::PARAM_BOOL),
					'processed_at' => $insert->createNamedParameter(
						((bool)$row['imip_processed']) ? $now : null,
						((bool)$row['imip_processed']) ? IQueryBuilder::PARAM_INT : IQueryBuilder::PARAM_NULL
					),
				]);
			$insert->executeStatement();
		}
		$result->closeCursor();
	}
}
