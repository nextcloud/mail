<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2017 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\Service\Avatar;

use ChristophWurst\Nextcloud\Testing\TestCase;
use Exception;
use OCA\Mail\Service\Avatar\Avatar;
use OCA\Mail\Service\Avatar\AvatarFactory;
use OCA\Mail\Service\Avatar\FaviconSource;
use OCA\Mail\Service\Avatar\GravatarSource;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use PHPUnit\Framework\MockObject\MockObject;

final class GravatarSourceTest extends TestCase {
	/** @var IClientService|MockObject */
	private $clientService;

	/** @var GravatarSource */
	private $source;

	protected function setUp(): void {
		parent::setUp();

		$this->clientService = $this->createMock(IClientService::class);

		$this->source = new GravatarSource($this->clientService);
	}

	public function testFetchExisting(): void {
		$email = 'hey@jancborchardt.net';
		$client = $this->createMock(IClient::class);
		$avatarFactory = $this->createMock(AvatarFactory::class);
		$this->clientService->expects($this->once())
			->method('newClient')
			->willReturn($client);
		$response = $this->createMock(IResponse::class);
		$client->expects($this->once())
			->method('get')
			->with('https://secure.gravatar.com/avatar/2fd3f4d5d762955e5b603794a888fa97?size=128&d=404', [
				'timeout' => FaviconSource::REQUEST_TIMEOUT,
			])
			->willReturn($response);
		$response->expects($this->once())
			->method('getBody')
			->willReturn('data');
		$avatar = new Avatar('https://next.cloud/photo');
		$avatarFactory->expects($this->once())
			->method('createExternal')
			->with('https://secure.gravatar.com/avatar/2fd3f4d5d762955e5b603794a888fa97?size=128&d=404')
			->willReturn($avatar);

		$actualAvatar = $this->source->fetch('currentUser', $email, $avatarFactory);

		$this->assertEquals($avatar, $actualAvatar);
	}

	public function testFetchHttpError(): void {
		$email = 'hey@jancborchardt.net';
		$client = $this->createMock(IClient::class);
		$avatarFactory = $this->createStub(AvatarFactory::class);
		$this->clientService->expects($this->once())
			->method('newClient')
			->willReturn($client);
		$client->expects($this->once())
			->method('get')
			->with('https://secure.gravatar.com/avatar/2fd3f4d5d762955e5b603794a888fa97?size=128&d=404', [
				'timeout' => FaviconSource::REQUEST_TIMEOUT,
			])
			->willThrowException(new Exception());

		$actualAvatar = $this->source->fetch('currentUser', $email, $avatarFactory);

		$this->assertNull($actualAvatar);
	}

	public function testFetchLocalPartTooLong(): void {
		$email = 'a-very-long-list-name-confirm+0123456789abcdef0123456789abcdef01234567@lists.example';
		$avatarFactory = $this->createStub(AvatarFactory::class);
		$this->clientService->expects($this->never())
			->method('newClient');

		$actualAvatar = $this->source->fetch('currentUser', $email, $avatarFactory);

		$this->assertNull($actualAvatar);
	}

	public function testFetchNonAsciiDomain(): void {
		$email = 'user@bücher.example';
		$avatarFactory = $this->createStub(AvatarFactory::class);
		$this->clientService->expects($this->never())
			->method('newClient');

		$actualAvatar = $this->source->fetch('currentUser', $email, $avatarFactory);

		$this->assertNull($actualAvatar);
	}
}
