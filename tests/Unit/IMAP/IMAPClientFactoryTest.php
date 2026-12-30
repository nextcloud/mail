<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\IMAP;

use ChristophWurst\Nextcloud\Testing\TestCase;
use OCA\Mail\Account;
use OCA\Mail\Cache\HordeCacheFactory;
use OCA\Mail\Db\MailAccount;
use OCA\Mail\IMAP\IMAPClientFactory;
use OCA\Mail\IMAP\ProviderCompatibility;
use OCA\Mail\Support\DebugLogPathFactory;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\ICacheFactory;
use OCP\IConfig;
use OCP\Security\ICrypto;
use PHPUnit\Framework\MockObject\MockObject;

final class IMAPClientFactoryTest extends TestCase {
	private ProviderCompatibility&MockObject $providerCompatibility;
	private IMAPClientFactory $factory;

	protected function setUp(): void {
		parent::setUp();

		$this->providerCompatibility = $this->createMock(ProviderCompatibility::class);
		$this->factory = new IMAPClientFactory(
			$this->createMock(ICrypto::class),
			$this->createMock(IConfig::class),
			$this->createMock(ICacheFactory::class),
			$this->createMock(IEventDispatcher::class),
			$this->createMock(ITimeFactory::class),
			$this->createMock(HordeCacheFactory::class),
			$this->createMock(DebugLogPathFactory::class),
			$this->providerCompatibility,
		);
	}

	public function testAppliesProviderParams(): void {
		$id = ['name' => 'Nextcloud Mail', 'version' => '1.2.3'];
		$this->providerCompatibility->expects($this->once())
			->method('getClientParams')
			->with('imap.domain.tld')
			->willReturn(['id' => $id]);
		$mailAccount = new MailAccount();
		$mailAccount->setId(123);
		$mailAccount->setInboundHost('imap.domain.tld');
		$mailAccount->setInboundPort(993);
		$mailAccount->setInboundSslMode('ssl');
		$mailAccount->setInboundUser('user@domain.tld');

		$client = $this->factory->getClient(new Account($mailAccount), false);

		$this->assertSame($id, $client->getParam('id'));
	}
}
