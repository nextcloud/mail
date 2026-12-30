<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2016-2024 Nextcloud GmbH and Nextcloud contributors
 * SPDX-FileCopyrightText: 2015-2016 ownCloud, Inc.
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Mail\Tests\Unit\Controller;

use ChristophWurst\Nextcloud\Testing\TestCase;
use OCA\Mail\Controller\ProxyController;
use OCA\Mail\Html\ProxyHmacGenerator;
use OCA\Mail\Http\ProxyDownloadResponse;
use OCA\Mail\Service\DelegationService;
use OCA\Mail\Service\MailManager;
use OCA\Mail\Service\SvgSanitizer;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Response;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use OCP\IRequest;
use OCP\ISession;
use OCP\IURLGenerator;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

final class ProxyControllerTest extends TestCase {
	/** @var string */
	private $appName;

	private IRequest&MockObject $request;

	private IURLGenerator&MockObject $urlGenerator;

	private ISession&MockObject $session;

	private IClientService&MockObject $clientService;

	/** @var LoggerInterface */
	private $logger;

	private ProxyHmacGenerator&MockObject $hmacGenerator;

	private MailManager&MockObject $mailManager;

	private DelegationService&MockObject $delegationService;

	private SvgSanitizer&MockObject $svgSanitizer;

	private string $userId = 'user';

	/** @var ProxyController */
	private $controller;

	protected function setUp(): void {
		parent::setUp();

		$this->appName = 'mail';
		$this->request = $this->createMock(IRequest::class);
		$this->urlGenerator = $this->createMock(IURLGenerator::class);
		$this->session = $this->createMock(ISession::class);
		$this->clientService = $this->createMock(IClientService::class);
		$this->hmacGenerator = $this->createMock(ProxyHmacGenerator::class);
		$this->mailManager = $this->createMock(MailManager::class);
		$this->delegationService = $this->createMock(DelegationService::class);
		$this->svgSanitizer = $this->createMock(SvgSanitizer::class);
		$this->logger = new NullLogger();
	}

	private function createController(): ProxyController {
		return new ProxyController(
			$this->appName,
			$this->request,
			$this->urlGenerator,
			$this->session,
			$this->clientService,
			$this->hmacGenerator,
			$this->logger,
			$this->mailManager,
			$this->delegationService,
			$this->svgSanitizer,
			$this->userId,
		);
	}

	public function testProxyWithoutCookies(): void {
		$src = 'http://example.com';
		$this->request->expects($this->once())
			->method('passesStrictCookieCheck')
			->willReturn(false);
		$this->session->expects($this->once())
			->method('close');
		$this->clientService->expects(self::never())
			->method('newClient');
		$this->controller = $this->createController();

		$response = $this->controller->proxy($src, null, null);

		$this->assertInstanceOf(ProxyDownloadResponse::class, $response);
	}

	public function testProxy(): void {
		$src = 'http://example.com';
		$id = 1;
		$validHmac = 'valid-hmac-hash';
		$content = '🐵🐵🐵';
		$httpResponse = $this->createMock(IResponse::class);
		$this->request->expects(self::once())
			->method('passesStrictCookieCheck')
			->willReturn(true);
		$this->session->expects($this->once())
			->method('close');
		$this->hmacGenerator->expects($this->once())
			->method('generate')
			->with($id, $src)
			->willReturn($validHmac);
		$this->delegationService->expects($this->once())
			->method('resolveMessageUserId')
			->with($id, $this->userId)
			->willReturn($this->userId);
		$this->mailManager->expects($this->once())
			->method('getMessage')
			->with($this->userId, $id);
		$client = $this->getMockBuilder(IClient::class)->getMock();
		$this->clientService->expects($this->once())
			->method('newClient')
			->willReturn($client);
		$client->expects($this->once())
			->method('get')
			->with($src)
			->willReturn($httpResponse);
		$httpResponse->expects($this->once())
			->method('getBody')
			->willReturn($content);
		$this->svgSanitizer->expects($this->once())
			->method('looksLikeSvg')
			->with($content)
			->willReturn(false);
		$this->controller = $this->createController();

		$response = $this->controller->proxy($src, $id, $validHmac);

		$this->assertInstanceOf(ProxyDownloadResponse::class, $response);
		$this->assertSame($content, $response->render());
	}

