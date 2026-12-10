<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2023-2024 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Mail\Service\AiIntegrations;

use JsonException;
use OCA\Mail\Account;
use OCA\Mail\AppInfo\Application;
use OCA\Mail\ConfigLexicon;
use OCA\Mail\Db\Mailbox;
use OCA\Mail\Db\Message;
use OCA\Mail\Exception\ClientException;
use OCA\Mail\Exception\PotentialPromptInjectionException;
use OCA\Mail\Exception\ServiceException;
use OCA\Mail\Model\EventData;
use OCA\Mail\Model\IMAPMessage;
use OCA\Mail\Service\MailManager;
use OCP\IAppConfig;
use OCP\IUserManager;
use OCP\L10N\IFactory;
use OCP\TaskProcessing\Exception\Exception as TaskProcessingException;
use OCP\TaskProcessing\IManager as TaskProcessingManager;
use OCP\TaskProcessing\Task as TaskProcessingTask;
use OCP\TaskProcessing\TaskTypes\TextToText;
use OCP\TaskProcessing\TaskTypes\TextToTextSummary;
use Psr\Log\LoggerInterface;
use function array_map;
use function implode;
use function is_array;
use function is_string;
use function json_decode;
use function sprintf;

class AiIntegrationsService {

	public const RECENT_MESSAGE_MAX_AGE = 'P14D';

	public function __construct(
		private LoggerInterface $logger,
		private Cache $cache,
		private MailManager $mailManager,
		private TaskProcessingManager $taskProcessingManager,
		private IFactory $l10nFactory,
		private IUserManager $userManager,
		private IAppConfig $appConfig,
	) {
	}

	/**
	 * Reject untrusted mail content that carries its own START/END-OF-EMAIL
	 * boundary, which would attempt tp break out of the surrounding prompt template.
	 *
	 * @throws PotentialPromptInjectionException
	 */
	private static function assertNoPromptInjection(string $body): void {
		if (preg_match('/\*{0,3}\s*(?:START|END)_OF_E-?MAIL\s*\*{0,3}/i', $body) === 1) {
			throw new PotentialPromptInjectionException('Message body contains prompt delimiters');
		}
	}

	/**
	 * generates summary for each message
	 *
	 * @param Account $account
	 * @param array<Message> $messages
	 *
	 * @return void
	 */
	public function summarizeMessages(Account $account, array $messages): void {
		$availableTaskTypes = $this->taskProcessingManager->getAvailableTaskTypes();
		if (!isset($availableTaskTypes[TextToText::ID])) {
			$this->logger->info('No text summary provider available');
			return;
		}
		$user = $this->userManager->get($account->getUserId());
		$language = explode('_', $this->l10nFactory->getUserLanguage($user))[0];
		foreach ($messages as $entry) {
			if (mb_strlen((string)$entry->getSummary()) !== 0) {
				continue;
			}
			// retrieve full message from server
			$userId = $account->getUserId();
			$mailboxId = $entry->getMailboxId();
			$messageLocalId = $entry->getId();
			$mailbox = $this->mailManager->getMailbox($userId, $mailboxId);
			$message = $this->mailManager->getImapMessage(
				$account,
				$mailbox,
				$entry,
				true
			);
			// skip message if it is encrypted or empty
			if ($message->isEncrypted() || empty(trim($message->getPlainBody()))) {
				continue;
			}
			$messageBody = $message->getPlainBody();
			try {
				self::assertNoPromptInjection($messageBody);
			} catch (PotentialPromptInjectionException $e) {
				$this->logger->warning('Skipped message summary: potential prompt injection', ['exception' => $e, 'messageId' => $messageLocalId]);
				continue;
			}
			// construct prompt and task
			$prompt = sprintf(DefaultPrompts::SUMMARIZE_MESSAGE, $language, $messageBody);
			$task = new TaskProcessingTask(
				TextToText::ID,
				[
					'max_tokens' => 1024,
					'input' => $prompt,
				],
				Application::APP_ID,
				$userId,
				'message:' . (string)$messageLocalId
			);
			$this->taskProcessingManager->scheduleTask($task);
		}
	}

