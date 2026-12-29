<?php

declare(strict_types=1);

/*
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Integration\Connector;

use ChristophWurst\Nextcloud\Testing\DatabaseTransaction;
use OCA\Mail\Account;
use OCA\Mail\Db\Mailbox;
use OCA\Mail\Db\MailboxMapper;
use OCA\Mail\Db\MessageMapper;
use OCA\Mail\JMAP\JmapMailboxConnector;
use OCA\Mail\JMAP\JmapMessageConnector;
use OCA\Mail\Service\JMAP\JmapOperationsService;
use OCA\Mail\Tests\Integration\Framework\JmapTestAccount;
use OCA\Mail\Tests\Integration\TestCase;
use OCP\Server;
use Psr\Log\NullLogger;

final class JmapMessageConnectorTest extends TestCase {
	use DatabaseTransaction;
	use JmapTestAccount;

	private JmapMessageConnector $connector;
	private JmapOperationsService $operations;
	private Account $account;
	private Mailbox $inbox;

	protected function setUp(): void {
		parent::setUp();

		$this->connector = Server::get(JmapMessageConnector::class);
		$this->account = new Account($this->createTestAccount());
		Server::get(JmapMailboxConnector::class)->syncAll($this->account, true);
		$inboxes = array_filter(
			Server::get(MailboxMapper::class)->findAll($this->account),
			static fn (Mailbox $mailbox): bool => $mailbox->isInbox(),
		);
		self::assertNotEmpty($inboxes, 'The test account has no inbox');
		$this->inbox = reset($inboxes);
		$this->operations = Server::get(JmapOperationsService::class);
		$this->operations->connect($this->account);
	}

	public function testFetchedMessageHasListUnsubscribeTargets(): void {
		$remoteId = $this->createMessage([
			'subject' => 'List-Unsubscribe ' . uniqid(),
			'header:List-Unsubscribe:asURLs' => ['https://example.org/unsubscribe', 'mailto:unsubscribe@example.org'],
			'header:List-Unsubscribe-Post:asText' => 'List-Unsubscribe=One-Click',
		]);

		try {
			$this->connector->syncMailbox($this->account, $this->inbox, new NullLogger(), 0, null, true);
			$messages = Server::get(MessageMapper::class)->findByRemoteIds($this->inbox, [$remoteId]);
			self::assertCount(1, $messages, 'The synced inbox does not contain the message');
			$fetched = $this->connector->fetchMessages($this->account, $this->inbox, true, ...$messages);
		} finally {
			$this->operations->entityDelete($remoteId);
		}

		$json = reset($fetched)->jsonSerialize();
		self::assertSame('https://example.org/unsubscribe', $json['unsubscribeUrl']);
		self::assertSame('mailto:unsubscribe@example.org', $json['unsubscribeMailto']);
		self::assertTrue($json['isOneClickUnsubscribe']);
	}

	public function testSyncAllPutsReplyIntoThreadOfOriginal(): void {
		$subject = 'Thread ' . uniqid();
		$messageId = uniqid() . '@example.org';
		$originalRemoteId = $this->createMessage([
			'subject' => $subject,
			'messageId' => [$messageId],
		]);
		$replyRemoteId = $this->createMessage([
			'subject' => 'Re: ' . $subject,
			'messageId' => ['reply-' . $messageId],
			'inReplyTo' => [$messageId],
			'references' => [$messageId],
		]);

		try {
			$this->connector->syncAll($this->account);
			$messages = Server::get(MessageMapper::class)->findByRemoteIds($this->inbox, [$originalRemoteId, $replyRemoteId]);
		} finally {
			$this->operations->entityDelete($originalRemoteId, $replyRemoteId);
		}

		self::assertCount(2, $messages);
		self::assertNotNull($messages[0]->getThreadRootId());
		self::assertSame($messages[0]->getThreadRootId(), $messages[1]->getThreadRootId());
	}

	private function createMessage(array $properties): string {
		$created = $this->operations->entityCreate($this->inbox->getRemoteId(), [
			'from' => [['email' => 'sender@example.org']],
			'bodyValues' => ['body' => ['value' => 'Hello']],
			'textBody' => [['partId' => 'body', 'type' => 'text/plain']],
			...$properties,
		]);
		self::assertNotNull($created, 'The JMAP server did not create the message');

		return $created['id'];
	}
}
