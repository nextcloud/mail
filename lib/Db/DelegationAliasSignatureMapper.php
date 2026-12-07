<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Db;

use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @template-extends QBMapper<DelegationAliasSignature>
 */
class DelegationAliasSignatureMapper extends QBMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'mail_delegation_alias_signatures');
	}

	/**
	 * @throws DoesNotExistException
	 */
	public function findForDelegationAndAlias(int $delegationId, int $aliasId): DelegationAliasSignature {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('delegation_id', $qb->createNamedParameter($delegationId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('alias_id', $qb->createNamedParameter($aliasId, IQueryBuilder::PARAM_INT)));

		return $this->findEntity($qb);
	}

	/**
	 * @return list<DelegationAliasSignature>
	 */
	public function findByDelegationId(int $delegationId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('delegation_id', $qb->createNamedParameter($delegationId, IQueryBuilder::PARAM_INT)));

		return $this->findEntities($qb);
	}
}
