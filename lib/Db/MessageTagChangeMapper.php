<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Db;

use OCP\AppFramework\Db\QBMapper;
use OCP\AppFramework\Db\TTransactional;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\DB\Exception;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Tags belong to the Message-ID, so a tag change shows in all of the user's copies of a message
 *
 * @template-extends QBMapper<MessageTagChange>
 */
class MessageTagChangeMapper extends QBMapper {
	use TTransactional;

	public const RETENTION = 24 * 60 * 60;
	public const DELETE_BATCH_SIZE = 1000;

	public function __construct(
		IDBConnection $db,
		private ITimeFactory $timeFactory,
	) {
		parent::__construct($db, 'mail_message_tag_changes', MessageTagChange::class);
	}

	/**
	 * @param string[] $messageIds
	 *
	 * @throws Exception
	 */
	public function insertBulk(string $userId, array $messageIds): void {
		$qb = $this->db->getQueryBuilder();
		$qb->insert($this->getTableName())
			->values([
				'user_id' => $qb->createNamedParameter($userId),
				'message_id' => $qb->createParameter('message_id'),
				'changed_at' => $qb->createNamedParameter($this->timeFactory->getTime(), IQueryBuilder::PARAM_INT),
			]);
		$this->atomic(static function () use ($qb, $messageIds): void {
			foreach ($messageIds as $messageId) {
				$qb->setParameter('message_id', $messageId);
				$qb->executeStatement();
			}
		}, $this->db);
	}

	/**
	 * @return string[] one per logged change, so a Message-ID can repeat
	 *
	 * @throws Exception
	 */
	public function findMessageIdsChangedSince(string $userId, int $since): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('message_id')
			->from($this->getTableName())
			->where(
				$qb->expr()->eq('user_id', $qb->createNamedParameter($userId)),
				$qb->expr()->gte('changed_at', $qb->createNamedParameter($since, IQueryBuilder::PARAM_INT), IQueryBuilder::PARAM_INT),
			);
		$result = $qb->executeQuery();
		$messageIds = $result->fetchFirstColumn();
		$result->closeCursor();

		return $messageIds;
	}

	/**
	 * @throws Exception
	 */
	public function deleteExpired(): void {
		$select = $this->db->getQueryBuilder();
		$select->select('id')
			->from($this->getTableName())
			->where($select->expr()->lt('changed_at', $select->createNamedParameter($this->timeFactory->getTime() - self::RETENTION, IQueryBuilder::PARAM_INT), IQueryBuilder::PARAM_INT))
			->setMaxResults(self::DELETE_BATCH_SIZE);
		$delete = $this->db->getQueryBuilder();
		$delete->delete($this->getTableName())
			->where($delete->expr()->in('id', $delete->createParameter('ids'), IQueryBuilder::PARAM_INT_ARRAY));

		while (true) {
			$result = $select->executeQuery();
			$ids = $result->fetchFirstColumn();
			$result->closeCursor();
			if ($ids === []) {
				return;
			}
			$delete->setParameter('ids', $ids, IQueryBuilder::PARAM_INT_ARRAY);
			$delete->executeStatement();
		}
	}
}
