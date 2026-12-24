<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Integration\Db;

use ChristophWurst\Nextcloud\Testing\DatabaseTransaction;
use ChristophWurst\Nextcloud\Testing\TestCase;
use OCA\Mail\Db\MessageTagChangeMapper;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IDBConnection;

final class MessageTagChangeMapperTest extends TestCase {
	use DatabaseTransaction;

	private int $timestamp = 1_000_000;

	private MessageTagChangeMapper $mapper;

	protected function setUp(): void {
		parent::setUp();

		$db = \OCP\Server::get(IDBConnection::class);
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturnCallback(fn (): int => $this->timestamp);
		$this->mapper = new MessageTagChangeMapper($db, $time);

		$db->getQueryBuilder()->delete($this->mapper->getTableName())->executeStatement();
	}

	public function testFindMessageIdsChangedSinceFindsEveryChangeOfTheUserSinceThen(): void {
		$this->mapper->logChange('user', '<before@example.com>');
		$this->timestamp++;
		$this->mapper->logChange('user', '<first@example.com>');
		$this->mapper->logChange('user', '<second@example.com>');
		$this->mapper->logChange('other-user', '<other@example.com>');

		$messageIds = $this->mapper->findMessageIdsChangedSince('user', $this->timestamp);

		sort($messageIds);
		self::assertSame(['<first@example.com>', '<second@example.com>'], $messageIds);
	}

	public function testDeleteExpiredKeepsTheChangesWithinTheRetention(): void {
		$this->mapper->logChange('user', '<expired@example.com>');
		$this->timestamp++;
		$this->mapper->logChange('user', '<kept@example.com>');
		$this->timestamp += MessageTagChangeMapper::RETENTION;

		$this->mapper->deleteExpired();

		self::assertSame(['<kept@example.com>'], $this->mapper->findMessageIdsChangedSince('user', 0));
	}
}
