<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2016-2024 Nextcloud GmbH and Nextcloud contributors
 * SPDX-FileCopyrightText: 2016 ownCloud, Inc.
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Mail\Tests\Unit\Service;

use ChristophWurst\Nextcloud\Testing\TestCase;
use OCA\Mail\Html\ProxyHmacGenerator;
use OCA\Mail\Service\Html;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\Server;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;

final class HtmlTest extends TestCase {
	private LoggerInterface&MockObject $logger;

	protected function setUp(): void {
		parent::setUp();

		$this->logger = $this->createMock(LoggerInterface::class);
	}

	/**
	 * @dataProvider linkDetectionProvider
	 * @param $expected
	 * @param $text
	 */
	public function testLinkDetection(string $expected, string $text): void {
		$urlGenerator = Server::get(IURLGenerator::class);
		$request = Server::get(IRequest::class);
		$hmacGenerator = $this->createStub(ProxyHmacGenerator::class);

		$html = new Html($urlGenerator, $request, $hmacGenerator, $this->logger);
		$withLinks = $html->convertLinks($text);

		self::assertSame($expected, $withLinks);
	}

	public function linkDetectionProvider(): \Iterator {
		yield ['abc', 'abc'];
		yield ['&lt;&gt;', '<>'];
		yield ['&lt;&gt;', '&lt;&gt;'];
		// no double encoding
		yield ['foo&amp;bar', 'foo&bar'];
		yield ['<a href="http://google.com" rel="noreferrer noopener" target="_blank">http://google.com</a>', 'http://google.com'];
		yield ['<a href="https://google.com" rel="noreferrer noopener" target="_blank">https://google.com</a>', 'https://google.com'];
		yield ['<a href="ftp://google.com" rel="noreferrer noopener" target="_blank">ftp://google.com</a>', 'ftp://google.com'];
		yield ['<a href="http://www.themukt.com/2014/07/23/take-control-cloud-owncloud-7/" rel="noreferrer noopener" target="_blank">http://www.themukt.com/2014/07/23/take-control-cloud-owncloud-7/</a>', 'http://www.themukt.com/2014/07/23/take-control-cloud-owncloud-7/'];
		yield ['<a href="https://travis-ci.org/owncloud/music/builds/22037091" rel="noreferrer noopener" target="_blank">https://travis-ci.org/owncloud/music/builds/22037091</a>', 'https://travis-ci.org/owncloud/music/builds/22037091'];
		yield ['(<a href="ftp://google.com" rel="noreferrer noopener" target="_blank">ftp://google.com</a>)', '(ftp://google.com)'];
		yield ['<a href="https://build.opensuse.org/package/view_file/isv:ownCloud:community:7.0/owncloud/debian.changelog?expand=1" rel="noreferrer noopener" target="_blank">https://build.opensuse.org/package/view_file/isv:ownCloud:community:7.0/owncloud/debian.changelog?expand=1</a>', 'https://build.opensuse.org/package/view_file/isv:ownCloud:community:7.0/owncloud/debian.changelog?expand=1'];
		yield ['(<a href="https://build.opensuse.org/package/view_file/isv:ownCloud:community:7.0/owncloud/debian.changelog?expand=1" rel="noreferrer noopener" target="_blank">https://build.opensuse.org/package/view_file/isv:ownCloud:community:7.0/owncloud/debian.changelog?expand=1</a>)', '(https://build.opensuse.org/package/view_file/isv:ownCloud:community:7.0/owncloud/debian.changelog?expand=1)'];
		yield ['<a href="http://apps.owncloud.com/content/show.php/Music?content=160485" rel="noreferrer noopener" target="_blank">http://apps.owncloud.com/content/show.php/Music?content=160485</a>', 'http://apps.owncloud.com/content/show.php/Music?content=160485'];
		yield ['<a href="https://groups.google.com/forum/#!forum/ctpug" rel="noreferrer noopener" target="_blank">https://groups.google.com/forum/#!forum/ctpug</a>', 'https://groups.google.com/forum/#!forum/ctpug'];
		yield ['<a href="http://www.amazon.de/s/ref=nb_sb_noss?__mk_de_DE=%C3%85M%C3%85%C5%BD%C3%95%C3%91&amp;url=search-alias%3Daps&amp;field-keywords=Fax%2C+Kopierer+scanner+Laser&amp;rh=i%3Aaps%2Ck%3AFax%5Cc+Kopierer+scanner+Laser" rel="noreferrer noopener" target="_blank">http://www.amazon.de/s/ref=nb_sb_noss?__mk_de_DE=%C3%85M%C3%85%C5%BD%C3%95%C3%91&amp;url=search-alias%3Daps&amp;field-keywords=Fax%2C+Kopierer+scanner+Laser&amp;rh=i%3Aaps%2Ck%3AFax%5Cc+Kopierer+scanner+Laser</a>', 'http://www.amazon.de/s/ref=nb_sb_noss?__mk_de_DE=%C3%85M%C3%85%C5%BD%C3%95%C3%91&url=search-alias%3Daps&field-keywords=Fax%2C+Kopierer+scanner+Laser&rh=i%3Aaps%2Ck%3AFax%5Cc+Kopierer+scanner+Laser'];
		yield ['<a href="https://ci.owncloud.org/job/ownCloud-Documentation(7.0)/504/changes" rel="noreferrer noopener" target="_blank">https://ci.owncloud.org/job/ownCloud-Documentation(7.0)/504/changes</a>', 'https://ci.owncloud.org/job/ownCloud-Documentation(7.0)/504/changes'];
		yield ['<a href="https://communities.coverity.com/community/scan-(open-source)/content" rel="noreferrer noopener" target="_blank">https://communities.coverity.com/community/scan-(open-source)/content</a>', 'https://communities.coverity.com/community/scan-(open-source)/content'];
		yield ['<a href="https://ma.ellak.gr/events/5%CE%BF%CF%82-%CE%B5%CE%BA%CF%80%CE%B1%CE%B9%CE%B4%CE%B5%CF%85%CF%84%CE%B9%CE%BA%CF%8C%CF%82-%CE%BA%CF%8D%CE%BA%CE%BB%CE%BF%CF%82-%CF%83%CE%B5%CE%BC%CE%B9%CE%BD%CE%B1%CF%81%CE%AF%CF%89%CE%BD-%CE%B5-5/" rel="noreferrer noopener" target="_blank">https://ma.ellak.gr/events/5ος-εκπαιδευτικός-κύκλος-σεμιναρίων-ε-5/</a>', 'https://ma.ellak.gr/events/5ος-εκπαιδευτικός-κύκλος-σεμιναρίων-ε-5/'];
	}

