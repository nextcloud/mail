<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2024 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\Dns;

use ChristophWurst\Nextcloud\Testing\TestCase;
use OCA\Mail\Dns\Resolver;

final class ResolverTest extends TestCase {
	private Resolver $resolver;

	protected function setUp(): void {
		parent::setUp();

		$this->resolver = new Resolver();
	}

	public function registrableDomainData(): \Iterator {
		yield 'MX host of a hosted domain' => ['aspmx.l.google.com', 'google.com'];
		yield 'multi-label public suffix' => ['mx.example.co.uk', 'example.co.uk'];
		yield 'registrable domain itself' => ['example.com', 'example.com'];
		yield 'public suffix' => ['co.uk', null];
		yield 'invalid hostname' => ['not a host', null];
	}

	/**
	 * @dataProvider registrableDomainData
	 */
	public function testRegistrableDomain(string $hostname, ?string $expected): void {
		self::assertSame($expected, $this->resolver->registrableDomain($hostname));
	}
}
