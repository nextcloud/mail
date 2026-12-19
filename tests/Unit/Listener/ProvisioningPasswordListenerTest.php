<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\Listener;

use ChristophWurst\Nextcloud\Testing\TestCase;
use OCA\Mail\Db\Provisioning;
use OCA\Mail\Listener\ProvisioningPasswordListener;
use OCA\Mail\Service\Provisioning\Manager as ProvisioningManager;
use OCP\EventDispatcher\Event;
use OCP\IUser;
use OCP\User\Events\PasswordUpdatedEvent;
use OCP\User\Events\PostLoginEvent;
use PHPUnit\Framework\MockObject\MockObject;

final class ProvisioningPasswordListenerTest extends TestCase {
	private ProvisioningManager&MockObject $provisioningManager;
	private IUser&MockObject $user;
	private ProvisioningPasswordListener $listener;

	protected function setUp(): void {
		parent::setUp();

		$this->provisioningManager = $this->createMock(ProvisioningManager::class);
		$this->user = $this->createMock(IUser::class);

		$this->listener = new ProvisioningPasswordListener($this->provisioningManager);
	}

	public function testUnrelatedEvent(): void {
		$this->provisioningManager->expects($this->never())
			->method('getConfigs');
		$this->provisioningManager->expects($this->never())
			->method('updatePassword');

		$this->listener->handle(new Event());
	}

	public function testTokenLogin(): void {
		$this->provisioningManager->expects($this->never())
			->method('getConfigs');
		$this->provisioningManager->expects($this->never())
			->method('updatePassword');

		$this->listener->handle(new PostLoginEvent($this->user, 'user', 'app-password', true));
	}

	public function testNoProvisioningConfigs(): void {
		$this->provisioningManager->expects($this->once())
			->method('getConfigs')
			->willReturn([]);
		$this->provisioningManager->expects($this->never())
			->method('updatePassword');

		$this->listener->handle(new PostLoginEvent($this->user, 'user', 'secret', false));
	}

	public function testLogin(): void {
		$configs = [new Provisioning()];
		$this->provisioningManager->expects($this->once())
			->method('getConfigs')
			->willReturn($configs);
		$this->provisioningManager->expects($this->once())
			->method('updatePassword')
			->with($this->user, 'secret', $configs);

		$this->listener->handle(new PostLoginEvent($this->user, 'user', 'secret', false));
	}

	public function testPasswordUpdated(): void {
		$configs = [new Provisioning()];
		$this->provisioningManager->expects($this->once())
			->method('getConfigs')
			->willReturn($configs);
		$this->provisioningManager->expects($this->once())
			->method('updatePassword')
			->with($this->user, 'new-secret', $configs);

		$this->listener->handle(new PasswordUpdatedEvent($this->user, 'new-secret'));
	}
}