	/**
	 * @dataProvider invalidUtf8Provider
	 */
	public function testLinkDetectionRepairsInvalidUtf8(string $text, string $expectedSubstring): void {
		$urlGenerator = Server::get(IURLGenerator::class);
		$request = Server::get(IRequest::class);
		$hmacGenerator = $this->createStub(ProxyHmacGenerator::class);

		$html = new Html($urlGenerator, $request, $hmacGenerator, $this->logger);
		$withLinks = $html->convertLinks($text);

		self::assertNotSame('', $withLinks);
		self::assertStringContainsString($expectedSubstring, $withLinks);
	}

	public function invalidUtf8Provider(): \Iterator {
		yield 'stray latin-1 byte' => ["Hello team,\r\n\r\nSee you n\xFCxt week.\r\n", 'Hello team,'];
		// The two 3-byte sequences below are a UTF-16 surrogate pair (high D83D,
		// low DE09) that got UTF-8-encoded one half at a time instead of combined
		// into one 4-byte sequence - a CESU-8 encoding bug seen from some senders.
		yield 'cesu-8 surrogate pair' => ["Hello team,\r\n\r\nSee you soon \xED\xA0\xBD\xED\xB8\x89\r\n", 'Hello team,'];
		yield 'invalid bytes at the very start' => ["\xFF\xFEHello team,\r\n", 'Hello team,'];
		yield 'only invalid bytes' => ["\xFF\xFE\xFD", '?'];
	}

	public function testLinkDetectionLeavesValidMultibyteTextUnchanged(): void {
		$urlGenerator = Server::get(IURLGenerator::class);
		$request = Server::get(IRequest::class);
		$hmacGenerator = $this->createStub(ProxyHmacGenerator::class);

		$html = new Html($urlGenerator, $request, $hmacGenerator, $this->logger);
		$text = "Hello team, \u{1F609}\r\n\r\nÜmlaut test: äöüß";
		$withLinks = $html->convertLinks($text);

		self::assertStringContainsString('äöüß', $withLinks);
		self::assertStringContainsString("\u{1F609}", $withLinks);
	}

	public function testDoNotLinkAmbiguousExtensions(): void {
		$urlGenerator = Server::get(IURLGenerator::class);
		$request = Server::get(IRequest::class);
		$hmacGenerator = $this->createStub(ProxyHmacGenerator::class);

		$html = new Html($urlGenerator, $request, $hmacGenerator, $this->logger);
		$text = '/home/user/something/text.java';
		$result = $html->convertLinks($text);

		self::assertStringContainsString('/home/user/something/text.java', $result);
		$this->assertStringNotContainsString('http', $result);
	}

	/**
	 * @dataProvider parseMailBodyProvider
	 * @param $expected
	 * @param $text
	 */
	public function testParseMailBody($expectedBody, $expectedSignature, $text): void {
		$urlGenerator = \OCP\Server::get(\OCP\IURLGenerator::class);
		$request = \OCP\Server::get(\OCP\IRequest::class);
		$hmacGenerator = $this->createStub(ProxyHmacGenerator::class);

		$html = new Html($urlGenerator, $request, $hmacGenerator, $this->logger);
		[$b, $s] = $html->parseMailBody($text);
		$this->assertSame($expectedBody, $b);
		$this->assertSame($expectedSignature, $s);
	}

	public function parseMailBodyProvider(): \Iterator {
		yield ['abc', null, 'abc'];
		yield ["abc\r\n", 'def', "abc\r\n-- \r\ndef"];
		yield ["abc\n", "def\n", "abc\n-- \ndef\n"];
		yield ['', 'def', "-- \r\ndef"];
		yield ["abc-- \r\ndef", null, "abc-- \r\ndef"];
		yield ["abc\r\n--\r\ndef", null, "abc\r\n--\r\ndef"];
		yield ["abc\r\n---\r\ndef", null, "abc\r\n---\r\ndef"];
		yield ["abc\r\n -- \r\ndef", null, "abc\r\n -- \r\ndef"];
		$quoted = "&gt; quote\r\n&gt; -- \r\n&gt; old signature\r\n\r\nreply\r\n";
		yield [$quoted, null, $quoted];
		$nested = "&gt;&gt; deep\r\n&gt;&gt; -- \r\n&gt;&gt; deep signature\r\n&gt; mid\r\n\r\nreply\r\n";
		yield [$nested, null, $nested];
		yield ["&gt; -- \r\n&gt; old\r\n\r\nreply\r\n", "Alice\r\n", "&gt; -- \r\n&gt; old\r\n\r\nreply\r\n-- \r\nAlice\r\n"];
		yield ["abc\r\n-- \r\ndef\r\n", 'ghi', "abc\r\n-- \r\ndef\r\n-- \r\nghi"];
	}

