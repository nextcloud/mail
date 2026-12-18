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
class Version6100Date20261211000000 extends SimpleMigrationStep {

	/**
	 * @param IOutput $output
	 * @param Closure(): ISchemaWrapper $schemaClosure
	 * @param array $options
	 * @return null|ISchemaWrapper
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();

		$localMessagesTable = $schema->getTable('mail_local_messages');
		if (!$localMessagesTable->hasColumn('governance_label_id')) {
			$localMessagesTable->addColumn('governance_label_id', Types::STRING, [
				'notnull' => false,
				'length' => 64,
			]);
		}
		if (!$localMessagesTable->hasColumn('governance_label_reason')) {
			$localMessagesTable->addColumn('governance_label_reason', Types::TEXT, [
				'notnull' => false,
			]);
		}
		if (!$localMessagesTable->hasColumn('governance_ref')) {
			$localMessagesTable->addColumn('governance_ref', Types::STRING, [
				'notnull' => false,
				'length' => 32,
			]);
		}
		if (!$localMessagesTable->hasColumn('governance_source_refs')) {
			$localMessagesTable->addColumn('governance_source_refs', Types::TEXT, [
				'notnull' => false,
			]);
		}
		if (!$localMessagesTable->hasIndex('mail_lcl_msg_gov_ref_idx')) {
			$localMessagesTable->addIndex(['governance_ref'], 'mail_lcl_msg_gov_ref_idx');
		}

		$messagesTable = $schema->getTable('mail_messages');
		if (!$messagesTable->hasColumn('governance_ref')) {
			$messagesTable->addColumn('governance_ref', Types::STRING, [
				'notnull' => false,
				'length' => 32,
			]);
		}
		if (!$messagesTable->hasColumn('governance_sender')) {
			$messagesTable->addColumn('governance_sender', Types::STRING, [
				'notnull' => false,
				'length' => 64,
			]);
		}
		if (!$messagesTable->hasIndex('mail_messages_gov_ref_idx')) {
			$messagesTable->addIndex(['governance_ref'], 'mail_messages_gov_ref_idx');
		}

		return $schema;
	}
}
