<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\Db;

use ChristophWurst\Nextcloud\Testing\TestCase;
use OCA\Mail\Db\LocalAttachment;

final class LocalAttachmentTest extends TestCase {
	public function testIsDispositionAttachmentOrInlineWithAttachment(): void {
		$attachment = new LocalAttachment();
		$attachment->setDisposition(LocalAttachment::DISPOSITION_ATTACHMENT);

		$this->assertTrue($attachment->isDispositionAttachmentOrInline());
	}

	public function testIsDispositionAttachmentOrInlineWithInline(): void {
		$attachment = new LocalAttachment();
		$attachment->setDisposition(LocalAttachment::DISPOSITION_INLINE);

		$this->assertTrue($attachment->isDispositionAttachmentOrInline());
	}

	public function testIsDispositionAttachmentOrInlineWithNull(): void {
		$attachment = new LocalAttachment();
		$attachment->setDisposition(LocalAttachment::DISPOSITION_OMIT);

		$this->assertFalse($attachment->isDispositionAttachmentOrInline());
	}

	public function testIsDispositionAttachmentOrInlineWithNoDispositionSet(): void {
		$attachment = new LocalAttachment();

		$this->assertFalse($attachment->isDispositionAttachmentOrInline());
	}

	public function testJsonSerializeIncludesSize(): void {
		$attachment = new LocalAttachment();
		$attachment->setSize(2048);

		$this->assertSame(2048, $attachment->jsonSerialize()['size']);
	}

	public function testJsonSerializeWithUnknownSize(): void {
		$attachment = new LocalAttachment();

		$this->assertArrayHasKey('size', $attachment->jsonSerialize());
		$this->assertNull($attachment->jsonSerialize()['size']);
	}

	public function testSizeIsNotPersisted(): void {
		$attachment = new LocalAttachment();

		$attachment->setSize(2048);

		$this->assertArrayNotHasKey('size', $attachment->getUpdatedFields());
	}

	/**
	 * @dataProvider fileNameData
	 */
	public function testSetFileNameTruncatesLongNames(string $fileName, string $expected): void {
		$attachment = new LocalAttachment();

		$attachment->setFileName($fileName);

		$this->assertSame($expected, $attachment->getFileName());
		$this->assertLessThanOrEqual(LocalAttachment::FILE_NAME_MAX_LENGTH, mb_strlen($attachment->getFileName()));
	}

	/**
	 * @return \Iterator<string, array{string, string}>
	 */
	public static function fileNameData(): \Iterator {
		$max = LocalAttachment::FILE_NAME_MAX_LENGTH;

		yield 'short name is unchanged' => ['report.pdf', 'report.pdf'];
		yield 'name at the limit is unchanged' => [
			str_repeat('a', $max - 4) . '.pdf',
			str_repeat('a', $max - 4) . '.pdf',
		];
		yield 'long ascii name keeps extension' => [
			str_repeat('a', $max + 45) . '.pdf',
			str_repeat('a', $max - 4) . '.pdf',
		];
		yield 'long multibyte name keeps extension' => [
			str_repeat('日', $max + 46) . '.docx',
			str_repeat('日', $max - 5) . '.docx',
		];
		yield 'long emoji name keeps extension' => [
			str_repeat('😀', $max + 45) . '.txt',
			str_repeat('😀', $max - 4) . '.txt',
		];
		yield 'long name without extension' => [
			str_repeat('b', $max + 45),
			str_repeat('b', $max),
		];
		yield 'long name that only has a leading dot' => [
			'.' . str_repeat('c', $max + 44),
			'.' . str_repeat('c', $max - 1),
		];
		yield 'extension longer than the allowed length' => [
			'a.' . str_repeat('x', $max + 43),
			'a.' . str_repeat('x', $max - 2),
		];
		yield 'inner dot with a long tail' => [
			'v2.5 ' . str_repeat('d', $max + 40),
			'v2.5 ' . str_repeat('d', $max - 5),
		];
		yield 'trailing dot' => [
			str_repeat('e', $max + 44) . '.',
			str_repeat('e', $max - 1) . '.',
		];
		yield 'only the last extension is kept' => [
			str_repeat('f', $max + 40) . '.tar.gz',
			str_repeat('f', $max - 3) . '.gz',
		];
		yield 'extension of exactly the allowed length is kept' => [
			str_repeat('g', $max + 40) . '.' . str_repeat('h', 15),
			str_repeat('g', $max - 16) . '.' . str_repeat('h', 15),
		];
		yield 'extension one longer than the allowed length is dropped' => [
			str_repeat('g', $max + 40) . '.' . str_repeat('h', 16),
			str_repeat('g', $max),
		];
		yield 'name one over the limit without extension' => [
			str_repeat('i', $max + 1),
			str_repeat('i', $max),
		];
		yield 'empty name is unchanged' => ['', ''];
	}
}
