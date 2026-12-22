<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2017 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Mail\Tests\Integration\IMAP;

use ChristophWurst\Nextcloud\Testing\TestCase;
use Exception;
use Horde_Imap_Client_Exception;
use Horde_Imap_Client_Socket;
use OC\Memcache\Redis;
use OCA\Mail\Account;
use OCA\Mail\Cache\HordeCacheFactory;
use OCA\Mail\Db\MailAccount;
use OCA\Mail\Exception\LoginRateLimitedException;
use OCA\Mail\IMAP\IMAPClientFactory;
use OCA\Mail\IMAP\ProviderCompatibility;
use OCA\Mail\Support\DebugLogPathFactory;
use OCA\Mail\Tests\Integration\Framework\Caching;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\ICacheFactory;
use OCP\IConfig;
use OCP\Security\ICrypto;
use OCP\Server;
use PHPUnit\Framework\MockObject\MockObject;
use function array_fill;
use function ltrim;
use function random_int;

final class IMAPClientFactoryTest extends TestCase {
	/** @var ICrypto|MockObject */
	private $crypto;

	/** @var IConfig|MockObject */
	private $config;

	/** @var ICacheFactory|MockObject */
	private $cacheFactory;

	/** @var IMAPClientFactory */
	private $factory;
	private IEventDispatcher|MockObject $eventDispatcher;
	private ITimeFactory|MockObject $timeFactory;
	private HordeCacheFactory|MockObject $hordeCacheFactory;

	protected function setUp(): void {
		parent::setUp();

		$this->crypto = $this->createMock(ICrypto::class);
		$this->config = $this->createMock(IConfig::class);
		$this->cacheFactory = Server::get(ICacheFactory::class);
		$this->eventDispatcher = $this->createMock(IEventDispatcher::class);
		$this->timeFactory = $this->createMock(ITimeFactory::class);
		$this->hordeCacheFactory = $this->createMock(HordeCacheFactory::class);

		$this->factory = new IMAPClientFactory(
			$this->crypto,
			$this->config,
			$this->cacheFactory,
			$this->eventDispatcher,
			$this->timeFactory,
			$this->hordeCacheFactory,
			new DebugLogPathFactory($this->config),
			$this->createMock(ProviderCompatibility::class),
		);
	}

	/**
	 * @return Account
	 */
	private function getTestAccount() {
		$mailAccount = new MailAccount();
		$mailAccount->setId(123);
		$mailAccount->setEmail('user@domain.tld');
		$mailAccount->setInboundHost('127.0.0.1');
		$mailAccount->setInboundPort(993);
		$mailAccount->setInboundSslMode('ssl');
		$mailAccount->setInboundUser('user@domain.tld');
		$mailAccount->setInboundPassword('encrypted');
		return new Account($mailAccount);
	}

	public function testGetClient(): void {
		$account = $this->getTestAccount();
		$this->crypto->expects($this->once())
			->method('decrypt')
			->with('encrypted')
			->willReturn('mypassword');

		$client = $this->factory->getClient($account);

		$this->assertInstanceOf(Horde_Imap_Client_Socket::class, $client);
	}

	public function testGetClientWithDebug(): void {
		$account = $this->getTestAccount();
		$account->getMailAccount()->setUserId('bob');
		$account->getMailAccount()->setDebug(true);
		$this->config->method('getSystemValueString')
			->willReturnCallback(fn (string $key) => $key === 'datadirectory' ? sys_get_temp_dir() : '');
		$this->crypto->method('decrypt')
			->willReturn('mypassword');

		$client = $this->factory->getClient($account);

		$this->assertSame(sys_get_temp_dir() . '/mail-bob-123-imap.log', $client->getParam('debug'));
	}

	public function testGetClientDecryptionFailing(): void {
		$this->expectException(Exception::class);
		$account = $this->getTestAccount();
		$this->crypto->expects($this->once())
			->method('decrypt')
			->with('encrypted')
			->willThrowException(new Exception('Decryption does not throw a specific exception'));

		$this->factory->getClient($account);
	}

	public function testClientConnectivity(): void {
		$account = $this->getTestAccount();
		$this->crypto->expects($this->once())
			->method('decrypt')
			->with('encrypted')
			->willReturn('mypassword');

		$client = $this->factory->getClient($account);
		$client->login();
	}

	/**
	 * @group slow
	 */
	public function testDoesNotRepeatARefusedLogin(): void {
		$this->crypto->method('decrypt')
			->willReturn('notmypassword');
		$client = $this->factory->getClient($this->getTestAccount());

		$messages = [];
		foreach ([1, 2, 3, 4] as $attempt) {
			try {
				$client->login();
				$this->fail("Login #$attempt should cause an exception");
			} catch (Horde_Imap_Client_Exception $e) {
				$messages[] = $e->getMessage();
			}
		}

		// The rate limiter would block the fourth login if the server had refused the first three
		$this->assertSame(array_fill(0, 4, 'Authentication failed.'), $messages);
	}

	/**
	 * @group slow
	 */
	public function testRateLimiting(): void {
		$config = Server::get(IConfig::class);
		$cacheClass = $config->getSystemValueString('memcache.distributed');
		if (ltrim($cacheClass, '\\') !== Redis::class) {
			$this->markTestSkipped('Redis not available. Found ' . $cacheClass);
		}

		// A real clock can cross into the next rate limit window between the logins
		$this->timeFactory->method('getTime')
			->willReturn(1_700_000_000);
		[$imapClientFactory, $cacheFactory] = Caching::getImapClientFactoryAndConfiguredCacheFactory($this->crypto, $this->timeFactory);
		$this->assertInstanceOf(
			Redis::class,
			$cacheFactory->createDistributed(),
			'Distributed cache is not Redis',
		);

		$account = $this->getTestAccount();
		// Redis keeps the counter between runs, so every run needs an account of its own
		$account->getMailAccount()->setId(random_int(1, 2 ** 31 - 1));
		$this->crypto->method('decrypt')
			->with('encrypted')
			->willReturn('notmypassword');

		foreach ([1, 2, 3] as $attempts) {
			$client = $imapClientFactory->getClient($account);
			try {
				$client->login();
				$this->fail("Login #$attempts should cause an exception");
			} catch (Horde_Imap_Client_Exception $e) {
				if ($e->getCode() !== Horde_Imap_Client_Exception::LOGIN_AUTHENTICATIONFAILED) {
					throw $e;
				}
				$this->assertNotSame('Too many auth attempts', $e->getMessage(), "Login #$attempts was rate limited");

				// 🔥 This is fine 🔥
			}
		}
		$client = $imapClientFactory->getClient($account);
		try {
			$client->login();
			$this->fail('Login #4 should be rate limited');
		} catch (LoginRateLimitedException $e) {
			$this->assertSame(Horde_Imap_Client_Exception::LOGIN_AUTHENTICATIONFAILED, $e->getCode());
			$this->assertSame('Too many auth attempts', $e->getMessage());
			$this->assertSame('Authentication failed.', $e->refusal);
		}
	}
}
