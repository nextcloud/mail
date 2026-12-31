<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\Html;

use ChristophWurst\Nextcloud\Testing\TestCase;
use DOMDocument;
use OCA\Mail\Html\Parser;

final class ParserTest extends TestCase {
	public function testParseToDomDocument(): void {
		$html = '<html><body><p>Test content</p></body></html>';

		$doc = Parser::parseToDomDocument($html);

		$this->assertInstanceOf(DOMDocument::class, $doc);
	}

	public function testParseMinimalHtml(): void {
		$html = '<html></html>';

		$doc = Parser::parseToDomDocument($html);

		$this->assertInstanceOf(DOMDocument::class, $doc);
	}

	public function testParseMalformedHtml(): void {
		$html = '<p>Unclosed paragraph';

		$doc = Parser::parseToDomDocument($html);

		$this->assertInstanceOf(DOMDocument::class, $doc);
	}

	public function testParseHtmlWithSpecialCharacters(): void {
		$html = '<html><body><p>Test &amp; special &lt; &gt; chars</p></body></html>';

		$doc = Parser::parseToDomDocument($html);

		$this->assertInstanceOf(DOMDocument::class, $doc);
		$paragraphs = $doc->getElementsByTagName('p');
		$this->assertEquals(1, $paragraphs->length);
		$textContent = $paragraphs->item(0)->textContent;
		$this->assertStringContainsString('&', $textContent);
		$this->assertStringContainsString('<', $textContent);
		$this->assertStringContainsString('>', $textContent);
	}

	public function testParseComplexHtml(): void {
		$html = '<html><head><title>Test</title></head><body><div class="container"><p>Content</p></div></body></html>';

		$doc = Parser::parseToDomDocument($html);

		$this->assertInstanceOf(DOMDocument::class, $doc);
		$this->assertInstanceOf(\DOMElement::class, $doc->documentElement);
	}

	public function testParseUtf8FragmentPreservesNonAsciiCharacters(): void {
		$html = '<p><a href="https://example.org">Smluvními podmínkami služby Email.cz 🚀</a></p>';

		$doc = Parser::parseToDomDocument($html);

		$anchors = $doc->getElementsByTagName('a');
		$this->assertEquals(1, $anchors->length);
		$this->assertSame('Smluvními podmínkami služby Email.cz 🚀', $anchors->item(0)->textContent);
		$this->assertStringNotContainsString('?xml', (string)$doc->saveHTML());
	}

	public function testParseUtf8DocumentWithoutMetaCharsetPreservesCharacters(): void {
		$html = '<html><body><p>Όλοι οι άνθρωποι, IČ: 26168685</p></body></html>';

		$doc = Parser::parseToDomDocument($html);

		$paragraphs = $doc->getElementsByTagName('p');
		$this->assertEquals(1, $paragraphs->length);
		$this->assertSame('Όλοι οι άνθρωποι, IČ: 26168685', $paragraphs->item(0)->textContent);
		$this->assertStringNotContainsString('?xml', (string)$doc->saveHTML());
	}

	public function testParseHtmlWithExistingXmlProcessingInstruction(): void {
		$html = '<?xml version="1.0" encoding="UTF-8"?><html><body><p>Příliš žluťoučký kůň</p></body></html>';

		$doc = Parser::parseToDomDocument($html);

		$paragraphs = $doc->getElementsByTagName('p');
		$this->assertEquals(1, $paragraphs->length);
		$this->assertSame('Příliš žluťoučký kůň', $paragraphs->item(0)->textContent);
	}

	public static function declaredCharsetProvider(): \Iterator {
		yield 'meta charset' => ['<meta charset="windows-1250">'];
		yield 'http-equiv' => ['<meta http-equiv="Content-Type" content="text/html; charset=koi8-r">'];
		yield 'uppercase http-equiv' => ['<META HTTP-EQUIV="Content-Type" CONTENT="text/html; charset=shift_jis">'];
		yield 'utf-16' => ['<meta charset="utf-16">'];
		yield 'unknown charset' => ['<meta charset="x-unknown">'];
	}

	/**
	 * Message bodies are converted to UTF-8 but keep the charset they declared
	 *
	 * @dataProvider declaredCharsetProvider
	 */
	public function testParseUtf8DocumentIgnoresDeclaredCharset(string $declaration): void {
		$html = '<html><head>' . $declaration . '</head><body><p><a href="https://example.org">Příliš žluťoučký kůň, Съешь же ещё, 日本語</a></p></body></html>';

		$doc = Parser::parseToDomDocument($html);

		$anchors = $doc->getElementsByTagName('a');
		$this->assertEquals(1, $anchors->length);
		$this->assertSame('Příliš žluťoučký kůň, Съешь же ещё, 日本語', $anchors->item(0)->textContent);
		$this->assertStringNotContainsString('?xml', (string)$doc->saveHTML());
	}

	public function testParseUtf8DocumentWithByteOrderMark(): void {
		$html = "\xEF\xBB\xBF<html><head><meta charset=\"windows-1250\"></head><body><p>Příliš žluťoučký kůň</p></body></html>";

		$doc = Parser::parseToDomDocument($html);

		$this->assertSame('Příliš žluťoučký kůň', $doc->getElementsByTagName('p')->item(0)->textContent);
		$this->assertStringNotContainsString("\xEF\xBB\xBF", (string)$doc->saveHTML());
	}

	public function testParseUtf8DocumentWithAnsiEscapeSequence(): void {
		$html = "<html><body><p>\x1B[31mPříliš žluťoučký kůň\x1B[0m</p></body></html>";

		$doc = Parser::parseToDomDocument($html);

		$this->assertStringContainsString('Příliš žluťoučký kůň', $doc->getElementsByTagName('p')->item(0)->textContent);
	}

	public function testParseLegacyBytesUseDeclaredCharset(): void {
		// "Příliš" in windows-1250, e.g. a body that declares UTF-8 in its header but is not
		$html = "<html><head><meta charset=\"windows-1250\"></head><body><p>P\xF8\xEDli\x9A</p></body></html>";

		$doc = Parser::parseToDomDocument($html);

		$this->assertSame('Příliš', $doc->getElementsByTagName('p')->item(0)->textContent);
	}

	public function testParseIso2022JpBytesUseDeclaredCharset(): void {
		$text = (string)iconv('UTF-8', 'ISO-2022-JP', '日本語のテキスト');
		$html = '<html><head><meta charset="iso-2022-jp"></head><body><p>' . $text . '</p></body></html>';

		$doc = Parser::parseToDomDocument($html);

		$this->assertSame('日本語のテキスト', $doc->getElementsByTagName('p')->item(0)->textContent);
	}

	public function testParseAsciiDocumentKeepsMarkup(): void {
		$html = '<!-- first --><html><head><title>t</title></head><body><p>a</p></body></html>';

		$doc = Parser::parseToDomDocument($html);

		$this->assertSame($html . "\n", $doc->saveHTML());
	}
}