	public function testParseMailBodyKeepsQuotedDelimiterOfConvertedPlainTextBody(): void {
		$urlGenerator = $this->createStub(IURLGenerator::class);
		$request = $this->createStub(IRequest::class);
		$hmacGenerator = $this->createStub(ProxyHmacGenerator::class);
		$html = new Html($urlGenerator, $request, $hmacGenerator, $this->logger);
		$text = "> quote\r\n> -- \r\n> old signature\r\n\r\nBonjour\r\n";

		[$body, $signature] = $html->parseMailBody($html->convertLinks($text));

		$this->assertStringContainsString('&gt; -- ', (string)$body);
		$this->assertStringContainsString('Bonjour', (string)$body);
		$this->assertNull($signature);
	}

	public function testSanitizeHtmlMailBodyRewritesCidToUrl(): void {
		$attachmentUrl = 'https://mail.example.com/index.php/apps/mail/api/messages/42/attachment/7';
		$urlGenerator = $this->createMock(IURLGenerator::class);
		$urlGenerator->expects(self::once())
			->method('linkToRouteAbsolute')
			->with('mail.messages.downloadAttachment', ['id' => 42, 'attachmentId' => '7'])
			->willReturn($attachmentUrl);
		$request = $this->createStub(IRequest::class);
		$hmacGenerator = $this->createStub(ProxyHmacGenerator::class);

		$html = new Html($urlGenerator, $request, $hmacGenerator, $this->logger);
		$inlineAttachments = [['id' => '7', 'cid' => 'image001@example.com']];

		$result = $html->sanitizeHtmlMailBody(42, '<img src="cid:image001@example.com">', $inlineAttachments);

		$this->assertStringContainsString($attachmentUrl, $result);
		$this->assertStringNotContainsString('src="cid:', $result);
	}

	public function testSanitizeHtmlMailBodySetsDataCidOnInlineImage(): void {
		$attachmentUrl = 'https://mail.example.com/index.php/apps/mail/api/messages/42/attachment/7';
		$urlGenerator = $this->createMock(IURLGenerator::class);
		$urlGenerator->expects(self::once())
			->method('linkToRouteAbsolute')
			->with('mail.messages.downloadAttachment', ['id' => 42, 'attachmentId' => '7'])
			->willReturn($attachmentUrl);
		$request = $this->createStub(IRequest::class);
		$hmacGenerator = $this->createStub(ProxyHmacGenerator::class);

		$html = new Html($urlGenerator, $request, $hmacGenerator, $this->logger);
		$inlineAttachments = [['id' => '7', 'cid' => 'image001@example.com']];

		$result = $html->sanitizeHtmlMailBody(42, '<img src="cid:image001@example.com">', $inlineAttachments);

		$this->assertStringContainsString('data-cid="image001@example.com"', $result);
	}

	/**
	 * Non-Outlook renderers ignore the <![if !mso]> markers and show the content
	 * between them. Some libxml versions leave the markers in as visible text.
	 */
	public function testSanitizeHtmlMailBodyStripsDownlevelRevealedConditionals(): void {
		$urlGenerator = $this->createStub(IURLGenerator::class);
		$request = $this->createStub(IRequest::class);
		$hmacGenerator = $this->createStub(ProxyHmacGenerator::class);
		$mailBody = <<<'HTML'
			<!DOCTYPE html>
			<html>
			<head><meta charset="utf-8"><title>MSO conditional rendering test</title></head>
			<body style="font-family: Arial, sans-serif;">
			<p>Hello,</p>
			<p>There is a new announcement from EXAMPLE ORGANISATION.</p>
			<![if !mso]>
			<p><span>EXAMPLE INFORMATION SHEET</span></p>
			<![endif]>
			<!--[if mso]>
			<p>Alternative content for Microsoft Outlook.</p>
			<![endif]-->
			<![if !mso]>
			<a href="https://example.com/announcement">Review announcement</a>
			<![endif]>
			</body>
			</html>
			HTML;

		$html = new Html($urlGenerator, $request, $hmacGenerator, $this->logger);
		$result = $html->sanitizeHtmlMailBody(42, $mailBody, []);

		self::assertStringNotContainsString('[if !mso]', $result);
		self::assertStringNotContainsString('[endif]', $result);
		self::assertStringContainsString('EXAMPLE INFORMATION SHEET', $result);
		self::assertStringContainsString('Review announcement', $result);
		self::assertStringNotContainsString('Alternative content', $result);
	}

	/**
	 * @dataProvider downlevelRevealedConditionalProvider
	 */
	public function testSanitizeHtmlMailBodyStripsConditionalVariants(string $conditional): void {
		$urlGenerator = $this->createStub(IURLGenerator::class);
		$request = $this->createStub(IRequest::class);
		$hmacGenerator = $this->createStub(ProxyHmacGenerator::class);

		$html = new Html($urlGenerator, $request, $hmacGenerator, $this->logger);
		$result = $html->sanitizeHtmlMailBody(42, "$conditional<p>Kept</p>", []);

		self::assertDoesNotMatchRegularExpression('/<!\[\s*(?:end)?if\b/i', $result);
		self::assertStringNotContainsString('&lt;!', $result);
		self::assertStringContainsString('<p>Kept</p>', $result);
	}

