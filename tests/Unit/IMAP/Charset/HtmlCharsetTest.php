<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\IMAP\Charset;

use ChristophWurst\Nextcloud\Testing\TestCase;
use Iterator;
use OCA\Mail\IMAP\Charset\HtmlCharset;
use function str_repeat;

final class HtmlCharsetTest extends TestCase {
	/**
	 * @dataProvider htmlDocuments
	 */
	public function testDetect(string $html, ?string $expected): void {
		$this->assertSame($expected, HtmlCharset::detect($html));
	}

	public function htmlDocuments(): Iterator {
		yield 'charset attribute' => ['<meta charset="windows-1250"><p>x</p>', 'windows-1250'];
		yield 'unquoted charset attribute' => ['<META CHARSET=shift_jis>', 'shift_jis'];
		yield 'http-equiv pragma' => ['<meta http-equiv="Content-Type" content="text/html; charset=windows-1250">', 'windows-1250'];
		yield 'pragma with attributes in reverse order' => ['<meta content="text/html; charset=\'iso-8859-2\'" HTTP-EQUIV=Content-Type>', 'iso-8859-2'];
		yield 'pragma without http-equiv' => ['<meta content="text/html; charset=windows-1250">', null];
		yield 'first declaration wins' => ['<meta charset=koi8-r><meta charset=windows-1250>', 'koi8-r'];
		yield 'comment is skipped' => ['<!-- <meta charset=shift_jis> --><meta charset=windows-1250>', 'windows-1250'];
		yield 'attribute value is skipped' => ['<div title="<meta charset=shift_jis>"></div><meta charset=windows-1250>', 'windows-1250'];
		yield 'latin1 is decoded as windows-1252' => ['<meta charset=ISO-8859-1>', 'Windows-1252'];
		yield 'utf-16 is decoded as utf-8' => ['<meta charset=utf-16>', 'UTF-8'];
		yield 'empty charset' => ['<meta charset="">', null];
		yield 'no declaration' => ['<html><body><p>x</p></body></html>', null];
		yield 'declaration after 1024 bytes' => [str_repeat(' ', 1024) . '<meta charset=windows-1250>', null];
	}
}
