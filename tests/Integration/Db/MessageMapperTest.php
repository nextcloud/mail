<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2021 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Integration\Db;

use ChristophWurst\Nextcloud\Testing\DatabaseTransaction;
use ChristophWurst\Nextcloud\Testing\TestCase;
use OCA\Mail\Account;
use OCA\Mail\Contracts\IMailSearch;
use OCA\Mail\Db\LocalAttachmentMapper;
use OCA\Mail\Db\LocalMessage;
use OCA\Mail\Db\LocalMessageMapper;
use OCA\Mail\Db\MailAccount;
use OCA\Mail\Db\MailAccountMapper;
use OCA\Mail\Db\Mailbox;
use OCA\Mail\Db\MailboxMapper;
use OCA\Mail\Db\Message;
use OCA\Mail\Db\MessageMapper;
use OCA\Mail\Db\MessageTagChangeMapper;
use OCA\Mail\Db\Recipient;
use OCA\Mail\Db\RecipientMapper;
use OCA\Mail\Db\Tag;
use OCA\Mail\Db\TagMapper;
use OCA\Mail\Service\Search\Flag;
use OCA\Mail\Service\Search\FlagExpression;
use OCA\Mail\Service\Search\SearchQuery;
use OCA\Mail\Support\PerformanceLogger;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\IUser;
use PHPUnit\Framework\MockObject\MockObject;
use function array_map;
use function range;
use function time;

final class MessageMapperTest extends TestCase {
	use DatabaseTransaction;

	/** A user that has no mail accounts on a development instance */
	private const GLOBAL_SEARCH_USER_ID = 'message-mapper-test-user';

	/** @var IDBConnection */
	private $db;

	private ITimeFactory&MockObject $time;

	private int $timestamp = 1234567890;

	/** @var MessageMapper */
	private $mapper;

	private TagMapper&MockObject $tagMapper;

	private MessageTagChangeMapper $messageTagChangeMapper;

	protected function setUp(): void {
		parent::setUp();

		$this->db = \OCP\Server::get(\OCP\IDBConnection::class);
		$this->time = $this->createMock(ITimeFactory::class);
		$this->time->method('getTime')->willReturnCallback(fn () => $this->timestamp);
		$this->tagMapper = $this->createMock(TagMapper::class);
		$performanceLogger = $this->createMock(PerformanceLogger::class);
		$this->messageTagChangeMapper = new MessageTagChangeMapper($this->db, $this->time);
		$this->mapper = new MessageMapper(
			$this->db,
			$this->time,
			$this->tagMapper,
			$performanceLogger,
			$this->messageTagChangeMapper,
		);

		$qb = $this->db->getQueryBuilder();

		$delete = $qb->delete($this->mapper->getTableName());
		$delete->executeStatement();
		$this->db->getQueryBuilder()->delete('mail_recipients')->executeStatement();
		$this->db->getQueryBuilder()->delete($this->messageTagChangeMapper->getTableName())->executeStatement();
	}

	private function insertMessage(int $uid, int $mailbox_id, ?string $messageId = null): int {
		$qb = $this->db->getQueryBuilder();
		$insert = $qb->insert($this->mapper->getTableName())
			->values([
				'uid' => $qb->createNamedParameter($uid, IQueryBuilder::PARAM_INT),
				'message_id' => $qb->createNamedParameter($messageId ?? '<abc' . $uid . $mailbox_id . '@123.com>'),
				'mailbox_id' => $qb->createNamedParameter($mailbox_id, IQueryBuilder::PARAM_INT),
				'subject' => $qb->createNamedParameter('TEST'),
				'sent_at' => $qb->createNamedParameter($this->time->getTime(), IQueryBuilder::PARAM_INT),
				'in_reply_to' => $qb->createNamedParameter('<>')
			]);
		$insert->executeStatement();
		return $qb->getLastInsertId();
	}

