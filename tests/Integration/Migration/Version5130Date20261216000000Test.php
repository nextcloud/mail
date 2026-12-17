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
use OCA\Mail\Migration\Version5130Date20261216000000;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Server;

/**
 * @group DB
 */
final class Version5130Date20261216000000Test extends TestCase {
	private const COLUMN = 'context_chat_import_scheduled';

	private ISchemaWrapper $schema;
	private Version5130Date20261216000000 $migration;

	protected function setUp(): void {
		parent::setUp();

		$this->schema = new SchemaWrapper(Server::get(Connection::class));
		$this->schema->getTable('mail_mailboxes')->dropColumn(self::COLUMN);
		$this->migration = new Version5130Date20261216000000();
	}

	public function testAddsTheColumn(): void {
		$result = $this->migrate();

		$this->assertSame($this->schema, $result);
		$this->assertTrue($this->schema->getTable('mail_mailboxes')->hasColumn(self::COLUMN));
	}

	public function testIsRerunnable(): void {
		$this->migrate();

		$result = $this->migrate();

		$this->assertNull($result);
	}

	private function migrate(): ?ISchemaWrapper {
		return $this->migration->changeSchema(
			$this->createMock(IOutput::class),
			fn (): ISchemaWrapper => $this->schema,
			[],
		);
	}
}
