<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2019 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Integration\Db;

use ChristophWurst\Nextcloud\Testing\DatabaseTransaction;
use ChristophWurst\Nextcloud\Testing\TestCase;
use OCA\Mail\Account;
use OCA\Mail\Db\Mailbox;
use OCA\Mail\Db\MailboxMapper;
use OCA\Mail\Exception\MailboxLockedException;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\DB\Exception;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;

final class MailboxMapperTest extends TestCase {
	use DatabaseTransaction;

	/** @var IDBConnection */
	private $db;

	/** @var MailboxMapper */
	private $mapper;

	private ITimeFactory&MockObject $timeFactory;

	private int $now = 1000;

	protected function setUp(): void {
		parent::setUp();

		$this->db = \OCP\Server::get(\OCP\IDBConnection::class);
		$this->timeFactory = $this->createMock(ITimeFactory::class);
		$this->timeFactory->method('getTime')->willReturnCallback(fn (): int => $this->now);
		$this->mapper = new MailboxMapper(
			$this->db,
			$this->timeFactory
		);

		$qb = $this->db->getQueryBuilder();

		$delete = $qb->delete($this->mapper->getTableName());
		$delete->executeStatement();
	}

	public function testFindAllNoData(): void {
		$account = $this->createMock(Account::class);
		$account->method('getId')->willReturn(13);

		$result = $this->mapper->findAll($account);

		$this->assertEmpty($result);
	}

	public function testFindAll(): void {
		$account = $this->createMock(Account::class);
		$account->method('getId')->willReturn(13);
		foreach (range(1, 10) as $i) {
			$qb = $this->db->getQueryBuilder();
			$insert = $qb->insert($this->mapper->getTableName())
				->values([
					'name' => $qb->createNamedParameter("folder$i"),
					'account_id' => $qb->createNamedParameter($i <= 5 ? 13 : 14, IQueryBuilder::PARAM_INT),
					'sync_new_token' => $qb->createNamedParameter('VTEsVjE0Mjg1OTkxNDk='),
					'sync_changed_token' => $qb->createNamedParameter('VTEsVjE0Mjg1OTkxNDk='),
					'sync_vanished_token' => $qb->createNamedParameter('VTEsVjE0Mjg1OTkxNDk='),
					'delimiter' => $qb->createNamedParameter('.'),
					'messages' => $qb->createNamedParameter($i * 100, IQueryBuilder::PARAM_INT),
					'unseen' => $qb->createNamedParameter($i, IQueryBuilder::PARAM_INT),
					'selectable' => $qb->createNamedParameter(true, IQueryBuilder::PARAM_BOOL),
					'name_hash' => $qb->createNamedParameter(md5("folder$i")),
				]);
			$insert->executeStatement();
		}

		$result = $this->mapper->findAll($account);

		$this->assertCount(5, $result);
	}

	public function testCountByAccountNoData(): void {
		$account = $this->createMock(Account::class);
		$account->method('getId')->willReturn(13);

		$count = $this->mapper->countByAccount($account);

		$this->assertSame(0, $count);
	}

	public function testCountByAccountOnlyCountsItsOwnAccount(): void {
		$account = $this->createMock(Account::class);
		$account->method('getId')->willReturn(13);
		foreach (range(1, 10) as $i) {
			$qb = $this->db->getQueryBuilder();
			$insert = $qb->insert($this->mapper->getTableName())
				->values([
					'name' => $qb->createNamedParameter("folder$i"),
					'account_id' => $qb->createNamedParameter($i <= 5 ? 13 : 14, IQueryBuilder::PARAM_INT),
					'delimiter' => $qb->createNamedParameter('.'),
					'messages' => $qb->createNamedParameter(0, IQueryBuilder::PARAM_INT),
					'unseen' => $qb->createNamedParameter(0, IQueryBuilder::PARAM_INT),
					'selectable' => $qb->createNamedParameter(true, IQueryBuilder::PARAM_BOOL),
					'name_hash' => $qb->createNamedParameter(md5("folder$i")),
				]);
			$insert->executeStatement();
		}

		$count = $this->mapper->countByAccount($account);

		$this->assertSame(5, $count);
	}