	public function testProxySanitizesAndServesSvg(): void {
		$src = 'https://example.com/logo.svg';
		$id = 1;
		$validHmac = 'valid-hmac-hash';
		$content = '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>';
		$sanitized = '<svg xmlns="http://www.w3.org/2000/svg"></svg>';
		$httpResponse = $this->createMock(IResponse::class);
		$this->request->expects(self::once())
			->method('passesStrictCookieCheck')
			->willReturn(true);
		$this->session->expects($this->once())
			->method('close');
		$this->hmacGenerator->expects($this->once())
			->method('generate')
			->with($id, $src)
			->willReturn($validHmac);
		$this->delegationService->expects($this->once())
			->method('resolveMessageUserId')
			->with($id, $this->userId)
			->willReturn($this->userId);
		$this->mailManager->expects($this->once())
			->method('getMessage')
			->with($this->userId, $id);
		$client = $this->getMockBuilder(IClient::class)->getMock();
		$this->clientService->expects($this->once())
			->method('newClient')
			->willReturn($client);
		$client->expects($this->once())
			->method('get')
			->with($src)
			->willReturn($httpResponse);
		$httpResponse->expects($this->once())
			->method('getBody')
			->willReturn($content);
		$this->svgSanitizer->expects($this->once())
			->method('looksLikeSvg')
			->with($content)
			->willReturn(true);
		$this->svgSanitizer->expects($this->once())
			->method('sanitize')
			->with($content)
			->willReturn($sanitized);
		$this->controller = $this->createController();

		$response = $this->controller->proxy($src, $id, $validHmac);

		$this->assertInstanceOf(ProxyDownloadResponse::class, $response);
		$this->assertSame('image/svg+xml', $response->getHeaders()['Content-Type']);
		$this->assertMatchesRegularExpression("/style-src\s+'unsafe-inline'/", $response->getHeaders()['Content-Security-Policy']);
		$this->assertStringNotContainsString('script-src', (string)$response->getHeaders()['Content-Security-Policy']);
		$this->assertStringContainsString('img-src data:', (string)$response->getHeaders()['Content-Security-Policy']);
		$this->assertSame($sanitized, $response->render());
	}

	public function testProxyServesBlockedImageWhenSvgSanitizerReturnsEmpty(): void {
		$src = 'https://example.com/malicious.svg';
		$id = 1;
		$validHmac = 'valid-hmac-hash';
		$content = '<svg xmlns="http://www.w3.org/2000/svg"><!DOCTYPE evil></svg>';
		$httpResponse = $this->createMock(IResponse::class);
		$this->request->expects(self::once())
			->method('passesStrictCookieCheck')
			->willReturn(true);
		$this->session->expects($this->once())
			->method('close');
		$this->hmacGenerator->expects($this->once())
			->method('generate')
			->with($id, $src)
			->willReturn($validHmac);
		$this->delegationService->expects($this->once())
			->method('resolveMessageUserId')
			->with($id, $this->userId)
			->willReturn($this->userId);
		$this->mailManager->expects($this->once())
			->method('getMessage')
			->with($this->userId, $id);
		$client = $this->getMockBuilder(IClient::class)->getMock();
		$this->clientService->expects($this->once())
			->method('newClient')
			->willReturn($client);
		$client->expects($this->once())
			->method('get')
			->with($src)
			->willReturn($httpResponse);
		$httpResponse->expects($this->once())
			->method('getBody')
			->willReturn($content);
		$this->svgSanitizer->expects($this->once())
			->method('looksLikeSvg')
			->with($content)
			->willReturn(true);
		$this->svgSanitizer->expects($this->once())
			->method('sanitize')
			->with($content)
			->willReturn('');
		$this->controller = $this->createController();

		$response = $this->controller->proxy($src, $id, $validHmac);

		$this->assertInstanceOf(ProxyDownloadResponse::class, $response);
		$this->assertSame('application/octet-stream', $response->getHeaders()['Content-Type']);
	}

