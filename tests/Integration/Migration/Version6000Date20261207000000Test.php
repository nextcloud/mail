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
use OCA\Mail\Migration\Version6000Date20261207000000;
use OCP\DB\ISchemaWrapper;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use OCP\Server;

/**
 * @group DB
 */
final class Version6000Date20261207000000Test extends TestCase {
	private ISchemaWrapper $schema;
	private Version6000Date20261207000000 $migration;

	protected function setUp(): void {
		parent::setUp();

		$this->schema = new SchemaWrapper(Server::get(Connection::class));
		$this->migration = new Version6000Date20261207000000(Server::get(IDBConnection::class));
	}

	public function testAddsSignatureOverrideAndAliasSignaturesTable(): void {
		$result = $this->migrate();

		self::assertNotNull($result);
		self::assertTrue($result->getTable('mail_delegations')->hasColumn('signature_override'));
		self::assertTrue($result->hasTable('mail_delegation_alias_signatures'));
		$aliasSignatures = $result->getTable('mail_delegation_alias_signatures');
		self::assertTrue($aliasSignatures->hasColumn('delegation_id'));
		self::assertTrue($aliasSignatures->hasColumn('alias_id'));
		self::assertTrue($aliasSignatures->hasColumn('signature'));
	}

	public function testIsRerunnable(): void {
		$this->migrate();
		$result = $this->migrate();

		self::assertNotNull($result);
		self::assertTrue($result->getTable('mail_delegations')->hasColumn('signature_override'));
		self::assertTrue($result->hasTable('mail_delegation_alias_signatures'));
	}

	private function migrate(): ?ISchemaWrapper {
		return $this->migration->changeSchema(
			$this->createMock(IOutput::class),
			fn (): ISchemaWrapper => $this->schema,
			[],
		);
	}
}