	public function testNoInboxFound(): void {
		/** @var Account|MockObject $account */
		$account = $this->createMock(Account::class);
		$account->method('getId')->willReturn(13);
		$this->expectException(DoesNotExistException::class);

		$this->mapper->find($account, 'INBOX');
	}

	public function testFindInbox(): void {
		/** @var Account|MockObject $account */
		$account = $this->createMock(Account::class);
		$account->method('getId')->willReturn(13);
		$qb = $this->db->getQueryBuilder();
		$insert = $qb->insert($this->mapper->getTableName())
			->values([
				'name' => $qb->createNamedParameter('INBOX'),
				'account_id' => $qb->createNamedParameter(13, IQueryBuilder::PARAM_INT),
				'sync_new_token' => $qb->createNamedParameter('VTEsVjE0Mjg1OTkxNDk='),
				'sync_changed_token' => $qb->createNamedParameter('VTEsVjE0Mjg1OTkxNDk='),
				'sync_vanished_token' => $qb->createNamedParameter('VTEsVjE0Mjg1OTkxNDk='),
				'delimiter' => $qb->createNamedParameter('.'),
				'messages' => $qb->createNamedParameter(0, IQueryBuilder::PARAM_INT),
				'unseen' => $qb->createNamedParameter(0, IQueryBuilder::PARAM_INT),
				'selectable' => $qb->createNamedParameter(true, IQueryBuilder::PARAM_BOOL),
				'name_hash' => $qb->createNamedParameter(md5('INBOX')),
			]);
		$insert->executeStatement();

		$result = $this->mapper->find($account, 'INBOX');

		$this->assertSame('INBOX', $result->getName());
	}

	public function testMailboxesWithTrailingSpace(): void {
		/** @var Account|MockObject $account */
		$account = $this->createMock(Account::class);
		$account->method('getId')->willReturn(13);

		$qb = $this->db->getQueryBuilder();
		$insert = $qb->insert($this->mapper->getTableName())
			->values([
				'name' => $qb->createNamedParameter('Test'),
				'account_id' => $qb->createNamedParameter(13, IQueryBuilder::PARAM_INT),
				'sync_new_token' => $qb->createNamedParameter('VTEsVjE0Mjg1OTkxNDk='),
				'sync_changed_token' => $qb->createNamedParameter('VTEsVjE0Mjg1OTkxNDk='),
				'sync_vanished_token' => $qb->createNamedParameter('VTEsVjE0Mjg1OTkxNDk='),
				'delimiter' => $qb->createNamedParameter('.'),
				'messages' => $qb->createNamedParameter(0, IQueryBuilder::PARAM_INT),
				'unseen' => $qb->createNamedParameter(0, IQueryBuilder::PARAM_INT),
				'selectable' => $qb->createNamedParameter(true, IQueryBuilder::PARAM_BOOL),
				'name_hash' => $qb->createNamedParameter(md5('Test')),
			]);
		$insert->executeStatement();

		$qb = $this->db->getQueryBuilder();
		$insert = $qb->insert($this->mapper->getTableName())
			->values([
				'name' => $qb->createNamedParameter('Test '),
				'account_id' => $qb->createNamedParameter(13, IQueryBuilder::PARAM_INT),
				'sync_new_token' => $qb->createNamedParameter('VTEsVjE0Mjg1OTkxNDk='),
				'sync_changed_token' => $qb->createNamedParameter('VTEsVjE0Mjg1OTkxNDk='),
				'sync_vanished_token' => $qb->createNamedParameter('VTEsVjE0Mjg1OTkxNDk='),
				'delimiter' => $qb->createNamedParameter('.'),
				'messages' => $qb->createNamedParameter(0, IQueryBuilder::PARAM_INT),
				'unseen' => $qb->createNamedParameter(0, IQueryBuilder::PARAM_INT),
				'selectable' => $qb->createNamedParameter(true, IQueryBuilder::PARAM_BOOL),
				'name_hash' => $qb->createNamedParameter(md5('Test ')),
			]);
		$insert->executeStatement();

		$resultA = $this->mapper->find($account, 'Test');
		$this->assertSame('Test', $resultA->getName());

		$resultB = $this->mapper->find($account, 'Test ');
		$this->assertSame('Test ', $resultB->getName());
	}

