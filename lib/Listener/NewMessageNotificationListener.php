<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Listener;

use OCA\Mail\AppInfo\Application;
use OCA\Mail\Contracts\IUserPreferences;
use OCA\Mail\Db\Message;
use OCA\Mail\Events\MessageFlaggedEvent;
use OCA\Mail\Events\NewMessagesSynchronized;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\Notification\IManager;
use function array_filter;
use function array_values;
use function count;
use function strtolower;

/**
 * @template-implements IEventListener<Event|NewMessagesSynchronized|MessageFlaggedEvent>
 */
class NewMessageNotificationListener implements IEventListener {
	public const PREFERENCE_KEY = 'new-mail-notifications';
	public const MAX_SINGLE_NOTIFICATIONS = 5;

	public const SUBJECT_MESSAGE = 'new_message';
	public const SUBJECT_SUMMARY = 'new_messages';

	public function __construct(
		private IManager $notificationManager,
		private IUserPreferences $preferences,
		private ITimeFactory $timeFactory,
	) {
	}

	#[\Override]
	public function handle(Event $event): void {
		if ($event instanceof NewMessagesSynchronized) {
			$this->notifyNewMessages($event);
		} elseif ($event instanceof MessageFlaggedEvent) {
			$this->dismissReadMessage($event);
		}
	}

	private function notifyNewMessages(NewMessagesSynchronized $event): void {
		$account = $event->getAccount();
		$mailbox = $event->getMailbox();
		if (!$mailbox->isInbox() && $mailbox->getSyncInBackground() !== true) {
			return;
		}

		$userId = $account->getUserId();
		if ($this->preferences->getPreference($userId, self::PREFERENCE_KEY, 'true') !== 'true') {
			return;
		}

		$ownEmail = strtolower($account->getEmail());
		$messages = array_values(array_filter(
			$event->getMessages(),
			static function (Message $message) use ($ownEmail): bool {
				if ($message->getFlagSeen() === true || $message->getFlagJunk() === true) {
					return false;
				}
				// Mail the user sent to themselves is not news to them
				$senderEmail = $message->getFrom()->first()?->getEmail();
				return $senderEmail === null || strtolower($senderEmail) !== $ownEmail;
			},
		));
		if ($messages === []) {
			return;
		}

		$now = $this->timeFactory->getDateTime();
		$parameters = [
			'account_id' => $account->getId(),
			'mailbox_id' => $mailbox->getId(),
		];

		if (count($messages) > self::MAX_SINGLE_NOTIFICATIONS) {
			$notification = $this->notificationManager->createNotification();
			$notification
				->setApp(Application::APP_ID)
				->setUser($userId)
				->setDateTime($now)
				->setObject('mailbox', (string)$mailbox->getId())
				->setSubject(self::SUBJECT_SUMMARY, $parameters + [
					'account_email' => $account->getEmail(),
					'count' => count($messages),
				]);
			$this->notificationManager->notify($notification);
			return;
		}

		foreach ($messages as $message) {
			$notification = $this->notificationManager->createNotification();
			$notification
				->setApp(Application::APP_ID)
				->setUser($userId)
				->setDateTime($now)
				->setObject('message', (string)$message->getId())
				->setSubject(self::SUBJECT_MESSAGE, $parameters);
			$this->notificationManager->notify($notification);
		}
	}

	private function dismissReadMessage(MessageFlaggedEvent $event): void {
		if ($event->getFlag() !== 'seen' || !$event->isSet()) {
			return;
		}

		$notification = $this->notificationManager->createNotification();
		$notification
			->setApp(Application::APP_ID)
			->setUser($event->getAccount()->getUserId())
			->setObject('message', (string)$event->getMessage()->getId());
		$this->notificationManager->markProcessed($notification);
	}
}
