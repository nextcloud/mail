<?php

declare(strict_types=1);

/*
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit;

use ChristophWurst\Nextcloud\Testing\TestCase;
use OCA\Mail\Attachment;

class AttachmentTest extends TestCase {
	public static function inlineProvider(): array {
		return [
			'image referenced by the body' => ['image/png', '<logo@example.com>', 'inline', true],
			'image without disposition' => ['image/png', '<logo@example.com>', null, true],
			'attachment with a content ID' => ['application/pdf', '<report@example.com>', 'attachment', false],
			'inline part without content ID' => ['image/png', null, 'inline', false],
			'embedded message' => ['message/rfc822', '<message@example.com>', 'inline', false],
		];
	}

	/**
	 * @dataProvider inlineProvider
	 */
	public function testIsInline(string $type, ?string $contentId, ?string $disposition, bool $expected): void {
		$attachment = new Attachment('2', null, $type, 'bytes', 5, $contentId, $disposition);

		$inline = $attachment->isInline();

		self::assertSame($expected, $inline);
	}
}