	public function testMarkContextChatImportScheduledMarksASyncedMailbox(): void {
		$mailbox = $this->insertSyncedMailbox();

		$marked = $this->mapper->markContextChatImportScheduled($mailbox->getId());

		$this->assertTrue($marked);
		$this->assertTrue($this->mapper->findById($mailbox->getId())->getContextChatImportScheduled());
	}

	public function testMarkContextChatImportScheduledMarksASyncedJmapMailbox(): void {
		$mailbox = $this->insertMailbox();
		$mailbox->setState('state-1');
		$this->mapper->update($mailbox);

		$marked = $this->mapper->markContextChatImportScheduled($mailbox->getId());

		$this->assertTrue($marked);
		$this->assertTrue($this->mapper->findById($mailbox->getId())->getContextChatImportScheduled());
	}

	public function testMarkContextChatImportScheduledSkipsAMarkedMailbox(): void {
		$mailbox = $this->insertSyncedMailbox();
		$mailbox->setContextChatImportScheduled(true);
		$this->mapper->update($mailbox);

		$marked = $this->mapper->markContextChatImportScheduled($mailbox->getId());

		$this->assertFalse($marked);
	}

	public function testMarkContextChatImportScheduledSkipsAMailboxWhoseCacheWasReset(): void {
		$mailbox = $this->insertSyncedMailbox();
		$mailbox->setSyncNewToken(null);
		$this->mapper->update($mailbox);

		$marked = $this->mapper->markContextChatImportScheduled($mailbox->getId());

		$this->assertFalse($marked);
		$this->assertFalse($this->mapper->findById($mailbox->getId())->getContextChatImportScheduled());
	}

	public function testUnmarkContextChatImportScheduledClearsTheMark(): void {
		$mailbox = $this->insertSyncedMailbox();
		$this->mapper->markContextChatImportScheduled($mailbox->getId());

		$this->mapper->unmarkContextChatImportScheduled($mailbox->getId());

		$this->assertFalse($this->mapper->findById($mailbox->getId())->getContextChatImportScheduled());
	}

	public function testLockForSyncTakesTheRequestedLocks(): void {
		$mailbox = $this->insertMailbox();

		$this->mapper->lockForSync($mailbox, new: true, changed: false, vanished: true);

		$stored = $this->mapper->findById($mailbox->getId());
		$this->assertSame([$this->now, null, $this->now], $this->getLocks($stored));
		$this->assertSame([$this->now, null, $this->now], $this->getLocks($mailbox));
	}

	public function testLockForSyncTakesOverExpiredLocks(): void {
		$mailbox = $this->insertMailbox();
		$this->mapper->lockForChangeSync($mailbox);
		$mailbox = $this->mapper->findById($mailbox->getId());
		$this->now += Mailbox::LOCK_TIMEOUT;

		$this->mapper->lockForSync($mailbox, new: true, changed: true, vanished: true);

		$this->assertSame([$this->now, $this->now, $this->now], $this->getLocks($this->mapper->findById($mailbox->getId())));
	}

	public function testLockForSyncTakesNoLockWhenOneIsActive(): void {
		$mailbox = $this->insertMailbox();
		$this->mapper->lockForVanishedSync($mailbox);
		$mailbox = $this->mapper->findById($mailbox->getId());

		try {
			$this->mapper->lockForSync($mailbox, new: true, changed: true, vanished: true);
			$this->fail('Expected a MailboxLockedException');
		} catch (MailboxLockedException) {
		}

		$this->assertSame([null, null, $this->now], $this->getLocks($this->mapper->findById($mailbox->getId())));
	}

	public function testLockForSyncTakesNoLockWhenAnotherProcessWasFaster(): void {
		$mailbox = $this->insertMailbox();
		$loadedBefore = $this->mapper->findById($mailbox->getId());
		$this->mapper->lockForVanishedSync($mailbox);

		try {
			$this->mapper->lockForSync($loadedBefore, new: true, changed: true, vanished: true);
			$this->fail('Expected a MailboxLockedException');
		} catch (MailboxLockedException) {
		}

		$this->assertSame([null, null, null], $this->getLocks($loadedBefore));
		$this->assertSame([null, null, $this->now], $this->getLocks($this->mapper->findById($mailbox->getId())));
	}

