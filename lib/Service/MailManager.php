<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2017 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Mail\Service;

use OCA\Mail\Account;
use OCA\Mail\Attachment;
use OCA\Mail\Db\Mailbox;
use OCA\Mail\Db\MailboxMapper;
use OCA\Mail\Db\Message;
use OCA\Mail\Db\MessageMapper as DbMessageMapper;
use OCA\Mail\Db\MessageTagsMapper;
use OCA\Mail\Db\Tag;
use OCA\Mail\Db\TagMapper;
use OCA\Mail\Db\ThreadMapper;
use OCA\Mail\Events\BeforeMessageDeletedEvent;
use OCA\Mail\Events\MessageDeletedEvent;
use OCA\Mail\Events\MessageFlaggedEvent;
use OCA\Mail\Exception\ClientException;
use OCA\Mail\Exception\ImapFlagEncodingException;
use OCA\Mail\Exception\ServiceException;
use OCA\Mail\Exception\SmimeDecryptException;
use OCA\Mail\Exception\TrashMailboxNotSetException;
use OCA\Mail\IMAP\ImapFlag;
use OCA\Mail\Model\IMAPMessage;
use OCA\Mail\Protocol\ProtocolFactory;
use OCA\Mail\Service\Search\SearchQuery;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\EventDispatcher\IEventDispatcher;
use Psr\Log\LoggerInterface;
use function array_chunk;
use function array_map;
use function array_values;

class MailManager {
	public const BULK_OPERATION_CHUNK_SIZE = 1000;

	public function __construct(
		private readonly MailboxMapper $mailboxMapper,
		private readonly DbMessageMapper $dbMessageMapper,
		private readonly IEventDispatcher $eventDispatcher,
		private readonly LoggerInterface $logger,
		private readonly TagMapper $tagMapper,
		private readonly MessageTagsMapper $messageTagsMapper,
		private readonly ProtocolFactory $protocolFactory,
		private readonly ImapFlag $imapFlag,
		private readonly ThreadMapper $threadMapper,
	) {
	}

	//** ============================ Mailbox Operations ============================ */

	/**
	 * @throws ClientException
	 */
	public function getMailbox(string $uid, int $id): Mailbox {
		try {
			return $this->mailboxMapper->findByUid($id, $uid);
		} catch (DoesNotExistException $e) {
			throw new ClientException("Mailbox $id does not exist", 0, $e);
		}
	}

	/**
	 * @param Account $account
	 * @param bool $forceSync
	 *
	 * @return Mailbox[]
	 * @throws ServiceException
	 */
	public function getMailboxes(Account $account, bool $forceSync = false): array {
		$this->protocolFactory
			->mailboxConnector($account)
			->syncAll($account, $forceSync);

		return $this->mailboxMapper->findAll($account);
	}

	/**
	 * @throws ServiceException
	 * @throws DoesNotExistException the mailbox could not be re-read after being created on the remote (IMAP-backed accounts only)
	 */
	public function createMailbox(Account $account, string $name, array $specialUse = []): Mailbox {
		return $this->protocolFactory
			->mailboxConnector($account)
			->create($account, $name, $specialUse);
	}

	/**
	 * @throws ServiceException
	 */
	public function renameMailbox(Account $account, Mailbox $mailbox, string $name): Mailbox {
		return $this->protocolFactory
			->mailboxConnector($account)
			->rename($account, $mailbox, $name);
	}

	/**
	 * @throws ServiceException
	 */
	public function deleteMailbox(Account $account, Mailbox $mailbox): void {
		$this->protocolFactory
			->mailboxConnector($account)
			->delete($account, $mailbox);
	}

	/**
	 * @throws ServiceException
	 * @throws DoesNotExistException the mailbox could not be re-read after being updated on the remote (IMAP-backed accounts only)
	 */
	public function updateSubscription(Account $account, Mailbox $mailbox, bool $subscribed): Mailbox {
		return $this->protocolFactory
			->mailboxConnector($account)
			->subscribe($account, $mailbox, $subscribed);
	}

