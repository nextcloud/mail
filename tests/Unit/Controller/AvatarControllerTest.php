<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2017 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\Controller;

use ChristophWurst\Nextcloud\Testing\TestCase;
use OCA\Mail\Contracts\IAvatarService;
use OCA\Mail\Controller\AvatarsController;
use OCA\Mail\Service\Avatar\Avatar;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;
use OCP\IURLGenerator;
use PHPUnit\Framework\MockObject\MockObject;

final class AvatarControllerTest extends TestCase {
	private IAvatarService&MockObject $avatarService;
	private IURLGenerator&MockObject $urlGenerator;
	private AvatarsController $controller;

	protected function setUp(): void {
		parent::setUp();

		$request = $this->createMock(IRequest::class);
		$this->avatarService = $this->createMock(IAvatarService::class);

		$this->urlGenerator = $this->createMock(IURLGenerator::class);

		$this->controller = new AvatarsController('mail', $request, $this->avatarService, $this->urlGenerator, 'jane');
	}

	private function assertCachedFor(Response $response, int $seconds): void {
		$headers = $response->getHeaders();

		$this->assertSame("private, max-age=$seconds, immutable", $headers['Cache-Control']);
		$this->assertGreaterThan(time(), strtotime($headers['Expires']));
	}

	public function testGetUrl(): void {
		$email = 'john@doe.com';
		$avatar = new Avatar('https://doe.com/favicon.ico');
		$this->avatarService->expects($this->once())
			->method('getAvatar')
			->with($email, 'jane')
			->willReturn($avatar);

		$resp = $this->controller->url($email);

		$this->assertSame(Http::STATUS_OK, $resp->getStatus());
		$this->assertSame($avatar, $resp->getData());
		$this->assertCachedFor($resp, 7 * 24 * 60 * 60);
	}

	public function testGetUrlNoAvatarFound(): void {
		$email = 'john@doe.com';
		$this->avatarService->expects($this->once())
			->method('getAvatar')
			->with($email, 'jane')
			->willReturn(null);

		$resp = $this->controller->url($email);

		$this->assertSame(Http::STATUS_NO_CONTENT, $resp->getStatus());
		$this->assertCachedFor($resp, 24 * 60 * 60);
	}

	public function testGetImage(): void {
		$email = 'john@doe.com';
		$this->avatarService->expects($this->once())
			->method('getAvatarImage')
			->with($email, 'jane')
			->willReturn([new Avatar('johne@doe.com', 'image/jpeg'), 'data']);

		$resp = $this->controller->image($email);

		$this->assertSame(Http::STATUS_OK, $resp->getStatus());
		$this->assertSame('image/jpeg', $resp->getHeaders()['Content-Type']);
		$this->assertSame('data', $resp->render());
		$this->assertCachedFor($resp, 7 * 24 * 60 * 60);
	}

	public function testGetImageNotFound(): void {
		$email = 'john@doe.com';
		$this->avatarService->expects($this->once())
			->method('getAvatarImage')
			->with($email, 'jane')
			->willReturn(null);

		$resp = $this->controller->image($email);

		$this->assertSame(Http::STATUS_NOT_FOUND, $resp->getStatus());
		$this->assertCachedFor($resp, 60 * 60);
	}

	public function testAvatarNotFoundRedirectsToGuestAvatar(): void {
		$this->avatarService->expects($this->once())
			->method('getAvatar')
			->with('john@doe.com', 'jane')
			->willReturn(null);
		$this->avatarService->expects($this->never())
			->method('getAvatarImage');
		$this->urlGenerator->expects($this->once())
			->method('linkToRouteAbsolute')
			->with('core.GuestAvatar.getAvatar', ['guestName' => 'John Doe', 'size' => 44])
			->willReturn('https://cloud.example/avatar/guest/John%20Doe/64');

		$resp = $this->controller->avatar('john@doe.com', 'John Doe');

		$this->assertSame(Http::STATUS_SEE_OTHER, $resp->getStatus());
		$this->assertSame('https://cloud.example/avatar/guest/John%20Doe/64', $resp->getHeaders()['Location']);
	}

