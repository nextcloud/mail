<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2024 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Dns;

use Pdp\Domain;
use Pdp\Rules;
use function dns_get_record;

class Resolver {

	public function resolve(string $hostname, int $type): array|false {
		return dns_get_record($hostname, $type);
	}

	public function isSuffix(string $hostname): bool {
		$result = $this->publicSuffixList()->resolve(Domain::fromIDNA2008($hostname));

		return $result->secondLevelDomain()->toString() === '';
	}

	/**
	 * @return string|null the domain below the public suffix, e.g. example.co.uk for mx.example.co.uk
	 */
	public function registrableDomain(string $hostname): ?string {
		return $this->publicSuffixList()->resolve($hostname)->registrableDomain()->value();
	}

	private function publicSuffixList(): Rules {
		return Rules::fromPath(__DIR__ . '/../../resources/public_suffix_list.dat');
	}

}
