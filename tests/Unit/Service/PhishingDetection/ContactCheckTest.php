<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\Service\PhishingDetection;

use ChristophWurst\Nextcloud\Testing\TestCase;
use OCA\Mail\Service\ContactsIntegration;
use OCA\Mail\Service\PhishingDetection\ContactCheck;
use OCP\IL10N;
use PHPUnit\Framework\MockObject\MockObject;

final class ContactCheckTest extends TestCase {
	private ContactCheck $check;
	private ContactsIntegration&MockObject $contactsIntegration;
	private IL10N&MockObject $l10n;

	protected function setUp(): void {
		parent::setUp();

		$this->contactsIntegration = $this->createMock(ContactsIntegration::class);
		$this->l10n = $this->createMock(IL10N::class);
		$this->l10n->method('t')->willReturnArgument(0);

		$this->check = new ContactCheck($this->contactsIntegration, $this->l10n);
	}

	public function testExactEmailMatchReturnsNonPhishing(): void {
		$this->contactsIntegration->method('getContactsWithName')->willReturn([
			['uid' => 'contact1', 'email' => ['sender@example.com']],
		]);

		$result = $this->check->run('currentUser', 'Sender Name', 'sender@example.com');

		$this->assertFalse($result->isPhishing());
	}

	public function testNoContactMatchReturnsNonPhishing(): void {
		$this->contactsIntegration->method('getContactsWithName')->willReturn([]);

		$result = $this->check->run('currentUser', 'Unknown Name', 'unknown@example.com');

		$this->assertFalse($result->isPhishing());
	}

	public function testDifferentEmailSingleContactReturnsPhishing(): void {
		$this->contactsIntegration->method('getContactsWithName')->willReturn([
			['uid' => 'contact1', 'label' => 'Sender Name', 'email' => ['different@example.com']],
		]);

		$result = $this->check->run('currentUser', 'Sender Name', 'sender@example.com');

		$this->assertTrue($result->isPhishing());
	}

	public function testDifferentEmailMultipleContactsReturnsPhishing(): void {
		$this->contactsIntegration->method('getContactsWithName')->willReturn([
			['uid' => 'contact1', 'label' => 'Sender Name', 'email' => ['email1@example.com', 'email2@example.com']],
		]);

		$result = $this->check->run('currentUser', 'Sender Name', 'sender@example.com');

		$this->assertTrue($result->isPhishing());
	}

	public function testCaseInsensitiveEmailComparison(): void {
		$this->contactsIntegration->method('getContactsWithName')->willReturn([
			['uid' => 'contact1', 'email' => ['Test@Example.com']],
		]);

		$result = $this->check->run('currentUser', 'Sender Name', 'test@example.com');

		$this->assertFalse($result->isPhishing());
	}

	public function testContactMissingEmailFieldSkipped(): void {
		$this->contactsIntegration->method('getContactsWithName')->willReturn([
			['uid' => 'contact1'],
		]);

		$result = $this->check->run('currentUser', 'Sender Name', 'sender@example.com');

		$this->assertFalse($result->isPhishing());
	}

	public function testMultipleContacts(): void {
		$this->contactsIntegration->method('getContactsWithName')->willReturn([
			['uid' => 'contact1', 'label' => 'Sender Name', 'email' => ['email1@example.com']],
			['uid' => 'contact2', 'label' => 'Sender Name', 'email' => ['email2@example.com']],
		]);

		$result = $this->check->run('currentUser', 'Sender Name', 'sender@example.com');

		$this->assertTrue($result->isPhishing());
	}

	public function testPartialNameMatchReturnsNonPhishing(): void {
		$this->contactsIntegration->method('getContactsWithName')->willReturn([
			['id' => 'c1', 'label' => 'Mary Smith', 'email' => ['mary.smith@real-contact.example']],
		]);

		$result = $this->check->run('currentUser', 'Mary', 'mary@unrelated-sender.example');

		$this->assertFalse($result->isPhishing());
	}

	public function testFullNameMatchIsCaseInsensitiveAndTrimmed(): void {
		$this->contactsIntegration->method('getContactsWithName')->willReturn([
			['id' => 'c1', 'label' => 'Mary Smith', 'email' => ['mary.smith@real-contact.example']],
		]);

		$result = $this->check->run('currentUser', ' mary smith ', 'mary@unrelated-sender.example');

		$this->assertTrue($result->isPhishing());
	}

	public function testNonAsciiNameMatchIsCaseInsensitive(): void {
		$this->contactsIntegration->method('getContactsWithName')->willReturn([
			['id' => 'c1', 'label' => 'Jörg Müller', 'email' => ['joerg@real-contact.example']],
		]);

		$result = $this->check->run('currentUser', 'JÖRG MÜLLER', 'joerg@unrelated-sender.example');

		$this->assertTrue($result->isPhishing());
	}

	public function testSenderEmailOfPartialNameContactReturnsNonPhishing(): void {
		$this->contactsIntegration->method('getContactsWithName')->willReturn([
			['id' => 'c1', 'label' => 'Mary', 'email' => ['m1@example.com']],
			['id' => 'c2', 'label' => 'Mary Smith', 'email' => ['m2@example.com']],
		]);

		$result = $this->check->run('currentUser', 'Mary', 'm2@example.com');

		$this->assertFalse($result->isPhishing());
	}

	public function testOnlyFullNameContactEmailsAreReported(): void {
		$this->contactsIntegration->method('getContactsWithName')->willReturn([
			['id' => 'c1', 'label' => 'Mary', 'email' => ['m1@example.com']],
			['id' => 'c2', 'label' => 'Mary Smith', 'email' => ['m2@example.com']],
		]);
		$l10n = $this->createMock(IL10N::class);
		$l10n->expects($this->once())
			->method('t')
			->with($this->anything(), ['x@evil.example', 'Mary', 'm1@example.com'])
			->willReturn('warning');
		$check = new ContactCheck($this->contactsIntegration, $l10n);

		$result = $check->run('currentUser', 'Mary', 'x@evil.example');

		$this->assertTrue($result->isPhishing());
	}

	public function testEmptySenderNameReturnsNonPhishing(): void {
		$this->contactsIntegration->method('getContactsWithName')->willReturn([
			['id' => 'c1', 'label' => 'Mary Smith', 'email' => ['m@example.com']],
		]);

		$result = $this->check->run('currentUser', '', 'nobody@example.com');

		$this->assertFalse($result->isPhishing());
	}

	public function testContactWithoutLabelIsNotANameMatch(): void {
		$this->contactsIntegration->method('getContactsWithName')->willReturn([
			['id' => 'c1', 'email' => ['other@example.com']],
			['id' => 'c2', 'label' => null, 'email' => ['another@example.com']],
		]);

		$result = $this->check->run('currentUser', 'Sender Name', 'sender@example.com');

		$this->assertFalse($result->isPhishing());
	}
}
