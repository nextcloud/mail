<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2019 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Db;

use OCA\Mail\Account;
use OCA\Mail\Exception\MailboxLockedException;
use OCA\Mail\Exception\ServiceException;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;
use OCP\AppFramework\Db\QBMapper;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\DB\Exception;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\DB\QueryBuilder\IQueryFunction;
use OCP\IDBConnection;
use function array_filter;
use function array_key_exists;
use function array_map;

/**
 * @template-extends QBMapper<Mailbox>
 */
class MailboxMapper extends QBMapper {
	/** @var ITimeFactory */
	private $timeFactory;

	public function __construct(IDBConnection $db,
		ITimeFactory $timeFactory) {
		parent::__construct($db, 'mail_mailboxes');
		$this->timeFactory = $timeFactory;
	}

	/**
	 * @param Account $account
	 *
	 * @return Mailbox[]
	 */
	public function findAll(Account $account): array {
		$qb = $this->db->getQueryBuilder();

		$select = $qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('account_id', $qb->createNamedParameter($account->getId())));

		return $this->findEntities($select);
	}

	/**
	 * @throws Exception
	 */
	public function countByAccount(Account $account): int {
		$qb = $this->db->getQueryBuilder();

		$select = $qb->select($qb->func()->count('*', 'count'))
			->from($this->getTableName())
			->where($qb->expr()->eq('account_id', $qb->createNamedParameter($account->getId())));

		$result = $select->executeQuery();
		$count = (int)$result->fetchOne();
		$result->closeCursor();

		return $count;
	}

	/**
	 * @return \Generator<int>
	 */
	public function findAllIds(): \Generator {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id')
			->from($this->getTableName());

		$cursor = $qb->executeQuery();
		while ($row = $cursor->fetch()) {
			yield (int)$row['id'];
		}
		$cursor->closeCursor();
	}

	/**
	 * @throws DoesNotExistException
	 * @throws ServiceException
	 */
	public function find(Account $account, string $name): Mailbox {
		$qb = $this->db->getQueryBuilder();

		$select = $qb->select('*')
			->from($this->getTableName())
			->where(
				$qb->expr()->eq('account_id', $qb->createNamedParameter($account->getId())),
				$qb->expr()->eq('name_hash', $qb->createNamedParameter(md5($name)))
			);

		try {
			return $this->findEntity($select);
		} catch (MultipleObjectsReturnedException $e) {
			// Not possible due to DB constraints
			throw new ServiceException('The impossible has happened', 42, $e);
		}
	}

	/**
	 * @param int $id
	 *
	 * @return Mailbox
	 *
	 * @throws DoesNotExistException
	 * @throws ServiceException
	 */
	public function findById(int $id): Mailbox {
		$qb = $this->db->getQueryBuilder();

		$select = $qb->select('*')
			->from($this->getTableName())
			->where(
				$qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT), IQueryBuilder::PARAM_INT)
			);

		try {
			return $this->findEntity($select);
		} catch (MultipleObjectsReturnedException $e) {
			// Not possible due to DB constraints
			throw new ServiceException('The impossible has happened', 42, $e);
		}
	}

	/**
	 * @return Mailbox[]
	 *
	 * @throws Exception
	 */
	public function findByIds(array $ids): array {
		$qb = $this->db->getQueryBuilder();

		$select = $qb->select('*')
			->from($this->getTableName())
			->where(
				$qb->expr()->in('id', $qb->createNamedParameter($ids, IQueryBuilder::PARAM_INT_ARRAY), IQueryBuilder::PARAM_INT_ARRAY)
			);
		return $this->findEntities($select);
	}

	/**
	 * @param int $id
	 * @param string $uid
	 *
	 * @return Mailbox
	 *
	 * @throws DoesNotExistException
	 * @throws ServiceException
	 */
	public function findByUid(int $id, string $uid): Mailbox {
		$qb = $this->db->getQueryBuilder();

		$select = $qb->select('mb.*')
			->from($this->getTableName(), 'mb')
			->join('mb', 'mail_accounts', 'a', $qb->expr()->eq('mb.account_id', 'a.id', IQueryBuilder::PARAM_INT))
			->where(
				$qb->expr()->eq('a.user_id', $qb->createNamedParameter($uid)),
				$qb->expr()->eq('mb.id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT), IQueryBuilder::PARAM_INT)
			);

		try {
			return $this->findEntity($select);
		} catch (MultipleObjectsReturnedException $e) {
			// Not possible due to DB constraints
			throw new ServiceException('The impossible has happened', 42, $e);
		}
	}

	/**
	 * @throws DoesNotExistException
	 */
	public function findAccountIdForMailbox(int $mailboxId): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select('account_id')
			->from($this->getTableName())
			->where($qb->expr()->eq('id', $qb->createNamedParameter($mailboxId, IQueryBuilder::PARAM_INT)));

		$row = $this->findOneQuery($qb);
		return (int)$row['account_id'];
	}

	public function findSpecialUseMailbox(Account $account, string $specialUse): ?Mailbox {
		foreach ($this->findAll($account) as $mailbox) {
			if ($mailbox->isSpecialUse($specialUse) || ($specialUse === 'inbox' && $mailbox->isInbox())) {
				return $mailbox;
			}
		}

		return null;
	}

	/**
	 * Marks the context chat import of a synced mailbox as scheduled, unless it already is
	 *
	 * @return bool whether the mailbox was marked
	 * @throws Exception
	 */
	public function markContextChatImportScheduled(int $mailboxId): bool {
		$qb = $this->db->getQueryBuilder();
		$qb->update($this->getTableName())
			->set('context_chat_import_scheduled', $qb->createNamedParameter(true, IQueryBuilder::PARAM_BOOL))
			->where($qb->expr()->eq('id', $qb->createNamedParameter($mailboxId, IQueryBuilder::PARAM_INT), IQueryBuilder::PARAM_INT))
			->andWhere($qb->expr()->orX(
				$qb->expr()->isNull('context_chat_import_scheduled'),
				$qb->expr()->eq('context_chat_import_scheduled', $qb->createNamedParameter(false, IQueryBuilder::PARAM_BOOL), IQueryBuilder::PARAM_BOOL),
			))
			->andWhere($qb->expr()->orX(
				$qb->expr()->andX(
					$qb->expr()->isNotNull('sync_new_token'),
					$qb->expr()->isNotNull('sync_changed_token'),
					$qb->expr()->isNotNull('sync_vanished_token'),
				),
				$qb->expr()->isNotNull('state'),
			));
		return $qb->executeStatement() > 0;
	}

	/**
	 * @throws Exception
	 */
	public function unmarkContextChatImportScheduled(int $mailboxId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->update($this->getTableName())
			->set('context_chat_import_scheduled', $qb->createNamedParameter(false, IQueryBuilder::PARAM_BOOL))
			->where($qb->expr()->eq('id', $qb->createNamedParameter($mailboxId, IQueryBuilder::PARAM_INT), IQueryBuilder::PARAM_INT));
		$qb->executeStatement();
	}

	/**
	 * Takes all requested sync locks or none of them
	 *
	 * @throws MailboxLockedException if another process holds one of them
	 */
	public function lockForSync(Mailbox $mailbox, bool $new, bool $changed, bool $vanished): void {
		$now = $this->timeFactory->getTime();
		if (($new && $mailbox->hasNewLock($now))
			|| ($changed && $mailbox->hasChangedLock($now))
			|| ($vanished && $mailbox->hasVanishedLock($now))) {
			// Another process is syncing
			throw MailboxLockedException::from($mailbox);
		}

		$locks = $this->getSyncLocks($mailbox, $new, $changed, $vanished);
		if (!$this->updateSyncLocks($mailbox, $locks, $now)) {
			// Another process just started syncing
			throw MailboxLockedException::from($mailbox);
		}
		$this->setSyncLocks($mailbox, $locks, $now);
	}

	/**
	 * @throws MailboxLockedException
	 */
	public function lockForNewSync(Mailbox $mailbox): void {
		$this->lockForSync($mailbox, new: true, changed: false, vanished: false);
	}

	/**
	 * @throws MailboxLockedException
	 */
	public function lockForChangeSync(Mailbox $mailbox): void {
		$this->lockForSync($mailbox, new: false, changed: true, vanished: false);
	}

	/**
	 * @throws MailboxLockedException
	 */
	public function lockForVanishedSync(Mailbox $mailbox): void {
		$this->lockForSync($mailbox, new: false, changed: false, vanished: true);
	}

	/**
	 * Keeps the given sync locks of this process valid past Mailbox::LOCK_TIMEOUT
	 *
	 * @throws MailboxLockedException if another process took them over
	 */
	public function refreshSyncLocks(Mailbox $mailbox, bool $new, bool $changed, bool $vanished): void {
		$locks = $this->getHeldSyncLocks($mailbox, $new, $changed, $vanished);
		if ($locks === []) {
			return;
		}

		$now = $this->timeFactory->getTime();
		if (!$this->updateSyncLocks($mailbox, $locks, $now)) {
			$this->dropLostSyncLocks($mailbox, $locks);
		}
		$this->setSyncLocks($mailbox, $locks, $now);
	}

	/**
	 * Saves the given tokens and releases the given sync locks of this process at once
	 *
	 * @throws Exception the locks are still held
	 * @throws MailboxLockedException if another process took them over, no token is saved
	 */
	public function finishSync(Mailbox $mailbox,
		bool $new,
		bool $changed,
		bool $vanished,
		?string $newToken = null,
		?string $changedToken = null,
		?string $vanishedToken = null): void {
		$locks = $this->getHeldSyncLocks($mailbox, $new, $changed, $vanished);
		$tokens = array_filter([
			'sync_new_token' => $newToken,
			'sync_changed_token' => $changedToken,
			'sync_vanished_token' => $vanishedToken,
		], static fn (?string $token): bool => $token !== null);
		if ($locks === [] || !$this->updateSyncLocks($mailbox, $locks, null, $tokens)) {
			$this->dropLostSyncLocks($mailbox, $locks);
		}

		// Only now, so that a failed update leaves the locks to be released by the caller
		$this->setSyncLocks($mailbox, $locks, null);
		if ($newToken !== null) {
			$mailbox->setSyncNewToken($newToken);
		}
		if ($changedToken !== null) {
			$mailbox->setSyncChangedToken($changedToken);
		}
		if ($vanishedToken !== null) {
			$mailbox->setSyncVanishedToken($vanishedToken);
		}
	}

	/**
	 * @return array<string, int|null> lock values by column
	 */
	private function getSyncLocks(Mailbox $mailbox, bool $new, bool $changed, bool $vanished): array {
		$locks = [];
		if ($new) {
			$locks['sync_new_lock'] = $mailbox->getSyncNewLock();
		}
		if ($changed) {
			$locks['sync_changed_lock'] = $mailbox->getSyncChangedLock();
		}
		if ($vanished) {
			$locks['sync_vanished_lock'] = $mailbox->getSyncVanishedLock();
		}
		return $locks;
	}

	/**
	 * @return array<string, int> lock values by column
	 */
	private function getHeldSyncLocks(Mailbox $mailbox, bool $new, bool $changed, bool $vanished): array {
		return array_filter(
			$this->getSyncLocks($mailbox, $new, $changed, $vanished),
			static fn (?int $lock): bool => $lock !== null,
		);
	}

	/**
	 * @param array<string, int|null> $locks
	 */
	private function setSyncLocks(Mailbox $mailbox, array $locks, ?int $value): void {
		if (array_key_exists('sync_new_lock', $locks)) {
			$mailbox->setSyncNewLock($value);
		}
		if (array_key_exists('sync_changed_lock', $locks)) {
			$mailbox->setSyncChangedLock($value);
		}
		if (array_key_exists('sync_vanished_lock', $locks)) {
			$mailbox->setSyncVanishedLock($value);
		}
	}

	/**
	 * Dropping lost locks keeps unlocking from releasing those of the other process
	 *
	 * @param array<string, int|null> $locks
	 *
	 * @throws MailboxLockedException
	 */
	private function dropLostSyncLocks(Mailbox $mailbox, array $locks): never {
		$this->setSyncLocks($mailbox, $locks, null);
		throw MailboxLockedException::from($mailbox);
	}

	/**
	 * @param array<string, int|null> $locks expected lock values by column
	 * @param array<string, string> $tokens tokens to save by column
	 *
	 * @return bool whether the locks still had the expected values
	 */
	private function updateSyncLocks(Mailbox $mailbox, array $locks, ?int $value, array $tokens = []): bool {
		$query = $this->db->getQueryBuilder();
		$query->update($this->getTableName())
			->where($query->expr()->eq('id', $query->createNamedParameter($mailbox->getId(), IQueryBuilder::PARAM_INT)));
		foreach ($locks as $column => $lock) {
			$query->set($column, $query->createNamedParameter($value, $value === null ? IQueryBuilder::PARAM_NULL : IQueryBuilder::PARAM_INT))
				->andWhere($this->eqOrNull($query, $column, $lock, IQueryBuilder::PARAM_INT));
		}
		foreach ($tokens as $column => $token) {
			$query->set($column, $query->createNamedParameter($token));
		}
		return $query->executeStatement() === 1;
	}

	/**
	 * @return string|IQueryFunction
	 */
	private function eqOrNull(IQueryBuilder $query, string $column, ?int $value, int $type) {
		if ($value === null) {
			return $query->expr()->isNull($column);
		}
		return $query->expr()->eq($column, $query->createNamedParameter($value, $type));
	}

	public function unlockFromNewSync(Mailbox $mailbox): void {
		$mailbox->setSyncNewLock(null);

		$this->update($mailbox);
	}

	public function unlockFromChangedSync(Mailbox $mailbox): void {
		$mailbox->setSyncChangedLock(null);

		$this->update($mailbox);
	}

	public function unlockFromVanishedSync(Mailbox $mailbox): void {
		$mailbox->setSyncVanishedLock(null);

		$this->update($mailbox);
	}

	/**
	 * @throws Exception
	 */
	public function unmarkContextChatImportScheduledByAccount(int $accountId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->update($this->getTableName())
			->set('context_chat_import_scheduled', $qb->createNamedParameter(false, IQueryBuilder::PARAM_BOOL))
			->where($qb->expr()->eq('account_id', $qb->createNamedParameter($accountId, IQueryBuilder::PARAM_INT), IQueryBuilder::PARAM_INT));
		$qb->executeStatement();
	}

	public function deleteOrphans(): void {
		$qb1 = $this->db->getQueryBuilder();
		$idsQuery = $qb1->select('m.id')
			->from($this->getTableName(), 'm')
			->leftJoin('m', 'mail_accounts', 'a', $qb1->expr()->eq('m.account_id', 'a.id'))
			->where($qb1->expr()->isNull('a.id'));
		$result = $idsQuery->executeQuery();
		$ids = array_map(static fn (array $row) => (int)$row['id'], $result->fetchAll());
		$result->closeCursor();

		$qb2 = $this->db->getQueryBuilder();
		$qb2->delete($this->getTableName())
			->where($qb2->expr()->in('id', $qb2->createParameter('ids'), IQueryBuilder::PARAM_INT_ARRAY));
		foreach (array_chunk($ids, 1000) as $chunk) {
			$query = $qb2->setParameter('ids', $chunk, IQueryBuilder::PARAM_INT_ARRAY);
			$query->executeStatement();
		}
	}

	/**
	 * Get all UIDS for mail_messages.flag_important = true
	 *
	 * @return int[]
	 */
	public function findFlaggedImportantUids(int $mailboxId) : array {
		$qb = $this->db->getQueryBuilder();
		$query = $qb->select('uid')
			->from('mail_messages')
			->where(
				$qb->expr()->eq('mailbox_id', $qb->createNamedParameter($mailboxId)),
				$qb->expr()->eq('flag_important', $qb->createNamedParameter(true, IQueryBuilder::PARAM_BOOL))
			);

		$cursor = $query->executeQuery();
		$uids = array_map(static fn (array $row) => (int)$row['uid'], $cursor->fetchAll());
		$cursor->closeCursor();

		return $uids;
	}
}