	public function testFinishSyncSavesTheTokensAndReleasesTheLocks(): void {
		$mailbox = $this->insertSyncedMailbox();
		$tokens = $this->getTokens($mailbox);
		$this->mapper->lockForSync($mailbox, new: true, changed: true, vanished: true);

		$this->mapper->finishSync($mailbox, new: true, changed: true, vanished: true, newToken: 'new2');

		foreach ([$mailbox, $this->mapper->findById($mailbox->getId())] as $finished) {
			$this->assertSame([null, null, null], $this->getLocks($finished));
			$this->assertSame(['new2', $tokens[1], $tokens[2]], $this->getTokens($finished));
		}
	}

	public function testFinishSyncLeavesLocksItWasNotGiven(): void {
		$mailbox = $this->insertSyncedMailbox();
		$this->mapper->lockForSync($mailbox, new: true, changed: false, vanished: true);

		$this->mapper->finishSync($mailbox, new: true, changed: false, vanished: false, newToken: 'new2');

		$this->assertSame([null, null, $this->now], $this->getLocks($this->mapper->findById($mailbox->getId())));
	}

	public function testFinishSyncLeavesTheMailboxToTheProcessThatTookItOver(): void {
		$mailbox = $this->insertSyncedMailbox();
		$tokens = $this->getTokens($mailbox);
		$this->mapper->lockForSync($mailbox, new: true, changed: true, vanished: true);
		$this->now += Mailbox::LOCK_TIMEOUT + 1;
		$this->mapper->lockForVanishedSync($this->mapper->findById($mailbox->getId()));
		$storedLocks = $this->getLocks($this->mapper->findById($mailbox->getId()));

		try {
			$this->mapper->finishSync($mailbox, new: true, changed: true, vanished: true, newToken: 'new2', changedToken: 'changed2', vanishedToken: 'vanished2');
			$this->fail('Expected a MailboxLockedException');
		} catch (MailboxLockedException) {
		}

		$stored = $this->mapper->findById($mailbox->getId());
		$this->assertSame([null, null, null], $this->getLocks($mailbox));
		$this->assertSame($storedLocks, $this->getLocks($stored));
		$this->assertSame($tokens, $this->getTokens($stored));
		$this->assertSame($tokens, $this->getTokens($mailbox));
	}

	public function testFinishSyncKeepsTheLocksWhenTheDatabaseFails(): void {
		$mailbox = $this->insertSyncedMailbox();
		$tokens = $this->getTokens($mailbox);
		$this->mapper->lockForSync($mailbox, new: true, changed: true, vanished: true);
		$failingDb = $this->createStub(IDBConnection::class);
		$failingDb->method('getQueryBuilder')->willThrowException(new Exception('deadlock'));

		try {
			(new MailboxMapper($failingDb, $this->timeFactory))->finishSync($mailbox, new: true, changed: true, vanished: true, newToken: 'new2');
			$this->fail('Expected an Exception');
		} catch (Exception) {
		}

		$this->assertSame([$this->now, $this->now, $this->now], $this->getLocks($mailbox));
		$this->assertSame($tokens, $this->getTokens($mailbox));
	}

	public function testRefreshSyncLocksKeepsTheLocksPastTheTimeout(): void {
		$mailbox = $this->insertMailbox();
		$this->mapper->lockForNewSync($mailbox);
		$this->mapper->lockForChangeSync($mailbox);
		$this->now += Mailbox::LOCK_TIMEOUT;

		$this->mapper->refreshSyncLocks($mailbox, new: true, changed: true, vanished: false);

		$stored = $this->mapper->findById($mailbox->getId());
		$this->assertSame([$this->now, $this->now, null], [$stored->getSyncNewLock(), $stored->getSyncChangedLock(), $stored->getSyncVanishedLock()]);
		$this->assertSame([$this->now, $this->now, null], [$mailbox->getSyncNewLock(), $mailbox->getSyncChangedLock(), $mailbox->getSyncVanishedLock()]);
	}

	public function testRefreshSyncLocksInTheSecondOfLocking(): void {
		$mailbox = $this->insertMailbox();
		$this->mapper->lockForNewSync($mailbox);

		$this->mapper->refreshSyncLocks($mailbox, new: true, changed: false, vanished: false);

		$this->assertSame($this->now, $this->mapper->findById($mailbox->getId())->getSyncNewLock());
	}