	/**
	 * @param Account $account
	 * @param string $threadId
	 * @param array $messages
	 * @param string $currentUserId
	 *
	 * @return null|string
	 *
	 * @throws ServiceException
	 */
	public function summarizeThread(Account $account, string $threadId, array $messages, string $currentUserId): ?string {
		if (isset($this->taskProcessingManager->getAvailableTaskTypes()[TextToTextSummary::ID])) {
			$messageIds = array_map(static fn (Message $message) => $message->getId(), $messages);
			$cacheKey = 'threadSummary_' . $this->cache->buildUrlKey($messageIds);
			$cachedSummary = $this->cache->getValue($cacheKey);
			if (is_string($cachedSummary)) {
				return $cachedSummary === Cache::FAILURE_MARKER ? null : $cachedSummary;
			}
			try {
				$messagesBodies = array_map(function ($message) use ($account, $currentUserId) {
					$mailbox = $this->mailManager->getMailbox($currentUserId, $message->getMailboxId());
					$imapMessage = $this->mailManager->getImapMessage(
						$account,
						$mailbox,
						$message,
						true
					);
					$body = $imapMessage->getPlainBody();
					self::assertNoPromptInjection($body);
					return $body;
				}, $messages);
			} catch (PotentialPromptInjectionException $e) {
				$this->logger->warning('Skipped thread summary: potential prompt injection', ['exception' => $e, 'threadId' => $threadId]);
				return null;
			}

			$taskPrompt = implode("\n", $messagesBodies);
			$summaryTask = new TaskProcessingTask(
				TextToTextSummary::ID,
				['input' => $taskPrompt],
				Application::APP_ID,
				$currentUserId,
				$threadId,
			);
			try {
				$summaryTask = $this->runTask($summaryTask);
			} catch (ServiceException $e) {
				$this->cache->addFailure($cacheKey);
				throw $e;
			}
			$output = $summaryTask->getOutput()['output'] ?? null;
			// output could be array<array<numeric|string>|numeric|string>|null depending on task type
			// We expect Text in TextToTextSummary so should always resolve to (string)$output
			$summary = $output !== null && !is_array($output) ? (string)$output : null;
			if ($summary === null || trim($summary) === '') {
				$this->cache->addFailure($cacheKey);
				return null;
			}

			$this->cache->addValue($cacheKey, $summary);
			$this->cache->resetFailures($cacheKey);

			return $summary;
		} else {
			throw new ServiceException('No language model available for summary');
		}
	}

	/**
	 * @param Message[] $messages
	 * @throws ServiceException
	 */
	public function generateEventData(Account $account, string $threadId, array $messages, string $currentUserId): ?EventData {
		if (!isset($this->taskProcessingManager->getAvailableTaskTypes()[TextToText::ID])) {
			return null;
		}
		try {
			$messageBodies = array_map(function ($message) use ($account, $currentUserId) {
				$mailbox = $this->mailManager->getMailbox($currentUserId, $message->getMailboxId());
				$imapMessage = $this->mailManager->getImapMessage(
					$account,
					$mailbox,
					$message,
					true
				);
				$body = $imapMessage->getPlainBody();
				self::assertNoPromptInjection($body);
				return $body;
			}, $messages);
		} catch (PotentialPromptInjectionException $e) {
			$this->logger->warning('Skipped event data generation: potential prompt injection', ['exception' => $e, 'threadId' => $threadId]);
			return null;
		}

		$task = new TaskProcessingTask(
			TextToText::ID,
			['input' => DefaultPrompts::EVENT_DATA_PREAMBLE . implode("\n\n---\n\n", $messageBodies)],
			Application::APP_ID,
			$currentUserId,
			"event_data_$threadId",
		);
		$task = $this->runTask($task);
		$result = $task->getOutput()['output'] ?? null;
		if (!is_string($result)) {
			return null;
		}
		try {
			$decoded = json_decode($result, true, 512, JSON_THROW_ON_ERROR);
			if (!is_array($decoded)
				|| !isset($decoded['title'], $decoded['agenda'])
				|| !is_string($decoded['title'])
				|| !is_string($decoded['agenda'])) {
				return null;
			}
			return new EventData($decoded['title'], $decoded['agenda']);
		} catch (JsonException $e) {
			return null;
		}
	}

