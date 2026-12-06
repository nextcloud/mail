<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\Service;

use ChristophWurst\Nextcloud\Testing\TestCase;
use OCA\Mail\AddressList;
use OCA\Mail\Db\AddressEntryType;
use OCA\Mail\Exception\InvalidAddressException;
use OCA\Mail\Service\AddressEntryNormalizer;

final class AddressEntryNormalizerTest extends TestCase {
	private AddressEntryNormalizer $normalizer;

	protected function setUp(): void {
		parent::setUp();

		$this->normalizer = new AddressEntryNormalizer();
	}

	public static function provideValidAddresses(): \Iterator {
		yield 'plain address' => ['alice@example.test', 'alice@example.test'];
		yield 'host without a dot' => ['root@localhost', 'root@localhost'];
		yield 'IPv4 address' => ['bob@192.168.0.1', 'bob@192.168.0.1'];
		yield 'IPv4 address literal' => ['bob@[192.168.0.1]', 'bob@192.168.0.1'];
		yield 'quoted local part' => ['"alice smith"@example.test', 'alice smith@example.test'];
		yield 'internationalized address' => ['jöran@bücher.example', 'jöran@bücher.example'];
		yield 'punycode domain' => ['alice@xn--bcher-kva.example', 'alice@bücher.example'];
		yield 'decomposed domain' => ["alice@bu\u{0308}cher.example", 'alice@bücher.example'];
		yield 'fullwidth full stop' => ["alice@example\u{FF0E}test", 'alice@example.test'];
		yield 'upper case' => ['ALICE@Example.TEST', 'ALICE@example.test'];
		yield 'digit zero' => ['alice0@example0.test', 'alice0@example0.test'];
		yield 'zero width non-joiner' => ["\u{0639}\u{0644}\u{06CC}\u{200C}\u{0631}\u{0636}\u{0627}@example.test", "\u{0639}\u{0644}\u{06CC}\u{200C}\u{0631}\u{0636}\u{0627}@example.test"];
		yield 'zero width joiner' => ["\u{0915}\u{094D}\u{200D}\u{0937}@example.test", "\u{0915}\u{094D}\u{200D}\u{0937}@example.test"];
		yield 'local part over 64 characters' => [str_repeat('a', 65) . '@example.test', str_repeat('a', 65) . '@example.test'];
		// The stored form of a sender keeps a local part that needs quotes without them
		yield 'unquoted space' => ['alice smith@example.test', 'alice smith@example.test'];
		yield 'unquoted spaces' => ['apple.com    eqe@example.test', 'apple.com    eqe@example.test'];
		yield 'unquoted parentheses' => ['(work)alice@example.test', '(work)alice@example.test'];
		yield 'unquoted at sign' => ['alice@bob@example.test', 'alice@bob@example.test'];
		yield 'unquoted quotation mark' => ['a"b@example.test', 'a"b@example.test'];
	}

	/**
	 * @dataProvider provideValidAddresses
	 */
	public function testNormalizesValidAddress(string $address, string $expected): void {
		$normalized = $this->normalizer->normalize($address, AddressEntryType::Individual);

		$this->assertSame($expected, $normalized);
	}

	public static function provideInvalidAddresses(): \Iterator {
		yield 'empty' => [''];
		yield 'missing local part' => ['@example.test'];
		yield 'missing at sign' => ['alice'];
		yield 'missing domain' => ['alice@'];
		yield 'trailing dot' => ['alice@example.test.'];
		yield 'label over 63 characters' => ['alice@' . str_repeat('b', 64) . '.test'];
		yield 'display name' => ['Alice <alice@example.test>'];
		yield 'two addresses' => ['alice@example.test, bob@example.test'];
		yield 'group' => ['friends: alice@example.test;'];
		yield 'trailing comment' => ['alice@example.test (work)'];
		yield 'space after the at sign' => ['alice@ example.test'];
		yield 'invalid UTF-8' => ["al\xFFice@example.test"];
		yield 'null character' => ["\"alice\x00smith\"@example.test"];
		yield 'line break' => ["\"alice\r\nsmith\"@example.test"];
		yield 'delete character' => ["\"alice\x7Fsmith\"@example.test"];
		yield 'tab' => ["\"alice\tsmith\"@example.test"];
		yield 'C1 control character' => ["\"alice\u{0085}smith\"@example.test"];
		yield 'line separator' => ["alice\u{2028}smith@example.test"];
		yield 'paragraph separator' => ["alice\u{2029}smith@example.test"];
		yield 'right-to-left override' => ["alice\u{202E}smith@example.test"];
		yield 'zero width space' => ["alice\u{200B}smith@example.test"];
		yield 'invalid IPv4 literal' => ['bob@[300.1.1.1]'];
		yield 'IPv6 address literal' => ['bob@[IPv6:2001:db8::1]'];
		yield 'all-numeric top-level domain' => ['alice@example.123'];
	}