	/**
	 * @throws ClientException
	 * @throws ServiceException
	 */
	public function clearMailbox(Account $account, Mailbox $mailbox): void {
		$ids = $this->dbMessageMapper->findAllIds($mailbox);
		foreach (array_chunk($ids, self::BULK_OPERATION_CHUNK_SIZE) as $chunk) {
			// deleteMessages already moves to trash, or expunges if the mailbox is the trash
			$messages = $this->dbMessageMapper->findByMailboxAndIds($mailbox, $account->getUserId(), $chunk);
			$this->deleteMessages($account, $mailbox, ...$messages);
		}
	}

	//** ============================ Message Operations ============================ */

	/**
	 * @throws DoesNotExistException
	 */
	public function getMessage(string $uid, int $id): Message {
		return $this->dbMessageMapper->findByUserId($uid, $id);
	}

	/**
	 * @throws ClientException
	 * @throws ServiceException
	 * @throws SmimeDecryptException
	 */
	public function getImapMessage(Account $account, Mailbox $mailbox, Message $message, bool $loadBody = false): IMAPMessage {
		$messages = $this->protocolFactory
			->messageConnector($account)
			->fetchMessages($account, $mailbox, $loadBody, $message);

		if ($messages === []) {
			throw new ClientException('Message not found on remote server');
		}
		return reset($messages);
	}

	/**
	 * @param Account $account
	 * @param Mailbox $mailbox
	 * @param bool $loadBody
	 * @param Message ...$messages
	 * @return IMAPMessage[]
	 * @throws ServiceException
	 * @throws SmimeDecryptException
	 */
	public function getImapMessages(Account $account, Mailbox $mailbox, bool $loadBody = false, Message ...$messages): array {
		return $this->protocolFactory
			->messageConnector($account)
			->fetchMessages($account, $mailbox, $loadBody, ...$messages);
	}

	/**
	 * @param Account $account
	 * @param Mailbox $mailbox
	 * @param Message $message
	 *
	 * @return string|null
	 *
	 * @throws ClientException
	 * @throws ServiceException
	 */
	public function getSource(Account $account, Mailbox $mailbox, Message $message, bool $decrypt = false): ?string {
		$raw = $this->protocolFactory
			->messageConnector($account)
			->fetchMessageRaw($account, $mailbox, $message, $decrypt);
		if ($raw === null) {
			throw new ClientException('Message not found on remote server');
		}
		return $raw;
	}

	public function getMessageIdForUid(Mailbox $mailbox, $uid): ?int {
		return $this->dbMessageMapper->getIdForUid($mailbox, $uid);
	}

	/**
	 * @return Message[]
	 */
	public function getByMessageId(Account $account, string $messageId): array {
		return $this->dbMessageMapper->findByMessageId($account, $messageId);
	}

	/**
	 * @return int[]
	 * @throws ServiceException
	 */
	public function findMessages(Account $account, Mailbox $mailbox, SearchQuery $searchQuery): array {
		return $this->protocolFactory
			->messageConnector($account)
			->findMessages($account, $mailbox, $searchQuery);
	}

	/**
	 * @param Account $sourceAccount
	 * @param Mailbox $sourceMailbox
	 * @param Message $message
	 * @param Account $destinationAccount
	 * @param Mailbox $destinationMailbox
	 *
	 * @return ?int the new UID (or null if couldn't be determined)
	 * @throws ServiceException
	 */
	public function moveMessage(Account $sourceAccount, Mailbox $sourceMailbox, Message $message, Account $destinationAccount, Mailbox $destinationMailbox): ?int {
		if ($sourceAccount->getId() !== $destinationAccount->getId()) {
			throw new ServiceException('It is not possible to move across accounts yet');
		}

		$mutatedUids = $this->moveMessages($sourceAccount, $destinationMailbox, $sourceMailbox, $message);

		return $mutatedUids[0] ?? null;
	}