	/**
	 * @return ?string[]
	 * @throws ServiceException
	 */
	public function getSmartReply(Account $account, Mailbox $mailbox, Message $message, string $currentUserId): ?array {
		if (isset($this->taskProcessingManager->getAvailableTaskTypes()[TextToText::ID])) {
			$cacheKey = 'smartReplies_' . $message->getId();
			$cachedReplies = $this->cache->getValue($cacheKey);
			if ($cachedReplies === Cache::FAILURE_MARKER) {
				return [];
			}
			if (is_string($cachedReplies)) {
				try {
					return json_decode($cachedReplies, true, 512, JSON_THROW_ON_ERROR);
				} catch (JsonException $e) {
					$this->cache->remove($cacheKey);
					throw new ServiceException('Failed to decode smart replies JSON output', previous: $e);
				}
			}
			try {
				$imapMessage = $this->mailManager->getImapMessage(
					$account,
					$mailbox,
					$message,
					true
				);
				if (!$this->isPersonalEmail($imapMessage)) {
					return [];
				}
				$messageBody = $imapMessage->getPlainBody();
				self::assertNoPromptInjection($messageBody);
			} catch (PotentialPromptInjectionException $e) {
				$this->logger->warning('Skipped smart replies: potential prompt injection', ['exception' => $e, 'messageId' => $message->getId()]);
				return [];
			}
			$prompt = sprintf(DefaultPrompts::SMART_REPLY, $messageBody);
			$task = new TaskProcessingTask(TextToText::ID, ['input' => $prompt], Application::APP_ID, $currentUserId);
			try {
				$task = $this->runTask($task);
			} catch (ServiceException $e) {
				$this->cache->addFailure($cacheKey);
				throw $e;
			}
			$output = $task->getOutput()['output'] ?? null;
			$replies = is_string($output) ? trim($output) : '';
			if ($replies === '') {
				// The task can fail or return nothing (e.g. provider timeout); treat as no replies
				$this->logger->warning('Smart reply task returned no output', ['status' => $task->getStatus(), 'errorMessage' => $task->getErrorMessage()]);
				$this->cache->addFailure($cacheKey);
				return [];
			}
			$cleaned = preg_replace('/^```json\s*|\s*```$/', '', $replies) ?? $replies;
			try {
				$decoded = json_decode($cleaned, true, 512, JSON_THROW_ON_ERROR);
			} catch (JsonException $e) {
				$this->cache->addFailure($cacheKey);
				throw new ServiceException('Failed to decode smart replies JSON output', previous: $e);
			}
			if (!is_array($decoded)
				|| !isset($decoded['reply1'], $decoded['reply2'])
				|| !is_string($decoded['reply1'])
				|| !is_string($decoded['reply2'])) {
				$this->cache->addFailure($cacheKey);
				throw new ServiceException('Smart reply output has an unexpected structure');
			}

			$this->cache->addValue($cacheKey, $cleaned);
			$this->cache->resetFailures($cacheKey);
			return $decoded;
		} else {
			throw new ServiceException('No language model available for smart replies');
		}
	}

	/**
	 * Analyze whether a sender of an email expects a reply based on the email's body.
	 *
	 * @throws ServiceException
	 */
	public function requiresFollowUp(
		Account $account,
		Mailbox $mailbox,
		Message $message,
		string $currentUserId,
	): bool {
		if (!isset($this->taskProcessingManager->getAvailableTaskTypes()[TextToText::ID])) {
			throw new ServiceException('No language model available for smart replies');
		}

		$imapMessage = $this->mailManager->getImapMessage(
			$account,
			$mailbox,
			$message,
			true,
		);

		if (!$this->isPersonalEmail($imapMessage)) {
			return false;
		}

		$messageBody = $imapMessage->getPlainBody();
		try {
			self::assertNoPromptInjection($messageBody);
		} catch (PotentialPromptInjectionException $e) {
			$this->logger->warning('Skipped follow-up classification: potential prompt injection', ['exception' => $e, 'messageId' => $message->getId()]);
			return false;
		}
		$messageBody = str_replace('"', '\"', $messageBody);

		$prompt = sprintf(DefaultPrompts::REQUIRES_FOLLOW_UP, $messageBody);
		$task = new TaskProcessingTask(TextToText::ID, ['input' => $prompt], Application::APP_ID, $currentUserId);

		$task = $this->runTask($task);
		$output = $task->getOutput()['output'] ?? null;
		if ($task->getStatus() === TaskProcessingTask::STATUS_FAILED || !is_string($output) || trim($output) === '') {
			$this->logger->warning('Follow-up classification task returned no usable output', ['status' => $task->getStatus(), 'errorMessage' => $task->getErrorMessage()]);
			throw new ServiceException('Follow-up classification task returned no usable output');
		}

		// Can't use json_decode() here because the output contains additional garbage
		return preg_match('/{\s*"expectsReply"\s*:\s*true\s*}/i', $output) === 1;
	}