	private function insertMessageWithId(int $id, int $mailbox_id): void {
		$qb = $this->db->getQueryBuilder();
		$insert = $qb->insert($this->mapper->getTableName())
			->values([
				'id' => $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT),
				'uid' => $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT),
				'message_id' => $qb->createNamedParameter('<abc' . $id . $mailbox_id . '@123.com>'),
				'mailbox_id' => $qb->createNamedParameter($mailbox_id, IQueryBuilder::PARAM_INT),
				'subject' => $qb->createNamedParameter('TEST'),
				'sent_at' => $qb->createNamedParameter($this->time->getTime(), IQueryBuilder::PARAM_INT),
				'in_reply_to' => $qb->createNamedParameter('<>')
			]);
		$insert->executeStatement();
	}

	private function insertMessageWithRemoteId(int $uid, int $mailbox_id, string $remoteId): void {
		$qb = $this->db->getQueryBuilder();
		$insert = $qb->insert($this->mapper->getTableName())
			->values([
				'uid' => $qb->createNamedParameter($uid, IQueryBuilder::PARAM_INT),
				'message_id' => $qb->createNamedParameter('<abc' . $uid . $mailbox_id . '@123.com>'),
				'remote_id' => $qb->createNamedParameter($remoteId),
				'mailbox_id' => $qb->createNamedParameter($mailbox_id, IQueryBuilder::PARAM_INT),
				'subject' => $qb->createNamedParameter('TEST'),
				'sent_at' => $qb->createNamedParameter($this->time->getTime(), IQueryBuilder::PARAM_INT),
				'in_reply_to' => $qb->createNamedParameter('<>')
			]);
		$insert->executeStatement();
	}

	private function insertRecipient(int $messageId, int $type, string $email, string $label = '', ?int $id = null): int {
		$qb = $this->db->getQueryBuilder();
		$values = [
			'message_id' => $qb->createNamedParameter($messageId, IQueryBuilder::PARAM_INT),
			'type' => $qb->createNamedParameter($type, IQueryBuilder::PARAM_INT),
			'email' => $qb->createNamedParameter($email),
			'label' => $qb->createNamedParameter($label),
		];
		if ($id !== null) {
			$values['id'] = $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT);
		}
		$qb->insert('mail_recipients')->values($values)->executeStatement();
		return $id ?? $qb->getLastInsertId();
	}

	private function insertMailboxOfUser(string $userId): Mailbox {
		$account = new MailAccount();
		$account->setUserId($userId);
		$account->setEmail($userId . '@example.com');
		$account->setInboundHost('imap.example.com');
		$account->setInboundPort(993);
		$account->setInboundSslMode('ssl');
		$account->setInboundUser($userId);
		$account = (new MailAccountMapper($this->db))->insert($account);

		$mailbox = new Mailbox();
		$mailbox->setName('INBOX');
		$mailbox->setNameHash(md5('INBOX'));
		$mailbox->setAccountId($account->getId());
		$mailbox->setAttributes('[]');
		$mailbox->setDelimiter('.');
		$mailbox->setMessages(0);
		$mailbox->setUnseen(0);
		$mailbox->setSelectable(true);
		$mailbox->setSpecialUse('[]');
		return (new MailboxMapper($this->db, $this->time))->insert($mailbox);
	}

	private function insertGovernedMessage(int $uid, Mailbox $mailbox, string $ref, ?string $sender): Message {
		$message = new Message();
		$message->setUid($uid);
		$message->setMessageId('<governed-' . $uid . '@example.com>');
		$message->setMailboxId($mailbox->getId());
		$message->setSubject('TEST');
		$message->setSentAt($this->time->getTime());
		$message->setGovernanceRef($ref);
		$message->setGovernanceSender($sender);

		$this->mapper->insertBulk($this->createMock(Account::class), $message);
		return $message;
	}

	public function testFindGovernanceSendersByUserId(): void {
		$aliceMailbox = $this->insertMailboxOfUser('message-mapper-alice');
		$bobMailbox = $this->insertMailboxOfUser('message-mapper-bob');
		$sentRef = str_repeat('a', 32);
		$receivedRef = str_repeat('b', 32);
		$this->insertGovernedMessage(1, $aliceMailbox, $sentRef, 'message-mapper-alice');
		$this->insertGovernedMessage(2, $aliceMailbox, $sentRef, 'message-mapper-alice');
		$this->insertGovernedMessage(3, $aliceMailbox, $receivedRef, 'message-mapper-bob');
		$this->insertGovernedMessage(1, $bobMailbox, $receivedRef, 'message-mapper-bob');
		$this->insertGovernedMessage(2, $bobMailbox, str_repeat('c', 32), 'message-mapper-bob');

		$senders = $this->mapper->findGovernanceSendersByUserId('message-mapper-alice', [$sentRef, $receivedRef, str_repeat('c', 32)]);

		self::assertEquals([
			$sentRef => ['message-mapper-alice'],
			$receivedRef => ['message-mapper-bob'],
		], $senders);
	}

	public function testFindGovernanceSendersByUserIdWithoutRefs(): void {
		$senders = $this->mapper->findGovernanceSendersByUserId('message-mapper-alice', []);

		self::assertSame([], $senders);
	}

	public function testUpdatePreviewDataBulkStoresGovernanceReference(): void {
		$mailbox = $this->insertMailboxOfUser('message-mapper-alice');
		$message = $this->insertGovernedMessage(1, $mailbox, str_repeat('a', 32), null);
		$message->setGovernanceSender('message-mapper-bob');

		$this->mapper->updatePreviewDataBulk($message);

		$stored = $this->mapper->findByUserId('message-mapper-alice', $message->getId());
		self::assertSame(str_repeat('a', 32), $stored->getGovernanceRef());
		self::assertSame('message-mapper-bob', $stored->getGovernanceSender());
	}

	private function insertTag(string $imapMessageId, int $tagId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->insert('mail_message_tags')
			->values([
				'imap_message_id' => $qb->createNamedParameter($imapMessageId),
				'tag_id' => $qb->createNamedParameter($tagId, IQueryBuilder::PARAM_INT),
			])
			->executeStatement();
	}

	private function insertThreadMessage(int $mailboxId, string $threadRootId, int $position, bool $seen, bool $flagged = false, bool $deleted = false, bool $important = false): int {
		$qb = $this->db->getQueryBuilder();
		$qb->insert($this->mapper->getTableName())
			->values([
				'uid' => $qb->createNamedParameter($position, IQueryBuilder::PARAM_INT),
				'message_id' => $qb->createNamedParameter('<' . $threadRootId . '-' . $mailboxId . '-' . $position . '@example.com>'),
				'thread_root_id' => $qb->createNamedParameter($threadRootId),
				'mailbox_id' => $qb->createNamedParameter($mailboxId, IQueryBuilder::PARAM_INT),
				'subject' => $qb->createNamedParameter('TEST'),
				'sent_at' => $qb->createNamedParameter($this->timestamp + $position, IQueryBuilder::PARAM_INT),
				'in_reply_to' => $qb->createNamedParameter('<>'),
				'flag_seen' => $qb->createNamedParameter($seen, IQueryBuilder::PARAM_BOOL),
				'flag_flagged' => $qb->createNamedParameter($flagged, IQueryBuilder::PARAM_BOOL),
				'flag_deleted' => $qb->createNamedParameter($deleted, IQueryBuilder::PARAM_BOOL),
				'flag_important' => $qb->createNamedParameter($important, IQueryBuilder::PARAM_BOOL),
			])
			->executeStatement();
		return $qb->getLastInsertId();
	}

	/**
	 * @param array<string, bool[]> $threads thread root id => seen state of each message, oldest first
	 *
	 * @return array<string, int[]> message ids of each thread, oldest first
	 */
	private function insertThreads(int $mailboxId, array $threads): array {
		$ids = [];
		foreach ($threads as $threadRootId => $seenStates) {
			foreach ($seenStates as $position => $seen) {
				$ids[$threadRootId][] = $this->insertThreadMessage($mailboxId, $threadRootId, $position, $seen);
			}
		}
		return $ids;
	}

	private function unreadQuery(bool $threaded = true): SearchQuery {
		$query = new SearchQuery();
		$query->setThreaded($threaded);
		$query->addFlag(Flag::not(Flag::SEEN));
		return $query;
	}

	private function newestOf(array $ids, string ...$threadRootIds): array {
		return array_map(static fn (string $root) => end($ids[$root]), $threadRootIds);
	}

	public function testFindIdsByQueryMatchesTheSender(): void {
		$mailbox = new Mailbox();
		$mailbox->setId(1);
		$this->insertMessageWithId(1, 1);
		$this->insertMessageWithId(2, 1);
		$this->insertRecipient(1, Recipient::TYPE_FROM, 'alice@example.com');
		$this->insertRecipient(2, Recipient::TYPE_FROM, 'bob@example.com');

		$searchQuery = new SearchQuery();
		$searchQuery->addFrom('alice@example.com');

		$result = $this->mapper->findIdsByQuery($mailbox, $searchQuery, 'DESC', null);

		self::assertEquals([1], $result);
	}

	public function testFindIdsByQueryMatchesTheRecipientLabel(): void {
		$mailbox = new Mailbox();
		$mailbox->setId(1);
		$this->insertMessageWithId(1, 1);
		$this->insertRecipient(1, Recipient::TYPE_TO, 'alice@example.com', 'Alice Doe');

		$searchQuery = new SearchQuery();
		$searchQuery->addTo('Alice');

		$result = $this->mapper->findIdsByQuery($mailbox, $searchQuery, 'DESC', null);

		self::assertEquals([1], $result);
	}

	public function testFindIdsByQueryMatchesCcAndBcc(): void {
		$mailbox = new Mailbox();
		$mailbox->setId(1);
		$this->insertMessageWithId(1, 1);
		$this->insertMessageWithId(2, 1);
		$this->insertRecipient(1, Recipient::TYPE_CC, 'cc@example.com');
		$this->insertRecipient(1, Recipient::TYPE_BCC, 'bcc@example.com');
		$this->insertRecipient(2, Recipient::TYPE_CC, 'other@example.com');

		$searchQuery = new SearchQuery();
		$searchQuery->addCc('cc@example.com');
		$searchQuery->addBcc('bcc@example.com');

		$result = $this->mapper->findIdsByQuery($mailbox, $searchQuery, 'DESC', null);

		self::assertEquals([1], $result);
	}

	public function testFindIdsByQueryDoesNotDuplicateAMessageWithSeveralMatchingRecipients(): void {
		$mailbox = new Mailbox();
		$mailbox->setId(1);
		$this->insertMessageWithId(1, 1);
		// Two "to" recipients both match the search, which used to multiply
		// the message once per join before DISTINCT removed the duplicate.
		$this->insertRecipient(1, Recipient::TYPE_TO, 'alice@example.com');
		$this->insertRecipient(1, Recipient::TYPE_TO, 'alice@work.example.com');

		$searchQuery = new SearchQuery();
		$searchQuery->addTo('alice@');

		$result = $this->mapper->findIdsByQuery($mailbox, $searchQuery, 'DESC', null);

		self::assertEquals([1], $result);
	}

	public function testFindIdsByQueryDoesNotDuplicateAMessageWithSeveralMatchingTags(): void {
		$mailbox = new Mailbox();
		$mailbox->setId(1);
		$this->insertMessageWithId(1, 1);
		// Same concern as the recipient case: a message with several of the
		// requested tags must not come back once per tag now that the join
		// is a subquery and DISTINCT is gone.
		$this->insertTag('<abc11@123.com>', 101);
		$this->insertTag('<abc11@123.com>', 102);

		$searchQuery = new SearchQuery();
		$searchQuery->setTags([101, 102]);

		$result = $this->mapper->findIdsByQuery($mailbox, $searchQuery, 'DESC', null);

		self::assertEquals([1], $result);
	}

	public function testFindIdsByQueryAllofRequiresBothSenderAndSubject(): void {
		$mailbox = new Mailbox();
		$mailbox->setId(1);
		$qb = $this->db->getQueryBuilder();
		$qb->insert($this->mapper->getTableName())->values([
			'id' => 1,
			'uid' => $qb->createNamedParameter(1, IQueryBuilder::PARAM_INT),
			'message_id' => $qb->createNamedParameter('<a@b.com>'),
			'mailbox_id' => $qb->createNamedParameter(1, IQueryBuilder::PARAM_INT),
			'subject' => $qb->createNamedParameter('needle'),
			'sent_at' => $qb->createNamedParameter(1641216000, IQueryBuilder::PARAM_INT),
		])->executeStatement();
		$this->insertRecipient(1, Recipient::TYPE_FROM, 'alice@example.com');

		$searchQuery = new SearchQuery();
		$searchQuery->addFrom('alice@example.com');
		$searchQuery->addSubject('nonexistent');

		$result = $this->mapper->findIdsByQuery($mailbox, $searchQuery, 'DESC', null);

		self::assertEquals([], $result);
	}

	public function testFindIdsByQueryAnyofMatchesEitherSenderOrSubject(): void {
		$mailbox = new Mailbox();
		$mailbox->setId(1);
		$qb = $this->db->getQueryBuilder();
		$qb->insert($this->mapper->getTableName())->values([
			'id' => 1,
			'uid' => $qb->createNamedParameter(1, IQueryBuilder::PARAM_INT),
			'message_id' => $qb->createNamedParameter('<a@b.com>'),
			'mailbox_id' => $qb->createNamedParameter(1, IQueryBuilder::PARAM_INT),
			'subject' => $qb->createNamedParameter('unrelated'),
			'sent_at' => $qb->createNamedParameter(1641216000, IQueryBuilder::PARAM_INT),
		])->executeStatement();
		$this->insertRecipient(1, Recipient::TYPE_FROM, 'alice@example.com');

		$searchQuery = new SearchQuery();
		$searchQuery->setMatch('anyof');
		$searchQuery->addFrom('alice@example.com');
		$searchQuery->addSubject('needle');

		$result = $this->mapper->findIdsByQuery($mailbox, $searchQuery, 'DESC', null);

		self::assertEquals([1], $result);
	}

	public function testFindIdsByQueryUnreadFilterFindsThreadsWithAnUnreadMessage(): void {
		$mailbox = new Mailbox();
		$mailbox->setId(1);
		$ids = $this->insertThreads(1, [
			'older-unread' => [false, true, true],
			'middle-unread' => [true, false, true],
			'newest-unread' => [true, true, false],
			'all-unread' => [false, false, false],
			'all-read' => [true, true, true],
			'single-unread' => [false],
			'single-read' => [true],
		]);

		$result = $this->mapper->findIdsByQuery($mailbox, $this->unreadQuery(), 'DESC', null, null, null, true);

		$expected = $this->newestOf($ids, 'older-unread', 'middle-unread', 'newest-unread', 'all-unread', 'single-unread');
		sort($expected);
		sort($result);
		self::assertEquals($expected, $result);
	}

	public function testFindIdsByQueryUnreadFilterReturnsTheNewestMessageOfEachThreadOnce(): void {
		$mailbox = new Mailbox();
		$mailbox->setId(1);
		$ids = $this->insertThreads(1, ['all-unread' => [false, false, false]]);

		$result = $this->mapper->findIdsByQuery($mailbox, $this->unreadQuery(), 'DESC', null, null, null, true);

		self::assertEquals([$ids['all-unread'][2]], $result);
	}

	public function testFindIdsByQueryUnreadFilterInSingletonViewOnlyReturnsUnreadMessages(): void {
		$mailbox = new Mailbox();
		$mailbox->setId(1);
		$ids = $this->insertThreads(1, ['older-unread' => [false, true, true]]);

		$result = $this->mapper->findIdsByQuery($mailbox, $this->unreadQuery(false), 'DESC', null, null, null, true);

		self::assertEquals([$ids['older-unread'][0]], $result);
	}

	public function testFindIdsByQueryReadFilterOnlyMatchesTheNewestMessageOfAThread(): void {
		$mailbox = new Mailbox();
		$mailbox->setId(1);
		$ids = $this->insertThreads(1, [
			'all-read' => [true, true, true],
			'newest-unread' => [true, true, false],
			'older-unread' => [false, true, true],
		]);
		$query = new SearchQuery();
		$query->addFlag(Flag::is(Flag::SEEN));

		$result = $this->mapper->findIdsByQuery($mailbox, $query, 'DESC', null, null, null, true);

		$expected = $this->newestOf($ids, 'all-read', 'older-unread');
		sort($expected);
		sort($result);
		self::assertEquals($expected, $result);
	}

	public function testFindIdsByQueryUnreadFilterIgnoresUnreadMessagesOfOtherMailboxes(): void {
		$mailbox = new Mailbox();
		$mailbox->setId(1);
		$this->insertThreads(1, ['shared-root' => [true, true]]);
		$this->insertThreads(2, ['shared-root' => [false, true]]);

		$result = $this->mapper->findIdsByQuery($mailbox, $this->unreadQuery(), 'DESC', null, null, null, true);

		self::assertEquals([], $result);
	}

	public function testFindIdsByQueryUnreadFilterIgnoresDeletedUnreadMessages(): void {
		$mailbox = new Mailbox();
		$mailbox->setId(1);
		$this->insertThreadMessage(1, 'older-deleted', 0, false, false, true);
		$this->insertThreadMessage(1, 'older-deleted', 1, true);
		$this->insertThreadMessage(1, 'newest-deleted', 0, false);
		$this->insertThreadMessage(1, 'newest-deleted', 1, true, false, true);
		$query = $this->unreadQuery();
		$query->addFlag(Flag::not(Flag::DELETED));

		$result = $this->mapper->findIdsByQuery($mailbox, $query, 'DESC', null, null, null, true);

		self::assertEquals([], $result);
	}

	public function testFindIdsByQueryUnreadAndStarredFilterNeedsAStarredShownMessage(): void {
		$mailbox = new Mailbox();
		$mailbox->setId(1);
		$this->insertThreadMessage(1, 'unread-older-starred-newest', 0, false);
		$matching = $this->insertThreadMessage(1, 'unread-older-starred-newest', 1, true, true);
		$this->insertThreadMessage(1, 'starred-older', 0, false, true);
		$this->insertThreadMessage(1, 'starred-older', 1, true);
		$query = $this->unreadQuery();
		$query->addFlag(Flag::is(Flag::FLAGGED));

		$result = $this->mapper->findIdsByQuery($mailbox, $query, 'DESC', null, null, null, true);

		self::assertEquals([$matching], $result);
	}

	public function testFindIdsByQueryStarredAndNotStarredListAMixedThreadOnce(): void {
		$mailbox = new Mailbox();
		$mailbox->setId(1);
		$this->insertThreadMessage(1, 'older-starred', 0, true, true);
		$olderStarred = $this->insertThreadMessage(1, 'older-starred', 1, true);
		$this->insertThreadMessage(1, 'newest-starred', 0, true);
		$newestStarred = $this->insertThreadMessage(1, 'newest-starred', 1, true, true);
		$starred = new SearchQuery();
		$starred->addFlag(Flag::is(Flag::FLAGGED));
		$notStarred = new SearchQuery();
		$notStarred->addFlag(Flag::not(Flag::FLAGGED));

		self::assertEquals([$newestStarred], $this->mapper->findIdsByQuery($mailbox, $starred, 'DESC', null, null, null, true));
		self::assertEquals([$olderStarred], $this->mapper->findIdsByQuery($mailbox, $notStarred, 'DESC', null, null, null, true));
	}

	public function testFindIdsByQueryImportantAndOtherListAMixedThreadOnce(): void {
		$mailbox = new Mailbox();
		$mailbox->setId(1);
		$this->insertThreadMessage(1, 'older-important', 0, true, false, false, true);
		$olderImportant = $this->insertThreadMessage(1, 'older-important', 1, true);
		$this->insertThreadMessage(1, 'newest-important', 0, true);
		$newestImportant = $this->insertThreadMessage(1, 'newest-important', 1, true, false, false, true);
		$important = new SearchQuery();
		$important->addFlagExpression(FlagExpression::and(Flag::is(Flag::IMPORTANT)));
		$other = new SearchQuery();
		$other->addFlag(Flag::not(Flag::IMPORTANT));

		self::assertEquals([$newestImportant], $this->mapper->findIdsByQuery($mailbox, $important, 'DESC', null, null, null, true));
		self::assertEquals([$olderImportant], $this->mapper->findIdsByQuery($mailbox, $other, 'DESC', null, null, null, true));
	}

	public function testFindIdsByQueryFlagExpressionMatchesTheShownMessageOnly(): void {
		$mailbox = new Mailbox();
		$mailbox->setId(1);
		$this->insertThreadMessage(1, 'flagged-older', 0, true, true);
		$this->insertThreadMessage(1, 'flagged-older', 1, true);
		$this->insertThreadMessage(1, 'unread-older', 0, false);
		$this->insertThreadMessage(1, 'unread-older', 1, true);
		$this->insertThreadMessage(1, 'flagged-newest', 0, true);
		$flaggedNewest = $this->insertThreadMessage(1, 'flagged-newest', 1, true, true);
		$query = new SearchQuery();
		$query->addFlagExpression(FlagExpression::or(Flag::not(Flag::SEEN), Flag::is(Flag::FLAGGED)));

		$result = $this->mapper->findIdsByQuery($mailbox, $query, 'DESC', null, null, null, true);

		self::assertEquals([$flaggedNewest], $result);
	}

	public function testFindIdsByQueryUnreadFilterWithoutUnreadThreadsOnlyMatchesTheShownMessage(): void {
		$mailbox = new Mailbox();
		$mailbox->setId(1);
		$ids = $this->insertThreads(1, [
			'older-unread' => [false, true, true],
			'newest-unread' => [true, true, false],
		]);

		$result = $this->mapper->findIdsByQuery($mailbox, $this->unreadQuery(), 'DESC', null);

		self::assertEquals([$ids['newest-unread'][2]], $result);
	}

	public function testFindIdsByQueryUnreadFilterKeepsAnUnreadMessageWithoutThreadRoot(): void {
		$mailbox = new Mailbox();
		$mailbox->setId(1);
		$qb = $this->db->getQueryBuilder();
		$qb->insert($this->mapper->getTableName())
			->values([
				'uid' => $qb->createNamedParameter(1, IQueryBuilder::PARAM_INT),
				'message_id' => $qb->createNamedParameter('<no-root@example.com>'),
				'mailbox_id' => $qb->createNamedParameter(1, IQueryBuilder::PARAM_INT),
				'subject' => $qb->createNamedParameter('TEST'),
				'sent_at' => $qb->createNamedParameter($this->timestamp, IQueryBuilder::PARAM_INT),
				'in_reply_to' => $qb->createNamedParameter('<>'),
				'flag_seen' => $qb->createNamedParameter(false, IQueryBuilder::PARAM_BOOL),
				'flag_deleted' => $qb->createNamedParameter(false, IQueryBuilder::PARAM_BOOL),
			])
			->executeStatement();
		$withoutRoot = $qb->getLastInsertId();
		$this->insertThreads(1, ['read' => [true, true]]);

		$result = $this->mapper->findIdsByQuery($mailbox, $this->unreadQuery(), 'DESC', null, null, null, true);

		self::assertEquals([$withoutRoot], $result);
	}

	public function testFindIdsByQueryUnreadFilterRespectsTheLimit(): void {
		$mailbox = new Mailbox();
		$mailbox->setId(1);
		$ids = $this->insertThreads(1, [
			'a' => [false, true],
			'b' => [false, true],
		]);

		$result = $this->mapper->findIdsByQuery($mailbox, $this->unreadQuery(), 'DESC', 1, null, null, true);

		self::assertCount(1, $result);
		self::assertContains($result[0], [$ids['a'][1], $ids['b'][1]]);
	}

	public function testFindThreadUnreadStateFlagsThreadsWithAnUnreadMessage(): void {
		$ids = $this->insertThreads(1, [
			'older-unread' => [false, true, true],
			'middle-unread' => [true, false, true],
			'newest-unread' => [true, true, false],
			'all-unread' => [false, false],
			'all-read' => [true, true],
			'single-unread' => [false],
			'single-read' => [true],
		]);
		$messages = $this->mapper->findByIds('user', array_map(static fn (array $thread) => end($thread), $ids), 'ASC');

		$result = $this->mapper->findThreadUnreadState($messages);

		$state = [];
		foreach ($result as $message) {
			$state[$message->getThreadRootId()] = $message->jsonSerialize()['threadHasUnread'];
		}
		self::assertEquals([
			'older-unread' => true,
			'middle-unread' => true,
			'newest-unread' => true,
			'all-unread' => true,
			'all-read' => false,
			'single-unread' => true,
			'single-read' => false,
		], $state);
	}

	public function testFindThreadUnreadStateIgnoresDeletedAndForeignMailboxMessages(): void {
		$this->insertThreadMessage(1, 'deleted-unread', 0, false, false, true);
		$deletedUnread = $this->insertThreadMessage(1, 'deleted-unread', 1, true);
		$this->insertThreadMessage(2, 'other-mailbox', 0, false);
		$otherMailbox = $this->insertThreadMessage(1, 'other-mailbox', 1, true);
		$messages = $this->mapper->findByIds('user', [$deletedUnread, $otherMailbox], 'ASC');

		$result = $this->mapper->findThreadUnreadState($messages);

		foreach ($result as $message) {
			self::assertFalse($message->jsonSerialize()['threadHasUnread']);
		}
	}

	public function testFindThreadUnreadStateWithoutMessages(): void {
		self::assertEquals([], $this->mapper->findThreadUnreadState([]));
	}

	public function testFindThreadUnreadStateAcrossSeveralChunks(): void {
		$newest = [];
		foreach (range(1, 1500) as $i) {
			$this->insertThreadMessage(1, 'thread-' . $i, 0, $i % 2 === 0);
			$newest[] = $this->insertThreadMessage(1, 'thread-' . $i, 1, true);
		}
		$messages = $this->mapper->findByIds('user', $newest, 'ASC');

		$result = $this->mapper->findThreadUnreadState($messages);

		self::assertCount(1500, $result);
		foreach ($result as $message) {
			$i = (int)substr($message->getThreadRootId(), strlen('thread-'));
			self::assertSame($i % 2 !== 0, $message->jsonSerialize()['threadHasUnread']);
		}
	}

	public function testFindSyncStateByIdsAcrossSeveralChunks(): void {
		$mailbox = new Mailbox();
		$mailbox->setId(1);
		$unchanged = $this->insertThreadMessage(1, 'thread-1', 0, true);
		$deleted = $this->insertThreadMessage(1, 'thread-2', 0, true, deleted: true);
		$foreign = $this->insertThreadMessage(2, 'thread-2', 0, true);
		$qb = $this->db->getQueryBuilder();
		$qb->update($this->mapper->getTableName())
			->set('updated_at', $qb->createNamedParameter(42, IQueryBuilder::PARAM_INT))
			->where($qb->expr()->eq('id', $qb->createNamedParameter($deleted, IQueryBuilder::PARAM_INT)))
			->executeStatement();
		$unknownIds = range($foreign + 1, $foreign + 1000);

		$state = $this->mapper->findSyncStateByIds($mailbox, [$unchanged, ...$unknownIds, $deleted, $foreign]);

		self::assertSame([
			$unchanged => ['updatedAt' => 0, 'threadRootId' => 'thread-1', 'messageId' => '<thread-1-1-0@example.com>', 'deleted' => false],
			$deleted => ['updatedAt' => 42, 'threadRootId' => 'thread-2', 'messageId' => '<thread-2-1-0@example.com>', 'deleted' => true],
		], $state);
	}

	public function testFindIdsInUnreadThreads(): void {
		$mailbox = new Mailbox();
		$mailbox->setId(1);
		$this->insertThreadMessage(1, 'unread', 0, false);
		$inUnreadThread = $this->insertThreadMessage(1, 'unread', 1, true);
		$inReadThread = $this->insertThreadMessage(1, 'read', 0, true);
		$this->insertThreadMessage(2, 'read', 1, false);
		$withoutThread = $this->insertMessage(99, 1);

		$result = $this->mapper->findIdsInUnreadThreads($mailbox, [$inUnreadThread => 'unread', $inReadThread => 'read', $withoutThread => null]);

		self::assertSame([$inUnreadThread], $result);
	}

	public function testFindIdsGloballyByQueryMatchesTheSender(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn(self::GLOBAL_SEARCH_USER_ID);
		$mailbox = $this->insertMailboxOfUser(self::GLOBAL_SEARCH_USER_ID);
		$fromAlice = $this->insertMessage(1, $mailbox->getId());
		$fromBob = $this->insertMessage(2, $mailbox->getId());
		$this->insertRecipient($fromAlice, Recipient::TYPE_FROM, 'alice@example.com');
		$this->insertRecipient($fromBob, Recipient::TYPE_FROM, 'bob@example.com');

		$searchQuery = new SearchQuery();
		$searchQuery->addFrom('alice@example.com');

		$result = $this->mapper->findIdsGloballyByQuery($user, $searchQuery, null);

		self::assertEquals([$fromAlice], $result);
	}

	public function testFindIdsGloballyByQueryMatchesToCcAndBcc(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn(self::GLOBAL_SEARCH_USER_ID);
		$mailbox = $this->insertMailboxOfUser(self::GLOBAL_SEARCH_USER_ID);
		$matching = $this->insertMessage(1, $mailbox->getId());
		$onlyTo = $this->insertMessage(2, $mailbox->getId());
		$this->insertRecipient($matching, Recipient::TYPE_TO, 'to@example.com');
		$this->insertRecipient($matching, Recipient::TYPE_CC, 'cc@example.com');
		$this->insertRecipient($matching, Recipient::TYPE_BCC, 'bcc@example.com');
		$this->insertRecipient($onlyTo, Recipient::TYPE_TO, 'to@example.com');

		$searchQuery = new SearchQuery();
		$searchQuery->addTo('to@example.com');
		$searchQuery->addCc('cc@example.com');
		$searchQuery->addBcc('bcc@example.com');

		$result = $this->mapper->findIdsGloballyByQuery($user, $searchQuery, null);

		self::assertEquals([$matching], $result);
	}

	public function testResetInReplyTo() : void {
		$account = $this->createMock(Account::class);
		$account->method('getId')->willReturn(13);
		array_map(function ($i) {
			$qb = $this->db->getQueryBuilder();
			$insert = $qb->insert($this->mapper->getTableName())
				->values([
					'uid' => $qb->createNamedParameter($i, IQueryBuilder::PARAM_INT),
					'message_id' => $qb->createNamedParameter('<abc' . $i . '@123.com>'),
					'mailbox_id' => $qb->createNamedParameter(1, IQueryBuilder::PARAM_INT),
					'subject' => $qb->createNamedParameter('TEST'),
					'sent_at' => $qb->createNamedParameter($this->time->getTime(), IQueryBuilder::PARAM_INT),
					'in_reply_to' => $qb->createNamedParameter('<>')
				]);
			$insert->executeStatement();
		}, range(1, 10));

		array_map(function ($i) {
			$qb = $this->db->getQueryBuilder();
			$insert = $qb->insert($this->mapper->getTableName())
				->values([
					'uid' => $qb->createNamedParameter($i, IQueryBuilder::PARAM_INT),
					'message_id' => $qb->createNamedParameter('<abc' . $i . '@123.com>'),
					'mailbox_id' => $qb->createNamedParameter(1, IQueryBuilder::PARAM_INT),
					'subject' => $qb->createNamedParameter('TEST'),
					'sent_at' => $qb->createNamedParameter(time(), IQueryBuilder::PARAM_INT),
					'in_reply_to' => $qb->createNamedParameter('<abc@dgf.com>')
				]);
			$insert->executeStatement();
		}, range(11, 20));

		$result = $this->mapper->resetInReplyTo();

		$this->assertEquals(10, $result);

		$qb2 = $this->db->getQueryBuilder();
		$select = $qb2->select('*')
			->from($this->mapper->getTableName())
			->where(
				$qb2->expr()->like('in_reply_to', $qb2->createNamedParameter('<>', IQueryBuilder::PARAM_STR), IQueryBuilder::PARAM_STR)
			);

		$result = $select->executeQuery();
		$rows = $result->fetchAll();

		$this->assertEmpty($rows);
	}

	public function testGetUnanalyzedReturnsTheNextPageOfTheMailboxAfterTheCursor(): void {
		$this->insertMessage(1, 7);
		$this->insertMessage(2, 7);
		$this->insertMessage(3, 7);
		$this->insertMessage(4, 7);
		$this->insertMessage(2, 8);

		$page = $this->mapper->getUnanalyzed($this->timestamp - 1, 7, 1, 2);

		$this->assertSame([[7, 2], [7, 3]], array_map(static fn (Message $message): array => [$message->getMailboxId(), $message->getUid()], $page));
	}

	public function testResetPreviewDataFlag(): void {
		$uid = time();
		$qb = $this->db->getQueryBuilder();
		$insert = $qb->insert($this->mapper->getTableName())
			->values([
				'uid' => $qb->createNamedParameter($uid, IQueryBuilder::PARAM_INT),
				'message_id' => $qb->createNamedParameter('<abc@123.com>'),
				'mailbox_id' => $qb->createNamedParameter(1, IQueryBuilder::PARAM_INT),
				'subject' => $qb->createNamedParameter('TEST'),
				'sent_at' => $qb->createNamedParameter(time(), IQueryBuilder::PARAM_INT),
			]);
		$insert->executeStatement();

		$this->mapper->resetPreviewDataFlag();

		$qb2 = $this->db->getQueryBuilder();
		$result = $qb2->select($qb2->func()->count('*'))
			->from($this->mapper->getTableName())
			->where(
				$qb2->expr()->eq('uid', $qb2->createNamedParameter($uid, IQueryBuilder::PARAM_INT), IQueryBuilder::PARAM_INT),
				$qb2->expr()->eq('structure_analyzed', $qb2->createNamedParameter(true, IQueryBuilder::PARAM_BOOL), IQueryBuilder::PARAM_BOOL)
			)
			->executeQuery();
		$cnt = $result->fetchOne();
		$result->closeCursor();
		self::assertEquals(0, $cnt);
	}

	/**
	 * Verify we still find the one message of the mailbox if the passed IDs do not exist
	 */
	public function testFindNewIdsCoalescence(): void {
		$uid = time();
		$mailbox = new Mailbox();
		$mailbox->setId(1);
		$qb = $this->db->getQueryBuilder();
		$insert = $qb->insert($this->mapper->getTableName())
			->values([
				'uid' => $qb->createNamedParameter($uid, IQueryBuilder::PARAM_INT),
				'message_id' => $qb->createNamedParameter('<abc@123.com>'),
				'mailbox_id' => $qb->createNamedParameter(1, IQueryBuilder::PARAM_INT),
				'subject' => $qb->createNamedParameter('TEST'),
				'sent_at' => $qb->createNamedParameter(time(), IQueryBuilder::PARAM_INT),
			]);
		$insert->executeStatement();
		$id = $insert->getLastInsertId();

		$foundNewest = $this->mapper->findNewIds($mailbox, [$id + 1], null, IMailSearch::ORDER_NEWEST_FIRST, true);
		$foundOldest = $this->mapper->findNewIds($mailbox, [$id + 1], null, IMailSearch::ORDER_OLDEST_FIRST, true);

		self::assertCount(1, $foundNewest);
		self::assertCount(1, $foundOldest);
	}

	/**
	 * A spoofed Date header before the Unix epoch yields a negative sent_at;
	 * newest first must still find it when the passed IDs do not exist
	 */
	public function testFindNewIdsCoalescenceWithNegativeSentAt(): void {
		$mailbox = new Mailbox();
		$mailbox->setId(1);
		$qb = $this->db->getQueryBuilder();
		$insert = $qb->insert($this->mapper->getTableName())
			->values([
				'uid' => $qb->createNamedParameter(time(), IQueryBuilder::PARAM_INT),
				'message_id' => $qb->createNamedParameter('<abc@123.com>'),
				'mailbox_id' => $qb->createNamedParameter(1, IQueryBuilder::PARAM_INT),
				'subject' => $qb->createNamedParameter('TEST'),
				'sent_at' => $qb->createNamedParameter(-100, IQueryBuilder::PARAM_INT),
			]);
		$insert->executeStatement();
		$id = $insert->getLastInsertId();

		$foundNewest = $this->mapper->findNewIds($mailbox, [$id + 1], null, IMailSearch::ORDER_NEWEST_FIRST, true);

		self::assertCount(1, $foundNewest);
	}

	public function testFindNewIdsWithoutKnownIds(): void {
		$mailbox = new Mailbox();
		$mailbox->setId(1);
		$this->insertMessage(1, 1);

		$newIds = $this->mapper->findNewIds($mailbox, [], null, IMailSearch::ORDER_NEWEST_FIRST, true);

		self::assertSame([], $newIds);
	}

	public function testFindNewIdsAcrossSeveralChunks(): void {
		$mailbox = new Mailbox();
		$mailbox->setId(1);
		$ids = [];
		foreach (range(0, 1501) as $position) {
			$ids[$position] = $this->insertThreadMessage(1, 'thread-' . $position, $position, true);
		}
		$knownIds = $ids;
		unset($knownIds[0], $knownIds[750], $knownIds[1200], $knownIds[1501]);

		$newestFirst = $this->mapper->findNewIds($mailbox, $knownIds, null, IMailSearch::ORDER_NEWEST_FIRST, true);
		$oldestFirst = $this->mapper->findNewIds($mailbox, $knownIds, null, IMailSearch::ORDER_OLDEST_FIRST, true);

		self::assertSame([$ids[1501], $ids[1200], $ids[750]], $newestFirst);
		self::assertSame([$ids[0], $ids[750], $ids[1200]], $oldestFirst);
	}

	public function testFindNewIdsReturnsEveryNewMessageOfAThreadOnlyWhenNotThreaded(): void {
		$mailbox = new Mailbox();
		$mailbox->setId(1);
		[$first, $firstReply, $secondReply] = $this->insertThreads(1, ['thread' => [true, true, true]])['thread'];

		$singletonNewestFirst = $this->mapper->findNewIds($mailbox, [$first], null, IMailSearch::ORDER_NEWEST_FIRST, false);
		$singletonOldestFirst = $this->mapper->findNewIds($mailbox, [$secondReply], null, IMailSearch::ORDER_OLDEST_FIRST, false);
		$threaded = $this->mapper->findNewIds($mailbox, [$first], null, IMailSearch::ORDER_NEWEST_FIRST, true);

		self::assertSame([$secondReply, $firstReply], $singletonNewestFirst);
		self::assertSame([$first, $firstReply], $singletonOldestFirst);
		self::assertSame([$secondReply], $threaded);
	}

	public function testFindIdsByQuery(): void {
		$mailbox = new Mailbox();
		$mailbox->setId(1);
		$searchQuery = new SearchQuery();
		$sortOrder = 'DESC';
		$qb = $this->db->getQueryBuilder();

		$values = [
			[
				'id' => 1,
				'uid' => $qb->createNamedParameter(267, IQueryBuilder::PARAM_INT),
				'message_id' => $qb->createNamedParameter('<abc@123.com>'),
				'mailbox_id' => $qb->createNamedParameter(1, IQueryBuilder::PARAM_INT),
				'subject' => $qb->createNamedParameter('TEST 1'),
				'sent_at' => $qb->createNamedParameter(1641216000, IQueryBuilder::PARAM_INT),
			],
			[
				'id' => 2,
				'uid' => $qb->createNamedParameter(268, IQueryBuilder::PARAM_INT),
				'message_id' => $qb->createNamedParameter('<def@456.com>'),
				'mailbox_id' => $qb->createNamedParameter(1, IQueryBuilder::PARAM_INT),
				'subject' => $qb->createNamedParameter('TEST 2'),
				'sent_at' => $qb->createNamedParameter(1641216001, IQueryBuilder::PARAM_INT),
			],
			[
				'id' => 3,
				'uid' => $qb->createNamedParameter(269, IQueryBuilder::PARAM_INT),
				'message_id' => $qb->createNamedParameter('<ghi@789.com>'),
				'mailbox_id' => $qb->createNamedParameter(1, IQueryBuilder::PARAM_INT),
				'subject' => $qb->createNamedParameter('TEST 3'),
				'sent_at' => $qb->createNamedParameter(1641216003, IQueryBuilder::PARAM_INT),
			],
		];

		foreach ($values as $value) {
			$insert = $qb->insert($this->mapper->getTableName())->values($value);
			$insert->executeStatement();
		}

		$result = $this->mapper->findIdsByQuery($mailbox, $searchQuery, $sortOrder, 3, null);

		self::assertEquals([3,2,1], $result);
	}

	public function testFindIdsByQueryRestrictedToIds(): void {
		$mailbox = new Mailbox();
		$mailbox->setId(1);
		$qb = $this->db->getQueryBuilder();

		$values = [
			[
				'id' => 1,
				'uid' => $qb->createNamedParameter(267, IQueryBuilder::PARAM_INT),
				'message_id' => $qb->createNamedParameter('<abc@123.com>'),
				'mailbox_id' => $qb->createNamedParameter(1, IQueryBuilder::PARAM_INT),
				'subject' => $qb->createNamedParameter('needle'),
				'sent_at' => $qb->createNamedParameter(1641216000, IQueryBuilder::PARAM_INT),
			],
			[
				'id' => 2,
				'uid' => $qb->createNamedParameter(268, IQueryBuilder::PARAM_INT),
				'message_id' => $qb->createNamedParameter('<def@456.com>'),
				'mailbox_id' => $qb->createNamedParameter(1, IQueryBuilder::PARAM_INT),
				'subject' => $qb->createNamedParameter('needle'),
				'sent_at' => $qb->createNamedParameter(1641216001, IQueryBuilder::PARAM_INT),
			],
			[
				'id' => 3,
				'uid' => $qb->createNamedParameter(269, IQueryBuilder::PARAM_INT),
				'message_id' => $qb->createNamedParameter('<ghi@789.com>'),
				'mailbox_id' => $qb->createNamedParameter(1, IQueryBuilder::PARAM_INT),
				'subject' => $qb->createNamedParameter('unrelated'),
				'sent_at' => $qb->createNamedParameter(1641216003, IQueryBuilder::PARAM_INT),
			],
		];

		foreach ($values as $value) {
			$qb->insert($this->mapper->getTableName())->values($value)->executeStatement();
		}

		$searchQuery = new SearchQuery();
		$searchQuery->setMatch('anyof');
		$searchQuery->addSubject('needle');

		$result = $this->mapper->findIdsByQuery($mailbox, $searchQuery, 'DESC', null, null, [2, 3]);

		self::assertEquals([2], $result);
	}

	public function testFindIdsByQueryRestrictedToNoIds(): void {
		$mailbox = new Mailbox();
		$mailbox->setId(1);
		$this->insertMessage(267, 1);

		$searchQuery = new SearchQuery();
		$searchQuery->setMatch('anyof');
		$searchQuery->addSubject('TEST');

		$result = $this->mapper->findIdsByQuery($mailbox, $searchQuery, 'DESC', null, null, []);

		self::assertEquals([], $result);
	}

	public function testFindIdsByQueryAcrossSeveralChunksReturnsOnePage(): void {
		$mailbox = new Mailbox();
		$mailbox->setId(1);
		$uids = range(1, 1500);
		$ids = array_map(fn (int $uid) => $this->insertThreadMessage(1, 'thread-' . $uid, $uid, true), $uids);
		$withSubject = new SearchQuery();
		$withSubject->addSubject('TEST');

		$newestFirst = $this->mapper->findIdsByQuery($mailbox, new SearchQuery(), IMailSearch::ORDER_NEWEST_FIRST, 20, $uids);
		$oldestFirst = $this->mapper->findIdsByQuery($mailbox, new SearchQuery(), IMailSearch::ORDER_OLDEST_FIRST, 20, $uids);
		$newestFirstWithSubject = $this->mapper->findIdsByQuery($mailbox, $withSubject, IMailSearch::ORDER_NEWEST_FIRST, 20, $uids);
		$byIds = $this->mapper->findIdsByQuery($mailbox, new SearchQuery(), IMailSearch::ORDER_NEWEST_FIRST, null, null, $ids);

		$newestPage = array_reverse(array_slice($ids, -20));
		self::assertSame($newestPage, $newestFirst);
		self::assertSame(array_slice($ids, 0, 20), $oldestFirst);
		self::assertSame($newestPage, $newestFirstWithSubject);
		self::assertSame(array_reverse($ids), $byIds);
	}

	public function testDeleteByUid(): void {
		$mailbox = new Mailbox();
		$mailbox->setId(1);
		array_map(function ($i) {
			$this->insertMessage($i, 1);
		}, range(1, 10));

		$this->mapper->deleteByUid($mailbox, 1, 5);

		$messages = $this->mapper->findByUids($mailbox, range(1, 10));
		self::assertCount(8, $messages);
	}

	public function testUpdateBulkWritesTheChangedFlags(): void {
		$mailbox = new Mailbox();
		$mailbox->setId(1);
		$this->insertThreadMessage(1, 'thread', 1, false);
		$this->insertThreadMessage(1, 'thread', 2, true);
		[$unread] = $this->mapper->findByUids($mailbox, [1]);
		[$read] = $this->mapper->findByUids($mailbox, [2]);
		$unread->setFlagSeen(true);
		$read->setFlagSeen(false);
		$account = $this->createMock(Account::class);

		$this->mapper->updateBulk($account, false, $unread, $read);

		[$nowRead] = $this->mapper->findByUids($mailbox, [1]);
		[$nowUnread] = $this->mapper->findByUids($mailbox, [2]);
		self::assertTrue($nowRead->getFlagSeen());
		self::assertFalse($nowUnread->getFlagSeen());
	}

	public function testUpdateBulkLogsTheMessageIdsWhoseTagsChange(): void {
		$mailbox = new Mailbox();
		$mailbox->setId(1);
		$this->insertMessage(1, 1, '<tagged@example.com>');
		$this->insertMessage(2, 1, '<unchanged@example.com>');
		$this->insertMessage(3, 1, '<untagged@example.com>');
		$this->insertMessage(4, 1, '<removed@example.com>');
		$tag = new Tag();
		$tag->setImapLabel('$label1');
		$this->tagMapper->method('getAllTagsForMessages')
			->willReturn(['<unchanged@example.com>' => [$tag], '<removed@example.com>' => [$tag]]);
		[$tagged] = $this->mapper->findByUids($mailbox, [1]);
		[$unchanged] = $this->mapper->findByUids($mailbox, [2]);
		[$untagged] = $this->mapper->findByUids($mailbox, [3]);
		[$removed] = $this->mapper->findByUids($mailbox, [4]);
		$tagged->setTags([$tag]);
		$unchanged->setTags([$tag]);
		$untagged->setTags([]);
		$removed->setTags([]);
		$account = $this->createMock(Account::class);
		$account->method('getUserId')->willReturn('user');

		$this->mapper->updateBulk($account, true, $tagged, $unchanged, $untagged, $removed);

		$changed = $this->messageTagChangeMapper->findMessageIdsChangedSince('user', $this->timestamp);
		sort($changed);
		self::assertSame(['<removed@example.com>', '<tagged@example.com>'], $changed);
	}

	public function testDeleteDuplicateUids(): void {
		$mailbox1 = new Mailbox();
		$mailbox1->setId(1);
		$mailbox2 = new Mailbox();
		$mailbox2->setId(2);
		$mailbox3 = new Mailbox();
		$mailbox3->setId(3);
		$this->insertMessage(100, 1);
		$this->insertMessage(101, 1);
		$this->insertMessage(101, 1);
		$this->insertMessage(102, 1);
		$this->insertMessage(102, 1);
		$this->insertMessage(102, 1);
		$this->insertMessage(103, 2);
		$this->insertMessage(104, 2);
		$this->insertMessage(104, 2);
		$this->insertMessage(105, 3);

		$this->mapper->deleteDuplicateUids();

		self::assertCount(1, $this->mapper->findByUids($mailbox1, [100]));
		self::assertCount(1, $this->mapper->findByUids($mailbox1, [101]));
		self::assertCount(1, $this->mapper->findByUids($mailbox1, [102]));
		self::assertCount(1, $this->mapper->findByUids($mailbox2, [103]));
		self::assertCount(1, $this->mapper->findByUids($mailbox2, [104]));
		self::assertCount(1, $this->mapper->findByUids($mailbox3, [105]));
	}

	public function testFindIdsAfter() : void {
		$mailbox = new Mailbox();
		$mailbox->setId(4);
		$this->timestamp = 1234567890;
		array_map(function ($i) use ($mailbox) {
			$this->insertMessageWithId($i, $mailbox->getId());
		}, range(1, 5));
		$this->timestamp = 1234567891 + 100;
		array_map(function ($i) use ($mailbox) {
			$this->insertMessageWithId($i, $mailbox->getId());
		}, range(6, 10));

		$mails = $this->mapper->findIdsAfter($mailbox, 2, 0, 5);
		$this->assertEquals([3,4,5,6,7], $mails);

		$mails = $this->mapper->findIdsAfter($mailbox, 2, 1234567890, 5);
		$this->assertEquals([6,7,8,9,10], $mails);

		$mails = $this->mapper->findIdsAfter($mailbox, 2, 1234567890 + 200, 5);
		$this->assertEquals([], $mails);
	}

	public function testFindByRemoteIdsAcrossSeveralChunks(): void {
		$mailbox = new Mailbox();
		$mailbox->setId(1);
		$rids = array_map(static fn (int $i) => 'rid-' . $i, range(1, 2500));
		foreach ($rids as $i => $rid) {
			$this->insertMessageWithRemoteId($i + 1, 1, $rid);
		}
		$this->insertMessageWithRemoteId(1, 2, 'rid-1');

		$messages = $this->mapper->findByRemoteIds($mailbox, $rids);

		self::assertCount(2500, $messages);
		$found = array_map(static fn ($message) => $message->getRemoteId(), $messages);
		sort($found);
		sort($rids);
		self::assertEquals($rids, $found);
		foreach ($messages as $message) {
			self::assertEquals(1, $message->getMailboxId());
		}
	}

	public function testDeleteOrphansKeepsRecipientsWhoseIdMatchesAnOrphanedMessage(): void {
		$mailbox = $this->insertMailboxOfUser('user');
		$messageId = $this->insertMessage(1, $mailbox->getId());
		$deletedMailboxId = $this->insertDeletedMailboxId();
		$firstOrphanId = $this->insertMessage(2, $deletedMailboxId);
		$secondOrphanId = $this->insertMessage(3, $deletedMailboxId);
		$this->insertRecipient($messageId, Recipient::TYPE_FROM, 'alice@example.com', id: $firstOrphanId);
		$this->insertDraftWithRecipient($mailbox->getAccountId(), $secondOrphanId);

		$this->mapper->deleteOrphans();

		$this->assertSame([$firstOrphanId, $secondOrphanId], $this->findIds('mail_recipients'));
		$this->assertSame([$messageId], $this->findIds($this->mapper->getTableName()));
	}

	public function testDeleteOrphansDeletesRecipientsOfMissingAndOrphanedMessages(): void {
		$mailbox = $this->insertMailboxOfUser('user');
		$messageId = $this->insertMessage(1, $mailbox->getId());
		$orphanId = $this->insertMessage(2, $this->insertDeletedMailboxId());
		$missingMessageId = $this->insertMessage(3, $mailbox->getId());
		$this->mapper->deleteByUid($mailbox, 3);
		$recipientId = $this->insertRecipient($messageId, Recipient::TYPE_FROM, 'alice@example.com');
		$this->insertRecipient($orphanId, Recipient::TYPE_FROM, 'bob@example.com');
		$this->insertRecipient($missingMessageId, Recipient::TYPE_FROM, 'carol@example.com');

		$this->mapper->deleteOrphans();

		$this->assertSame([$recipientId], $this->findIds('mail_recipients'));
	}

	public function testFindHighestId(): void {
		$mailbox = new Mailbox();
		$mailbox->setId(1);
		$emptyMailbox = new Mailbox();
		$emptyMailbox->setId(3);
		$this->insertMessage(1, 1);
		$highest = $this->insertMessage(2, 1);
		$this->insertMessage(3, 2);

		$this->assertSame($highest, $this->mapper->findHighestId($mailbox));
		$this->assertNull($this->mapper->findHighestId($emptyMailbox));
	}

	public function testMarkReadUpToId(): void {
		$mailbox = new Mailbox();
		$mailbox->setId(1);
		$otherMailbox = new Mailbox();
		$otherMailbox->setId(2);
		$first = $this->insertMessage(1, 1);
		$second = $this->insertMessage(2, 1);
		$other = $this->insertMessage(3, 2);
		$synced = $this->insertMessage(4, 1);

		$this->mapper->markReadUpToId($mailbox, $second);

		$messages = [];
		foreach ($this->mapper->findByMailboxAndIds($mailbox, 'user1', [$first, $second, $synced]) as $message) {
			$messages[$message->getId()] = $message;
		}
		$otherMessage = $this->mapper->findByMailboxAndIds($otherMailbox, 'user1', [$other])[0];
		$this->assertTrue($messages[$first]->getFlagSeen());
		$this->assertTrue($messages[$second]->getFlagSeen());
		$this->assertSame($this->timestamp, $messages[$first]->getUpdatedAt());
		$this->assertFalse($messages[$synced]->getFlagSeen());
		$this->assertFalse($otherMessage->getFlagSeen());
	}

	public function testFindByMailboxAndIdsWithRelatedData(): void {
		$mailbox = new Mailbox();
		$mailbox->setId(1);
		$id = $this->insertMessage(1, 1);
		$this->insertRecipient($id, Recipient::TYPE_FROM, 'alice@example.com');

		$messages = $this->mapper->findByMailboxAndIds($mailbox, 'user1', [$id], true);

		$this->assertCount(1, $messages);
		$this->assertSame('alice@example.com', $messages[0]->getFrom()->first()?->getEmail());
	}

	public function testFindByMailboxAndIdsWithoutRelatedData(): void {
		$mailbox = new Mailbox();
		$mailbox->setId(1);
		$id = $this->insertMessage(1, 1);
		$this->insertRecipient($id, Recipient::TYPE_FROM, 'alice@example.com');

		$messages = $this->mapper->findByMailboxAndIds($mailbox, 'user1', [$id]);

		$this->assertCount(1, $messages);
		$this->assertSame($id, $messages[0]->getId());
		$this->assertNull($messages[0]->getFrom()->first());
	}

	private function insertDeletedMailboxId(): int {
		$mailbox = $this->insertMailboxOfUser('removed');
		(new MailboxMapper($this->db, $this->time))->delete($mailbox);
		return $mailbox->getId();
	}

	private function insertDraftWithRecipient(int $accountId, int $recipientId): void {
		$message = new LocalMessage();
		$message->setType(LocalMessage::TYPE_DRAFT);
		$message->setAccountId($accountId);
		$message->setSubject('subject');
		$message->setBodyHtml('message');
		$message->setHtml(true);
		$recipient = new Recipient();
		$recipient->setId($recipientId);
		$recipient->setType(Recipient::TYPE_TO);
		$recipient->setEmail('draft@example.com');
		$recipient->setLabel('');
		(new LocalMessageMapper($this->db, $this->createMock(LocalAttachmentMapper::class), new RecipientMapper($this->db)))
			->saveWithRecipients($message, [$recipient], [], []);
	}

	/**
	 * @return int[]
	 */
	private function findIds(string $table): array {
		$result = $this->db->getQueryBuilder()
			->select('id')
			->from($table)
			->orderBy('id')
			->executeQuery();
		$ids = array_map('intval', $result->fetchAll(\PDO::FETCH_COLUMN));
		$result->closeCursor();
		return $ids;
	}
}
