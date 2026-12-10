<?php

declare(strict_types=1);

/*
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Service\AiIntegrations;

use DateInterval;
use OCA\Mail\Account;
use OCA\Mail\BackgroundJob\InboxTriageJob;
use OCA\Mail\Contracts\IUserPreferences;
use OCA\Mail\Db\LocalMessage;
use OCA\Mail\Db\Mailbox;
use OCA\Mail\Db\MailboxMapper;
use OCA\Mail\Db\Message;
use OCA\Mail\Db\MessageMapper;
use OCA\Mail\Exception\ClientException;
use OCA\Mail\Exception\ServiceException;
use OCA\Mail\Service\AccountService;
use OCA\Mail\Service\DraftsService;
use OCA\Mail\Service\Search\Flag;
use OCA\Mail\Service\Search\SearchQuery;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;
use OCP\TaskProcessing\TaskTypes\TextToText;
use function array_filter;
use function array_slice;
use function array_values;
use function in_array;
use function is_array;
use function json_decode;
use function json_encode;
use function str_starts_with;
use function strtolower;
use function usort;

class InboxTriageService {

	public const CATEGORY_REPLY = 'reply';
	public const CATEGORY_FYI = 'fyi';
	public const CATEGORY_INVOICE = 'invoice';
	public const CATEGORY_NEWSLETTER = 'newsletter';
	public const CATEGORIES = [
		self::CATEGORY_REPLY,
		self::CATEGORY_FYI,
		self::CATEGORY_INVOICE,
		self::CATEGORY_NEWSLETTER,
	];

	private const MAX_MESSAGES = 50;
	private const SENDERS_PREFERENCE = 'inbox-triage-senders';
	private const MAX_REMEMBERED_SENDERS = 200;

	public function __construct(
		private AiIntegrationsService $aiService,
		private AccountService $accountService,
		private MailboxMapper $mailboxMapper,
		private MessageMapper $messageMapper,
		private IJobList $jobList,
		private ITimeFactory $timeFactory,
		private IUserPreferences $preferences,
		private DraftsService $draftsService,
	) {
	}

	public function isAvailable(): bool {
		return $this->aiService->isLlmProcessingEnabled()
			&& $this->aiService->isLlmAvailable(TextToText::ID);
	}

	/**
	 * The classified unread messages of all accounts with inbox triage enabled,
	 * newest first. Unclassified messages are queued for classification.
	 *
	 * @return array{pending: bool, messages: Message[]}
	 */
	public function getTriage(string $userId): array {
		$pending = false;
		$classified = [];
		foreach ($this->accountService->findByUserId($userId) as $account) {
			if (!$account->getMailAccount()->getTriageEnabled()) {
				continue;
			}
			$inbox = $this->mailboxMapper->findSpecialUseMailbox($account, 'inbox');
			if ($inbox === null) {
				continue;
			}
			$accountPending = false;
			foreach ($this->findUnreadMessages($userId, $inbox) as $message) {
				if ($message->getTriageCategory() === null) {
					$accountPending = true;
				} else {
					$classified[] = $message;
				}
			}
			if ($accountPending) {
				$this->scheduleClassification($account);
				$pending = true;
			}
		}
		usort($classified, static fn (Message $a, Message $b) => $b->getSentAt() <=> $a->getSentAt());

		return [
			'pending' => $pending,
			'messages' => $classified,
		];
	}

	public function scheduleClassification(Account $account): void {
		$arguments = [
			InboxTriageJob::PARAM_USER_ID => $account->getUserId(),
			InboxTriageJob::PARAM_ACCOUNT_ID => $account->getId(),
		];
		if (!$this->jobList->has(InboxTriageJob::class, $arguments)) {
			$this->jobList->add(InboxTriageJob::class, $arguments);
		}
	}

	/**
	 * Move a message to another category and remember the choice for its sender.
	 */
	public function moveMessage(string $userId, Message $message, string $category): void {
		$message->setTriageCategory($category);
		$this->messageMapper->update($message);

		$sender = $this->getSenderEmail($message);
		if ($sender === null) {
			return;
		}
		$senders = $this->getRememberedSenders($userId);
		unset($senders[$sender]);
		$senders[$sender] = $category;
		$this->preferences->setPreference(
			$userId,
			self::SENDERS_PREFERENCE,
			json_encode(array_slice($senders, -self::MAX_REMEMBERED_SENDERS, preserve_keys: true), JSON_THROW_ON_ERROR),
		);
	}

	/**
	 * Let the language model write a reply to a message and save it as a
	 * draft that is marked as AI-generated. Nothing is sent.
	 *
	 * @throws ClientException
	 * @throws ServiceException
	 */
	public function draftReply(Account $account, Mailbox $mailbox, Message $message): LocalMessage {
		$text = $this->aiService->generateReplyDraft($account, $mailbox, $message);

		$subject = $message->getSubject();
		$draft = new LocalMessage();
		$draft->setType(LocalMessage::TYPE_DRAFT);
		$draft->setAccountId($account->getId());
		$draft->setSubject(str_starts_with(strtolower($subject), 're:') ? $subject : 'Re: ' . $subject);
		$draft->setBodyPlain($text);
		$draft->setEditorBody($text);
		$draft->setHtml(false);
		$draft->setInReplyToMessageId($message->getMessageId());
		$draft->setAiGenerated(true);
		$draft->setUpdatedAt($this->timeFactory->getTime());

		$to = [];
		$sender = $message->getFrom()->first();
		$email = $sender?->getEmail();
		if ($sender !== null && $email !== null) {
			$to[] = ['label' => $sender->getLabel() ?? $email, 'email' => $email];
		}
		return $this->draftsService->saveMessage($account, $draft, $to, [], []);
	}

	/**
	 * Classify the unread inbox messages that have no category yet. Senders
	 * the user moved before keep their category, messages the model skipped
	 * or put into an unknown category count as FYI.
	 *
	 * @throws ServiceException
	 */
	public function classify(Account $account): void {
		$inbox = $this->mailboxMapper->findSpecialUseMailbox($account, 'inbox');
		if ($inbox === null) {
			return;
		}
		$messages = array_values(array_filter(
			$this->findUnreadMessages($account->getUserId(), $inbox),
			static fn (Message $message) => $message->getTriageCategory() === null,
		));
		if ($messages === []) {
			return;
		}

		$senders = $this->getRememberedSenders($account->getUserId());
		$unknownSenders = [];
		foreach ($messages as $message) {
			$category = $senders[$this->getSenderEmail($message) ?? ''] ?? null;
			if ($category === null) {
				$unknownSenders[] = $message;
				continue;
			}
			$message->setTriageCategory($category);
			$this->messageMapper->update($message);
		}
		if ($unknownSenders === []) {
			return;
		}

		$categories = $this->aiService->triageMessages($account, $unknownSenders);
		foreach ($unknownSenders as $message) {
			$category = $categories[$message->getId()] ?? self::CATEGORY_FYI;
			$message->setTriageCategory(in_array($category, self::CATEGORIES, true) ? $category : self::CATEGORY_FYI);
			$this->messageMapper->update($message);
		}
	}

	/**
	 * @return array<string, string> category by sender e-mail address
	 */
	private function getRememberedSenders(string $userId): array {
		$senders = json_decode((string)$this->preferences->getPreference($userId, self::SENDERS_PREFERENCE, '{}'), true);
		if (!is_array($senders)) {
			return [];
		}
		return array_filter($senders, static fn ($category) => in_array($category, self::CATEGORIES, true));
	}

	private function getSenderEmail(Message $message): ?string {
		$email = $message->getFrom()->first()?->getEmail();
		return $email === null ? null : strtolower($email);
	}

	/**
	 * @return Message[]
	 */
	private function findUnreadMessages(string $userId, Mailbox $inbox): array {
		$notBefore = $this->timeFactory->getDateTime()
			->sub(new DateInterval(AiIntegrationsService::RECENT_MESSAGE_MAX_AGE))
			->getTimestamp();
		$query = new SearchQuery();
		$query->setThreaded(false);
		$query->addFlag(Flag::not(Flag::SEEN));
		$query->setStart((string)$notBefore);
		$ids = $this->messageMapper->findIdsByQuery($inbox, $query, 'DESC', self::MAX_MESSAGES);
		return $this->messageMapper->findByIds($userId, $ids, 'DESC');
	}
}
