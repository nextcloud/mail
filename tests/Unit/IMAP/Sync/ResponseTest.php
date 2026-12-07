<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2017 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Mail\Tests\Unit\IMAP\Sync;

use ChristophWurst\Nextcloud\Testing\TestCase;
use OCA\Mail\IMAP\Sync\Response;

final class ResponseTest extends TestCase {
	public function testJsonSerialize(): void {
		$newMessages = [];
		$changedMessages = [];
		$vanishedMessages = [];
		$response = new Response($newMessages, $changedMessages, $vanishedMessages);
		$expected = [
			'newMessages' => [],
			'changedMessages' => [],
			'vanishedMessages' => [],
			'stats' => null,
			'syncedAt' => null,
			'unreadThreadIds' => null,
		];

		$json = $response->jsonSerialize();

		$this->assertEquals($expected, $json);
	}

	public function testJsonSerializeWithSyncState(): void {
		$response = new Response([], [], [], null, 1_000, [3, 5]);

		$json = $response->jsonSerialize();

		$this->assertSame(1_000, $json['syncedAt']);
		$this->assertSame([3, 5], $json['unreadThreadIds']);
	}
}