	/**
	 * @dataProvider provideInvalidAddresses
	 */
	public function testRejectsInvalidAddress(string $address): void {
		$this->expectException(InvalidAddressException::class);
		$this->expectExceptionMessage('Invalid email address');

		$this->normalizer->normalize($address, AddressEntryType::Individual);
	}

	public static function provideValidDomains(): \Iterator {
		yield 'domain' => ['example.test', 'example.test'];
		yield 'subdomain' => ['mail.example.test', 'mail.example.test'];
		yield 'host without a dot' => ['localhost', 'localhost'];
		yield 'upper case' => ['Example.TEST', 'example.test'];
		yield 'internationalized domain' => ['bücher.example', 'bücher.example'];
		yield 'punycode domain' => ['xn--bcher-kva.example', 'bücher.example'];
		yield 'upper-case punycode domain' => ['XN--BCHER-KVA.example', 'bücher.example'];
		yield 'decomposed domain' => ["bu\u{0308}cher.example", 'bücher.example'];
		yield 'fullwidth full stop' => ["example\u{FF0E}test", 'example.test'];
		yield 'right-to-left domain' => ["\u{05D0}\u{05D1}.example", "\u{05D0}\u{05D1}.example"];
		yield 'IPv4 address' => ['192.168.0.1', '192.168.0.1'];
		yield 'IPv4 address literal' => ['[192.168.0.1]', '192.168.0.1'];
	}

	/**
	 * @dataProvider provideValidDomains
	 */
	public function testNormalizesValidDomain(string $domain, string $expected): void {
		$normalized = $this->normalizer->normalize($domain, AddressEntryType::Domain);

		$this->assertSame($expected, $normalized);
	}

	public static function provideInvalidDomains(): \Iterator {
		yield 'spaces' => ['not valid'];
		yield 'empty' => [''];
		yield 'trailing dot' => ['example.test.'];
		yield 'trailing ideographic full stop' => ["example.test\u{3002}"];
		yield 'leading dot' => ['.example.test'];
		yield 'leading at sign' => ['@example.test'];
		yield 'email address' => ['alice@example.test'];
		yield 'underscore' => ['exa_mple.test'];
		yield 'leading hyphen' => ['-example.test'];
		yield 'label over 63 characters' => [str_repeat('b', 64) . '.test'];
		yield 'mixed text directions' => ["a\u{05D0}b.example"];
		yield 'zero width joiner' => ["a\u{200D}b.example"];
		yield 'invalid IPv4 literal' => ['[300.1.1.1]'];
		yield 'IPv6 address literal' => ['[IPv6:2001:db8::1]'];
		yield 'IPv6 address literal as stored before' => ['ipv6:2001:db8::1'];
		yield 'IPv6 literal without the tag' => ['[2001:db8::1]'];
		yield 'domain in brackets' => ['[example.test]'];
		yield 'all-numeric top-level domain' => ['example.123'];
		yield 'numeric labels that are no IPv4 address' => ['999.1.1.1'];
		yield 'single numeric label' => ['123'];
	}

	/**
	 * @dataProvider provideInvalidDomains
	 */
	public function testRejectsInvalidDomain(string $domain): void {
		$this->expectException(InvalidAddressException::class);
		$this->expectExceptionMessage('Invalid domain');

		$this->normalizer->normalize($domain, AddressEntryType::Domain);
	}

