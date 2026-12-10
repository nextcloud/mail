<?php

declare(strict_types=1);

/*
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Listener;

use OCA\Mail\Db\Message;
use OCA\Mail\Events\NewMessagesSynchronized;
use OCA\Mail\Service\AiIntegrations\InboxTriageService;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use function array_filter;

/**
 * @template-implements IEventListener<Event|NewMessagesSynchronized>
 */
class InboxTriageListener implements IEventListener {

	public function __construct(
		private InboxTriageService $triageService,
	) {
	}

	#[\Override]
	public function handle(Event $event): void {
		if (!($event instanceof NewMessagesSynchronized)) {
			return;
		}
		$account = $event->getAccount();
		if (!$account->getMailAccount()->getTriageEnabled() || !$event->getMailbox()->isInbox()) {
			return;
		}
		$unread = array_filter($event->getMessages(), static fn (Message $message) => $message->getFlagSeen() !== true);
		if ($unread === [] || !$this->triageService->isAvailable()) {
			return;
		}

		$this->triageService->scheduleClassification($account);
	}
}
