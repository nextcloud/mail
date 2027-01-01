<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2023 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Mail\Tests\Unit\IMAP\Charset;

use ChristophWurst\Nextcloud\Testing\TestCase;
use Horde_Mime_Part;
use Iterator;
use OCA\Mail\IMAP\Charset\Converter;
use function fopen;
use function fwrite;
use function iconv;
use function mb_convert_encoding;

final class ConverterTest extends TestCase {

	public Converter $converter;
	protected function setUp(): void {
		parent::setUp();

		$this->converter = new Converter();
	}

	/**
	 * @dataProvider dataProviderMimeParts
	 */
	public function testConvert($mimePart, $expected): void {
		$actual = $this->converter->convert($mimePart);
		$this->assertEquals($expected, $actual);
		$isUtf8 = mb_check_encoding($actual, 'UTF-8');
		$this->assertTrue($isUtf8);
	}

	public function dataProviderMimeParts(): array {
		// UTF8
		$utfMimePart = new Horde_Mime_Part();
		$utfMimePart->setType('text/plain');
		$utfMimePart->setCharset('UTF-8');
		$utfMimePart->setContents('😊');
		// UTF8 stream
		$utfMimeStreamPart = new Horde_Mime_Part();
		$utfMimeStreamPart->setType('text/plain');
		$utfMimeStreamPart->setCharset('UTF-8');
		$fh = fopen('php://temp', 'r+');
		fwrite($fh, '💦');
		$utfMimeStreamPart->setContents($fh, [ 'usestream' => true, ]);
		// Hebrew
		$iso88591MimePart = new Horde_Mime_Part();
		$iso88591MimePart->setType('text/plain');
		$iso88591MimePart->setCharset('ISO-8859-1');
		$iso88591MimePart->setContents(mb_convert_encoding('Ümlaut', 'ISO-8859-1', 'UTF-8'));
		$iso88591MimePart_noCharset = new Horde_Mime_Part();
		$iso88591MimePart_noCharset->setContents('בה בדף לחבר ממונרכיה, בקר בגרסה ואמנות דת');
		// Japanese
		$iso2022jpText = '外せ園査リツハワ題';
		$iso2022jpBytes = mb_convert_encoding($iso2022jpText, 'ISO-2022-JP', 'UTF-8');

		$iso2022jpMimePart = new Horde_Mime_Part();
		$iso2022jpMimePart->setType('text/plain');
		$iso2022jpMimePart->setCharset('ISO-2022-JP');
		$iso2022jpMimePart->setContents($iso2022jpBytes);

		$iso2022jpLowerMimePart = new Horde_Mime_Part();
		$iso2022jpLowerMimePart->setType('text/plain');
		$iso2022jpLowerMimePart->setCharset('iso-2022-jp');
		$iso2022jpLowerMimePart->setContents($iso2022jpBytes);
		// Korean (Outlook) - all ks_c_5601 spellings map to UHC (CP949). Encode
		// with iconv to avoid depending on mbstring's UHC support, and cover the
		// case-insensitive charset spellings.
		$koreanText = '안녕하세요';
		$koreanBytes = iconv('UTF-8', 'CP949', $koreanText);
		$koreanCharsets = ['ks_c_5601-1987', 'ks_c_5601-1989', 'KS_C_5601-1987', 'Ks_C_5601-1987', 'cp949', 'windows-949'];
		$koreanCases = [];
		foreach ($koreanCharsets as $koreanCharset) {
			$koreanMimePart = new Horde_Mime_Part();
			$koreanMimePart->setType('text/plain');
			$koreanMimePart->setCharset($koreanCharset);
			$koreanMimePart->setContents($koreanBytes);
			$koreanCases[] = [$koreanMimePart, $koreanText];
		}
		// Arabic - not in mb
		$windowsMimePart = new Horde_Mime_Part();
		$windowsMimePart->setType('text/plain');
		$windowsMimePart->setCharset('Windows-1256');
		$windowsMimePart->setContents(iconv('UTF-8', 'Windows-1256', 'قام زهاء أوراقهم ما,'));

		return array_merge([
			[$utfMimePart, '😊'],
			[$utfMimeStreamPart, '💦'],
			[$iso88591MimePart, 'Ümlaut'],
			[$iso2022jpMimePart, $iso2022jpText],
			[$iso2022jpLowerMimePart, $iso2022jpText],
			[$iso88591MimePart_noCharset, 'בה בדף לחבר ממונרכיה, בקר בגרסה ואמנות דת'],
		], $koreanCases, [
			[$windowsMimePart, 'قام زهاء أوراقهم ما,'],
		]);
	}

	/**
	 * IMAP servers report charset=us-ascii in the body structure when the
	 * Content-Type header has no charset parameter.
	 *
	 * @dataProvider dataProviderHtmlParts
	 */
	public function testConvertHtmlWithCharsetInMeta(string $type, ?string $charset, string $body, string $expected): void {
		$mimePart = new Horde_Mime_Part();
		$mimePart->setType($type);
		if ($charset !== null) {
			$mimePart->setCharset($charset);
		}
		$mimePart->setContents($body);

		$this->assertSame($expected, $this->converter->convert($mimePart));
	}

