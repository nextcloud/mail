<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Unit\IMAP;

use ChristophWurst\Nextcloud\Testing\TestCase;
use Closure;
use Horde_Imap_Client_Data_Capability_Imap;
use Horde_Imap_Client_Exception;
use Horde_Imap_Client_Exception_NoSupportExtension;
use Horde_Imap_Client_Exception_ServerResponse;
use Horde_Imap_Client_Ids;
use Horde_Imap_Client_Interaction_Server;
use Horde_Imap_Client_Socket;
use Horde_Imap_Client_Tokenize;
use OC\Memcache\ArrayCache;
use OCA\Mail\Exception\LoginRateLimitedException;
use OCA\Mail\IMAP\HordeImapClient;
use OCA\Mail\IMAP\IMAPClientFactory;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IMemcache;
use OCP\IMemcacheTTL;
use PHPUnit\Framework\MockObject\MockObject;

interface IMemcacheWithTTL extends IMemcache, IMemcacheTTL {
}

/**
 * In-memory cache that honors the TTL of set().
 */
class ExpiringCache extends ArrayCache {
	public int $now = 100000;
	/** @var array<string, int> */
	private array $expirations = [];

	#[\Override]
	public function set($key, $value, $ttl = 0) {
		$this->expirations[$key] = $ttl === 0 ? PHP_INT_MAX : $this->now + $ttl;
		return parent::set($key, $value, $ttl);
	}

	#[\Override]
	public function hasKey($key) {
		return parent::hasKey($key) && $this->expirations[$key] > $this->now;
	}
}

/**
 * Testable subclass that stubs out the real IMAP connection.
 */
class TestableHordeImapClient extends HordeImapClient {
	public bool $loginSucceeds = false;
	public int $sentIds = 0;
	public ?Closure $duringLogin = null;
	public string $errorMessage = 'Authentication failed.';
	public int $errorCode = Horde_Imap_Client_Exception::LOGIN_AUTHENTICATIONFAILED;

	public function __construct() {
		// Skip Horde constructor
		$this->_setInit('capability', new Horde_Imap_Client_Data_Capability_Imap());
	}

	#[\Override]
	public function sendID($info = null) {
		$this->sentIds++;
		throw new Horde_Imap_Client_Exception_NoSupportExtension('ID');
	}

	protected function imapLogin() {
		if ($this->duringLogin !== null) {
			($this->duringLogin)();
		}
		if ($this->loginSucceeds) {
			return false;
		}
		throw new Horde_Imap_Client_Exception(
			$this->errorMessage,
			$this->errorCode,
		);
	}
}

/**
 * Keeps Horde's real STORE command building and replaces the connection.
 */
class StoreTestHordeImapClient extends HordeImapClient {
	public ?string $serverAnswer = null;
	public bool $expungeIssued = false;
	/** @var string[] */
	public array $commands = [];
	public int $noops = 0;
	public bool $noopFails = false;

	#[\Override]
	public function openMailbox($mailbox, $mode = 1) {
	}

	#[\Override]
	public function logout() {
	}

	#[\Override]
	public function noop() {
		$this->noops++;
		if ($this->noopFails) {
			throw new Horde_Imap_Client_Exception_ServerResponse(
				'IMAP error reported by server.',
				0,
				Horde_Imap_Client_Interaction_Server::create(new Horde_Imap_Client_Tokenize('1 NO Not now')),
				$this->_pipeline(),
			);
		}
	}

	#[\Override]
	protected function _sendCmd($pipeline) {
		foreach ($pipeline as $command) {
			$this->commands[] = (string)$command->getCommand();
		}
		if ($this->serverAnswer !== null) {
			throw new Horde_Imap_Client_Exception_ServerResponse(
				'IMAP error reported by server.',
				0,
				Horde_Imap_Client_Interaction_Server::create(new Horde_Imap_Client_Tokenize($this->serverAnswer)),
				$pipeline,
			);
		}
		$pipeline->data['expungeissued'] = $this->expungeIssued;
		return $pipeline;
	}
}