	/**
	 * @throws ServiceException
	 */
	public function moveMessages(Account $account, Mailbox $targetMailbox, Mailbox $sourceMailbox, Message ...$messages): array {
		if ($messages === []) {
			return [];
		}
		$sourceUids = [];
		foreach ($messages as $message) {
			$sourceUids[spl_object_id($message)] = $message->getUid();
		}

		// update remote store
		$mutatedMessages = $this->protocolFactory
			->messageConnector($account)
			->moveMessages($account, $targetMailbox, $sourceMailbox, ...$messages);

		// update local store
		$mutatedUids = [];
		foreach ($mutatedMessages as $mutatedMessage) {
			$this->dbMessageMapper->update($mutatedMessage);
			$mutatedUids[] = $mutatedMessage->getUid();

			$this->eventDispatcher->dispatchTyped(new MessageDeletedEvent(
				$account,
				$sourceMailbox,
				$sourceUids[spl_object_id($mutatedMessage)],
			));
		}

		return $mutatedUids;
	}

	/**
	 * @param Account $sourceAccount
	 * @param Mailbox $sourceMailbox
	 * @param Message $message
	 * @param Account $destinationAccount
	 * @param Mailbox $destinationMailbox
	 *
	 * @return ?int the new UID (or null if couldn't be determined)
	 * @throws ServiceException
	 */
	public function copyMessage(Account $sourceAccount, Mailbox $sourceMailbox, Message $message, Account $destinationAccount, Mailbox $destinationMailbox): ?int {
		if ($sourceAccount->getId() !== $destinationAccount->getId()) {
			throw new ServiceException('It is not possible to copy across accounts yet');
		}

		$copiedUids = $this->copyMessages($sourceAccount, $destinationMailbox, $sourceMailbox, $message);

		return $copiedUids[0] ?? null;
	}

	/**
	 * @param Account $account
	 * @param Mailbox $targetMailbox
	 * @param Mailbox $sourceMailbox
	 * @param Message ...$messages
	 *
	 * @return int[]
	 *
	 * @throws ServiceException
	 */
	public function copyMessages(Account $account, Mailbox $targetMailbox, Mailbox $sourceMailbox, Message ...$messages): array {
		if ($messages === []) {
			return [];
		}

		// update remote store
		$copiedMessages = $this->protocolFactory
			->messageConnector($account)
			->copyMessages($account, $targetMailbox, $sourceMailbox, ...$messages);

		$copiedUids = [];
		foreach ($copiedMessages as $copiedMessage) {
			$copiedUids[] = $copiedMessage->getUid();
		}

		return $copiedUids;
	}

	/**
	 * @throws ClientException
	 * @throws ServiceException
	 * @todo evaluate if we should sync mailboxes first
	 */
	public function deleteMessage(Account $account, Mailbox $mailbox, Message $message): void {
		$this->deleteMessages($account, $mailbox, $message);
	}

	/**
	 * @throws ClientException
	 * @throws ServiceException
	 */
	public function deleteMessages(Account $account, Mailbox $sourceMailbox, Message ...$messages): void {
		if ($messages === []) {
			return;
		}
		try {
			$trashMailboxId = $account->getMailAccount()->getTrashMailboxId();
			if ($trashMailboxId === null) {
				throw new TrashMailboxNotSetException();
			}
			$trashMailbox = $this->mailboxMapper->findById($trashMailboxId);
		} catch (DoesNotExistException $e) {
			throw new ServiceException('No trash folder', 0, $e);
		}
		$operation = $sourceMailbox->getId() === $trashMailbox->getId() ? 'delete' : 'move';
		$mappedUids = [];

		// dispatch events and map objects to their original UIDs before mutation
		foreach ($messages as $message) {
			$this->eventDispatcher->dispatchTyped(new BeforeMessageDeletedEvent($account, $sourceMailbox, $message->getUid()));
			$this->logger->debug("$operation message", ['messageId' => $message->getUid(), 'mailboxId' => $message->getMailboxId()]);
			$mappedUids[spl_object_id($message)] = $message->getUid();
		}

		// update remote store
		$mutatedMessages = match ($operation) {
			'move' => $this->protocolFactory
				->messageConnector($account)
				->moveMessages($account, $trashMailbox, $sourceMailbox, ...$messages),
			'delete' => $this->protocolFactory
				->messageConnector($account)
				->deleteMessages($account, $sourceMailbox, ...$messages),
		};

		// update local store
		if ($operation === 'move') {
			foreach ($mutatedMessages as $mutatedMessage) {
				$this->dbMessageMapper->update($mutatedMessage);
			}
		}
		if ($operation === 'delete') {
			$mutatedUids = array_map(static fn (Message $message): int => $message->getUid(), $mutatedMessages);
			$this->dbMessageMapper->deleteByUid($sourceMailbox, ...$mutatedUids);
		}

		// dispatch events
		foreach ($mutatedMessages as $mutatedMessage) {
			$this->eventDispatcher->dispatchTyped(new MessageDeletedEvent($account, $sourceMailbox, $mappedUids[spl_object_id($mutatedMessage)]));
		}
	}

