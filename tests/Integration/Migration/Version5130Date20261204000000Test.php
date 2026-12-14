<?php

declare(strict_types=1);

/*
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Integration\Migration;

use ChristophWurst\Nextcloud\Testing\TestCase;
use OC\DB\Connection;
use OC\DB\SchemaWrapper;
use OCA\Mail\Migration\Version5130Date20261204000000;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Server;

/**
 * @group DB
 */
final class Version5130Date20261204000000Test extends TestCase {
	private const COLUMNS = ['inbound_user', 'outbound_user', 'sieve_user'];

	private ISchemaWrapper $schema;
	private Version5130Date20261204000000 $migration;

	protected function setUp(): void {
		parent::setUp();

		$this->schema = new SchemaWrapper(Server::get(Connection::class));
		$this->migration = new Version5130Date20261204000000();
	}

	public function testWidensNarrowLoginColumns(): void {
		$this->setLengths(['inbound_user' => 64, 'outbound_user' => 64, 'sieve_user' => 64]);

		$this->migrate();

		$this->assertLengths(['inbound_user' => 255, 'outbound_user' => 255, 'sieve_user' => 255]);
	}

	public function testKeepsWiderLoginColumns(): void {
		$this->setLengths(['inbound_user' => 300, 'outbound_user' => 64, 'sieve_user' => 64]);

		$this->migrate();

		$this->assertLengths(['inbound_user' => 300, 'outbound_user' => 255, 'sieve_user' => 255]);
	}

	public function testKeepsColumnsAlreadyAtTarget(): void {
		$this->setLengths(['inbound_user' => 255, 'outbound_user' => 255, 'sieve_user' => 255]);

		$result = $this->migrate();

		$this->assertSame($this->schema, $result);
		$this->assertLengths(['inbound_user' => 255, 'outbound_user' => 255, 'sieve_user' => 255]);
	}

	public function testIsRerunnable(): void {
		$this->setLengths(['inbound_user' => 64, 'outbound_user' => 64, 'sieve_user' => 64]);

		$this->migrate();
		$this->migrate();

		$this->assertLengths(['inbound_user' => 255, 'outbound_user' => 255, 'sieve_user' => 255]);
	}

	private function migrate(): ?ISchemaWrapper {
		return $this->migration->changeSchema(
			$this->createMock(IOutput::class),
			fn (): ISchemaWrapper => $this->schema,
			[],
		);
	}

	/**
	 * @param array<string, int> $lengths
	 */
	private function setLengths(array $lengths): void {
		$table = $this->schema->getTable('mail_accounts');
		foreach ($lengths as $name => $length) {
			$table->getColumn($name)->setLength($length);
		}
	}

	/**
	 * @param array<string, int> $expected
	 */
	private function assertLengths(array $expected): void {
		$table = $this->schema->getTable('mail_accounts');
		foreach (self::COLUMNS as $name) {
			$this->assertSame($expected[$name], $table->getColumn($name)->getLength(), $name);
		}
	}
}
