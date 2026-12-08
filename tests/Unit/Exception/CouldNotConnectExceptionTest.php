<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\Exception;

use ChristophWurst\Nextcloud\Testing\TestCase;
use Exception;
use Horde_Imap_Client_Exception;
use JmapClient\Exceptions\RequestException;
use JmapClient\Exceptions\TransportException;
use OCA\Mail\Exception\CouldNotConnectException;
use OCA\Mail\Exception\LoginRateLimitedException;
use OCA\Mail\JMAP\Exception\JmapTransportException;
use OCP\AppFramework\Http;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Throwable;

final class CouldNotConnectExceptionTest extends TestCase {
	public function reasonsData(): \Iterator {
		yield 'wrong password' => [new Horde_Imap_Client_Exception('Authentication failed.', Horde_Imap_Client_Exception::LOGIN_AUTHENTICATIONFAILED), 'AUTHENTICATION_WRONG_PASSWORD'];
		yield 'denied' => [new Horde_Imap_Client_Exception('Mail server denied authentication.', Horde_Imap_Client_Exception::LOGIN_AUTHENTICATIONFAILED), 'AUTHENTICATION_DENIED'];
		yield 'rate limited after a wrong password' => [new LoginRateLimitedException('Authentication failed.'), 'AUTHENTICATION_WRONG_PASSWORD'];
		yield 'rate limited after a denial' => [new LoginRateLimitedException('Mail server denied authentication.'), 'AUTHENTICATION_DENIED'];
		yield 'rate limited after an unknown refusal' => [new LoginRateLimitedException(null), 'AUTHENTICATION'];
		yield 'expired password' => [new Horde_Imap_Client_Exception('', Horde_Imap_Client_Exception::LOGIN_EXPIRED), 'AUTHENTICATION'];
		yield 'not authorized' => [new Horde_Imap_Client_Exception('', Horde_Imap_Client_Exception::LOGIN_AUTHORIZATIONFAILED), 'AUTHORIZATION'];
		yield 'unreachable' => [new Horde_Imap_Client_Exception('', Horde_Imap_Client_Exception::SERVER_CONNECT), 'CONNECTION_ERROR'];
		yield 'temporarily unavailable' => [new Horde_Imap_Client_Exception('Remote server is temporarily unavailable.', Horde_Imap_Client_Exception::LOGIN_UNAVAILABLE), 'CONNECTION_ERROR'];
		yield 'disconnected' => [new Horde_Imap_Client_Exception('IMAP Server closed the connection.', Horde_Imap_Client_Exception::DISCONNECT), 'CONNECTION_ERROR'];
		yield 'read error' => [new Horde_Imap_Client_Exception('', Horde_Imap_Client_Exception::SERVER_READERROR), 'CONNECTION_ERROR'];
		yield 'write error' => [new Horde_Imap_Client_Exception('', Horde_Imap_Client_Exception::SERVER_WRITEERROR), 'CONNECTION_ERROR'];
		yield 'read timeout' => [new Horde_Imap_Client_Exception('', Horde_Imap_Client_Exception::SERVER_READTIMEOUT), 'CONNECTION_ERROR'];
		yield 'TLS failure' => [new Horde_Imap_Client_Exception('', Horde_Imap_Client_Exception::LOGIN_TLSFAILURE), 'OTHER'];
	}

	/**
	 * @dataProvider reasonsData
	 */
	public function testNamesTheReason(Horde_Imap_Client_Exception $previous, string $reason): void {
		$exception = new CouldNotConnectException($previous, 'IMAP', 'imap.domain.test', 993);

		$this->assertSame($reason, $exception->getReason());
	}

	public function testIsRateLimited(): void {
		$limited = new CouldNotConnectException(new LoginRateLimitedException('Authentication failed.'), 'IMAP', 'imap.domain.test', 993);
		$refused = new CouldNotConnectException(new Horde_Imap_Client_Exception('Authentication failed.', Horde_Imap_Client_Exception::LOGIN_AUTHENTICATIONFAILED), 'IMAP', 'imap.domain.test', 993);

		$this->assertTrue($limited->isRateLimited());
		$this->assertFalse($refused->isRateLimited());
	}

	private function requestException(int $status): RequestException {
		$response = $this->createMock(ResponseInterface::class);
		$response->method('getStatusCode')->willReturn($status);
		return new RequestException($this->createMock(RequestInterface::class), $response);
	}

	public function testJmapUnauthorizedIsWrongPassword(): void {
		$this->assertReason('AUTHENTICATION_WRONG_PASSWORD', $this->requestException(Http::STATUS_UNAUTHORIZED));
	}

	public function testJmapForbiddenIsDenied(): void {
		$this->assertReason('AUTHENTICATION_DENIED', $this->requestException(Http::STATUS_FORBIDDEN));
	}

	public function testJmapOtherStatusIsOther(): void {
		$this->assertReason('OTHER', $this->requestException(Http::STATUS_INTERNAL_SERVER_ERROR));
	}

	public function testJmapTransportFailureIsConnectionError(): void {
		$this->assertReason('CONNECTION_ERROR', new TransportException('timeout'));
		$this->assertReason('CONNECTION_ERROR', new JmapTransportException('timeout'));
	}

	public function testUnknownExceptionIsOther(): void {
		$this->assertReason('OTHER', new Exception('unknown'));
	}

	private function assertReason(string $expected, Throwable $previous): void {
		$exception = new CouldNotConnectException($previous, 'JMAP', 'jmap.example.com', 443);

		self::assertSame($expected, $exception->getReason());
	}
}