	/**
	 * @throws ServiceException
	 */
	public function flagMessages(Account $account, Mailbox $mailbox, string $flag, bool $value, Message ...$messages): void {
		if ($messages === []) {
			return;
		}
		// update remote store
		$mutatedMessages = $this->protocolFactory
			->messageConnector($account)
			->flagMessages($account, $mailbox, $flag, $value, ...$messages);

		// update local store
		$this->dbMessageMapper->updateBulk($account, false, ...$mutatedMessages);

		// dispatch events
		foreach ($mutatedMessages as $message) {
			$this->eventDispatcher->dispatchTyped(new MessageFlaggedEvent($account, $mailbox, $message, $flag, $value));
		}
	}

	/**
	 * @throws ServiceException
	 */
	public function tagMessages(Account $account, Mailbox $mailbox, Tag $tag, bool $value, Message ...$messages): void {
		if ($messages === []) {
			return;
		}
		$tags = $this->tagMapper->getAllTagsForMessages($messages, $account->getUserId());
		foreach ($messages as $message) {
			$messageId = $message->getMessageId();
			$message->setTags($messageId !== null ? ($tags[$messageId] ?? []) : []);
		}

		// update remote store
		$mutatedMessages = $this->protocolFactory
			->messageConnector($account)
			->tagMessages($account, $mailbox, $tag, $value, ...$messages);

		// update local store
		$this->dbMessageMapper->updateBulk($account, true, ...$mutatedMessages);
	}

	/**
	 * @throws ServiceException
	 */
	public function markFolderAsRead(Account $account, Mailbox $mailbox): void {
		// messages synced while the remote is updated may not be read on the remote
		$highestId = $this->dbMessageMapper->findHighestId($mailbox);

		$this->protocolFactory
			->messageConnector($account)
			->markFolderRead($account, $mailbox);

		if ($highestId !== null) {
			$this->dbMessageMapper->markReadUpToId($mailbox, $highestId);
		}
	}

	public function getThread(Account $account, string $threadRootId): array {
		return $this->dbMessageMapper->findThread($account, $threadRootId);
	}

	/**
	 * Finds all messages in the thread of the given thread root id
	 *
	 * @return list<array{mailbox: Mailbox, messages: Message[]}> messages grouped by source mailbox
	 * @throws DoesNotExistException
	 */
	public function fetchThread(Account $account, Mailbox $mailbox, string $threadRootId): array {
		$mailAccount = $account->getMailAccount();
		$messageInTrash = $mailbox->getId() === $mailAccount->getTrashMailboxId();
		$threadMessages = $this->threadMapper->findMessageUidsAndMailboxNamesByAccountAndThreadRoot(
			$mailAccount,
			$threadRootId,
			$messageInTrash,
		);

		// group message uids by mailbox
		$uids = [];
		foreach ($threadMessages as $threadMessage) {
			$uids[$threadMessage['mailboxName']][] = $threadMessage['messageUid'];
		}
		unset($threadMessages);

		// retrieve messages from local store
		$messagesByMailbox = [];
		foreach ($uids as $mailboxName => $messageUids) {
			$sourceMailbox = $this->mailboxMapper->find($account, $mailboxName);
			$messages = $this->dbMessageMapper->findByUids($sourceMailbox, $messageUids);
			if ($messages === []) {
				continue;
			}
			$messagesByMailbox[] = [
				'mailbox' => $sourceMailbox,
				'messages' => $messages,
			];
		}

		return $this->filterThreadCopies($account, $mailbox, $messagesByMailbox);
	}

