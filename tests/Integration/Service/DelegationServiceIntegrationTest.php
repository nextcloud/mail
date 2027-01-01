<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Integration\Service;

use ChristophWurst\Nextcloud\Testing\DatabaseTransaction;
use ChristophWurst\Nextcloud\Testing\TestCase;
use OCA\Mail\Db\Delegation;
use OCA\Mail\Db\DelegationMapper;
use OCA\Mail\Db\MailAccount;
use OCA\Mail\Db\MailAccountMapper;
use OCA\Mail\Db\Mailbox;
use OCA\Mail\Db\MailboxMapper;
use OCA\Mail\Exception\ClientException;
use OCA\Mail\Service\DelegationService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\Server;
use function md5;

final class DelegationServiceIntegrationTest extends TestCase {
	use DatabaseTransaction;

	private DelegationService $service;
	private DelegationMapper $delegationMapper;
	private MailAccount $account;
	private Mailbox $mailbox;
	private Delegation $delegation;

	protected function setUp(): void {
		parent::setUp();

		$this->service = Server::get(DelegationService::class);
		$this->delegationMapper = Server::get(DelegationMapper::class);
		$this->account = $this->insertAccount('owner');
		$this->insertAccount('delegatee');
		$this->insertAccount('stranger');
		$mailbox = new Mailbox();
		$mailbox->setName('INBOX');
		$mailbox->setNameHash(md5('INBOX'));
		$mailbox->setAccountId($this->account->getId());
		$mailbox->setMessages(0);
		$mailbox->setUnseen(0);
		$mailbox->setSelectable(true);
		$this->mailbox = Server::get(MailboxMapper::class)->insert($mailbox);
		$delegation = new Delegation();
		$delegation->setAccountId($this->account->getId());
		$delegation->setUserId('delegatee');
		$this->delegation = $this->delegationMapper->insert($delegation);
	}

	public static function dataProviderFindMailboxOfTheOwner(): array {
		return [
			['owner'],
			['delegatee'],
		];
	}

	/**
	 * @dataProvider dataProviderFindMailboxOfTheOwner
	 */
	public function testFindMailboxOfTheOwner(string $currentUserId): void {
		$access = $this->service->findMailbox($this->mailbox->getId(), $currentUserId);

		$this->assertSame($this->mailbox->getId(), $access->mailbox->getId());
		$this->assertSame($this->account->getId(), $access->account->getId());
		$this->assertSame('owner', $access->effectiveUserId);
	}

	public function testFindMailboxRefusesOtherUsers(): void {
		$this->expectException(ClientException::class);

		$this->service->findMailbox($this->mailbox->getId(), 'stranger');
	}

	public function testFindMailboxRefusesARevokedDelegation(): void {
		$this->service->findMailbox($this->mailbox->getId(), 'delegatee');
		$this->delegationMapper->delete($this->delegation);

		$this->expectException(ClientException::class);

		$this->service->findMailbox($this->mailbox->getId(), 'delegatee');
	}

	public function testFindMailboxThatDoesNotExist(): void {
		$this->expectException(DoesNotExistException::class);

		$this->service->findMailbox($this->mailbox->getId() + 1000, 'owner');
	}

	private function insertAccount(string $userId): MailAccount {
		$account = new MailAccount();
		$account->setUserId($userId);
		$account->setName($userId);
		$account->setEmail("$userId@domain.tld");
		$account->setInboundUser($userId);
		return Server::get(MailAccountMapper::class)->insert($account);
	}
}
