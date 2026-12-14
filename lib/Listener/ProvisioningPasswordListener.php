<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Listener;

use OCA\Mail\Service\Provisioning\Manager as ProvisioningManager;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\User\Events\PasswordUpdatedEvent;
use OCP\User\Events\PostLoginEvent;

/**
 * @template-implements IEventListener<Event|PostLoginEvent|PasswordUpdatedEvent>
 */
class ProvisioningPasswordListener implements IEventListener {
	public function __construct(
		private ProvisioningManager $provisioningManager,
	) {
	}

	#[\Override]
	public function handle(Event $event): void {
		if ($event instanceof PostLoginEvent && $event->isTokenLogin()) {
			return;
		}
		if (!($event instanceof PostLoginEvent || $event instanceof PasswordUpdatedEvent)) {
			return;
		}

		$configs = $this->provisioningManager->getConfigs();
		if ($configs === []) {
			return;
		}

		$this->provisioningManager->updatePassword($event->getUser(), $event->getPassword(), $configs);
	}
}
