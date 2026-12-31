<?php

declare(strict_types=1);

/*
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\Service;

use ChristophWurst\Nextcloud\Testing\TestCase;
use OCA\Mail\Service\SvgSanitizer;

final class SvgSanitizerTest extends TestCase {
	private const PNG_DATA_URI = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8DwHwAFBQIAX8jx0gAAAABJRU5ErkJggg==';

	private SvgSanitizer $sanitizer;

	protected function setUp(): void {
		parent::setUp();

		$this->sanitizer = new SvgSanitizer();
	}

	public function testKeepsSafeGraphics(): void {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10">'
			. '<circle cx="5" cy="5" r="4" fill="red" transform="translate(1 1) rotate(45)"/></svg>';

		$result = $this->sanitizer->sanitize($svg);

		$this->assertStringContainsString('<circle', $result);
		$this->assertStringContainsString('fill="red"', $result);
		$this->assertStringContainsString('viewBox="0 0 10 10"', $result);
		$this->assertStringContainsString('transform="translate(1 1) rotate(45)"', $result);
	}

	public function testKeepsIllustratorExportWithPublicDoctype(): void {
		$svg = '<?xml version="1.0" encoding="utf-8"?>'
			. "\n<!-- Generator: Adobe Illustrator 27.0.0, SVG Export Plug-In . SVG Version: 6.00 Build 0)  -->\n"
			. '<!DOCTYPE svg PUBLIC "-//W3C//DTD SVG 1.1//EN" "http://www.w3.org/Graphics/SVG/1.1/DTD/svg11.dtd">'
			. '<svg version="1.1" id="Layer_1" xmlns="http://www.w3.org/2000/svg"'
			. ' xmlns:xlink="http://www.w3.org/1999/xlink" x="0px" y="0px" viewBox="0 0 100 100"'
			. ' style="enable-background:new 0 0 100 100;" xml:space="preserve">'
			. '<style type="text/css">.st0{fill:#E30613;}</style>'
			. '<rect class="st0" width="100" height="100"/></svg>';

		$result = $this->sanitizer->sanitize($svg);

		$this->assertStringContainsString('<rect class="st0"', $result);
		$this->assertStringContainsString('.st0{fill:#E30613;}', $result);
		$this->assertStringContainsString('xml:space="preserve"', $result);
		$this->assertStringNotContainsString('DOCTYPE', $result);
		$this->assertStringNotContainsString('Generator', $result);
	}

	public function testDropsInternalDoctypeSubset(): void {
		$svg = '<!DOCTYPE svg [<!ENTITY xxe SYSTEM "file:///etc/passwd">]>'
			. '<svg xmlns="http://www.w3.org/2000/svg"><text>&xxe;</text></svg>';

		$result = $this->sanitizer->sanitize($svg);

		$this->assertStringNotContainsString('ENTITY', $result);
		$this->assertStringNotContainsString('passwd', $result);
		$this->assertStringNotContainsString('root:', $result);
	}

	public function testRejectsInternalDoctypeSubsetInUtf16(): void {
		$markup = '<?xml version="1.0" encoding="UTF-16"?>'
			. '<!DOCTYPE svg [<!ENTITY xxe SYSTEM "file:///etc/passwd">]>'
			. '<svg xmlns="http://www.w3.org/2000/svg"><rect/></svg>';
		$svg = "\xFF\xFE" . mb_convert_encoding($markup, 'UTF-16LE', 'UTF-8');

		$this->assertSame('', $this->sanitizer->sanitize($svg));
	}

	public function testReturnsEmptyForInvalidMarkup(): void {
		$this->assertSame('', $this->sanitizer->sanitize('this is not <<< svg'));
		$this->assertSame('', $this->sanitizer->sanitize(''));
	}

	public function testReturnsEmptyForNonSvgRoot(): void {
		$this->assertSame('', $this->sanitizer->sanitize('<html xmlns="http://www.w3.org/1999/xhtml"><svg xmlns="http://www.w3.org/2000/svg"/></html>'));
	}

	public function testRejectsOversizedInput(): void {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg">' . str_repeat(' ', 2 * 1024 * 1024) . '</svg>';

		$this->assertSame('', $this->sanitizer->sanitize($svg));
	}

	public function testRemovesScript(): void {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script><rect/></svg>';

		$result = $this->sanitizer->sanitize($svg);

		$this->assertStringNotContainsString('script', $result);
		$this->assertStringContainsString('<rect', $result);
	}

	public function testRemovesAnimationElements(): void {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg"><a><rect width="10"/>'
			. '<animate attributeName="href" values="javascript:alert(1)"/>'
			. '<animateTransform attributeName="transform"/><animateMotion path="M0 0"/>'
			. '<set attributeName="href" to="javascript:alert(1)"/></a></svg>';

		$result = $this->sanitizer->sanitize($svg);

		$this->assertStringNotContainsString('javascript', $result);
		$this->assertStringNotContainsString('attributeName="href"', $result);
		$this->assertStringContainsString('<rect width="10"', $result);
	}

	public function testRemovesForeignNamespaceElements(): void {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" xmlns:h="http://www.w3.org/1999/xhtml">'
			. '<h:iframe srcdoc="&lt;script&gt;alert(1)&lt;/script&gt;"/>'
			. '<h:object data="https://evil.example/x"/>'
			. '<h:meta http-equiv="refresh" content="0;url=https://evil.example"/>'
			. '<h:img srcset="https://evil.example/x 1x"/><h:video poster="https://evil.example/p"/>'
			. '<foreignObject><h:div>x</h:div></foreignObject>'
			. '<rect width="10"/></svg>';

		$result = $this->sanitizer->sanitize($svg);

		$this->assertStringNotContainsString('evil.example', $result);
		$this->assertStringNotContainsString('srcdoc', $result);
		$this->assertStringNotContainsString('foreignObject', $result);
		$this->assertStringContainsString('<rect width="10"', $result);
	}

	public function testRemovesSvgElementsWithoutSvgNamespace(): void {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" xmlns:x="urn:x"><x:script>alert(1)</x:script><x:rect/></svg>';

		$result = $this->sanitizer->sanitize($svg);

		$this->assertStringNotContainsString('alert', $result);
		$this->assertStringNotContainsString('x:rect', $result);
	}

	public function testRemovesEventHandlersAndUnknownAttributes(): void {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" xmlns:inkscape="http://www.inkscape.org/namespaces/inkscape">'
			. '<rect onload="evil()" inkscape:label="Layer" width="10"/></svg>';

		$result = $this->sanitizer->sanitize($svg);

		$this->assertStringNotContainsString('onload', $result);
		$this->assertStringNotContainsString('inkscape:label', $result);
		$this->assertStringContainsString('width="10"', $result);
	}

	public function testRemovesExternalReference(): void {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink">'
			. '<use xlink:href="https://evil.example/sprite.svg#a"/><use href="javascript:alert(1)"/></svg>';

		$result = $this->sanitizer->sanitize($svg);

		$this->assertStringNotContainsString('evil.example', $result);
		$this->assertStringNotContainsString('javascript', $result);
	}

	public function testRemovesReferenceWithCustomOrUndeclaredNamespacePrefix(): void {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" xmlns:fo_B1-ar="http://www.w3.org/1999/xlink">'
			. '<use fo_B1-ar:href="https://evil.example"/><use foo:href="https://evil.example"/></svg>';

		$this->assertStringNotContainsString('evil.example', $this->sanitizer->sanitize($svg));
	}

	public function testKeepsSameDocumentReference(): void {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink">'
			. '<defs><rect id="icon" width="10"/></defs><use xlink:href="#icon"/></svg>';

		$result = $this->sanitizer->sanitize($svg);

		$this->assertStringContainsString('xlink:href="#icon"', $result);
	}

	public function testKeepsEmbeddedRasterImage(): void {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink">'
			. '<image width="1" height="1" xlink:href="' . self::PNG_DATA_URI . '"/>'
			. '<image width="1" height="1" href="' . self::PNG_DATA_URI . '"/></svg>';

		$result = $this->sanitizer->sanitize($svg);

		$this->assertStringContainsString('xlink:href="' . self::PNG_DATA_URI . '"', $result);
		$this->assertStringContainsString(' href="' . self::PNG_DATA_URI . '"', $result);
	}

	public function testRemovesNonRasterDataUri(): void {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg">'
			. '<image href="data:image/svg+xml;base64,PHN2Zy8+" width="1"/>'
			. '<use href="data:image/png;base64,iVBORw0KGgo="/></svg>';

		$result = $this->sanitizer->sanitize($svg);

		$this->assertStringNotContainsString('data:', $result);
	}

	public function testRemovesSrcAttribute(): void {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg">'
			. '<image src="https://tracker.example/pixel.gif" width="1" height="1"/></svg>';

		$result = $this->sanitizer->sanitize($svg);

		$this->assertStringNotContainsString('tracker.example', $result);
		$this->assertStringContainsString('width="1"', $result);
	}

	public function testRemovesExternalUrlFromPresentationAttributes(): void {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg"><rect width="10"'
			. ' fill="url(http://e.com/x)" filter="url(\'http://e.com/f\')" mask="url( http://e.com/m)"'
			. ' clip-path="URL(http://e.com/c)" marker-start="url(//e.com/s)" stroke="u\72l(http://e.com/s)"/></svg>';

		$result = $this->sanitizer->sanitize($svg);

		$this->assertStringNotContainsString('e.com', $result);
		$this->assertStringContainsString('width="10"', $result);
	}

	public function testKeepsFragmentUrlInPresentationAttribute(): void {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg"><rect fill="url(#g)" stroke="url(\'#s\')"/></svg>';

		$result = $this->sanitizer->sanitize($svg);

		$this->assertStringContainsString('fill="url(#g)"', $result);
		$this->assertStringContainsString('stroke="url(\'#s\')"', $result);
	}

	public function testStripsExternalUrlFromStyleAttribute(): void {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg">'
			. '<rect style="stroke: blue; fill: url(https://tracker.example/img.png)" width="10"/></svg>';

		$result = $this->sanitizer->sanitize($svg);

		$this->assertStringNotContainsString('tracker.example', $result);
		$this->assertStringContainsString('width="10"', $result);
	}

	public function testKeepsSameDocumentUrlInStyleAttribute(): void {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg">'
			. '<rect style="fill: url(#g)" width="10"/></svg>';

		$result = $this->sanitizer->sanitize($svg);

		$this->assertStringContainsString('style="fill: url(#g)"', $result);
	}

	public function testKeepsClassBasedStyleSheet(): void {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg"><style><![CDATA['
			. '.st0{fill:red;stroke:url(#g)} @media (min-width: 10px) { .st1 { fill: blue } }'
			. ']]></style><rect class="st0" width="10"/></svg>';

		$result = $this->sanitizer->sanitize($svg);

		$this->assertStringContainsString('.st0{fill:red;stroke:url(#g)}', $result);
		$this->assertStringContainsString('.st1 { fill: blue }', $result);
	}

	public function testStripsExternalUrlsFromStyleElement(): void {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg"><style>'
			. '@import url(http://e.com/a.css); @import "http://e.com/b.css";'
			. '@font-face { font-family: x; src: url(http://e.com/f.woff) }'
			. '.a { fill: u\72l(http://e.com/x); stroke: red }'
			. '.b { background: image-set("http://e.com/x" 1x) }'
			. '.c { fill: url("http://e.com/)x") }'
			. '.d { --x: url(http://e.com/v) }'
			. '@media screen { .e { fill: url(http://e.com/m) } }'
			. '</style><rect width="10"/></svg>';

		$result = $this->sanitizer->sanitize($svg);

		$this->assertStringNotContainsString('e.com', $result);
		$this->assertStringNotContainsString('@import', $result);
		$this->assertStringNotContainsString('url(', $result);
		$this->assertStringContainsString('stroke: red', $result);
	}

	public function testRemovesCommentsAndProcessingInstructions(): void {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg">'
			. '<?xml-stylesheet type="text/css" href="style.css"?><!-- comment -->'
			. '<rect width="10"/></svg>';

		$result = $this->sanitizer->sanitize($svg);

		$this->assertStringNotContainsString('<?xml-stylesheet', $result);
		$this->assertStringNotContainsString('comment', $result);
		$this->assertStringContainsString('<rect', $result);
	}

	public function testRemovesXslTransform(): void {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg"'
			. ' xmlns:xsl="http://www.w3.org/1999/XSL/Transform">'
			. '<xsl:stylesheet version="1.0"><xsl:template match="/">'
			. '<script>alert(1)</script></xsl:template></xsl:stylesheet>'
			. '<rect width="10"/></svg>';

		$result = $this->sanitizer->sanitize($svg);

		$this->assertStringNotContainsString('xsl:stylesheet', $result);
		$this->assertStringNotContainsString('alert', $result);
		$this->assertStringContainsString('<rect', $result);
	}

	public function testLooksLikeSvgWithDirectSvgTag(): void {
		$this->assertTrue($this->sanitizer->looksLikeSvg('<svg xmlns="http://www.w3.org/2000/svg"/>'));
	}

	public function testLooksLikeSvgWithXmlPrologue(): void {
		$this->assertTrue($this->sanitizer->looksLikeSvg('<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg"/>'));
	}

	public function testLooksLikeSvgWithUtf8Bom(): void {
		$this->assertTrue($this->sanitizer->looksLikeSvg("\xEF\xBB\xBF<svg xmlns=\"http://www.w3.org/2000/svg\"/>"));
	}

	public function testLooksLikeSvgWithLeadingComment(): void {
		$this->assertTrue($this->sanitizer->looksLikeSvg('<!-- Generator: Adobe Illustrator --><svg xmlns="http://www.w3.org/2000/svg"/>'));
	}

	public function testLooksLikeSvgWithPublicDoctype(): void {
		$this->assertTrue($this->sanitizer->looksLikeSvg('<!DOCTYPE svg PUBLIC "-//W3C//DTD SVG 1.1//EN" "http://www.w3.org/Graphics/SVG/1.1/DTD/svg11.dtd"><svg xmlns="http://www.w3.org/2000/svg"/>'));
	}

	public function testLooksLikeSvgReturnsFalseForSvgWithoutNamespace(): void {
		$this->assertFalse($this->sanitizer->looksLikeSvg('<svg/>'));
	}

	public function testLooksLikeSvgReturnsFalseForHtml(): void {
		$this->assertFalse($this->sanitizer->looksLikeSvg('<!DOCTYPE html><html><body><svg/></body></html>'));
	}

	public function testLooksLikeSvgReturnsFalseForNonSvgXml(): void {
		$this->assertFalse($this->sanitizer->looksLikeSvg('<?xml version="1.0"?><html><svg xmlns="http://www.w3.org/2000/svg"/></html>'));
	}

	public function testLooksLikeSvgReturnsFalseForRasterImage(): void {
		$this->assertFalse($this->sanitizer->looksLikeSvg("\x89PNG\r\n"));
	}
}
