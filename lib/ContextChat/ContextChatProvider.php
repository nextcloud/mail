<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2025 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\ContextChat;

use OCA\Mail\AppInfo\Application;
use OCA\Mail\BackgroundJob\ContextChat\ScheduleJob;
use OCA\Mail\Db\Message;
use OCA\Mail\Db\MessageMapper;
use OCA\Mail\Events\MailboxCacheClearedEvent;
use OCA\Mail\Events\MessageDeletedEvent;
use OCA\Mail\Events\NewMessagesSynchronized;
use OCA\Mail\Service\AccountService;
use OCA\Mail\Service\ContextChat\ContextChatSettingsService;
use OCA\Mail\Service\ContextChat\TaskService;
use OCA\Mail\Service\MailManager;
use OCP\BackgroundJob\IJobList;
use OCP\ContextChat\Events\ContentProviderRegisterEvent;
use OCP\ContextChat\IContentManager;
use OCP\ContextChat\IContentProvider;
use OCP\DB\Exception;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IURLGenerator;
use OCP\IUserManager;
use Psr\Log\LoggerInterface;

/**
 * @implements IEventListener<Event>
 */
class ContextChatProvider implements IContentProvider, IEventListener {

	public const CONTEXT_CHAT_MESSAGE_MAX_AGE = 31557600; // 60 * 60 * 24 * 365.25 (1 year)
	public const CONTEXT_CHAT_IMPORT_MAX_ITEMS = 1000;
	public const CONTEXT_CHAT_JOB_INTERVAL = 300; // 60 * 5 (5 minutes)

	public function __construct(
		private TaskService $taskService,
		private AccountService $accountService,
		private MailManager $mailManager,
		private MessageMapper $messageMapper,
		private IURLGenerator $urlGenerator,
		private IUserManager $userManager,
		private IContentManager $contentManager,
		private IJobList $jobList,
		private LoggerInterface $logger,
		private ContextChatSettingsService $contextChatSettingsService,
	) {
	}

	#[\Override]
	public function handle(Event $event): void {
		// Also while context chat is unavailable, so that the mailbox is imported once it is back
		if ($event instanceof MailboxCacheClearedEvent) {
			$this->taskService->resetImport($event->getMailbox()->getId());
			return;
		}

		if (!$this->contentManager->isContextChatAvailable()) {
			return;
		}

		if ($event instanceof ContentProviderRegisterEvent) {
			$this->contentManager->registerContentProvider($this->getAppId(), $this->getId(), self::class);
			return;
		}

		if ($event instanceof NewMessagesSynchronized) {
			$messageIds = array_map(static fn (Message $m): int => $m->getId(), $event->getMessages());

			// Ensure that there are messages to sync
			if (count($messageIds) === 0) {
				return;
			}

			$mailboxId = $event->getMailbox()->getId();

			if (!$this->contextChatSettingsService->isIndexingEnabled($event->getAccount()->getUserId())) {
				// Import the skipped messages once indexing is turned on
				$this->taskService->resetImport($mailboxId);
				return;
			}

			$this->taskService->updateOrCreate($mailboxId, min($messageIds) - 1);
			return;
		}

		if ($event instanceof MessageDeletedEvent) {
			$this->contentManager->deleteContent($this->getAppId(), $this->getId(), [strval($event->getUid())]);
			return;
		}
	}

	/**
	 * The ID of the provider
	 *
	 * @return string
	 * @since 5.2.0
	 */
	#[\Override]
	public function getId(): string {
		return 'mail';
	}

	/**
	 * The ID of the app making the provider available
	 *
	 * @return string
	 * @since 5.2.0
	 */
	#[\Override]
	public function getAppId(): string {
		return Application::APP_ID;
	}

	/**
	 * The absolute URL to the content item
	 *
	 * @param string $id
	 * @return string
	 * @since 5.2.0
	 */
	#[\Override]
	public function getItemUrl(string $id): string {
		[$mailboxId, $messageId] = explode(':', $id);
		if (!$mailboxId || !$messageId) {
			return $this->urlGenerator->linkToRouteAbsolute('mail.page.thread', [ 'mailboxId' => $mailboxId, 'id' => 'error']);
		}
		return $this->urlGenerator->linkToRouteAbsolute('mail.page.thread', [ 'mailboxId' => $mailboxId, 'id' => $messageId ]);
	}

	/**
	 * Starts the initial import of content items into context chat
	 *
	 * @return void
	 * @since 5.2.0
	 */
	#[\Override]
	public function triggerInitialImport(): void {
		foreach ($this->accountService->getAllAcounts() as $account) {
			try {
				$this->taskService->resetImports($account->getId());
			} catch (Exception $e) {
				$this->logger->warning("Could not reset the context chat import of account <{$account->getId()}>", ['exception' => $e]);
				continue;
			}
			$this->jobList->add(ScheduleJob::class, ['accountId' => $account->getId()]);
		}
	}
}
