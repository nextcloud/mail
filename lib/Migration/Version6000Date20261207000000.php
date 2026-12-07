<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\DB\Types;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;
use Override;

class Version6000Date20261207000000 extends SimpleMigrationStep {
	public function __construct(
		private IDBConnection $db,
	) {
	}

	/**
	 * @param Closure(): ISchemaWrapper $schemaClosure
	 */
	#[Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();

		$delegationsTable = $schema->getTable('mail_delegations');
		if (!$delegationsTable->hasColumn('signature_override')) {
			$delegationsTable->addColumn('signature_override', Types::BOOLEAN, [
				'default' => false,
				'notnull' => false,
			]);
		}

		if (!$schema->hasTable('mail_delegation_alias_signatures')) {
			$aliasSignaturesTable = $schema->createTable('mail_delegation_alias_signatures');
			$aliasSignaturesTable->addColumn('id', Types::INTEGER, [
				'autoincrement' => true,
				'notnull' => true,
			]);
			$aliasSignaturesTable->addColumn('delegation_id', Types::INTEGER, [
				'notnull' => true,
			]);
			$aliasSignaturesTable->addColumn('alias_id', Types::INTEGER, [
				'notnull' => true,
			]);
			$aliasSignaturesTable->addColumn('signature', Types::TEXT, [
				'notnull' => false,
			]);
			$aliasSignaturesTable->setPrimaryKey(['id']);
			$aliasSignaturesTable->addUniqueIndex(['delegation_id', 'alias_id'], 'mail_deleg_alias_sig_uniq');
			$aliasSignaturesTable->addIndex(['alias_id'], 'mail_deleg_alias_sig_alias');

			if ($schema->hasTable('mail_delegations')) {
				$aliasSignaturesTable->addForeignKeyConstraint(
					$schema->getTable('mail_delegations'),
					['delegation_id'],
					['id'],
					[
						'onDelete' => 'CASCADE',
					]
				);
			}

			if ($schema->hasTable('mail_aliases')) {
				$aliasSignaturesTable->addForeignKeyConstraint(
					$schema->getTable('mail_aliases'),
					['alias_id'],
					['id'],
					[
						'onDelete' => 'CASCADE',
					]
				);
			}
		}

		return $schema;
	}

	#[Override]
	public function postSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
		$qb = $this->db->getQueryBuilder();
		$qb->update('mail_delegations')
			->set('signature_override', $qb->createNamedParameter(true, IQueryBuilder::PARAM_BOOL))
			->where($qb->expr()->isNotNull('signature'));
		$qb->executeStatement();
	}
}
