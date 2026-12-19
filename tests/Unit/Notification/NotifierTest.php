<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\Notification;

use ChristophWurst\Nextcloud\Testing\TestCase;
use OCA\Mail\AddressList;
use OCA\Mail\Db\Mailbox;
use OCA\Mail\Db\MailboxMapper;
use OCA\Mail\Db\Message;
use OCA\Mail\Db\MessageMapper;
use OCA\Mail\Listener\NewMessageNotificationListener;
use OCA\Mail\Notification\Notifier;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\L10N\IFactory;
use OCP\Notification\AlreadyProcessedException;
use OCP\Notification\INotification;
use OCP\Notification\UnknownNotificationException;
use PHPUnit\Framework\MockObject\MockObject;

final class NotifierTest extends TestCase {
	private IFactory&MockObject $factory;
	private IURLGenerator&MockObject $url;
	private IL10N&MockObject $l10n;
	private MessageMapper&MockObject $messageMapper;
	private MailboxMapper&MockObject $mailboxMapper;
	private Notifier $notifier;

	protected function setUp(): void {
		parent::setUp();

		$this->factory = $this->createMock(IFactory::class);
		$this->url = $this->createMock(IURLGenerator::class);
		$this->l10n = $this->createMock(IL10N::class);
		$this->l10n->method('t')->willReturnArgument(0);
		$this->factory->method('get')->willReturn($this->l10n);
		$this->messageMapper = $this->createMock(MessageMapper::class);
		$this->mailboxMapper = $this->createMock(MailboxMapper::class);

		$this->notifier = new Notifier($this->factory, $this->url, $this->messageMapper, $this->mailboxMapper);
	}

	public function testGetID(): void {
		$this->assertEquals('mail', $this->notifier->getID());
	}

	public function testGetName(): void {
		$this->assertEquals('Mail', $this->notifier->getName());
	}

	public function testPrepareForeignAppThrows(): void {
		$notification = $this->createMock(INotification::class);
		$notification->method('getApp')->willReturn('other');

		$this->expectException(UnknownNotificationException::class);

		$this->notifier->prepare($notification, 'en');
	}

	public function testPrepareUnknownSubjectThrows(): void {
		$notification = $this->createMock(INotification::class);
		$notification->method('getApp')->willReturn('mail');
		$notification->method('getSubject')->willReturn('something_unknown');

		$this->expectException(UnknownNotificationException::class);

		$this->notifier->prepare($notification, 'en');
	}

	public function testPrepareAccountDelegationDelegated(): void {
		$notification = $this->createMock(INotification::class);
		$notification->method('getApp')->willReturn('mail');
		$notification->method('getSubject')->willReturn('account_delegation');
		$notification->method('getSubjectParameters')->willReturn([
			'id' => 1,
			'account_email' => 'owner@example.com',
		]);
		$notification->method('getMessageParameters')->willReturn([
			'id' => 1,
			'delegated' => true,
			'current_user_id' => 'owner',
			'current_user_display_name' => 'Owner User',
			'account_email' => 'owner@example.com',
		]);

		$this->url->method('linkTo')->with('mail', 'img/delegation.svg')->willReturn('/apps/mail/img/delegation.svg');
		$this->url->method('getAbsoluteURL')->with('/apps/mail/img/delegation.svg')->willReturn('https://example.com/apps/mail/img/delegation.svg');

		$notification->expects($this->once())
			->method('setIcon')
			->with('https://example.com/apps/mail/img/delegation.svg')
			->willReturnSelf();
		$notification->expects($this->once())
			->method('setRichSubject')
			->with(
				'{account_email} has been delegated to you',
				[
					'account_email' => [
						'type' => 'highlight',
						'id' => '1',
						'name' => 'owner@example.com',
					],
				]
			)
			->willReturnSelf();
		$notification->expects($this->once())
			->method('setRichMessage')
			->with(
				'{user} delegated {account} to you',
				[
					'user' => [
						'type' => 'user',
						'id' => 'owner',
						'name' => 'Owner User',
					],
					'account' => [
						'type' => 'highlight',
						'id' => '1',
						'name' => 'owner@example.com',
					],
				]
			)
			->willReturnSelf();

		$result = $this->notifier->prepare($notification, 'en');

		$this->assertSame($notification, $result);
	}

