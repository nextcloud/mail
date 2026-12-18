<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\Exception;

use ChristophWurst\Nextcloud\Testing\TestCase;
use Horde_Imap_Client_Exception;
use OCA\Mail\Exception\CouldNotConnectException;
use OCA\Mail\Exception\LoginRateLimitedException;

final class CouldNotConnectExceptionTest extends TestCase {
	public function reasonsData(): \Iterator {
		yield 'wrong password' => [new Horde_Imap_Client_Exception('Authentication failed.', Horde_Imap_Client_Exception::LOGIN_AUTHENTICATIONFAILED), 'AUTHENTICATION_WRONG_PASSWORD'];
		yield 'rate limited after a wrong password' => [new LoginRateLimitedException('Authentication failed.'), 'AUTHENTICATION_WRONG_PASSWORD'];
		yield 'rate limited after a denial' => [new LoginRateLimitedException('Mail server denied authentication.'), 'AUTHENTICATION_DENIED'];
		yield 'rate limited after an unknown refusal' => [new LoginRateLimitedException(null), 'AUTHENTICATION'];
		yield 'denied' => [new Horde_Imap_Client_Exception('Mail server denied authentication.', Horde_Imap_Client_Exception::LOGIN_AUTHENTICATIONFAILED), 'AUTHENTICATION_DENIED'];
		yield 'unknown refusal' => [new Horde_Imap_Client_Exception('', Horde_Imap_Client_Exception::LOGIN_AUTHENTICATIONFAILED), 'AUTHENTICATION'];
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
}
