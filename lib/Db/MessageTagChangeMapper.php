<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Db;

use OCP\AppFramework\Db\QBMapper;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\DB\Exception;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Tags belong to the Message-ID, so a tag change shows in all of the user's copies of a message without changing their rows
 *
 * @template-extends QBMapper<MessageTagChange>
 */
class MessageTagChangeMapper extends QBMapper {
	public const RETENTION = 24 * 60 * 60;

	public function __construct(
		IDBConnection $db,
		private ITimeFactory $timeFactory,
	) {
		parent::__construct($db, 'mail_msg_tag_changes', MessageTagChange::class);
	}

	/**
	 * @throws Exception
	 */
	public function logChange(string $userId, string $messageId): void {
		$change = new MessageTagChange();
		$change->setUserId($userId);
		$change->setMessageId($messageId);
		$change->setChangedAt($this->timeFactory->getTime());
		$this->insert($change);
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
		$messageIds = $result->fetchAll(\PDO::FETCH_COLUMN);
		$result->closeCursor();

		return $messageIds;
	}

	/**
	 * @throws Exception
	 */
	public function deleteExpired(): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->lt('changed_at', $qb->createNamedParameter($this->timeFactory->getTime() - self::RETENTION, IQueryBuilder::PARAM_INT), IQueryBuilder::PARAM_INT));
		$qb->executeStatement();
	}
}