	/**
	 * @throws DoesNotExistException
	 * @throws ServiceException
	 */
	public function moveThread(Account $srcAccount, Mailbox $srcMailbox, Account $dstAccount, Mailbox $dstMailbox, string $threadRootId): array {
		if ($srcAccount->getId() !== $dstAccount->getId()) {
			throw new ServiceException('It is not possible to move across accounts yet');
		}

		$messagesByMailbox = $this->fetchThread($srcAccount, $srcMailbox, $threadRootId);
		$mutatedUids = [];
		foreach ($messagesByMailbox as $group) {
			if ($group['mailbox']->getId() === $dstMailbox->getId()) {
				continue;
			}
			$mutatedUids[] = $this->moveMessages($srcAccount, $dstMailbox, $group['mailbox'], ...$group['messages']);
		}

		if ($mutatedUids === []) {
			return [];
		}

		return array_merge(...$mutatedUids);
	}

	/**
	 * @param Account $srcAccount
	 * @param Mailbox $srcMailbox
	 * @param Account $dstAccount
	 * @param Mailbox $dstMailbox
	 * @param string $threadRootId
	 *
	 * @return int[]
	 *
	 * @throws DoesNotExistException
	 * @throws ServiceException
	 */
	public function copyThread(Account $srcAccount, Mailbox $srcMailbox, Account $dstAccount, Mailbox $dstMailbox, string $threadRootId): array {
		if ($srcAccount->getId() !== $dstAccount->getId()) {
			throw new ServiceException('It is not possible to copy across accounts yet');
		}

		$messagesByMailbox = $this->fetchThread($srcAccount, $srcMailbox, $threadRootId);
		$copiedUids = [];
		foreach ($messagesByMailbox as $group) {
			if ($group['mailbox']->getId() === $dstMailbox->getId()) {
				continue;
			}
			$copiedUids[] = $this->copyMessages($srcAccount, $dstMailbox, $group['mailbox'], ...$group['messages']);
		}

		if ($copiedUids === []) {
			return [];
		}

		return array_merge(...$copiedUids);
	}

	/**
	 * @throws ClientException
	 * @throws DoesNotExistException
	 * @throws ServiceException
	 */
	public function deleteThread(Account $account, Mailbox $mailbox, string $threadRootId): void {
		if ($account->getMailAccount()->getTrashMailboxId() === null) {
			throw new TrashMailboxNotSetException();
		}

		$messagesByMailbox = $this->fetchThread($account, $mailbox, $threadRootId);
		foreach ($messagesByMailbox as $group) {
			$this->deleteMessages($account, $group['mailbox'], ...$group['messages']);
		}
	}

	/**
	 * @param Account $account
	 * @param Mailbox $mailbox
	 * @param Message $message
	 * @return Attachment[]
	 *
	 * @throws DoesNotExistException
	 * @throws ServiceException
	 */
	public function getMailAttachments(Account $account, Mailbox $mailbox, Message $message): array {
		return $this->protocolFactory
			->messageConnector($account)
			->fetchAttachments($account, $mailbox, $message);
	}

	/**
	 * @param Account $account
	 * @param Mailbox $mailbox
	 * @param Message $message
	 * @param string $attachmentId
	 * @return Attachment
	 *
	 * @throws DoesNotExistException
	 * @throws ServiceException
	 */
	public function getMailAttachment(Account $account, Mailbox $mailbox, Message $message, string $attachmentId): Attachment {
		return $this->protocolFactory
			->messageConnector($account)
			->fetchAttachment($account, $mailbox, $message, $attachmentId);
	}

	/**
	 * @param Account $account
	 *
	 * @return Quota|null
	 * @see https://tools.ietf.org/html/rfc2087
	 *
	 * @throws ServiceException
	 */
	public function getQuota(Account $account): ?Quota {
		return $this->protocolFactory
			->messageConnector($account)
			->getQuota($account);
	}

