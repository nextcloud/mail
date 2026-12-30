<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2025 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Mail\Service\ContextChat;

use OCA\Mail\ContextChat\ContextChatProvider;
use OCA\Mail\Db\ContextChat\Task;
use OCA\Mail\Db\ContextChat\TaskMapper;
use OCA\Mail\Db\Mailbox;
use OCA\Mail\Db\MailboxMapper;
use OCA\Mail\Db\MessageMapper;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;
use OCP\AppFramework\Db\TTransactional;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\DB\Exception;
use OCP\IDBConnection;

class TaskService {
	use TTransactional;

	public function __construct(
		private TaskMapper $taskMapper,
		private MailboxMapper $mailboxMapper,
		private MessageMapper $messageMapper,
		private ITimeFactory $timeFactory,
		private IDBConnection $db,
	) {
	}

	/**
	 * @return Task
	 * @throws DoesNotExistException
	 * @throws Exception
	 * @throws MultipleObjectsReturnedException
	 */
	public function findNext(): Task {
		return $this->taskMapper->findNext();
	}

	/**
	 * Queues the import of a synced mailbox's mail, once per mailbox
	 *
	 * @throws Exception
	 * @throws MultipleObjectsReturnedException
	 */
	public function scheduleImport(Mailbox $mailbox): void {
		if ($mailbox->getContextChatImportScheduled() === true
			|| $mailbox->getSelectable() === false
			|| !$mailbox->isCached()) {
			return;
		}

		$this->atomic(function () use ($mailbox): void {
			if (!$this->mailboxMapper->markContextChatImportScheduled($mailbox->getId())) {
				return;
			}

			$sentAfter = $this->timeFactory->getTime() - ContextChatProvider::CONTEXT_CHAT_MESSAGE_MAX_AGE;
			if ($this->messageMapper->findIdsAfter($mailbox, afterId: 0, sentAfter: $sentAfter, limit: 1) !== []) {
				$this->updateOrCreate($mailbox->getId(), 0);
			}
		}, $this->db);
	}

	/**
	 * Lets scheduleImport() queue the mailbox again
	 *
	 * @throws Exception
	 */
	public function resetImport(int $mailboxId): void {
		$this->mailboxMapper->unmarkContextChatImportScheduled($mailboxId);
	}

	/**
	 * Lets scheduleImport() queue every mailbox of the account again
	 *
	 * @throws Exception
	 */
	public function resetImports(int $accountId): void {
		$this->mailboxMapper->unmarkContextChatImportScheduledByAccount($accountId);
	}

	/**
	 * Update job, or create it if it doesn't exist
	 *
	 * @param int $mailboxId
	 * @param int $lastMessageId
	 * @return Task
	 * @throws Exception|\OCP\AppFramework\Db\MultipleObjectsReturnedException
	 */
	public function updateOrCreate(int $mailboxId, int $lastMessageId): Task {
		try {
			$entity = $this->taskMapper->findByMailbox($mailboxId);
		} catch (DoesNotExistException) {
			$entity = new Task();
			$entity->setMailboxId($mailboxId);
			$entity->setLastMessageId($lastMessageId);

			return $this->taskMapper->insert($entity);
		}

		if ($lastMessageId >= $entity->getLastMessageId()) {
			// Existing job already starts at an earlier message, so updating the database is not needed
			return $entity;
		}

		$entity->setLastMessageId($lastMessageId);
		return $this->taskMapper->update($entity);
	}

	/**
	 * Updates a task to set the new last message id
	 * @param int $mailboxId
	 * @param int $lastMessageId
	 * @return Task
	 */
	public function setLastMessage(int $mailboxId, int $lastMessageId): Task {
		try {
			$entity = $this->taskMapper->findByMailbox($mailboxId);
		} catch (DoesNotExistException) {
			$entity = new Task();
			$entity->setMailboxId($mailboxId);
			$entity->setLastMessageId($lastMessageId);

			return $this->taskMapper->insert($entity);
		}

		$entity->setLastMessageId($lastMessageId);
		return $this->taskMapper->update($entity);
	}

	/**
	 * @param int $jobId
	 * @return Task|null
	 * @throws Exception
	 * @throws MultipleObjectsReturnedException
	 */
	public function delete(int $jobId): ?Task {
		try {
			$entity = $this->taskMapper->findById($jobId);
		} catch (DoesNotExistException) {
			return null;
		}
		return $this->taskMapper->delete($entity);
	}
}
