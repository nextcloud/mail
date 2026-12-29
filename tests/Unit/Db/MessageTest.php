<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2021 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\Db;

use ChristophWurst\Nextcloud\Testing\TestCase;
use OCA\Mail\Db\Message;
use OCA\Mail\Service\Avatar\Avatar;

final class MessageTest extends TestCase {

	public function testNewForMessageId(): void {
		$expected = '<abc@123.com>';
		$message = new Message();

		$message->setMessageId($expected);
		$message->setThreadRootId($expected);

		$this->assertEquals($expected, $message->getMessageId());
		$this->assertEquals($expected, $message->getThreadRootId());
	}

	public function testNewWithMessageIdNoAngleBrackets(): void {
		$expected = '<abc@123.com>';
		$noBrackets = 'abc@123.com';
		$message = new Message();

		$message->setMessageId($noBrackets);
		$message->setThreadRootId($noBrackets);

		$this->assertEquals($expected, $message->getMessageId());
		$this->assertEquals($expected, $message->getThreadRootId());
	}

	public function testNewWithMessageIdOneAngleBrackets(): void {
		$expected = '<abc@123.com>';
		$message = new Message();

		$message->setMessageId('abc@123.com>');
		$message->setThreadRootId('abc@123.com>');

		$this->assertEquals($expected, $message->getMessageId());
		$this->assertEquals($expected, $message->getThreadRootId());
	}

	public function testLeadingNewlineOutlook(): void {
		$message = new Message();
		$message->setMessageId("\n <abc@123.com>");

		$this->assertEquals('<abc@123.com>', $message->getMessageId());
	}

	public function testLeadingCrLfFoldedHeader(): void {
		$message = new Message();
		$message->setMessageId("\r\n <abc@123.com>");

		$this->assertEquals('<abc@123.com>', $message->getMessageId());
	}

	public function testLeadingWhitespace(): void {
		$message = new Message();
		$message->setMessageId('   <abc@123.com>');

		$this->assertEquals('<abc@123.com>', $message->getMessageId());
	}

	public function testTrailingWhitespace(): void {
		$message = new Message();
		$message->setMessageId('<abc@123.com>   ');

		$this->assertEquals('<abc@123.com>', $message->getMessageId());
	}

	public function testOutlookMultipleAtSigns(): void {
		$message = new Message();
		$message->setMessageId('<abc@@example.com>');

		$this->assertEquals('<abc@@example.com>', $message->getMessageId());
	}

	public function testThreadrootIdNull(): void {
		$expected = '<abc@123.com>';
		$message = new Message();

		$message->setMessageId($expected);
		$message->setThreadRootId(null);

		$this->assertEquals($expected, $message->getMessageId());
		$this->assertNotNull($message->getThreadRootId());
		$this->assertEquals($expected, $message->getThreadRootId());
	}

	public function testThreadrootIdSet(): void {
		$expected = '<abc@123.com>';
		$message = new Message();

		$message->setMessageId($expected);
		$message->setThreadRootId('<cde789@test.com>');

		$this->assertEquals($expected, $message->getMessageId());
		$this->assertNotNull($message->getThreadRootId());
		$this->assertEquals('<cde789@test.com>', $message->getThreadRootId());
	}

	public function testThreadrootIdZeroIsValid(): void {
		$message = new Message();
		$message->setMessageId('<abc@123.com>');

		$message->setThreadRootId('0');

		$this->assertSame('<0>', $message->getThreadRootId());
	}

	public function testThreadrootIdEmptyString(): void {
		$expected = '<abc@123.com>';
		$message = new Message();

		$message->setMessageId($expected);
		$message->setThreadRootId('');

		$this->assertEquals($expected, $message->getMessageId());
		$this->assertNotNull($message->getThreadRootId());
		$this->assertEquals($expected, $message->getThreadRootId());
	}

	public function testSetInReplyToEmpty(): void {
		$expected = '<abc@123.com>';
		$message = new Message();

		$message->setMessageId($expected);
		$message->setThreadRootId('');
		$message->setInReplyTo('');

		$this->assertEquals($expected, $message->getMessageId());
		$this->assertNotNull($message->getThreadRootId());
		$this->assertEquals($expected, $message->getThreadRootId());
		$this->assertNull($message->getInReplyTo());
	}

	public function testSetAvatar(): void {
		$expected = new Avatar(
			'http://example.com/avatar.png',
			'image/png',
			true
		);
		$message = new Message();

		$message->setAvatar($expected);

		$this->assertEquals($expected, $message->getAvatar());
	}

	public function testSetFetchAvatarFromClient(): void {
		$message = new Message();

		$message->setFetchAvatarFromClient(true);

		$this->assertTrue($message->jsonSerialize()['fetchAvatarFromClient']);
	}
}