	/**
	 * Check IMAP server for support for PERMANENTFLAGS
	 *
	 * @param Account $account
	 * @param Mailbox $mailbox
	 * @return boolean
	 *
	 * @throws ServiceException
	 */
	public function isPermflagsEnabled(Account $account, Mailbox $mailbox): bool {
		return $this->protocolFactory
			->messageConnector($account)
			->isPermflagsEnabled($account, $mailbox);
	}

	/**
	 * @param string $imapLabel
	 * @param string $userId
	 * @return Tag
	 * @throws ClientException
	 */
	public function getTagByLabel(string $imapLabel, string $userId): Tag {
		try {
			return $this->tagMapper->getTagByImapLabel($imapLabel, $userId);
		} catch (DoesNotExistException $e) {
			throw new ClientException('Unknown Tag', 0, $e);
		}
	}

	/**
	 * @throws ClientException
	 */
	public function createTag(string $displayName, string $color, string $userId): Tag {
		try {
			$imapLabel = $this->imapFlag->create($displayName);
		} catch (ImapFlagEncodingException $e) {
			throw new ClientException('Error converting display name to UTF7-IMAP ', 0, $e);
		}

		try {
			try {
				return $this->tagMapper->getTagByImapLabel($imapLabel, $userId);
			} catch (DoesNotExistException $e) {
				throw new ClientException('Unknown Tag', 0, $e);
			}
		} catch (ClientException $e) {
			// it's valid that a tag does not exist.
		}

		$tag = new Tag();
		$tag->setUserId($userId);
		$tag->setDisplayName($displayName);
		$tag->setImapLabel($imapLabel);
		$tag->setColor($color);
		$tag->setIsDefaultTag(false);

		return $this->tagMapper->insert($tag);
	}

	/**
	 * @throws ClientException
	 */
	public function updateTag(int $id, string $displayName, string $color, string $userId): Tag {
		try {
			$tag = $this->tagMapper->getTagForUser($id, $userId);
		} catch (DoesNotExistException $e) {
			throw new ClientException('Tag not found', 0, $e);
		}

		$tag->setDisplayName($displayName);
		$tag->setColor($color);

		return $this->tagMapper->update($tag);
	}

	/**
	 * @param int $id tag id
	 * @param string $userId user id of the tag owner
	 * @param Account[] $accounts accounts to remove the tag from
	 *
	 * @throws ClientException
	 * @throws ServiceException
	 */
	public function deleteTag(int $id, string $userId, array $accounts): Tag {
		try {
			$tag = $this->tagMapper->getTagForUser($id, $userId);
		} catch (DoesNotExistException $e) {
			throw new ClientException('Tag not found', 0, $e);
		}

		// find all messages with this tag (independent of the account)
		$messageTags = $this->messageTagsMapper->getMessagesByTag($id);

		foreach ($accounts as $account) {
			try {
				$messages = array_merge(... array_map(fn ($messageTag) => $this->getByMessageId($account, $messageTag->getImapMessageId()), array_values($messageTags)));
			} catch (DoesNotExistException $e) {
				throw new ClientException('Messages not found', 0, $e);
			}
			if ($messages === []) {
				continue;
			}

			// the connector removes keywords per mailbox, so group the messages accordingly
			$messagesByMailbox = [];
			foreach ($messages as $message) {
				$messagesByMailbox[$message->getMailboxId()][] = $message;
			}
			foreach ($messagesByMailbox as $mailboxId => $mailboxMessages) {
				try {
					$mailbox = $this->mailboxMapper->findById($mailboxId);
				} catch (DoesNotExistException $e) {
					continue;
				}
				$this->tagMessages($account, $mailbox, $tag, false, ...$mailboxMessages);
			}
		}

		// update the local store
		foreach ($messageTags as $messageTag) {
			$this->messageTagsMapper->delete($messageTag);
		}

		return $this->tagMapper->delete($tag);
	}