	public function downlevelRevealedConditionalProvider(): \Iterator {
		yield 'revealed if' => ['<![if !mso]>'];
		yield 'revealed endif' => ['<![endif]>'];
		yield 'uppercase' => ['<![IF !MSO]>'];
		yield 'padded brackets' => ['<![ endif ]>'];
		yield 'version gate' => ['<![if gte mso 9]>'];
	}

	/**
	 * @dataProvider conditionalStyleBlocksProvider
	 */
	public function testSanitizeHtmlMailBodyHandlesConditionalStyleBlocks(
		string $opening,
		string $closing,
		bool $visible,
	): void {
		$urlGenerator = $this->createStub(IURLGenerator::class);
		$request = $this->createStub(IRequest::class);
		$hmacGenerator = $this->createStub(ProxyHmacGenerator::class);

		$mailBody = <<<HTML
			<style>.normal-before { color: red; }</style>
			$opening
			<style>table td { font-size: 1px; line-height: 1px; }</style>
			<p>Conditional content</p>
			$closing
			<style>.normal-after { color: blue; }</style>
			<p>Visible message</p>
			HTML;

		$html = new Html($urlGenerator, $request, $hmacGenerator, $this->logger);
		$result = $html->sanitizeHtmlMailBody(42, $mailBody, []);

		self::assertStringContainsString('.normal-before', $result);
		self::assertStringContainsString('.normal-after', $result);
		self::assertStringContainsString('Visible message', $result);

		if ($visible) {
			self::assertStringContainsString('line-height: 1px', $result);
			self::assertStringContainsString('Conditional content', $result);
		} else {
			self::assertStringNotContainsString('line-height: 1px', $result);
			self::assertStringNotContainsString('Conditional content', $result);
		}
	}

	public function conditionalStyleBlocksProvider(): \Iterator {
		yield 'hidden MSO' => ['<!--[if mso]>', '<![endif]-->', false];
		yield 'hidden version gate' => ['<!--[if gte mso 9]>', '<![endif]-->', false];
		yield 'hidden uppercase' => ['<!--[IF MSO]>', '<![ENDIF]-->', false];
		yield 'revealed comment' => ['<!--[if !mso]><!-->', '<!--<![endif]-->', true];
		yield 'revealed comment with space' => ['<!--[if !mso]><!-- -->', '<!--<![endif]-->', true];
		yield 'revealed markers' => ['<![if !mso]>', '<![endif]>', true];
	}

	public function testSanitizeStyleSheet(): void {
		$blockedUrl = '/apps/mail/img/blocked-image.png';
		$urlGenerator = self::createMock(IURLGenerator::class);
		$urlGenerator->expects(self::any())
			->method('imagePath')
			->with('mail', 'blocked-image.png')
			->willReturn($blockedUrl);
		$request = Server::get(IRequest::class);
		$hmacGenerator = $this->createStub(ProxyHmacGenerator::class);

		$styleSheet = implode(' ', [
			'big { background-image: url(https://tracker.com/script.png); }',
			'ul { list-style: url(https://tracker.com/script.png) outside; }',
		]);
		$expected = implode('', [
			"<style type=\"text/css\" data-original-content=\"$styleSheet\">",
			"big{background-image:url(\"$blockedUrl\")}ul{list-style:url(\"$blockedUrl\") outside}",
			'</style>',
		]);

		$this->logger->expects(self::never())->method('info');

		$html = new Html($urlGenerator, $request, $hmacGenerator, $this->logger);
		$sanitizedStyleSheet = $html->sanitizeStyleSheet($styleSheet);
		self::assertSame($expected, $sanitizedStyleSheet);
	}

	/**
	 * @dataProvider unparsableStyleSheetProvider
	 */
	public function testSanitizeStyleSheetDropsUnparsableStyleSheet(string $styleSheet): void {
		$urlGenerator = $this->createStub(IURLGenerator::class);
		$request = $this->createStub(IRequest::class);
		$hmacGenerator = $this->createStub(ProxyHmacGenerator::class);
		$this->logger->expects(self::once())
			->method('info')
			->with(self::anything(), self::callback(static fn (array $context): bool => $context['exception'] instanceof \RuntimeException));
		$html = new Html($urlGenerator, $request, $hmacGenerator, $this->logger);

		$result = $html->sanitizeStyleSheet($styleSheet);

		self::assertSame('', $result);
	}

	public function unparsableStyleSheetProvider(): \Iterator {
		yield 'out of range escape' => ['a { content: "\110000"; }'];
		yield 'surrogate escape' => ['a { content: "\d800"; }'];
		yield 'escape after url' => ['b { background: url(https://tracker.test/x.png); } a { content: "\110000"; }'];
	}

	public function testSanitizeHtmlMailBodyKeepsBodyWhenStyleSheetIsUnparsable(): void {
		$urlGenerator = $this->createStub(IURLGenerator::class);
		$request = $this->createStub(IRequest::class);
		$hmacGenerator = $this->createStub(ProxyHmacGenerator::class);
		$html = new Html($urlGenerator, $request, $hmacGenerator, $this->logger);

		$result = $html->sanitizeHtmlMailBody(
			42,
			'<style>a { content: "\110000"; } b { background: url(https://tracker.test/x.png); }</style><p>Hello</p>',
			[],
		);

		self::assertStringContainsString('<p>Hello</p>', $result);
		self::assertStringNotContainsString('<style', $result);
		self::assertStringNotContainsString('tracker.test', $result);
	}

