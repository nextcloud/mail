<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\Listener;

use ChristophWurst\Nextcloud\Testing\TestCase;
use DateTime;
use OCA\Mail\Account;
use OCA\Mail\AddressList;
use OCA\Mail\Contracts\IUserPreferences;
use OCA\Mail\Db\MailAccount;
use OCA\Mail\Db\Mailbox;
use OCA\Mail\Db\Message;
use OCA\Mail\Events\MessageFlaggedEvent;
use OCA\Mail\Events\NewMessagesSynchronized;
use OCA\Mail\Listener\NewMessageNotificationListener;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\EventDispatcher\Event;
use OCP\Notification\IManager;
use OCP\Notification\INotification;
use PHPUnit\Framework\MockObject\MockObject;

final class NewMessageNotificationListenerTest extends TestCase {
	private IManager&MockObject $notificationManager;
	private IUserPreferences&MockObject $preferences;
	private ITimeFactory&MockObject $timeFactory;
	private NewMessageNotificationListener $listener;
	private Account $account;
	private Mailbox $inbox;

	protected function setUp(): void {
		parent::setUp();

		$this->notificationManager = $this->createMock(IManager::class);
		$this->preferences = $this->createMock(IUserPreferences::class);
		$this->timeFactory = $this->createMock(ITimeFactory::class);
		$this->timeFactory->method('getDateTime')->willReturn(new DateTime('2026-12-15 12:00:00'));

		$mailAccount = new MailAccount();
		$mailAccount->setId(3);
		$mailAccount->setUserId('alice');
		$mailAccount->setEmail('alice@example.com');
		$this->account = new Account($mailAccount);
		$this->inbox = new Mailbox();
		$this->inbox->setId(42);
		$this->inbox->setName('INBOX');

		$this->listener = new NewMessageNotificationListener(
			$this->notificationManager,
			$this->preferences,
			$this->timeFactory,
		);
	}

	private function message(int $id, string $from, bool $seen = false, bool $junk = false): Message {
		$message = new Message();
		$message->setId($id);
		$message->setMailboxId(42);
		$message->setFlagSeen($seen);
		$message->setFlagJunk($junk);
		$message->setFrom(AddressList::parse($from));
		return $message;
	}

	private function enablePreference(string $value = 'true'): void {
		$this->preferences->method('getPreference')
			->with('alice', NewMessageNotificationListener::PREFERENCE_KEY, 'true')
			->willReturn($value);
	}

	public function testIgnoresUnrelatedEvents(): void {
		$this->notificationManager->expects($this->never())->method('createNotification');

		$this->listener->handle(new Event());
	}

	public function testNotifiesEachNewUnreadInboxMessage(): void {
		$this->enablePreference();
		$notification = $this->createMock(INotification::class);
		$this->notificationManager->expects($this->exactly(2))
			->method('createNotification')
			->willReturn($notification);
		$notification->method('setApp')->with('mail')->willReturnSelf();
		$notification->method('setUser')->with('alice')->willReturnSelf();
		$notification->method('setDateTime')->willReturnSelf();
		$notification->expects($this->exactly(2))
			->method('setObject')
			->willReturnCallback(function (string $type, string $id) use ($notification) {
				$this->assertSame('message', $type);
				$this->assertContains($id, ['101', '102']);
				return $notification;
			});
		$notification->method('setSubject')
			->with(NewMessageNotificationListener::SUBJECT_MESSAGE, ['account_id' => 3, 'mailbox_id' => 42])
			->willReturnSelf();
		$this->notificationManager->expects($this->exactly(2))->method('notify')->with($notification);
		$event = new NewMessagesSynchronized($this->account, $this->inbox, [
			$this->message(101, 'bob@example.com'),
			$this->message(102, 'Carol <carol@example.com>'),
		]);

		$this->listener->handle($event);
	}

	public function testSkipsSeenJunkAndOwnMessages(): void {
		$this->enablePreference();
		$this->notificationManager->expects($this->never())->method('createNotification');
		$this->notificationManager->expects($this->never())->method('notify');
		$event = new NewMessagesSynchronized($this->account, $this->inbox, [
			$this->message(101, 'bob@example.com', seen: true),
			$this->message(102, 'spam@example.com', junk: true),
			$this->message(103, 'Alice <ALICE@example.com>'),
		]);

		$this->listener->handle($event);
	}