	public function testPrepareAccountDelegationRevoked(): void {
		$notification = $this->createMock(INotification::class);
		$notification->method('getApp')->willReturn('mail');
		$notification->method('getSubject')->willReturn('account_delegation');
		$notification->method('getSubjectParameters')->willReturn([
			'id' => 1,
			'account_email' => 'owner@example.com',
		]);
		$notification->method('getMessageParameters')->willReturn([
			'id' => 1,
			'delegated' => false,
			'current_user_id' => 'owner',
			'current_user_display_name' => 'Owner User',
			'account_email' => 'owner@example.com',
		]);

		$this->url->method('linkTo')->with('mail', 'img/delegation.svg')->willReturn('/apps/mail/img/delegation.svg');
		$this->url->method('getAbsoluteURL')->with('/apps/mail/img/delegation.svg')->willReturn('https://example.com/apps/mail/img/delegation.svg');

		$notification->expects($this->once())
			->method('setIcon')
			->with('https://example.com/apps/mail/img/delegation.svg')
			->willReturnSelf();
		$notification->expects($this->once())
			->method('setRichSubject')
			->with(
				'{account_email} is no longer delegated to you',
				[
					'account_email' => [
						'type' => 'highlight',
						'id' => '1',
						'name' => 'owner@example.com',
					],
				]
			)
			->willReturnSelf();
		$notification->expects($this->once())
			->method('setRichMessage')
			->with(
				'{user} revoked delegation for {account}',
				[
					'user' => [
						'type' => 'user',
						'id' => 'owner',
						'name' => 'Owner User',
					],
					'account' => [
						'type' => 'highlight',
						'id' => '1',
						'name' => 'owner@example.com',
					],
				]
			)
			->willReturnSelf();

		$result = $this->notifier->prepare($notification, 'en');

		$this->assertSame($notification, $result);
	}

	private function newMessageNotification(): INotification&MockObject {
		$notification = $this->createMock(INotification::class);
		$notification->method('getApp')->willReturn('mail');
		$notification->method('getUser')->willReturn('alice');
		$notification->method('getSubject')->willReturn(NewMessageNotificationListener::SUBJECT_MESSAGE);
		$notification->method('getObjectId')->willReturn('101');
		return $notification;
	}

	private function mailbox(int $id, string $name, int $unseen = 1, bool $shared = false): Mailbox {
		$mailbox = new Mailbox();
		$mailbox->setId($id);
		$mailbox->setName($name);
		$mailbox->setDelimiter('/');
		$mailbox->setShared($shared);
		$mailbox->setUnseen($unseen);
		return $mailbox;
	}

	private function unreadMessage(string $from, string $subject): Message {
		$message = new Message();
		$message->setId(101);
		$message->setMailboxId(42);
		$message->setFlagSeen(false);
		$message->setSubject($subject);
		$message->setFrom(AddressList::parse($from));
		return $message;
	}

	public function testPrepareNewMessage(): void {
		$notification = $this->newMessageNotification();
		$this->messageMapper->expects($this->once())
			->method('findByUserId')
			->with('alice', 101)
			->willReturn($this->unreadMessage('Bob Builder <bob@example.com>', 'Site visit'));
		$this->mailboxMapper->method('findById')->with(42)->willReturn($this->mailbox(42, 'INBOX'));
		$this->url->method('imagePath')->with('mail', 'mail-dark.svg')->willReturn('/apps/mail/img/mail-dark.svg');
		$this->url->method('getAbsoluteURL')->willReturnCallback(fn (string $url) => 'https://example.com' . $url);
		$this->url->expects($this->once())
			->method('linkToRouteAbsolute')
			->with('mail.page.thread', ['mailboxId' => 42, 'id' => 101])
			->willReturn('https://example.com/apps/mail/box/42/thread/101');
		$notification->expects($this->once())
			->method('setIcon')
			->with('https://example.com/apps/mail/img/mail-dark.svg')
			->willReturnSelf();
		$notification->expects($this->once())
			->method('setRichSubject')
			->with('New message from {sender}', [
				'sender' => [
					'type' => 'highlight',
					'id' => '101',
					'name' => 'Bob Builder',
				],
			])
			->willReturnSelf();
		$notification->expects($this->once())
			->method('setParsedMessage')
			->with('Site visit')
			->willReturnSelf();
		$notification->expects($this->once())
			->method('setLink')
			->with('https://example.com/apps/mail/box/42/thread/101')
			->willReturnSelf();

		$result = $this->notifier->prepare($notification, 'en');

		$this->assertSame($notification, $result);
	}

	public function testPrepareNewMessageWithoutSubject(): void {
		$notification = $this->newMessageNotification();
		$this->messageMapper->method('findByUserId')
			->willReturn($this->unreadMessage('bob@example.com', ''));
		$this->mailboxMapper->method('findById')->willReturn($this->mailbox(42, 'INBOX'));
		$notification->expects($this->once())
			->method('setRichSubject')
			->with('New message from {sender}', $this->callback(
				fn (array $parameters) => $parameters['sender']['name'] === 'bob@example.com'
			))
			->willReturnSelf();
		$notification->expects($this->once())
			->method('setParsedMessage')
			->with('No subject')
			->willReturnSelf();

		$this->notifier->prepare($notification, 'en');
	}

	public function testPrepareNewMessageThatWasReadIsProcessed(): void {
		$notification = $this->newMessageNotification();
		$message = $this->unreadMessage('bob@example.com', 'Site visit');
		$message->setFlagSeen(true);
		$this->messageMapper->method('findByUserId')->willReturn($message);

		$this->expectException(AlreadyProcessedException::class);

		$this->notifier->prepare($notification, 'en');
	}

	public function testPrepareNewMessageThatIsGoneIsProcessed(): void {
		$notification = $this->newMessageNotification();
		$this->messageMapper->method('findByUserId')
			->willThrowException(new DoesNotExistException('gone'));

		$this->expectException(AlreadyProcessedException::class);

		$this->notifier->prepare($notification, 'en');
	}

