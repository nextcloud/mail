<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Integration\Db;

use ChristophWurst\Nextcloud\Testing\DatabaseTransaction;
use ChristophWurst\Nextcloud\Testing\TestCase;
use ChristophWurst\Nextcloud\Testing\TestUser;
use OCA\Mail\Db\SmimeCertificate;
use OCA\Mail\Db\SmimeCertificateMapper;
use OCP\IDBConnection;
use OCP\IUser;
use OCP\Server;

final class SmimeCertificateMapperTest extends TestCase {
	use DatabaseTransaction, TestUser;

	private IDBConnection $db;
	private IUser $user;
	private IUser $otherUser;
	private SmimeCertificateMapper $mapper;

	protected function setUp(): void {
		parent::setUp();

		$this->db = Server::get(IDBConnection::class);
		$this->user = $this->createTestUser();
		$this->otherUser = $this->createTestUser();
		$this->mapper = new SmimeCertificateMapper($this->db);
	}

	private function insertCertificate(string $userId, string $emailAddress, ?string $privateKey): SmimeCertificate {
		$certificate = new SmimeCertificate();
		$certificate->setUserId($userId);
		$certificate->setEmailAddress($emailAddress);
		$certificate->setCertificate('certificate');
		$certificate->setPrivateKey($privateKey);

		return $this->mapper->insert($certificate);
	}

	public function testFindAllWithPrivateKey(): void {
		$withKey = $this->insertCertificate($this->user->getUID(), 'user@imap.localhost', 'key');
		$this->insertCertificate($this->user->getUID(), 'other@imap.localhost', null);
		$this->insertCertificate($this->otherUser->getUID(), 'user@imap.localhost', 'key');

		$certificates = $this->mapper->findAllWithPrivateKey($this->user->getUID());

		$this->assertCount(1, $certificates);
		$this->assertSame($withKey->getId(), $certificates[0]->getId());
	}

	public function testFindAllWithPrivateKeyWithoutKeys(): void {
		$this->insertCertificate($this->user->getUID(), 'other@imap.localhost', null);

		$certificates = $this->mapper->findAllWithPrivateKey($this->user->getUID());

		$this->assertSame([], $certificates);
	}
}