final class HordeImapClientTest extends TestCase {
	private const NEXT_WINDOW = 10 * HordeImapClient::RATE_LIMIT_WINDOW;

	private ExpiringCache $cache;
	private ITimeFactory|MockObject $timeFactory;

	protected function setUp(): void {
		parent::setUp();

		$this->cache = new ExpiringCache();
		$this->timeFactory = $this->createMock(ITimeFactory::class);
		$this->timeFactory->method('getTime')->willReturnCallback(fn (): int => $this->cache->now);
	}

	public function testSetsTtlOnAuthFailure(): void {
		$expectedKey = 'testhash9';
		$cache = $this->createMock(IMemcacheWithTTL::class);
		$cache->expects($this->once())->method('inc')->with($expectedKey);
		$cache->expects($this->once())->method('setTTL')->with($expectedKey, HordeImapClient::RATE_LIMIT_WINDOW);
		$cache->expects($this->once())->method('set')->with($expectedKey . 'refusal', 'Authentication failed.', HordeImapClient::RATE_LIMIT_WINDOW);
		$client = new TestableHordeImapClient();
		$client->enableRateLimiter($cache, 'testhash', $this->timeFactory);

		$this->expectException(Horde_Imap_Client_Exception::class);
		$client->login();
	}

	public function testBlocksAfterThreeFailures(): void {
		$this->refusedLogins(3);

		$result = $this->login(true);

		$this->assertSame('Too many auth attempts', $result);
	}

	public function refusalsData(): \Iterator {
		yield 'wrong password' => [['Authentication failed.', 'Authentication failed.', 'Authentication failed.'], 'Authentication failed.'];
		yield 'denied' => [['Mail server denied authentication.', 'Mail server denied authentication.', 'Mail server denied authentication.'], 'Mail server denied authentication.'];
		yield 'denied after wrong passwords' => [['Authentication failed.', 'Authentication failed.', 'Mail server denied authentication.'], 'Mail server denied authentication.'];
	}

	/**
	 * @dataProvider refusalsData
	 */
	public function testBlockedLoginKeepsTheLatestRefusal(array $refusals, string $kept): void {
		foreach ($refusals as $refusal) {
			$client = $this->client();
			$client->errorMessage = $refusal;
			$this->failingLogin($client);
		}

		$blocked = $this->failingLogin($this->client());

		$this->assertInstanceOf(LoginRateLimitedException::class, $blocked);
		$this->assertSame($kept, $blocked->refusal);
	}

	public function testBlockedLoginWithoutTheRefusal(): void {
		$this->refusedLogins(3);
		$this->cache->remove('testhash9refusal');

		$blocked = $this->failingLogin($this->client());

		$this->assertInstanceOf(LoginRateLimitedException::class, $blocked);
		$this->assertNull($blocked->refusal);
	}

	public function testForgetsEarlierFailuresAfterASuccessfulLogin(): void {
		$this->refusedLogins(2);
		$this->login(true);
		$this->refusedLogins(2);
		$this->login(true);
		$this->refusedLogins(2);

		$result = $this->login(true);

		$this->assertSame('Accepted', $result);
	}

	public function testBlocksAfterThreeFailuresSinceASuccessfulLogin(): void {
		$this->login(true);
		$this->refusedLogins(3);

		$result = $this->login(true);

		$this->assertSame('Too many auth attempts', $result);
	}

	public function testForgetsFailuresDuringASuccessfulLogin(): void {
		$this->login(true, fn () => $this->refusedLogins(3));

		$result = $this->login(true);

		$this->assertSame('Accepted', $result);
	}

	public function earlierLoginsData(): \Iterator {
		yield 'first login of the window' => [0];
		yield 'second login of the window' => [1];
	}

	/**
	 * @dataProvider earlierLoginsData
	 */
	public function testForgetsLateFailuresOfParallelLogins(int $earlierLogins): void {
		for ($i = 0; $i < $earlierLogins; $i++) {
			$this->login(true);
		}
		$accepted = fn () => $this->login(true);
		$third = fn () => $this->login(false, $accepted);
		$second = fn () => $this->login(false, $third);
		$this->login(false, $second);
		$this->cache->now = self::NEXT_WINDOW - 1;

		$result = $this->login(true);

		$this->assertSame('Accepted', $result);
	}

