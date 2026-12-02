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