	public function testAvatarInternalRedirectsToUrl(): void {
		$this->avatarService->expects($this->once())
			->method('getAvatar')
			->with('john@doe.com', 'jane')
			->willReturn(new Avatar('https://cloud.example/avatar/john/64', null, false));
		$this->avatarService->expects($this->never())
			->method('getAvatarImage');

		$resp = $this->controller->avatar('john@doe.com', 'John Doe');

		$this->assertSame(Http::STATUS_SEE_OTHER, $resp->getStatus());
		$this->assertSame('https://cloud.example/avatar/john/64', $resp->getHeaders()['Location']);
	}

	public function testAvatarExternalServesImage(): void {
		$avatar = new Avatar('https://doe.com/favicon.ico', 'image/png');
		$this->avatarService->expects($this->once())
			->method('getAvatar')
			->with('john@doe.com', 'jane')
			->willReturn($avatar);
		$this->avatarService->expects($this->once())
			->method('getAvatarImage')
			->with('john@doe.com', 'jane')
			->willReturn([$avatar, 'data']);

		$resp = $this->controller->avatar('john@doe.com', 'John Doe');

		$this->assertSame(Http::STATUS_OK, $resp->getStatus());
		$this->assertSame('image/png', $resp->getHeaders()['Content-Type']);
		$this->assertSame('data', $resp->render());
		$this->assertCachedFor($resp, 7 * 24 * 60 * 60);
	}

	public function testAvatarFromWeirdEmail(): void {
		$avatar = new Avatar('https://doe.com/favicon.ico', 'image/png');
		$this->avatarService->expects($this->once())
			->method('getAvatar')
			->with('x/y@doe.com', 'jane')
			->willReturn($avatar);
		$this->avatarService->expects($this->once())
			->method('getAvatarImage')
			->with('x/y@doe.com', 'jane')
			->willReturn([$avatar, 'data']);

		$resp = $this->controller->avatar('x/y@doe.com', 'XY');

		$this->assertSame(Http::STATUS_OK, $resp->getStatus());
		$this->assertSame('image/png', $resp->getHeaders()['Content-Type']);
		$this->assertSame('data', $resp->render());
		$this->assertCachedFor($resp, 7 * 24 * 60 * 60);
	}

	public function testAvatarExternalDownloadFailsRedirectsToGuestAvatar(): void {
		$this->avatarService->method('getAvatar')
			->willReturn(new Avatar('https://doe.com/favicon.ico', 'image/png'));
		$this->avatarService->method('getAvatarImage')
			->willReturn(null);
		$this->urlGenerator->expects($this->once())
			->method('linkToRouteAbsolute')
			->with('core.GuestAvatar.getAvatar', ['guestName' => 'John Doe', 'size' => 44])
			->willReturn('https://cloud.example/avatar/guest/John%20Doe/512');

		$resp = $this->controller->avatar('john@doe.com', 'John Doe');

		$this->assertSame(Http::STATUS_SEE_OTHER, $resp->getStatus());
		$this->assertSame('https://cloud.example/avatar/guest/John%20Doe/512', $resp->getHeaders()['Location']);
	}

	public function testAvatarWithoutEmailRedirectsToGuestAvatar(): void {
		$this->avatarService->expects($this->never())
			->method('getAvatar');
		$this->urlGenerator->expects($this->once())
			->method('linkToRouteAbsolute')
			->with('core.GuestAvatar.getAvatar', ['guestName' => 'John Doe', 'size' => 44])
			->willReturn('https://cloud.example/avatar/guest/John%20Doe/44');

		$resp = $this->controller->avatar('', 'John Doe');

		$this->assertSame(Http::STATUS_SEE_OTHER, $resp->getStatus());
		$this->assertSame('https://cloud.example/avatar/guest/John%20Doe/44', $resp->getHeaders()['Location']);
	}
}