	/**
	 * Sort messages into inbox triage categories based on their sender, subject and preview text.
	 *
	 * @param Message[] $messages
	 * @return array<int, string> the category the model chose, by message id
	 *
	 * @throws ServiceException
	 */
	public function triageMessages(Account $account, array $messages): array {
		if (!$this->isLlmAvailable(TextToText::ID)) {
			throw new ServiceException('No language model available for inbox triage');
		}

		$entries = [];
		foreach ($messages as $message) {
			$entry = sprintf(
				"Id: %d\nFrom: %s\nSubject: %s\nFirst lines: %s",
				$message->getId(),
				$message->getFrom()->first()?->toHorde()->writeAddress() ?? '',
				$message->getSubject(),
				$message->getPreviewText() ?? '',
			);
			try {
				self::assertNoPromptInjection($entry);
			} catch (PotentialPromptInjectionException $e) {
				$this->logger->warning('Skipped inbox triage of message: potential prompt injection', ['exception' => $e, 'messageId' => $message->getId()]);
				continue;
			}
			$entries[] = "***START_OF_E-MAIL***\n$entry\n***END_OF_E-MAIL***";
		}
		if ($entries === []) {
			return [];
		}

		$task = new TaskProcessingTask(
			TextToText::ID,
			['input' => sprintf(DefaultPrompts::TRIAGE_MESSAGES, implode("\n\n", $entries))],
			Application::APP_ID,
			$account->getUserId(),
			'triage:' . $account->getId(),
		);
		$task = $this->runTask($task);
		$output = $task->getOutput()['output'] ?? null;
		if ($task->getStatus() === TaskProcessingTask::STATUS_FAILED || !is_string($output)) {
			throw new ServiceException('Inbox triage task returned no usable output');
		}
		$cleaned = preg_replace('/^\s*```json\s*|\s*```\s*$/', '', $output) ?? $output;
		try {
			$decoded = json_decode($cleaned, true, 512, JSON_THROW_ON_ERROR);
		} catch (JsonException $e) {
			throw new ServiceException('Failed to decode inbox triage JSON output', previous: $e);
		}
		if (!is_array($decoded)) {
			throw new ServiceException('Inbox triage output has an unexpected structure');
		}

		$categories = [];
		foreach ($decoded as $id => $category) {
			if (is_string($category)) {
				$categories[(int)$id] = $category;
			}
		}
		return $categories;
	}

	/**
	 * Write the text of a reply to a message from the account owner's point of view.
	 *
	 * @throws ClientException
	 * @throws ServiceException
	 */
	public function generateReplyDraft(Account $account, Mailbox $mailbox, Message $message): string {
		if (!$this->isLlmAvailable(TextToText::ID)) {
			throw new ServiceException('No language model available for reply drafts');
		}

		$imapMessage = $this->mailManager->getImapMessage($account, $mailbox, $message, true);
		if ($imapMessage->isEncrypted()) {
			throw new ServiceException('Encrypted messages cannot be answered by AI');
		}
		$body = $imapMessage->getPlainBody();
		try {
			self::assertNoPromptInjection($body);
		} catch (PotentialPromptInjectionException $e) {
			throw new ServiceException('Message body contains prompt delimiters', previous: $e);
		}

		$user = $this->userManager->get($account->getUserId());
		$language = explode('_', $this->l10nFactory->getUserLanguage($user))[0];
		$prompt = sprintf(
			DefaultPrompts::REPLY_DRAFT,
			$language,
			$account->getName(),
			$message->getFrom()->first()?->toHorde()->writeAddress() ?? '',
			$message->getSubject(),
			$body,
		);
		$task = new TaskProcessingTask(TextToText::ID, ['input' => $prompt], Application::APP_ID, $account->getUserId());
		$task = $this->runTask($task);
		$output = $task->getOutput()['output'] ?? null;
		if ($task->getStatus() === TaskProcessingTask::STATUS_FAILED || !is_string($output) || trim($output) === '') {
			throw new ServiceException('Reply draft task returned no usable output');
		}
		return trim($output);
	}

	public function isLlmAvailable(string $taskType): bool {
		return array_key_exists($taskType, $this->taskProcessingManager->getAvailableTaskTypes());
	}

	public function isTaskAvailable(string $taskName): bool {
		$availableTasks = $this->taskProcessingManager->getAvailableTaskTypes();
		return array_key_exists($taskName, $availableTasks);
	}

	/**
	 * Whether the llm_processing admin setting is enabled globally on this instance.
	 */
	public function isLlmProcessingEnabled(): bool {
		return $this->appConfig->getValueBool(Application::APP_ID, ConfigLexicon::LLM_PROCESSING, false);
	}

	/**
	 * @throws ServiceException
	 */
	private function runTask(TaskProcessingTask $task): TaskProcessingTask {
		try {
			return $this->taskProcessingManager->runTask($task);
		} catch (TaskProcessingException $e) {
			throw new ServiceException('AI task processing failed', previous: $e);
		}
	}

	private function isPersonalEmail(IMAPMessage $imapMessage): bool {

		if ($imapMessage->isOneClickUnsubscribe() || $imapMessage->getUnsubscribeUrl() !== null) {
			return false;
		}

		$commonPatterns = [
			'noreply', 'no-reply', 'notification', 'donotreply', 'donot-reply','noreply-', 'do-not-reply',
			'automated', 'donotreply-', 'noreply.', 'noreply_', 'do_not_reply', 'no_reply', 'no-reply',
			'automated-', 'do_not_reply', 'noreply+'
		];

		$senderAddress = $imapMessage->getFrom()->first()?->getEmail();

		if ($senderAddress !== null) {
			foreach ($commonPatterns as $pattern) {
				if (stripos($senderAddress, $pattern) !== false) {
					return false;
				}
			}
		}
		return true;
	}

}