	public function testSanitizeHtmlMailBodyPreservesId(): void {
		$urlGenerator = $this->createStub(IURLGenerator::class);
		$request = $this->createStub(IRequest::class);
		$hmacGenerator = $this->createStub(ProxyHmacGenerator::class);

		$html = new Html($urlGenerator, $request, $hmacGenerator, $this->logger);
		$result = $html->sanitizeHtmlMailBody(42, '<p id="target">hello</p>', []);

		$this->assertStringContainsString('id="target"', $result);
	}

	public function testSanitizeHtmlMailBodyKeepsFragmentBeforeAppendedDocument(): void {
		$urlGenerator = $this->createStub(IURLGenerator::class);
		$request = $this->createStub(IRequest::class);
		$hmacGenerator = $this->createStub(ProxyHmacGenerator::class);
		$mailBody = <<<'HTML'
			<p>Hello,</p>
			<h3>Daily report</h3>
			<table><tr><td>Infra</td><td>OK</td></tr></table>
			<!DOCTYPE html>
			<html lang="en">
			<head><meta charset="UTF-8"><title>Email notice</title></head>
			<body>
			<div>CAUTION: This email originated from outside the organization.</div>
			</body>
			</html>
			HTML;

		$html = new Html($urlGenerator, $request, $hmacGenerator);
		$result = $html->sanitizeHtmlMailBody(42, $mailBody, []);

		$this->assertStringContainsString('Daily report', $result);
		$this->assertStringContainsString('Infra', $result);
		$this->assertStringContainsString('CAUTION: This email originated', $result);
		$this->assertStringNotContainsString('Email notice', $result);
	}

	public function testSanitizeHtmlMailBodyKeepsContentAfterBody(): void {
		$urlGenerator = $this->createStub(IURLGenerator::class);
		$request = $this->createStub(IRequest::class);
		$hmacGenerator = $this->createStub(ProxyHmacGenerator::class);
		$mailBody = <<<'HTML'
			<!DOCTYPE html>
			<html>
			<head><title>Report</title></head>
			<body><p>Report content</p></body>
			</html>
			<p>Footer content</p>
			HTML;

		$html = new Html($urlGenerator, $request, $hmacGenerator);
		$result = $html->sanitizeHtmlMailBody(42, $mailBody, []);

		$this->assertStringContainsString('Report content', $result);
		$this->assertStringContainsString('Footer content', $result);
		$this->assertStringNotContainsString('Report</title>', $result);
	}

	public function testSanitizeHtmlMailBodyKeepsContentBetweenCompleteDocuments(): void {
		$urlGenerator = $this->createStub(IURLGenerator::class);
		$request = $this->createStub(IRequest::class);
		$hmacGenerator = $this->createStub(ProxyHmacGenerator::class);
		$mailBody = <<<'HTML'
			<!DOCTYPE html>
			<html>
			<head><title>First report</title></head>
			<body><p>First document content</p></body>
			</html>
			<p>Content between documents</p>
			<!DOCTYPE html>
			<html>
			<head><title>Second report</title></head>
			<body><p>Second document content</p></body>
			</html>
			HTML;

		$html = new Html($urlGenerator, $request, $hmacGenerator);
		$result = $html->sanitizeHtmlMailBody(42, $mailBody, []);

		$this->assertStringContainsString('First document content', $result);
		$this->assertStringContainsString('Content between documents', $result);
		$this->assertStringContainsString('Second document content', $result);
		$this->assertStringNotContainsString('First report', $result);
		$this->assertStringNotContainsString('Second report', $result);
	}

	public function testSanitizeHtmlMailBodyKeepsContentWhenDocumentOmitsHeadClose(): void {
		$urlGenerator = $this->createStub(IURLGenerator::class);
		$request = $this->createStub(IRequest::class);
		$hmacGenerator = $this->createStub(ProxyHmacGenerator::class);
		// Omitting </head> is allowed in HTML; the first document's head must not
		// swallow everything up to the second document's </head>.
		$mailBody = <<<'HTML'
			<html><head><meta charset="utf-8"><body><p>First doc</p></body></html>
			<p>Between</p>
			<html><head><title>T2</title></head><body><p>Second doc</p></body></html>
			HTML;

		$html = new Html($urlGenerator, $request, $hmacGenerator);
		$result = $html->sanitizeHtmlMailBody(42, $mailBody, []);

		$this->assertStringContainsString('First doc', $result);
		$this->assertStringContainsString('Between', $result);
		$this->assertStringContainsString('Second doc', $result);
	}

	public function testSanitizeHtmlMailBodyDoesNotRewriteNormalDocuments(): void {
		$urlGenerator = $this->createStub(IURLGenerator::class);
		$request = $this->createStub(IRequest::class);
		$hmacGenerator = $this->createStub(ProxyHmacGenerator::class);
		$mailBody = <<<'HTML'
			<!DOCTYPE html>
			<html>
			<head><meta charset="UTF-8"><title>Report</title></head>
			<body><p>Report content</p></body>
			</html>
			HTML;

		$html = new Html($urlGenerator, $request, $hmacGenerator);
		$result = $html->sanitizeHtmlMailBody(42, $mailBody, []);

		$this->assertStringContainsString('Report content', $result);
		$this->assertStringNotContainsString('Report</title>', $result);
	}