	public function testBlocksForTheWholeNextWindowAfterASuccessfulLogin(): void {
		$this->login(true);
		$this->cache->now = self::NEXT_WINDOW;
		$this->refusedLogins(3);
		$this->cache->now = self::NEXT_WINDOW + HordeImapClient::RATE_LIMIT_WINDOW - 1;

		$result = $this->login(true);

		$this->assertSame('Too many auth attempts', $result);
	}

	public function testForgetsEarlierFailuresEvenIfTheCacheLosesTheGeneration(): void {
		$this->login(true, fn () => $this->refusedLogins(3));
		$this->cache->remove('testhash9generation');
		$this->refusedLogins(1);

		$result = $this->login(true);

		$this->assertSame('Accepted', $result);
	}

	public function testDoesNotRepeatARefusedLogin(): void {
		$client = new TestableHordeImapClient();

		$this->failingLogin($client);
		$client->logout();
		$client->errorMessage = 'A second login';
		$second = $this->failingLogin($client);

		$this->assertSame('Authentication failed.', $second->getMessage());
		$this->assertSame(Horde_Imap_Client_Exception::LOGIN_AUTHENTICATIONFAILED, $second->getCode());
	}

	public function temporaryFailuresData(): \Iterator {
		yield 'unexplained denial' => ['Mail server denied authentication.', Horde_Imap_Client_Exception::LOGIN_AUTHENTICATIONFAILED];
		yield 'connection error' => ['Authentication failed.', Horde_Imap_Client_Exception::SERVER_CONNECT];
	}

	/**
	 * @dataProvider temporaryFailuresData
	 */
	public function testTriesAgainAfterATemporaryFailure(string $message, int $code): void {
		$client = $this->client();
		$client->errorMessage = $message;
		$client->errorCode = $code;

		$this->failingLogin($client);
		$client->errorMessage = 'A second login';
		$second = $this->failingLogin($client);

		$this->assertSame('A second login', $second->getMessage());
	}

	public function testTriesAgainInTheNextRateLimitWindow(): void {
		$this->refusedLogins(3);
		$client = $this->client();

		$this->failingLogin($client);
		$this->cache->now = self::NEXT_WINDOW;
		$client->errorMessage = 'A second login';
		$second = $this->failingLogin($client);

		$this->assertSame('A second login', $second->getMessage());
	}

	public function testDoesNotSendAnEmptyId(): void {
		$client = $this->client();
		$client->loginSucceeds = true;
		$client->capability->add('ID');

		$client->login();

		$this->assertSame(0, $client->sentIds);
	}

	public function rejectedStoreData(): \Iterator {
		yield 'NO' => ['1 NO [CANNOT] Keyword length too long'];
		yield 'BAD' => ['1 BAD Error in IMAP command UID STORE: Too long argument'];
	}

	/**
	 * @dataProvider rejectedStoreData
	 */
	public function testStoreFailsWhenTheServerRejectsIt(string $answer): void {
		$client = $this->storeClient();
		$client->serverAnswer = $answer;

		try {
			$client->store('INBOX', ['ids' => new Horde_Imap_Client_Ids([1]), 'add' => ['$toolong']]);
			$this->fail('A rejected STORE should cause an exception');
		} catch (Horde_Imap_Client_Exception_ServerResponse) {
		}

		$this->assertSame(['UID STORE'], $client->commands);
		$this->assertSame(0, $client->noops);
	}

	public function testStoreReturnsTheModifiedIdsOnSuccess(): void {
		$client = $this->storeClient();

		$modified = $client->store('INBOX', ['ids' => new Horde_Imap_Client_Ids([1]), 'add' => ['\\seen']]);

		$this->assertInstanceOf(Horde_Imap_Client_Ids::class, $modified);
		$this->assertTrue($modified->isEmpty());
		$this->assertSame(['UID STORE'], $client->commands);
		$this->assertSame(0, $client->noops);
	}