	public function testTryNormalizeReturnsTheStoredForm(): void {
		$this->assertSame('bücher.example', $this->normalizer->tryNormalize('xn--bcher-kva.example', 'domain'));
	}

	public static function provideInvalidEntries(): \Iterator {
		yield 'invalid domain' => ['not valid', 'domain'];
		yield 'invalid address' => ['alice', 'individual'];
		yield 'unknown type' => ['example.test', 'group'];
	}

	/**
	 * @dataProvider provideInvalidEntries
	 */
	public function testTryNormalizeReturnsNullForAnInvalidEntry(string $value, string $type): void {
		$this->assertNull($this->normalizer->tryNormalize($value, $type));
	}

	public function testAcceptsAStoredFormOf254Octets(): void {
		$domain = self::internationalizedDomain(254);

		$normalized = $this->normalizer->normalize($domain, AddressEntryType::Domain);

		$this->assertSame($domain, $normalized);
	}

	public static function provideValuesOver254Octets(): \Iterator {
		yield 'address of 255 octets' => [str_repeat('a', 242) . '@example.test', AddressEntryType::Individual];
		yield 'domain of 255 octets' => [self::internationalizedDomain(255), AddressEntryType::Domain];
		// Each "．" (U+FF0E, 3 octets) becomes ".", so only the value as given is too long
		yield 'domain that normalizing shortens' => [str_repeat("a\u{FF0E}", 85) . 'test', AddressEntryType::Domain];
	}

	/**
	 * @dataProvider provideValuesOver254Octets
	 */
	public function testRejectsAValueOver254Octets(string $value, AddressEntryType $type): void {
		$this->expectException(InvalidAddressException::class);
		$this->expectExceptionMessage('Email address or domain too long');

		$this->normalizer->normalize($value, $type);
	}

	public static function provideValuesStoredWithOver254Octets(): \Iterator {
		// UTS #46 maps "㌀" (U+3300, 3 octets) to "アパート" (12 octets)
		$label = str_repeat("\u{3300}", 12);
		yield 'domain of 118 octets that UTS #46 lengthens' => ["$label.$label.$label.example", AddressEntryType::Domain];
		yield 'address of 124 octets that UTS #46 lengthens' => ["alice@$label.$label.$label.example", AddressEntryType::Individual];
	}

	/**
	 * @dataProvider provideValuesStoredWithOver254Octets
	 */
	public function testRejectsAStoredFormOver254Octets(string $value, AddressEntryType $type): void {
		$this->expectException(InvalidAddressException::class);
		$this->expectExceptionMessage('Email address or domain too long');

		$this->normalizer->normalize($value, $type);
	}

	public static function provideSenders(): \Iterator {
		yield 'IPv4 address literal' => ['bob@[192.168.0.1]'];
		yield 'quoted local part' => ['"alice smith"@example.test'];
		yield 'punycode domain' => ['alice@xn--bcher-kva.example'];
		yield 'upper case' => ['ALICE@Example.TEST'];
		yield 'zero width non-joiner' => ["\u{0639}\u{0644}\u{06CC}\u{200C}\u{0631}\u{0636}\u{0627}@example.test"];
	}

	/**
	 * @dataProvider provideSenders
	 */
	public function testStoresTheFormSendersAreComparedWith(string $address): void {
		$sender = AddressList::parse($address)->first();

		$normalized = $this->normalizer->normalize($address, AddressEntryType::Individual);

		$this->assertSame($sender?->getEmail(), $normalized);
	}

	/**
	 * @dataProvider provideSenders
	 */
	public function testKeepsTheStoredFormOfASender(string $address): void {
		$stored = $this->normalizer->normalize($address, AddressEntryType::Individual);

		$normalized = $this->normalizer->normalize($stored, AddressEntryType::Individual);

		$this->assertSame($stored, $normalized);
	}

	private static function internationalizedDomain(int $octets): string {
		// 57 "ü" (2 octets each) are the most that fit a 63-character punycode label
		$label = str_repeat('ü', 57);
		$domain = "$label.$label.example";
		return str_repeat('a', $octets - strlen($domain) - 1) . ".$domain";
	}
}
