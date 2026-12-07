<?php

declare(strict_types=1);

/*
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\Db;

use ChristophWurst\Nextcloud\Testing\TestCase;
use OCA\Mail\Account;
use OCA\Mail\Db\Message;
use OCA\Mail\Db\MessageMapper;
use OCA\Mail\Db\MessageTagChangeMapper;
use OCA\Mail\Db\TagMapper;
use OCA\Mail\Support\PerformanceLogger;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\DB\Exception;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;

final class MessageMapperTest extends TestCase {
	private IDBConnection&MockObject $db;
	private Account&MockObject $account;
	private Message $message;
	private MessageMapper $mapper;

	protected function setUp(): void {
		parent::setUp();

		$this->db = $this->createMock(IDBConnection::class);
		$this->account = $this->createMock(Account::class);
		$this->message = new Message();
		$this->message->setMailboxId(1);
		$this->message->setUid(1);
		$this->mapper = new MessageMapper(
			$this->db,
			$this->createMock(ITimeFactory::class),
			$this->createMock(TagMapper::class),
			$this->createMock(PerformanceLogger::class),
			$this->createMock(MessageTagChangeMapper::class),
		);
	}

	public function testUpdateBulkWithoutMessagesOpensNoTransaction(): void {
		$this->db->expects(self::never())
			->method('beginTransaction');

		$result = $this->mapper->updateBulk($this->account, true);

		self::assertSame([], $result);
	}

	public function testUpdateBulkWritesInsideTheTransactionAndCommits(): void {
		$transactionOpen = false;
		$this->db->expects(self::once())
			->method('beginTransaction')
			->willReturnCallback(function () use (&$transactionOpen): void {
				$transactionOpen = true;
			});
		$this->db->expects(self::once())
			->method('commit')
			->willReturnCallback(function () use (&$transactionOpen): void {
				$transactionOpen = false;
			});
		$this->db->expects(self::never())
			->method('rollBack');
		$this->mockQueryBuilder()
			->expects(self::atLeastOnce())
			->method('executeStatement')
			->willReturnCallback(function () use (&$transactionOpen): int {
				self::assertTrue($transactionOpen);
				return 1;
			});

		$result = $this->mapper->updateBulk($this->account, false, $this->message);

		self::assertSame([$this->message], $result);
	}

	public function testUpdateBulkRollsBackWhenAnUpdateFails(): void {
		$this->mockQueryBuilder()
			->method('executeStatement')
			->willThrowException(new Exception('deadlock'));
		$this->db->expects(self::once())
			->method('beginTransaction');
		$this->db->expects(self::once())
			->method('rollBack');
		$this->db->expects(self::never())
			->method('commit');
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('deadlock');

		$this->mapper->updateBulk($this->account, false, $this->message);
	}

	private function mockQueryBuilder(): IQueryBuilder&MockObject {
		$queryBuilder = $this->createMock(IQueryBuilder::class);
		$queryBuilder->method('update')->willReturnSelf();
		$queryBuilder->method('set')->willReturnSelf();
		$queryBuilder->method('where')->willReturnSelf();
		$queryBuilder->method('setParameter')->willReturnSelf();
		$queryBuilder->method('createParameter')->willReturn(':uids');
		$queryBuilder->method('createNamedParameter')->willReturn(':value');
		$queryBuilder->method('expr')->willReturn($this->createMock(IExpressionBuilder::class));
		$this->db->method('getQueryBuilder')
			->willReturn($queryBuilder);
		return $queryBuilder;
	}
}
