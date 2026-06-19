<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2021 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * @link https://github.com/nextcloud/mail/issues/4833
 */
/**
 * @psalm-api
 */
class Version1100Date20210326103929 extends SimpleMigrationStep {
	/**
	 * @param IOutput $output
	 * @param Closure $schemaClosure The `\Closure` returns a `ISchemaWrapper`
	 * @param array $options
	 * @return null|ISchemaWrapper
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();

		if ($schema->hasTable('mail_message_tags')) {
			$table = $schema->getTable('mail_message_tags');
			if ($table->hasIndex('mail_msg_tag_id_idx')) {
				$table->dropIndex('mail_msg_tag_id_idx');
			}
			if (!$table->hasIndex('mail_msg_imap_id_idx')) {
				$table->addIndex(['imap_message_id'], 'mail_msg_imap_id_idx', [], ['lengths' => [128]]);
			}
			// mail_msg_tags_tag_id_idx was added later and may not exist until optional indices are created.
			// Single-column on purpose: imap_message_id (1023 chars) is too wide to index alongside.
			if (!$table->hasIndex('mail_msg_tags_tag_id_idx')) {
				$table->addIndex(['tag_id'], 'mail_msg_tags_tag_id_idx');
			}
		}
		return $schema;
	}
}