	public function testSanitizeHtmlMailBodyPreservesFigure(): void {
		$urlGenerator = $this->createStub(IURLGenerator::class);
		$urlGenerator->method('linkToRoute')->willReturn('/apps/mail/proxy?id=42&hmac=abc');
		$request = $this->createStub(IRequest::class);
		$hmacGenerator = $this->createStub(ProxyHmacGenerator::class);

		$html = new Html($urlGenerator, $request, $hmacGenerator, $this->logger);
		$result = $html->sanitizeHtmlMailBody(
			42,
			'<figure class="image image-style-align-center"><img src="https://example.com/i.png" alt=""><figcaption>Caption</figcaption></figure>',
			[],
		);

		$this->assertStringContainsString('<figure class="image image-style-align-center">', $result);
		$this->assertStringContainsString('<figcaption>Caption</figcaption>', $result);
	}

	private function sanitizeMailBody(string $body): string {
		$urlGenerator = $this->createStub(IURLGenerator::class);
		$urlGenerator->method('linkToRoute')->willReturn('/apps/mail/proxy?id=42&hmac=abc');
		$request = $this->createStub(IRequest::class);
		$hmacGenerator = $this->createStub(ProxyHmacGenerator::class);

		$html = new Html($urlGenerator, $request, $hmacGenerator, $this->logger);

		return $html->sanitizeHtmlMailBody(42, $body, []);
	}

	public function testSanitizeHtmlMailBodyKeepsTextOfNestedLinks(): void {
		$result = $this->sanitizeMailBody(
			'<p><a href=""><h1><a href="">123456</a></h1></a></p><p><a href=""><p><a href="">Use the code below to sign in.</a></p></a></p>'
		);

		$this->assertStringContainsString('123456', $result);
		$this->assertStringContainsString('Use the code below to sign in.', $result);
	}

	public function testSanitizeHtmlMailBodyKeepsInnerLinkOfNestedLinks(): void {
		$result = $this->sanitizeMailBody(
			'<a href="https://outer.example"><h1><a href="https://inner.example" title="Code">654321</a></h1></a>'
		);

		$this->assertStringContainsString('title="Code"', $result);
		$this->assertMatchesRegularExpression('#<a href="https://inner\.example"[^>]*>654321</a>#', $result);
	}

	public function testSanitizeHtmlMailBodyKeepsTextOfNestedLinkInInlineElement(): void {
		$result = $this->sanitizeMailBody(
			'<a href="https://o.example"><span>before <a href="https://i.example">inner</a> after</span></a>'
			. '<a href="https://o.example"><b><a href="https://i.example">bold</a></b></a>'
		);

		$this->assertStringContainsString('inner', $result);
		$this->assertStringContainsString('after', $result);
		$this->assertMatchesRegularExpression('#<a href="https://i\.example"[^>]*>bold</a>#', $result);
	}

	public function testSanitizeHtmlMailBodyKeepsTextOfDeeplyNestedLinks(): void {
		$result = $this->sanitizeMailBody(
			'<a href="https://o.example"><div><a href="https://i.example"><div><a href="https://j.example">deep</a></div></a></div></a>'
		);

		$this->assertMatchesRegularExpression('#<a href="https://j\.example"[^>]*>deep</a>#', $result);
	}

	public function testSanitizeHtmlMailBodyTerminatesOnVeryDeepNestedLinks(): void {
		$depth = 50;

		$result = $this->sanitizeMailBody(
			str_repeat('<a href="https://x.example"><div>', $depth)
			. '<a href="https://y.example">bottom</a>'
			. str_repeat('</div></a>', $depth)
		);

		$this->assertMatchesRegularExpression('#<a href="https://y\.example"[^>]*>bottom</a>#', $result);
		$this->assertDoesNotMatchRegularExpression('#<a[^>]*>(?:(?!</a>).)*<a[ >]#s', $result);
	}

	public function testSanitizeHtmlMailBodyNeverNestsLinks(): void {
		$result = $this->sanitizeMailBody(
			'<a href="https://o.example">a<b>b<a href="https://i.example">c<i><a href="https://j.example">d</a></i></a></b></a>'
		);

		$this->assertDoesNotMatchRegularExpression('#<a[^>]*>(?:(?!</a>).)*<a[ >]#s', $result);
		$this->assertStringContainsString('>d</a>', $result);
	}

	public function testSanitizeHtmlMailBodyKeepsUnclosedNestedLink(): void {
		$result = $this->sanitizeMailBody('<a href="https://u.example"><div>text<a href="https://v.example">unclosed<div>more');

		$this->assertStringContainsString('unclosed', $result);
		$this->assertStringContainsString('more', $result);
		$this->assertDoesNotMatchRegularExpression('#<a[^>]*>(?:(?!</a>).)*<a[ >]#s', $result);
	}

	public function testSanitizeHtmlMailBodyNeutralisesScriptInNestedLink(): void {
		$result = $this->sanitizeMailBody(
			'<a href="https://o.example"><h1><a href="javascript:alert(1)" onclick="alert(2)">Click me</a></h1></a>'
			. '<a href="https://o.example"><h2><a href="data:text/html,x" onmouseover="alert(3)">Data link</a></h2></a>'
			. '<a href="https://o.example"><h2><a href="vbscript:x" onfocus="alert(4)">Vbs link</a></h2></a>'
		);

		$this->assertStringContainsString('Click me', $result);
		$this->assertStringContainsString('Data link', $result);
		$this->assertStringContainsString('Vbs link', $result);
		$this->assertStringNotContainsString('javascript:', $result);
		$this->assertStringNotContainsString('data:', $result);
		$this->assertStringNotContainsString('vbscript:', $result);
		$this->assertStringNotContainsString('onclick', $result);
		$this->assertStringNotContainsString('onmouseover', $result);
		$this->assertStringNotContainsString('onfocus', $result);
		$this->assertStringNotContainsString('alert(', $result);
	}