	public function testProxyForDelegatedMessage(): void {
		$src = 'http://example.com';
		$id = 1;
		$validHmac = 'valid-hmac-hash';
		$content = 'mock image data';
		$ownerUserId = 'owner';
		$httpResponse = $this->createMock(IResponse::class);
		$this->request->expects(self::once())
			->method('passesStrictCookieCheck')
			->willReturn(true);
		$this->session->expects($this->once())
			->method('close');
		$this->hmacGenerator->expects($this->once())
			->method('generate')
			->with($id, $src)
			->willReturn($validHmac);
		$this->delegationService->expects($this->once())
			->method('resolveMessageUserId')
			->with($id, $this->userId)
			->willReturn($ownerUserId);
		$this->mailManager->expects($this->once())
			->method('getMessage')
			->with($ownerUserId, $id);
		$client = $this->getMockBuilder(IClient::class)->getMock();
		$this->clientService->expects($this->once())
			->method('newClient')
			->willReturn($client);
		$client->expects($this->once())
			->method('get')
			->with($src)
			->willReturn($httpResponse);
		$httpResponse->expects($this->once())
			->method('getBody')
			->willReturn($content);
		$this->svgSanitizer->expects($this->once())
			->method('looksLikeSvg')
			->with($content)
			->willReturn(false);
		$this->controller = $this->createController();

		$response = $this->controller->proxy($src, $id, $validHmac);

		$this->assertInstanceOf(ProxyDownloadResponse::class, $response);
		$this->assertSame($content, $response->render());
	}

	public function testProxyWithInvalidHmac(): void {
		$src = 'http://example.com';
		$id = 1;
		$invalidHmac = 'invalid-hmac';
		$expectedHmac = 'expected-hmac';
		$this->request->expects(self::once())
			->method('passesStrictCookieCheck')
			->willReturn(true);
		$this->session->expects($this->once())
			->method('close');
		$this->hmacGenerator->expects($this->once())
			->method('generate')
			->with($id, $src)
			->willReturn($expectedHmac);
		$this->delegationService->expects($this->once())
			->method('resolveMessageUserId')
			->with($id, $this->userId)
			->willReturn($this->userId);
		$this->mailManager->expects($this->once())
			->method('getMessage')
			->with($this->userId, $id);
		$this->clientService->expects(self::never())
			->method('newClient');
		$this->controller = $this->createController();

		$response = $this->controller->proxy($src, $id, $invalidHmac);

		$this->assertInstanceOf(Response::class, $response);
		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
	}

	public function testProxyWithMissingHmacParameters(): void {
		$src = 'http://example.com';
		$this->request->expects(self::once())
			->method('passesStrictCookieCheck')
			->willReturn(true);
		$this->session->expects($this->once())
			->method('close');
		$this->clientService->expects(self::never())
			->method('newClient');
		$this->controller = $this->createController();

		$response = $this->controller->proxy($src, null, null);

		$this->assertInstanceOf(Response::class, $response);
		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
	}

	public function testProxyWithMessageNotOwnedByUser(): void {
		$src = 'http://example.com';
		$id = 1;
		$this->request->expects(self::once())
			->method('passesStrictCookieCheck')
			->willReturn(true);
		$this->session->expects($this->once())
			->method('close');
		$this->delegationService->expects($this->once())
			->method('resolveMessageUserId')
			->with($id, $this->userId)
			->willReturn($this->userId);
		$this->mailManager->expects($this->once())
			->method('getMessage')
			->with($this->userId, $id)
			->willThrowException(new DoesNotExistException('not found'));
		$this->clientService->expects(self::never())
			->method('newClient');
		$this->controller = $this->createController();

		$response = $this->controller->proxy($src, $id, 'some-hmac');

		$this->assertInstanceOf(Response::class, $response);
		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
	}
}
