<?php

declare(strict_types=1);

/*
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\Listener;

use ChristophWurst\Nextcloud\Testing\TestCase;
use OCA\Mail\Account;
use OCA\Mail\Db\MailAccount;
use OCA\Mail\Db\Mailbox;
use OCA\Mail\Db\Message;
use OCA\Mail\Events\NewMessagesSynchronized;
use OCA\Mail\Listener\InboxTriageListener;
use OCA\Mail\Service\AiIntegrations\InboxTriageService;
use PHPUnit\Framework\MockObject\MockObject;

final class InboxTriageListenerTest extends TestCase {

	private InboxTriageService&MockObject $triageService;
	private InboxTriageListener $listener;

	protected function setUp(): void {
		parent::setUp();

		$this->triageService = $this->createMock(InboxTriageService::class);
		$this->listener = new InboxTriageListener($this->triageService);
	}

	private function createEvent(bool $triageEnabled, string $mailboxName, bool $seen): NewMessagesSynchronized {
		$mailAccount = new MailAccount();
		$mailAccount->setTriageEnabled($triageEnabled);
		$mailbox = new Mailbox();
		$mailbox->setName($mailboxName);
		$message = new Message();
		$message->setFlagSeen($seen);
		return new NewMessagesSynchronized(new Account($mailAccount), $mailbox, [$message]);
	}

	public function testSchedulesClassificationForNewUnreadInboxMessages(): void {
		$event = $this->createEvent(true, 'INBOX', false);
		$this->triageService->method('isAvailable')->willReturn(true);
		$this->triageService->expects(self::once())
			->method('scheduleClassification')
			->with($event->getAccount());

		$this->listener->handle($event);
	}

	public static function provideIgnoredEvents(): \Iterator {
		yield 'triage disabled' => [false, 'INBOX', false, true];
		yield 'other mailbox' => [true, 'Archive', false, true];
		yield 'only read messages' => [true, 'INBOX', true, true];
		yield 'no language model' => [true, 'INBOX', false, false];
	}

	/**
	 * @dataProvider provideIgnoredEvents
	 */
	public function testIgnoresEvent(bool $triageEnabled, string $mailboxName, bool $seen, bool $available): void {
		$this->triageService->method('isAvailable')->willReturn($available);
		$this->triageService->expects(self::never())->method('scheduleClassification');

		$this->listener->handle($this->createEvent($triageEnabled, $mailboxName, $seen));
	}
}