	public function testSanitizeHtmlMailBodyNestedLinkKeepsItsOwnHref(): void {
		$result = $this->sanitizeMailBody(
			'<a href="https://evil.example"><div><a href="https://bank.example">https://bank.example</a></div></a>'
		);

		$this->assertMatchesRegularExpression(
			'#<a href="https://bank\.example" target="_blank" rel="[^"]*noreferrer[^"]*">https://bank\.example</a>#',
			$result
		);
		preg_match_all('#href="([^"]*)"#', $result, $matches);
		foreach ($matches[1] as $href) {
			$this->assertContains($href, ['https://evil.example', 'https://bank.example']);
		}
	}

	public function testSanitizeHtmlMailBodyKeepsNestedLinkWithoutHref(): void {
		$result = $this->sanitizeMailBody('<a><div><a>no href</a></div></a><a href="https://z.example"><div><a name="n">anchor</a></div></a>');

		$this->assertStringContainsString('no href', $result);
		$this->assertStringContainsString('anchor', $result);
	}

	public function testSanitizeHtmlMailBodyProxiesImageInNestedLink(): void {
		$result = $this->sanitizeMailBody(
			'<a href="https://o.example"><div><a href="https://i.example"><img src="https://tracker.example/p.png" alt="pix">text</a></div></a>'
		);

		$this->assertStringContainsString('text', $result);
		$this->assertStringNotContainsString('src="https://tracker.example', $result);
		$this->assertStringContainsString('/apps/mail/proxy?id=42', $result);
	}

	public function testSanitizeHtmlMailBodyLeavesSiblingLinksUnchanged(): void {
		$result = $this->sanitizeMailBody('<p><a href="https://a.example">one</a> and <a href="https://b.example">two</a></p>');

		$this->assertSame(
			'<p><a href="https://a.example" target="_blank" rel="external noopener noreferrer">one</a> and <a href="https://b.example" target="_blank" rel="external noopener noreferrer">two</a></p>',
			$result
		);
	}

	public static function nestedLinkMarkupProvider(): \Iterator {
		yield 'svg' => ['<a href="https://x"><svg><a href="https://y">t</a></svg></a>'];
		yield 'noscript with markup in an attribute' => ['<a href="https://x"><noscript><a title="</noscript><img src=x onerror=alert(1)>">t</a></noscript></a>'];
		yield 'template' => ['<a><template><a>t</a></template></a>'];
		yield 'math' => ['<a><math><a>t</a></math></a>'];
	}

	/**
	 * @dataProvider nestedLinkMarkupProvider
	 */
	public function testSanitizeHtmlMailBodyNeutralisesForeignContentInNestedLink(string $body): void {
		$result = $this->sanitizeMailBody($body);

		$this->assertStringContainsString('>t</a>', $result);
		$this->assertStringNotContainsString('<script', $result);
		$this->assertStringNotContainsString('<svg', $result);
		$this->assertStringNotContainsString('<math', $result);
		$this->assertStringNotContainsString('<template', $result);
		$this->assertStringNotContainsString('<noscript', $result);
		$this->assertStringNotContainsString('<img', $result);
		$withoutAttributeValues = preg_replace('#"[^"]*"#', '""', $result);
		$this->assertStringNotContainsString('onerror=', (string)$withoutAttributeValues);
		$this->assertDoesNotMatchRegularExpression('#<a[^>]*>(?:(?!</a>).)*<a[ >]#s', $result);
	}

	public function testSanitizeHtmlMailBodyEscapesMarkupInTitleOfNestedLink(): void {
		$result = $this->sanitizeMailBody(
			'<a href="https://x"><noscript><a title="</noscript><img src=x onerror=alert(1)>">t</a></noscript></a>'
		);

		$this->assertStringContainsString('title="&lt;/noscript&gt;&lt;img src=x onerror=alert(1)&gt;"', $result);
	}

	public function testSanitizeHtmlMailBodyNeutralisesObfuscatedSchemeInNestedLink(): void {
		$result = $this->sanitizeMailBody(
			'<A HREF="https://x"><div><A HREF="jav&#x09;ascript:alert(1)" ONCLICK="alert(1)">t</A></div></A>'
		);

		$this->assertStringContainsString('>t</a>', $result);
		$this->assertStringNotContainsStringIgnoringCase('javascript', $result);
		$this->assertStringNotContainsStringIgnoringCase('script:', $result);
		$this->assertStringNotContainsStringIgnoringCase('onclick', $result);
		$this->assertDoesNotMatchRegularExpression('#<a[^>]*>(?:(?!</a>).)*<a[ >]#s', $result);
	}

	public static function nestedLinkEdgeCaseProvider(): \Iterator {
		yield 'empty inner link' => ['<a href="https://x"><div><a href="https://y"/>t</div></a>'];
		yield 'inner link in object' => ['<a href="https://x"><object><a href="https://y">t</a></object></a>'];
		yield 'inner link in iframe' => ['<a href="https://x"><iframe><a href="https://y">t</a></iframe></a>'];
	}