	public function dataProviderHtmlParts(): Iterator {
		$czech = '<html><head><meta http-equiv="Content-Type" content="text/html; charset=windows-1250"></head><body><p>Příliš žluťoučký kůň</p></body></html>';
		$czechBytes = iconv('UTF-8', 'Windows-1250', $czech);
		$czechKoi8Meta = '<meta charset="koi8-r"><p>Příliš žluťoučký kůň</p>';
		$japanese = '<meta charset="shift_jis"><p>日本語のテキストです。</p>';
		$japaneseWindows = '<meta charset="shift_jis"><p>①㈱のテキストです。</p>';
		$chineseWindows = '<meta charset="gb2312"><p>朱镕基</p>';
		$wrongMeta = '<meta charset="windows-1250"><p>Žluťoučký kůň</p>';
		$utf8Meta = '<meta charset="utf-8"><p>Ümlaut</p>';
		$noMeta = '<p>Ümlaut</p>';

		yield 'meta charset without MIME charset' => ['text/html', null, $czechBytes, $czech];
		yield 'meta charset with MIME us-ascii' => ['text/html', 'us-ascii', $czechBytes, $czech];
		yield 'multibyte meta charset' => ['text/html', 'us-ascii', mb_convert_encoding($japanese, 'SJIS', 'UTF-8'), $japanese];
		yield 'Shift_JIS meta with Windows characters' => ['text/html', 'us-ascii', mb_convert_encoding($japaneseWindows, 'CP932', 'UTF-8'), $japaneseWindows];
		yield 'GB2312 meta with Windows characters' => ['text/html', 'us-ascii', mb_convert_encoding($chineseWindows, 'CP936', 'UTF-8'), $chineseWindows];
		yield 'unknown meta charset is ignored' => ['text/html', 'us-ascii', mb_convert_encoding('<meta charset="utf-7">' . $noMeta, 'ISO-8859-1', 'UTF-8'), '<meta charset="utf-7">' . $noMeta];
		yield 'MIME charset wins over meta' => ['text/html', 'windows-1250', iconv('UTF-8', 'Windows-1250', $czechKoi8Meta), $czechKoi8Meta];
		yield 'valid UTF-8 wins over meta' => ['text/html', 'us-ascii', $wrongMeta, $wrongMeta];
		yield 'invalid UTF-8 with UTF-8 meta' => ['text/html', 'us-ascii', mb_convert_encoding($utf8Meta, 'ISO-8859-1', 'UTF-8'), $utf8Meta];
		yield 'HTML without meta' => ['text/html', 'us-ascii', mb_convert_encoding($noMeta, 'ISO-8859-1', 'UTF-8'), $noMeta];
		yield 'plain text ignores meta' => ['text/plain', 'us-ascii', $czechBytes, mb_convert_encoding($czechBytes, 'UTF-8', 'ISO-8859-1')];
	}

	/**
	 * A part without a charset header must still decode via detection.
	 */
	public function testConvertWithNullCharsetFallback(): void {
		$mimePart = $this->createMock(Horde_Mime_Part::class);
		$mimePart->method('getContents')
			->willReturn(mb_convert_encoding('Tëst', 'ISO-8859-1', 'UTF-8'));
		$mimePart->method('getCharset')
			->willReturn(null);

		$result = $this->converter->convert($mimePart);

		$this->assertEquals('Tëst', $result);
		$this->assertTrue(mb_check_encoding($result, 'UTF-8'));
	}

	/**
	 * Test that an invalid/unknown charset name does not let ValueError bubble up.
	 *
	 * When an invalid charset is provided, Converter catches the ValueError
	 * and falls back to mbstring auto-detection. The result depends on
	 * mb_detect_order, but the important behavior is that no ValueError escapes.
	 */
	public function testConvertWithInvalidCharsetDoesNotThrowValueError(): void {
		$mimePart = $this->createMock(Horde_Mime_Part::class);
		$mimePart->method('getContents')
			->willReturn(mb_convert_encoding('Tëst with spëcial chärs', 'ISO-8859-1', 'UTF-8'));
		$mimePart->method('getCharset')
			->willReturn('INVALID-CHARSET-NAME-12345');

		$thrown = null;
		$result = null;
		try {
			$result = $this->converter->convert($mimePart);
		} catch (\ValueError $e) {
			$thrown = $e;
		} catch (\OCA\Mail\Exception\ServiceException) {
			// ServiceException is acceptable (auto-detection failed)
		}

		$this->assertNull($thrown, 'ValueError should not bubble up from convert()');
		if ($result !== null) {
			$this->assertTrue(mb_check_encoding($result, 'UTF-8'), 'A successful conversion must yield valid UTF-8');
		}
	}
}
