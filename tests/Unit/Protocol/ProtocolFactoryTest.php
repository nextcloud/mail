<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\Protocol;

use ChristophWurst\Nextcloud\Testing\TestCase;
use Horde_Imap_Client_Exception;
use JmapClient\Client as JmapClient;
use JmapClient\Session\Session;
use OCA\Mail\Account;
use OCA\Mail\Contracts\IAutomationConnector;
use OCA\Mail\Db\MailAccount;
use OCA\Mail\Exception\ServiceException;
use OCA\Mail\IMAP\HordeImapClient;
use OCA\Mail\IMAP\ImapAutomationConnector;
use OCA\Mail\IMAP\IMAPClientFactory;
use OCA\Mail\JMAP\JmapAutomationConnector;
use OCA\Mail\JMAP\JmapClientFactory;
use OCA\Mail\Protocol\ConnectionPool;
use OCA\Mail\Protocol\ProtocolFactory;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Container\ContainerInterface;

final class ProtocolFactoryTest extends TestCase {
	private ContainerInterface&MockObject $container;
	private IMAPClientFactory&MockObject $imapClientFactory;
	private JmapClientFactory&MockObject $jmapClientFactory;
	private ConnectionPool&MockObject $connectionPool;
	private ProtocolFactory $factory;

	protected function setUp(): void {
		parent::setUp();

		$this->container = $this->createMock(ContainerInterface::class);
		$this->imapClientFactory = $this->createMock(IMAPClientFactory::class);
		$this->jmapClientFactory = $this->createMock(JmapClientFactory::class);
		$this->connectionPool = $this->createMock(ConnectionPool::class);

		$this->factory = new ProtocolFactory(
			$this->container,
			$this->imapClientFactory,
			$this->jmapClientFactory,
			$this->connectionPool,
		);
	}

	private function account(string $protocol): Account {
		$mailAccount = new MailAccount();
		$mailAccount->setId(1);
		$mailAccount->setProtocol($protocol);
		return new Account($mailAccount);
	}

	public function testImapClientComesFromPool(): void {
		$account = $this->account(MailAccount::PROTOCOL_IMAP);
		$client = $this->createMock(HordeImapClient::class);
		$this->connectionPool->expects(self::once())
			->method('imap')
			->with($account, false)
			->willReturn($client);
		$this->imapClientFactory->expects(self::never())
			->method('getClient');

		$result = $this->factory->imapClient($account, false);

		self::assertSame($client, $result);
	}

	public function testImapClientRejectsJmapAccount(): void {
		$account = $this->account(MailAccount::PROTOCOL_JMAP);
		$this->connectionPool->expects(self::never())
			->method('imap');
		$this->expectException(ServiceException::class);

		$this->factory->imapClient($account);
	}

	public function testNewImapClientBypassesPool(): void {
		$account = $this->account(MailAccount::PROTOCOL_IMAP);
		$client = $this->createMock(HordeImapClient::class);
		$this->imapClientFactory->expects(self::once())
			->method('getClient')
			->with($account)
			->willReturn($client);
		$this->connectionPool->expects(self::never())
			->method('imap');

		$result = $this->factory->newImapClient($account);

		self::assertSame($client, $result);
	}

	public function testNewImapClientRejectsJmapAccount(): void {
		$account = $this->account(MailAccount::PROTOCOL_JMAP);
		$this->imapClientFactory->expects(self::never())
			->method('getClient');
		$this->expectException(ServiceException::class);

		$this->factory->newImapClient($account);
	}

	public function testTestConnectionLogsInWithFreshImapClient(): void {
		$account = $this->account(MailAccount::PROTOCOL_IMAP);
		$client = $this->createMock(HordeImapClient::class);
		$client->expects(self::once())
			->method('login');
		$client->expects(self::once())
			->method('logout');
		$this->imapClientFactory->method('getClient')
			->willReturn($client);
		$this->connectionPool->expects(self::never())
			->method('imap');

		$this->factory->testConnection($account);
	}

	public function testTestConnectionLogsOutWhenImapLoginFails(): void {
		$account = $this->account(MailAccount::PROTOCOL_IMAP);
		$client = $this->createMock(HordeImapClient::class);
		$client->method('login')
			->willThrowException(new Horde_Imap_Client_Exception('Authentication failed.'));
		$client->expects(self::once())
			->method('logout');
		$this->imapClientFactory->method('getClient')
			->willReturn($client);
		$this->expectException(Horde_Imap_Client_Exception::class);

		$this->factory->testConnection($account);
	}

	public function testJmapClientComesFromPool(): void {
		$account = $this->account(MailAccount::PROTOCOL_JMAP);
		$client = $this->createMock(JmapClient::class);
		$this->connectionPool->expects(self::once())
			->method('jmap')
			->with($account)
			->willReturn($client);
		$this->jmapClientFactory->expects(self::never())
			->method('getClient');

		$result = $this->factory->jmapClient($account);

		self::assertSame($client, $result);
	}

	public function testJmapClientRejectsImapAccount(): void {
		$account = $this->account(MailAccount::PROTOCOL_IMAP);
		$this->connectionPool->expects(self::never())
			->method('jmap');
		$this->expectException(ServiceException::class);

		$this->factory->jmapClient($account);
	}

	public function testReleaseClients(): void {
		$account = $this->account(MailAccount::PROTOCOL_JMAP);
		$this->connectionPool->expects(self::once())
			->method('release')
			->with($account);

		$this->factory->releaseClients($account);
	}

	public function testTestConnectionUsesFreshJmapClient(): void {
		$account = $this->account(MailAccount::PROTOCOL_JMAP);
		$client = $this->createMock(JmapClient::class);
		$client->expects(self::once())
			->method('connect')
			->willReturn(new Session([]));
		$this->jmapClientFactory->expects(self::once())
			->method('getClient')
			->with($account)
			->willReturn($client);
		$this->connectionPool->expects(self::never())
			->method('jmap');

		$this->factory->testConnection($account);
	}

	public function testTestConnectionPropagatesJmapFailure(): void {
		$account = $this->account(MailAccount::PROTOCOL_JMAP);
		$client = $this->createMock(JmapClient::class);
		$client->method('connect')
			->willThrowException(new \RuntimeException('Connection refused'));
		$this->jmapClientFactory->method('getClient')
			->willReturn($client);
		$this->expectException(\RuntimeException::class);

		$this->factory->testConnection($account);
	}

	public function automationConnectorProvider(): \Iterator {
		yield 'IMAP' => [MailAccount::PROTOCOL_IMAP, ImapAutomationConnector::class];
		yield 'JMAP' => [MailAccount::PROTOCOL_JMAP, JmapAutomationConnector::class];
	}

	/**
	 * @dataProvider automationConnectorProvider
	 */
	public function testAutomationConnector(string $protocol, string $class): void {
		$connector = $this->createMock(IAutomationConnector::class);
		$this->container->expects(self::once())
			->method('get')
			->with($class)
			->willReturn($connector);

		$result = $this->factory->automationConnector($this->account($protocol));

		self::assertSame($connector, $result);
	}
}
