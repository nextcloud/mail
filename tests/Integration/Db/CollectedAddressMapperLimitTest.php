<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Integration\Db;

use ChristophWurst\Nextcloud\Testing\DatabaseTransaction;
use ChristophWurst\Nextcloud\Testing\TestCase;
use OCA\Mail\Db\CollectedAddress;
use OCA\Mail\Db\CollectedAddressMapper;
use OCP\IDBConnection;

/**
 * @group DB
 */
final class CollectedAddressMapperLimitTest extends TestCase {
	use DatabaseTransaction;

	private const USER_ID = 'testuser';

	private CollectedAddressMapper $mapper;

	protected function setUp(): void {
		parent::setUp();

		$db = \OCP\Server::get(IDBConnection::class);
		$this->mapper = new CollectedAddressMapper($db);

		$qb = $db->getQueryBuilder();
		$qb->delete($this->mapper->getTableName());
		$qb->executeStatement();
	}

	public function testFindMatchingIsLimitedAndStable(): void {
		$otherUserAddress = new CollectedAddress();
		$otherUserAddress->setEmail('00user@example.com');
		$otherUserAddress->setDisplayName('Example Other User');
		$otherUserAddress->setUserId('otheruser');
		$this->mapper->insert($otherUserAddress);

		for ($i = 25; $i >= 1; $i--) {
			$address = new CollectedAddress();
			$address->setEmail(str_pad((string)$i, 2, '0', STR_PAD_LEFT) . 'user@example.com');
			$address->setDisplayName('Example User ' . $i);
			$address->setUserId(self::USER_ID);
			$this->mapper->insert($address);
		}

		$matches = $this->mapper->findMatching(self::USER_ID, 'example.com');

		$expected = array_map(
			static fn (int $i) => str_pad((string)$i, 2, '0', STR_PAD_LEFT) . 'user@example.com',
			range(1, 20),
		);
		$this->assertSame(
			$expected,
			array_map(static fn (CollectedAddress $address) => $address->getEmail(), $matches),
		);
	}

	public function testFindMatchingIncludesDisplayNameOnlyMatch(): void {
		$address = new CollectedAddress();
		$address->setEmail('unrelated@example.net');
		$address->setDisplayName('Needle Person');
		$address->setUserId(self::USER_ID);
		$this->mapper->insert($address);

		$matches = $this->mapper->findMatching(self::USER_ID, 'needle');

		$this->assertSame(
			['unrelated@example.net'],
			array_map(static fn (CollectedAddress $address) => $address->getEmail(), $matches),
		);
	}
}