	public function testPrepareNewMessageInSharedMailbox(): void {
		$notification = $this->newMessageNotification();
		$this->messageMapper->method('findByUserId')
			->willReturn($this->unreadMessage('customer@example.org', 'Order'));
		$this->mailboxMapper->method('findById')
			->with(42)
			->willReturn($this->mailbox(42, 'Shared/support@example.com/INBOX', shared: true));
		$notification->expects($this->once())
			->method('setRichSubject')
			->with('New message from {sender} in {mailbox}', [
				'sender' => [
					'type' => 'highlight',
					'id' => '101',
					'name' => 'customer@example.org',
				],
				'mailbox' => [
					'type' => 'highlight',
					'id' => '42',
					'name' => 'support@example.com',
				],
			])
			->willReturnSelf();

		$this->notifier->prepare($notification, 'en');
	}

	public function testPrepareNewMessageInOwnSubfolderKeepsPath(): void {
		$notification = $this->newMessageNotification();
		$this->messageMapper->method('findByUserId')
			->willReturn($this->unreadMessage('customer@example.org', 'Order'));
		$this->mailboxMapper->method('findById')
			->willReturn($this->mailbox(42, 'Clients/Acme'));
		$notification->expects($this->once())
			->method('setRichSubject')
			->with('New message from {sender} in {mailbox}', $this->callback(
				fn (array $parameters) => $parameters['mailbox']['name'] === 'Clients/Acme'
			))
			->willReturnSelf();

		$this->notifier->prepare($notification, 'en');
	}

	public function testPrepareNewMessageWhoseMailboxIsGoneIsProcessed(): void {
		$notification = $this->newMessageNotification();
		$this->messageMapper->method('findByUserId')
			->willReturn($this->unreadMessage('bob@example.com', 'Site visit'));
		$this->mailboxMapper->method('findById')
			->willThrowException(new DoesNotExistException('gone'));

		$this->expectException(AlreadyProcessedException::class);

		$this->notifier->prepare($notification, 'en');
	}

	private function summaryNotification(): INotification&MockObject {
		$notification = $this->createMock(INotification::class);
		$notification->method('getApp')->willReturn('mail');
		$notification->method('getSubject')->willReturn(NewMessageNotificationListener::SUBJECT_SUMMARY);
		$notification->method('getObjectId')->willReturn('42');
		$notification->method('getSubjectParameters')->willReturn([
			'account_id' => 3,
			'mailbox_id' => 42,
			'account_email' => 'alice@example.com',
			'count' => 12,
		]);
		return $notification;
	}

	public function testPrepareNewMessagesSummary(): void {
		$notification = $this->summaryNotification();
		$this->mailboxMapper->expects($this->once())
			->method('findById')
			->with(42)
			->willReturn($this->mailbox(42, 'INBOX', 12));
		$this->l10n->method('n')->willReturnCallback(
			fn (string $singular, string $plural, int $count) => str_replace('%n', (string)$count, $plural)
		);
		$this->url->expects($this->once())
			->method('linkToRouteAbsolute')
			->with('mail.page.mailbox', ['id' => 42])
			->willReturn('https://example.com/apps/mail/box/42');
		$notification->expects($this->once())
			->method('setRichSubject')
			->with('12 new messages in {mailbox}', [
				'mailbox' => [
					'type' => 'highlight',
					'id' => '42',
					'name' => 'alice@example.com',
				],
			])
			->willReturnSelf();
		$notification->expects($this->once())
			->method('setLink')
			->with('https://example.com/apps/mail/box/42')
			->willReturnSelf();

		$this->notifier->prepare($notification, 'en');
	}

	public function testPrepareNewMessagesSummaryForSharedMailbox(): void {
		$notification = $this->summaryNotification();
		$this->mailboxMapper->method('findById')
			->willReturn($this->mailbox(42, 'Shared/support@example.com/Archive', 12, true));
		$this->l10n->method('n')->willReturnCallback(
			fn (string $singular, string $plural, int $count) => str_replace('%n', (string)$count, $plural)
		);
		$notification->expects($this->once())
			->method('setRichSubject')
			->with('12 new messages in {mailbox}', $this->callback(
				fn (array $parameters) => $parameters['mailbox']['name'] === 'support@example.com/Archive'
			))
			->willReturnSelf();

		$this->notifier->prepare($notification, 'en');
	}

	public function testPrepareNewMessagesSummaryWhenAllReadIsProcessed(): void {
		$notification = $this->summaryNotification();
		$this->mailboxMapper->method('findById')->willReturn($this->mailbox(42, 'INBOX', 0));

		$this->expectException(AlreadyProcessedException::class);

		$this->notifier->prepare($notification, 'en');
	}

	public function testPrepareNewMessagesSummaryForDeletedMailboxIsProcessed(): void {
		$notification = $this->summaryNotification();
		$this->mailboxMapper->method('findById')
			->willThrowException(new DoesNotExistException('gone'));

		$this->expectException(AlreadyProcessedException::class);

		$this->notifier->prepare($notification, 'en');
	}
}
