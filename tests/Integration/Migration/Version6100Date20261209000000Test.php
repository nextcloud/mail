<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Integration\Migration;

use ChristophWurst\Nextcloud\Testing\DatabaseTransaction;
use ChristophWurst\Nextcloud\Testing\TestCase;
use OC\DB\Connection;
use OC\DB\SchemaWrapper;
use OCA\Mail\Migration\Version6100Date20261209000000;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\DB\ISchemaWrapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use OCP\Server;

/**
 * @group DB
 */
final class Version6100Date20261209000000Test extends TestCase {
	use DatabaseTransaction;

	private const TIMESTAMP = 1234567890;

	private IDBConnection $db;
	private ISchemaWrapper $schema;
	private Version6100Date20261209000000 $migration;

	protected function setUp(): void {
		parent::setUp();

		$this->db = Server::get(IDBConnection::class);
		$this->schema = new SchemaWrapper(Server::get(Connection::class));

		$timeFactory = $this->createMock(ITimeFactory::class);
		$timeFactory->method('getTime')->willReturn(self::TIMESTAMP);

		$this->migration = new Version6100Date20261209000000($this->db, $timeFactory);
	}

	public function testCopiesUnprocessedInvitations(): void {
		$messageId = $this->insertMessage(true, false, false);

		$this->migrate();

		$row = $this->findImipRow($messageId);
		$this->assertNotNull($row);
		$this->assertFalse((bool)$row['error']);
		$this->assertNull($row['processed_at']);
	}

	public function testIgnoresProcessedInvitations(): void {
		$messageId = $this->insertMessage(true, true, false);

		$this->migrate();

		$this->assertNull($this->findImipRow($messageId));
	}

	public function testIgnoresErroredInvitations(): void {
		$messageId = $this->insertMessage(true, false, true);

		$this->migrate();

		$this->assertNull($this->findImipRow($messageId));
	}

	public function testIgnoresJunkInvitations(): void {
		$messageId = $this->insertMessage(true, false, false, self::TIMESTAMP, true);

		$this->migrate();

		$this->assertNull($this->findImipRow($messageId));
	}

	public function testIgnoresOldInvitations(): void {
		$messageId = $this->insertMessage(true, false, false, self::TIMESTAMP - 60 * 60 * 24 * 15);

		$this->migrate();

		$this->assertNull($this->findImipRow($messageId));
	}

	public function testIgnoresNonInvitations(): void {
		$messageId = $this->insertMessage(false, false, false);

		$this->migrate();

		$this->assertNull($this->findImipRow($messageId));
	}

	public function testIsRerunnable(): void {
		$messageId = $this->insertMessage(true, false, false);

		$this->migrate();
		$this->migrate();

		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('*'))
			->from('mail_messages_imip')
			->where($qb->expr()->eq('id', $qb->createNamedParameter($messageId, IQueryBuilder::PARAM_INT)));

		$result = $qb->executeQuery();
		$this->assertSame(1, (int)$result->fetchOne());
		$result->closeCursor();
	}

	private function migrate(): void {
		$this->migration->postSchemaChange(
			$this->createMock(IOutput::class),
			fn (): ISchemaWrapper => $this->schema,
			[],
		);
	}

	private function insertMessage(bool $imipMessage, bool $imipProcessed, bool $imipError, int $sentAt = self::TIMESTAMP, bool $junk = false): int {
		$qb = $this->db->getQueryBuilder();
		$qb->insert('mail_messages')
			->values([
				'uid' => $qb->createNamedParameter($this->nextUid(), IQueryBuilder::PARAM_INT),
				'message_id' => $qb->createNamedParameter('<' . uniqid('', true) . '@example.com>'),
				'mailbox_id' => $qb->createNamedParameter(1, IQueryBuilder::PARAM_INT),
				'subject' => $qb->createNamedParameter('TEST'),
				'sent_at' => $qb->createNamedParameter($sentAt, IQueryBuilder::PARAM_INT),
				'in_reply_to' => $qb->createNamedParameter('<>'),
				'flag_junk' => $qb->createNamedParameter($junk, IQueryBuilder::PARAM_BOOL),
				'imip_message' => $qb->createNamedParameter($imipMessage, IQueryBuilder::PARAM_BOOL),
				'imip_processed' => $qb->createNamedParameter($imipProcessed, IQueryBuilder::PARAM_BOOL),
				'imip_error' => $qb->createNamedParameter($imipError, IQueryBuilder::PARAM_BOOL),
			]);
		$qb->executeStatement();

		return $qb->getLastInsertId();
	}

	private function nextUid(): int {
		static $uid = 900000;
		return ++$uid;
	}

	private function findImipRow(int $id): ?array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from('mail_messages_imip')
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));

		$result = $qb->executeQuery();
		$row = $result->fetch();
		$result->closeCursor();

		return $row === false ? null : $row;
	}
}