	/**
	 * Exclude trash/junk copies (unless acting inside that mailbox) and drop
	 * duplicate message copies in lower-ranked mailboxes so thread operations
	 * leave copied messages in other folders intact.
	 *
	 * @param list<array{mailbox: Mailbox, messages: Message[]}> $messagesByMailbox
	 *
	 * @return list<array{mailbox: Mailbox, messages: Message[]}>
	 */
	private function filterThreadCopies(Account $account, Mailbox $currentMailbox, array $messagesByMailbox): array {
		if ($messagesByMailbox === []) {
			return [];
		}

		$isTrash = $this->isTrashMailbox($account, $currentMailbox);
		$isJunk = $this->isJunkMailbox($account, $currentMailbox);

		$filteredByMailbox = [];
		foreach ($messagesByMailbox as $group) {
			$sourceMailbox = $group['mailbox'];
			if ($isTrash || $isJunk) {
				if ($sourceMailbox->getId() !== $currentMailbox->getId()) {
					continue;
				}
			} elseif ($this->isTrashMailbox($account, $sourceMailbox) || $this->isJunkMailbox($account, $sourceMailbox)) {
				continue;
			}
			$filteredByMailbox[] = $group;
		}

		if ($filteredByMailbox === [] || $isTrash || $isJunk || $currentMailbox->isSpecialUse('all') || $currentMailbox->isSpecialUse('flagged')) {
			return $filteredByMailbox;
		}

		$bestRank = [];
		$rankedGroups = [];
		foreach ($filteredByMailbox as $group) {
			$rank = $this->threadMailboxRank($account, $currentMailbox, $group['mailbox']);
			$entries = [];
			foreach ($group['messages'] as $message) {
				$key = $this->messageCopyKey($message);
				if ($key !== null && (!isset($bestRank[$key]) || $rank < $bestRank[$key])) {
					$bestRank[$key] = $rank;
				}
				$entries[] = ['message' => $message, 'key' => $key];
			}
			$rankedGroups[] = [
				'mailbox' => $group['mailbox'],
				'rank' => $rank,
				'entries' => $entries,
			];
		}

		$result = [];
		foreach ($rankedGroups as $rankedGroup) {
			$keptMessages = [];
			foreach ($rankedGroup['entries'] as $entry) {
				$key = $entry['key'];
				if ($key === null || $rankedGroup['rank'] <= $bestRank[$key]) {
					$keptMessages[] = $entry['message'];
				}
			}
			if ($keptMessages !== []) {
				$result[] = [
					'mailbox' => $rankedGroup['mailbox'],
					'messages' => $keptMessages,
				];
			}
		}

		return $result;
	}

	private function threadMailboxRank(Account $account, Mailbox $currentMailbox, Mailbox $candidateMailbox): int {
		if ($candidateMailbox->isSpecialUse('all')) {
			return PHP_INT_MAX - 1;
		}
		if ($candidateMailbox->isSpecialUse('flagged')) {
			return PHP_INT_MAX;
		}
		if ($candidateMailbox->getId() === $currentMailbox->getId()) {
			return 0;
		}
		$mailAccount = $account->getMailAccount();
		if (
			$candidateMailbox->isSpecialUse('sent')
			|| $candidateMailbox->isSpecialUse('drafts')
			|| $candidateMailbox->getId() === $mailAccount->getSentMailboxId()
			|| $candidateMailbox->getId() === $mailAccount->getDraftsMailboxId()
		) {
			return 1;
		}
		if ($candidateMailbox->isInbox() || $candidateMailbox->isSpecialUse('inbox')) {
			return 2;
		}

		return 3 + ($candidateMailbox->getId() ?? 0);
	}

	private function messageCopyKey(Message $message): ?string {
		$messageId = $message->getMessageId();
		if ($messageId === null || $messageId === '') {
			return null;
		}

		return \json_encode([
			$messageId,
			\strtolower($message->getFrom()->first()?->getEmail() ?? ''),
			$message->getSubject() ?? '',
			$message->getSentAt() ?? 0,
		], JSON_THROW_ON_ERROR);
	}

	private function isTrashMailbox(Account $account, Mailbox $mailbox): bool {
		return $mailbox->isSpecialUse('trash')
			|| $mailbox->getId() === $account->getMailAccount()->getTrashMailboxId();
	}

	private function isJunkMailbox(Account $account, Mailbox $mailbox): bool {
		return $mailbox->isSpecialUse('junk')
			|| $mailbox->getId() === $account->getMailAccount()->getJunkMailboxId();
	}

}