	public function testStoreSyncsAfterExpungeIssued(): void {
		$client = $this->storeClient();
		$client->expungeIssued = true;

		$client->store('INBOX', ['ids' => new Horde_Imap_Client_Ids([1]), 'add' => ['\\seen']]);

		$this->assertSame(1, $client->noops);
	}

	public function testStoreSucceedsWhenTheSyncAfterExpungeIssuedFails(): void {
		$client = $this->storeClient();
		$client->expungeIssued = true;
		$client->noopFails = true;

		$modified = $client->store('INBOX', ['ids' => new Horde_Imap_Client_Ids([1]), 'add' => ['\\seen']]);

		$this->assertTrue($modified->isEmpty());
		$this->assertSame(1, $client->noops);
	}

	public function testStoreOverridesTheSignatureOfHorde(): void {
		$parent = new \ReflectionMethod(Horde_Imap_Client_Socket::class, '_store');
		$override = new \ReflectionMethod(HordeImapClient::class, '_store');

		$this->assertSame(HordeImapClient::class, $override->getDeclaringClass()->getName());
		$this->assertTrue($parent->isProtected());
		$this->assertSame(['options'], array_map(static fn ($parameter) => $parameter->getName(), $parent->getParameters()));
		$this->assertFalse($parent->hasReturnType());
	}

	public function testStoreToleratesNoForANonSilentSequenceStore(): void {
		$client = $this->storeClient(['debug' => fopen('php://memory', 'w')]);
		$client->serverAnswer = '1 NO Some of the messages no longer exist';

		$modified = $client->store('INBOX', [
			'ids' => new Horde_Imap_Client_Ids([1], true),
			'add' => ['\\seen'],
			'sequence' => true,
		]);

		$this->assertTrue($modified->isEmpty());
		$this->assertSame(['STORE'], $client->commands);
		$this->assertSame(1, $client->noops);
	}

	public function testStoreFailsForNoToASilentSequenceStore(): void {
		$client = $this->storeClient();
		$client->serverAnswer = '1 NO Some of the messages no longer exist';

		$this->expectException(Horde_Imap_Client_Exception_ServerResponse::class);
		try {
			$client->store('INBOX', [
				'ids' => new Horde_Imap_Client_Ids([1], true),
				'add' => ['\\seen'],
				'sequence' => true,
			]);
		} finally {
			$this->assertSame(0, $client->noops);
		}
	}

	public function testStoreFailsForBadToANonSilentSequenceStore(): void {
		$client = $this->storeClient(['debug' => fopen('php://memory', 'w')]);
		$client->serverAnswer = '1 BAD Invalid sequence set';

		$this->expectException(Horde_Imap_Client_Exception_ServerResponse::class);
		$client->store('INBOX', [
			'ids' => new Horde_Imap_Client_Ids([1], true),
			'add' => ['\\seen'],
			'sequence' => true,
		]);
	}

	private function storeClient(array $params = []): StoreTestHordeImapClient {
		return new StoreTestHordeImapClient(
			['username' => 'user', 'password' => 'secret', 'hostspec' => 'localhost'] + $params,
			$this->createMock(IMAPClientFactory::class),
		);
	}

	private function refusedLogins(int $count): void {
		for ($i = 0; $i < $count; $i++) {
			$this->assertSame('Authentication failed.', $this->login(false));
		}
	}

	private function login(bool $accepted, ?Closure $duringLogin = null): string {
		$client = $this->client();
		$client->loginSucceeds = $accepted;
		$client->duringLogin = $duringLogin;
		try {
			$client->login();
		} catch (Horde_Imap_Client_Exception $e) {
			return $e->getMessage();
		}
		return 'Accepted';
	}

	private function client(): TestableHordeImapClient {
		$client = new TestableHordeImapClient();
		$client->enableRateLimiter($this->cache, 'testhash', $this->timeFactory);
		return $client;
	}

	private function failingLogin(HordeImapClient $client): Horde_Imap_Client_Exception {
		try {
			$client->login();
		} catch (Horde_Imap_Client_Exception $e) {
			return $e;
		}
		$this->fail('The login should cause an exception');
	}
}