	public function testSkipsMailboxesOtherThanInbox(): void {
		$this->preferences->expects($this->never())->method('getPreference');
		$this->notificationManager->expects($this->never())->method('createNotification');
		$archive = new Mailbox();
		$archive->setId(43);
		$archive->setName('Archive');
		$event = new NewMessagesSynchronized($this->account, $archive, [
			$this->message(101, 'bob@example.com'),
		]);

		$this->listener->handle($event);
	}

	public function testNotifiesMailboxSyncedInBackground(): void {
		$this->enablePreference();
		$shared = new Mailbox();
		$shared->setId(44);
		$shared->setName('Shared/support@example.com/INBOX');
		$shared->setSyncInBackground(true);
		$notification = $this->createMock(INotification::class);
		$this->notificationManager->expects($this->once())
			->method('createNotification')
			->willReturn($notification);
		foreach (['setApp', 'setUser', 'setDateTime'] as $method) {
			$notification->method($method)->willReturnSelf();
		}
		$notification->expects($this->once())
			->method('setObject')
			->with('message', '101')
			->willReturnSelf();
		$notification->expects($this->once())
			->method('setSubject')
			->with(NewMessageNotificationListener::SUBJECT_MESSAGE, ['account_id' => 3, 'mailbox_id' => 44])
			->willReturnSelf();
		$this->notificationManager->expects($this->once())->method('notify')->with($notification);

		$this->listener->handle(new NewMessagesSynchronized($this->account, $shared, [
			$this->message(101, 'customer@example.org'),
		]));
	}

	public function testSkipsWhenUserTurnedNotificationsOff(): void {
		$this->enablePreference('false');
		$this->notificationManager->expects($this->never())->method('createNotification');
		$event = new NewMessagesSynchronized($this->account, $this->inbox, [
			$this->message(101, 'bob@example.com'),
		]);

		$this->listener->handle($event);
	}

	public function testLargeBatchGetsOneSummary(): void {
		$this->enablePreference();
		$messages = [];
		for ($i = 0; $i <= NewMessageNotificationListener::MAX_SINGLE_NOTIFICATIONS; $i++) {
			$messages[] = $this->message(100 + $i, 'bob@example.com');
		}
		$notification = $this->createMock(INotification::class);
		$this->notificationManager->expects($this->once())
			->method('createNotification')
			->willReturn($notification);
		foreach (['setApp', 'setUser', 'setDateTime'] as $method) {
			$notification->method($method)->willReturnSelf();
		}
		$notification->expects($this->once())
			->method('setObject')
			->with('mailbox', '42')
			->willReturnSelf();
		$notification->expects($this->once())
			->method('setSubject')
			->with(NewMessageNotificationListener::SUBJECT_SUMMARY, [
				'account_id' => 3,
				'mailbox_id' => 42,
				'account_email' => 'alice@example.com',
				'count' => count($messages),
			])
			->willReturnSelf();
		$this->notificationManager->expects($this->once())->method('notify')->with($notification);

		$this->listener->handle(new NewMessagesSynchronized($this->account, $this->inbox, $messages));
	}

	public function testMarkingSeenDismissesNotification(): void {
		$notification = $this->createMock(INotification::class);
		$this->notificationManager->expects($this->once())
			->method('createNotification')
			->willReturn($notification);
		$notification->expects($this->once())->method('setApp')->with('mail')->willReturnSelf();
		$notification->expects($this->once())->method('setUser')->with('alice')->willReturnSelf();
		$notification->expects($this->once())->method('setObject')->with('message', '101')->willReturnSelf();
		$this->notificationManager->expects($this->once())->method('markProcessed')->with($notification);
		$message = $this->message(101, 'bob@example.com');
		$message->setUid(7);
		$event = new MessageFlaggedEvent($this->account, $this->inbox, $message, 'seen', true);

		$this->listener->handle($event);
	}

	public function testOtherFlagChangesKeepNotification(): void {
		$this->notificationManager->expects($this->never())->method('markProcessed');
		$message = $this->message(101, 'bob@example.com');
		$message->setUid(7);

		$this->listener->handle(new MessageFlaggedEvent($this->account, $this->inbox, $message, 'seen', false));
		$this->listener->handle(new MessageFlaggedEvent($this->account, $this->inbox, $message, 'flagged', true));
	}
}