	/**
	 * @dataProvider nestedLinkEdgeCaseProvider
	 */
	public function testSanitizeHtmlMailBodyNeverNestsLinksInEdgeCases(string $body): void {
		$result = $this->sanitizeMailBody($body);

		$this->assertStringContainsString('t', $result);
		$this->assertStringContainsString('href="https://y"', $result);
		$this->assertStringNotContainsString('<object', $result);
		$this->assertStringNotContainsString('<iframe', $result);
		$this->assertDoesNotMatchRegularExpression('#<a[^>]*>(?:(?!</a>).)*<a[ >]#s', $result);
	}

	public function testSanitizeHtmlMailBodyForcesTargetAndRelOnNestedLink(): void {
		$result = $this->sanitizeMailBody(
			'<a href="https://x"><div><a href="https://y" target=_top rel=opener>t</a></div></a>'
		);

		$this->assertStringContainsString(
			'<a href="https://y" target="_blank" rel="external noopener noreferrer">t</a>',
			$result
		);
		$this->assertStringNotContainsString('_top', $result);
		$this->assertStringNotContainsString('rel="opener', $result);
	}

	public function testSanitizeHtmlMailBodyLeavesTextAfterNestedLinkOutsideAnyLink(): void {
		$result = $this->sanitizeMailBody('<a href=o><b><a href=i></b>after</a></a>');

		$this->assertStringContainsString('</b>after', $result);
		$this->assertStringNotContainsString('after</a>', $result);
		$this->assertDoesNotMatchRegularExpression('#<a[^>]*>(?:(?!</a>).)*<a[ >]#s', $result);
	}

	public function testSanitizeHtmlMailBodyTerminatesOn2000FlatNestedLinks(): void {
		$depth = 2000;

		$start = microtime(true);
		$result = $this->sanitizeMailBody(str_repeat('<a href="https://x.example">t', $depth));
		$elapsed = microtime(true) - $start;

		$this->assertLessThan(5.0, $elapsed);
		$this->assertSame($depth, substr_count($result, '<a '));
		$this->assertSame($depth, substr_count($result, '</a>'));
		$this->assertDoesNotMatchRegularExpression('#<a[^>]*>(?:(?!</a>).)*<a[ >]#s', $result);
	}

	/**
	 * @dataProvider notesLinkProvider
	 */
	public function testSanitizeHtmlMailBodyKeepsNotesLinks(string $url, string $expected): void {
		$html = new Html(
			Server::get(IURLGenerator::class),
			Server::get(IRequest::class),
			$this->createStub(ProxyHmacGenerator::class),
			$this->logger,
		);

		$sanitized = $html->sanitizeHtmlMailBody(1, '<a href="' . $url . '">Link</a>', []);

		self::assertStringContainsString('href="' . $expected . '"', $sanitized);
	}

	public static function notesLinkProvider(): \Iterator {
		yield ['notes://server/database.nsf', 'notes://server/database.nsf'];
		yield ['Notes://somewhere-else', 'notes://somewhere-else'];
		yield ['notes:///C12574E4004C2B5F/0/A1B2C3?OpenDocument', 'notes:///C12574E4004C2B5F/0/A1B2C3?OpenDocument'];
	}

	public function testSanitizeHtmlMailBodyDoesNotLoadImagesFromNotes(): void {
		$html = new Html(
			Server::get(IURLGenerator::class),
			Server::get(IRequest::class),
			$this->createStub(ProxyHmacGenerator::class),
			$this->logger,
		);

		$sanitized = $html->sanitizeHtmlMailBody(1, '<img src="notes://server/image.png">', []);

		self::assertStringNotContainsString('notes:', $sanitized);
	}

	/**
	 * @dataProvider schemelessHrefProvider
	 */
	public function testSanitizeHtmlMailBodyResolvesSchemelessHref(string $href, string $expected): void {
		$result = $this->sanitizeMailBody("<a href=\"$href\">link</a>");

		$this->assertStringContainsString("href=\"$expected\"", $result);
	}

	public static function schemelessHrefProvider(): \Iterator {
		yield 'domain with path and query' => ['www.example.com/unsubscribe?token=abc', 'https://www.example.com/unsubscribe?token=abc'];
		yield 'bare domain' => ['www.example.com', 'https://www.example.com'];
		yield 'internationalized domain' => ['bücher.de/x', 'https://xn--bcher-kva.de/x'];
		yield 'userinfo in first segment' => ['trusted.example@other.example/path', 'trusted.example@other.example/path'];
		yield 'relative path' => ['unsubscribe/confirm', 'unsubscribe/confirm'];
		yield 'absolute path' => ['/unsubscribe', '/unsubscribe'];
		yield 'fragment only' => ['#section', '#section'];
		yield 'query only' => ['?token=abc', '?token=abc'];
	}

	public function testSanitizeHtmlMailBodyProxiesSchemelessImage(): void {
		$urlGenerator = $this->createStub(IURLGenerator::class);
		$urlGenerator->method('linkToRoute')->willReturn('/apps/mail/proxy?id=42&hmac=abc');
		$request = $this->createStub(IRequest::class);
		$hmacGenerator = $this->createMock(ProxyHmacGenerator::class);
		$hmacGenerator->expects(self::once())
			->method('generate')
			->with(42, 'https://www.example.com/logo.png')
			->willReturn('abc');

		$html = new Html($urlGenerator, $request, $hmacGenerator, $this->logger);
		$result = $html->sanitizeHtmlMailBody(42, '<img src="www.example.com/logo.png" alt="">', []);

		$this->assertStringContainsString('src=https%3A%2F%2Fwww.example.com%2Flogo.png', $result);
	}
}
