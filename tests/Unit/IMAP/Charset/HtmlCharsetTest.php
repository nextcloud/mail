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
		yield 'charset attribute' => ['<meta charset="windows-1250"><p>x</p>', 'Windows-1250'];
		yield 'unquoted charset attribute' => ['<META CHARSET=Shift_JIS>', 'CP932'];
		yield 'http-equiv pragma' => ['<meta http-equiv="Content-Type" content="text/html; charset=windows-1250">', 'Windows-1250'];
		yield 'pragma with attributes in reverse order' => ['<meta content="text/html; charset=\'iso-8859-2\'" HTTP-EQUIV=Content-Type>', 'ISO-8859-2'];
		yield 'pragma without http-equiv' => ['<meta content="text/html; charset=windows-1250">', null];
		yield 'first declaration wins' => ['<meta charset=koi8-r><meta charset=windows-1250>', 'KOI8-R'];
		yield 'comment is skipped' => ['<!-- <meta charset=shift_jis> --><meta charset=windows-1250>', 'Windows-1250'];
		yield 'attribute value is skipped' => ['<div title="<meta charset=shift_jis>"></div><meta charset=windows-1250>', 'Windows-1250'];
		yield 'label with spaces' => ['<meta charset=" Latin2 ">', 'ISO-8859-2'];
		yield 'latin1 is decoded as windows-1252' => ['<meta charset=ISO-8859-1>', 'Windows-1252'];
		yield 'us-ascii is decoded as windows-1252' => ['<meta charset=us-ascii>', 'Windows-1252'];
		yield 'utf-16 is decoded as utf-8' => ['<meta charset=utf-16>', 'UTF-8'];
		yield 'x-user-defined is decoded as windows-1252' => ['<meta charset=x-user-defined>', 'Windows-1252'];
		yield 'shift_jis is decoded as CP932' => ['<meta charset=shift_jis>', 'CP932'];
		yield 'gb2312 is decoded as CP936' => ['<meta charset=gb2312>', 'CP936'];
		yield 'euc-kr is decoded as UHC' => ['<meta charset=euc-kr>', 'UHC'];
		yield 'euc-jp is decoded as eucJP-win' => ['<meta charset=euc-jp>', 'eucJP-win'];
		yield 'unknown label' => ['<meta charset=utf-7>', null];
		yield 'replacement label' => ['<meta charset=iso-2022-kr>', null];
		yield 'empty charset' => ['<meta charset="">', null];
		yield 'no declaration' => ['<html><body><p>x</p></body></html>', null];
		yield 'declaration after 1024 bytes' => [str_repeat(' ', 1024) . '<meta charset=windows-1250>', null];
	}
}