	public function testRefreshSyncLocksThrowsAndLeavesTheLocksOfAnotherProcess(): void {
		$mailbox = $this->insertMailbox();
		$this->mapper->lockForNewSync($mailbox);
		$this->now += Mailbox::LOCK_TIMEOUT + 1;
		$this->mapper->lockForNewSync($this->mapper->findById($mailbox->getId()));
		$takenOverAt = $this->now;
		$this->now++;

		try {
			$this->mapper->refreshSyncLocks($mailbox, new: true, changed: false, vanished: false);
			$this->fail('Expected a MailboxLockedException');
		} catch (MailboxLockedException) {
		}

		$this->assertNull($mailbox->getSyncNewLock());
		$this->assertSame($takenOverAt, $this->mapper->findById($mailbox->getId())->getSyncNewLock());
	}

	public function testRefreshSyncLocksLeavesLocksItWasNotGiven(): void {
		$mailbox = $this->insertMailbox();
		$this->mapper->lockForVanishedSync($mailbox);
		$staleLock = $this->now;
		$this->now += Mailbox::LOCK_TIMEOUT + 1;
		$mailbox = $this->mapper->findById($mailbox->getId());
		$this->mapper->lockForChangeSync($mailbox);

		$this->mapper->refreshSyncLocks($mailbox, new: false, changed: true, vanished: false);

		$stored = $this->mapper->findById($mailbox->getId());
		$this->assertSame([null, $this->now, $staleLock], [$stored->getSyncNewLock(), $stored->getSyncChangedLock(), $stored->getSyncVanishedLock()]);
	}

	public function testRefreshSyncLocksWithoutLocks(): void {
		$mailbox = $this->insertMailbox();

		$this->mapper->refreshSyncLocks($mailbox, new: true, changed: true, vanished: true);

		$this->assertNull($this->mapper->findById($mailbox->getId())->getSyncNewLock());
	}

	public function testClearContextChatImportScheduledOnlyClearsTheMailboxesOfTheAccount(): void {
		$inbox = $this->insertMailbox();
		$inbox->setContextChatImportScheduled(true);
		$this->mapper->update($inbox);
		$otherAccountsInbox = $this->insertMailbox(14);
		$otherAccountsInbox->setContextChatImportScheduled(true);
		$this->mapper->update($otherAccountsInbox);

		$this->mapper->unmarkContextChatImportScheduledByAccount(13);

		$this->assertFalse($this->mapper->findById($inbox->getId())->getContextChatImportScheduled());
		$this->assertTrue($this->mapper->findById($otherAccountsInbox->getId())->getContextChatImportScheduled());
	}

	private function insertMailbox(int $accountId = 13): Mailbox {
		$mailbox = new Mailbox();
		$mailbox->setName('INBOX');
		$mailbox->setNameHash(md5('INBOX'));
		$mailbox->setAccountId($accountId);
		$mailbox->setDelimiter('.');
		$mailbox->setMessages(0);
		$mailbox->setUnseen(0);
		$mailbox->setSelectable(true);
		return $this->mapper->insert($mailbox);
	}

	private function insertSyncedMailbox(): Mailbox {
		$mailbox = $this->insertMailbox();
		$mailbox->setSyncNewToken('VTEsVjE0Mjg1OTkxNDk=');
		$mailbox->setSyncChangedToken('VTEsVjE0Mjg1OTkxNDk=');
		$mailbox->setSyncVanishedToken('VTEsVjE0Mjg1OTkxNDk=');
		return $this->mapper->update($mailbox);
	}

	/**
	 * @return list<int|null>
	 */
	private function getLocks(Mailbox $mailbox): array {
		return [$mailbox->getSyncNewLock(), $mailbox->getSyncChangedLock(), $mailbox->getSyncVanishedLock()];
	}

	/**
	 * @return list<string|null>
	 */
	private function getTokens(Mailbox $mailbox): array {
		return [$mailbox->getSyncNewToken(), $mailbox->getSyncChangedToken(), $mailbox->getSyncVanishedToken()];
	}
}
