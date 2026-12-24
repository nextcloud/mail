<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2025 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\Db;

use ChristophWurst\Nextcloud\Testing\TestCase;
use OCA\Mail\Db\Mailbox;

final class MailboxTest extends TestCase {
	private Mailbox $mailbox;

	protected function setUp(): void {
		parent::setUp();

		$this->mailbox = new Mailbox();
	}

	public static function provideCacheBusterData(): \Iterator {
		yield ['new', 'changed', 'vanished', null, 'bbddae86e09069fc10c9f2ac401363b4'];
		yield [null, null, null, null, 'dca1f7641c34734a8cd1c7b1c45abf73'];
		yield [null, null, null, 'state', '3cc6800869b5dcd6495d309a4bd16273'];
	}

	/** @dataProvider provideCacheBusterData */
	public function testGetCacheBuster(
		?string $syncNewToken,
		?string $syncChangedToken,
		?string $syncVanishedToken,
		?string $state,
		string $expectedCacheBuster,
	): void {
		$this->mailbox->setId(100);
		$this->mailbox->setSyncNewToken($syncNewToken);
		$this->mailbox->setSyncChangedToken($syncChangedToken);
		$this->mailbox->setSyncVanishedToken($syncVanishedToken);
		$this->mailbox->setState($state);

		$this->assertEquals($expectedCacheBuster, $this->mailbox->getCacheBuster());
	}

	/** @dataProvider provideCacheBusterData */
	public function testJsonSerializeCacheBuster(
		?string $syncNewToken,
		?string $syncChangedToken,
		?string $syncVanishedToken,
		?string $state,
		string $expectedCacheBuster,
	): void {
		$this->mailbox->setId(100);
		$this->mailbox->setSyncNewToken($syncNewToken);
		$this->mailbox->setSyncChangedToken($syncChangedToken);
		$this->mailbox->setSyncVanishedToken($syncVanishedToken);
		$this->mailbox->setState($state);
		$this->mailbox->setName('INBOX');

		$json = $this->mailbox->jsonSerialize();
		$this->assertArrayHasKey('cacheBuster', $json);
		$this->assertEquals($expectedCacheBuster, $json['cacheBuster']);
	}

	public function testGetInitialSyncToken(): void {
		$this->assertNull($this->mailbox->getInitialSyncToken());

		$this->mailbox->setSyncChangedToken('token');
		$this->mailbox->setSyncVanishedToken('token');
		$this->assertSame('token', $this->mailbox->getInitialSyncToken());

		$this->mailbox->setSyncNewToken('token');
		$this->assertNull($this->mailbox->getInitialSyncToken());
	}

	public static function provideCachedData(): \Iterator {
		yield ['new', 'changed', 'vanished', null, true];
		yield [null, null, null, 'state', true];
		yield ['new', null, 'vanished', null, false];
		yield [null, null, null, null, false];
	}

	/** @dataProvider provideCachedData */
	public function testIsCached(
		?string $syncNewToken,
		?string $syncChangedToken,
		?string $syncVanishedToken,
		?string $state,
		bool $expected,
	): void {
		$this->mailbox->setSyncNewToken($syncNewToken);
		$this->mailbox->setSyncChangedToken($syncChangedToken);
		$this->mailbox->setSyncVanishedToken($syncVanishedToken);
		$this->mailbox->setState($state);

		$this->assertSame($expected, $this->mailbox->isCached());
	}

	public function testIsCachedWithoutSyncTokensForNonSelectableMailbox(): void {
		$this->mailbox->setSelectable(false);

		$this->assertTrue($this->mailbox->isCached());
	}

	public function testHasLocksIgnoresExpiredLock(): void {
		$this->mailbox->setSyncNewLock(1000);

		$this->assertFalse($this->mailbox->hasLocks(1000 + Mailbox::LOCK_TIMEOUT + 1));
	}

	public function testHasLocksRespectsFreshLock(): void {
		$this->mailbox->setSyncNewLock(1000);

		$this->assertTrue($this->mailbox->hasLocks(1000 + Mailbox::LOCK_TIMEOUT - 1));
	}
}
