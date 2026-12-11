<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2019 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Listener;

use OCA\Mail\Account;
use OCA\Mail\Db\Mailbox;
use OCA\Mail\Db\MailboxMapper;
use OCA\Mail\Db\Message;
use OCA\Mail\Db\MessageMapper;
use OCA\Mail\Events\DraftMessageCreatedEvent;
use OCA\Mail\Events\DraftSavedEvent;
use OCA\Mail\Events\MessageDeletedEvent;
use OCA\Mail\Events\OutboxMessageCreatedEvent;
use OCA\Mail\Exception\ServiceException;
use OCA\Mail\Protocol\ProtocolFactory;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;

/**
 * @template-implements IEventListener<Event|DraftSavedEvent|OutboxMessageCreatedEvent|DraftMessageCreatedEvent>
 */
class DeleteDraftListener implements IEventListener {
	/** @var IEventDispatcher */
	private $eventDispatcher;

	public function __construct(
		private ProtocolFactory $protocolFactory,
		private MailboxMapper $mailboxMapper,
		private MessageMapper $messageMapper,
		private LoggerInterface $logger,
		IEventDispatcher $eventDispatcher,
	) {
		$this->eventDispatcher = $eventDispatcher;
	}

	#[\Override]
	public function handle(Event $event): void {
		if (($event instanceof DraftSavedEvent || $event instanceof OutboxMessageCreatedEvent || $event instanceof DraftMessageCreatedEvent) && $event->getDraft() !== null) {
			$this->deleteDraft($event->getAccount(), $event->getDraft());
		}
	}

	/**
	 * @param Account $account
	 * @param Message $draft
	 */
	private function deleteDraft(Account $account, Message $draft): void {
		try {
			$mailbox = $this->getDraftMailbox($account, $draft);
		} catch (DoesNotExistException $e) {
			$this->logger->warning("Could not find the mailbox of the draft, can't delete the draft", ['exception' => $e]);
			return;
		}

		try {
			$deleted = $this->protocolFactory->messageConnector($account)->deleteMessages($account, $mailbox, $draft);
		} catch (ServiceException $e) {
			$this->logger->error('Could not delete draft', ['exception' => $e]);
			return;
		}
		if ($deleted === []) {
			return;
		}

		$this->messageMapper->deleteByUid($mailbox, $draft->getUid());
		$this->eventDispatcher->dispatchTyped(
			new MessageDeletedEvent($account, $mailbox, $draft->getUid())
		);
	}

	/**
	 * A draft can be opened from any mailbox, and its UID only identifies it within that mailbox
	 *
	 * @throws DoesNotExistException
	 */
	private function getDraftMailbox(Account $account, Message $draft): Mailbox {
		$mailboxId = $draft->getMailboxId() ?? $account->getMailAccount()->getDraftsMailboxId();
		if ($mailboxId === null) {
			throw new DoesNotExistException('No drafts mailbox ID set');
		}
		$mailbox = $this->mailboxMapper->findById($mailboxId);
		if ($mailbox->getAccountId() !== $account->getId()) {
			throw new DoesNotExistException('The draft belongs to another account');
		}
		return $mailbox;
	}
}
