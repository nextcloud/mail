<?php

declare(strict_types=1);

/*
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\Service\AiIntegrations;

use ChristophWurst\Nextcloud\Testing\TestCase;
use DateTime;
use OCA\Mail\Account;
use OCA\Mail\Address;
use OCA\Mail\AddressList;
use OCA\Mail\BackgroundJob\InboxTriageJob;
use OCA\Mail\Contracts\IUserPreferences;
use OCA\Mail\Db\LocalMessage;
use OCA\Mail\Db\MailAccount;
use OCA\Mail\Db\Mailbox;
use OCA\Mail\Db\MailboxMapper;
use OCA\Mail\Db\Message;
use OCA\Mail\Db\MessageMapper;
use OCA\Mail\Service\AccountService;
use OCA\Mail\Service\AiIntegrations\AiIntegrationsService;
use OCA\Mail\Service\AiIntegrations\InboxTriageService;
use OCA\Mail\Service\DraftsService;
use OCA\Mail\Service\Search\SearchQuery;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;
use OCP\TaskProcessing\TaskTypes\TextToText;
use PHPUnit\Framework\MockObject\MockObject;

final class InboxTriageServiceTest extends TestCase {

	private AiIntegrationsService&MockObject $aiService;
	private AccountService&MockObject $accountService;
	private MailboxMapper&MockObject $mailboxMapper;
	private MessageMapper&MockObject $messageMapper;
	private IJobList&MockObject $jobList;
	private IUserPreferences&MockObject $preferences;
	private DraftsService&MockObject $draftsService;
	private InboxTriageService $service;

	protected function setUp(): void {
		parent::setUp();

		$this->aiService = $this->createMock(AiIntegrationsService::class);
		$this->accountService = $this->createMock(AccountService::class);
		$this->mailboxMapper = $this->createMock(MailboxMapper::class);
		$this->messageMapper = $this->createMock(MessageMapper::class);
		$this->jobList = $this->createMock(IJobList::class);
		$this->preferences = $this->createMock(IUserPreferences::class);
		$this->preferences->method('getPreference')->willReturnArgument(2);
		$this->draftsService = $this->createMock(DraftsService::class);
		$timeFactory = $this->createMock(ITimeFactory::class);
		$timeFactory->method('getDateTime')->willReturnCallback(static fn () => new DateTime('2026-12-10 08:00:00'));

		$this->service = new InboxTriageService(
			$this->aiService,
			$this->accountService,
			$this->mailboxMapper,
			$this->messageMapper,
			$this->jobList,
			$timeFactory,
			$this->preferences,
			$this->draftsService,
		);
	}

	private function createAccount(int $id, bool $triageEnabled): Account {
		$mailAccount = new MailAccount();
		$mailAccount->setId($id);
		$mailAccount->setUserId('alice');
		$mailAccount->setTriageEnabled($triageEnabled);
		return new Account($mailAccount);
	}

	private function createMessage(int $id, int $sentAt, ?string $category, string $sender = 'sender@example.com'): Message {
		$message = new Message();
		$message->setId($id);
		$message->setSentAt($sentAt);
		$message->setTriageCategory($category);
		$message->setFrom(new AddressList([Address::fromRaw($sender, $sender)]));
		return $message;
	}

	public function testIsAvailable(): void {
		$this->aiService->method('isLlmProcessingEnabled')->willReturn(true);
		$this->aiService->expects(self::once())
			->method('isLlmAvailable')
			->with(TextToText::ID)
			->willReturn(true);

		self::assertTrue($this->service->isAvailable());
	}

	public function testIsNotAvailableWhenLlmProcessingIsDisabled(): void {
		$this->aiService->method('isLlmProcessingEnabled')->willReturn(false);
		$this->aiService->method('isLlmAvailable')->willReturn(true);

		self::assertFalse($this->service->isAvailable());
	}

	public function testGetTriageReturnsClassifiedMessagesOfEnabledAccountsNewestFirst(): void {
		$inbox1 = new Mailbox();
		$inbox2 = new Mailbox();
		$this->accountService->method('findByUserId')
			->with('alice')
			->willReturn([
				$this->createAccount(1, true),
				$this->createAccount(2, false),
				$this->createAccount(3, true),
			]);
		$this->mailboxMapper->method('findSpecialUseMailbox')
			->willReturnCallback(static fn (Account $account) => $account->getId() === 1 ? $inbox1 : $inbox2);
		$this->messageMapper->expects(self::exactly(2))
			->method('findIdsByQuery')
			->with(self::anything(), self::callback(static fn (SearchQuery $query) => !$query->getThreaded()
				&& $query->getStart() === (string)(new DateTime('2026-11-26 08:00:00'))->getTimestamp()), 'DESC', 50)
			->willReturnCallback(static fn (Mailbox $mailbox) => $mailbox === $inbox1 ? [1, 2] : [3]);
		$this->messageMapper->method('findByIds')
			->willReturnCallback(fn (string $userId, array $ids) => match ($ids) {
				[1, 2] => [$this->createMessage(1, 100, 'reply'), $this->createMessage(2, 90, 'fyi')],
				[3] => [$this->createMessage(3, 95, 'invoice')],
			});
		$this->jobList->expects(self::never())->method('add');

		$triage = $this->service->getTriage('alice');

		self::assertFalse($triage['pending']);
		self::assertSame([1, 3, 2], array_map(static fn (Message $message) => $message->getId(), $triage['messages']));
	}

	public function testGetTriageSchedulesUnclassifiedMessages(): void {
		$this->accountService->method('findByUserId')->willReturn([$this->createAccount(1, true)]);
		$this->mailboxMapper->method('findSpecialUseMailbox')->willReturn(new Mailbox());
		$this->messageMapper->method('findIdsByQuery')->willReturn([1, 2]);
		$this->messageMapper->method('findByIds')->willReturn([
			$this->createMessage(1, 100, null),
			$this->createMessage(2, 90, 'fyi'),
		]);
		$arguments = [InboxTriageJob::PARAM_USER_ID => 'alice', InboxTriageJob::PARAM_ACCOUNT_ID => 1];
		$this->jobList->method('has')->with(InboxTriageJob::class, $arguments)->willReturn(false);
		$this->jobList->expects(self::once())
			->method('add')
			->with(InboxTriageJob::class, $arguments);

		$triage = $this->service->getTriage('alice');

		self::assertTrue($triage['pending']);
		self::assertCount(1, $triage['messages']);
	}

	public function testScheduleClassificationDoesNotQueueTwice(): void {
		$this->jobList->method('has')->willReturn(true);
		$this->jobList->expects(self::never())->method('add');

		$this->service->scheduleClassification($this->createAccount(1, true));
	}

	public function testClassifyStoresCategories(): void {
		$account = $this->createAccount(1, true);
		$reply = $this->createMessage(1, 100, null);
		$skipped = $this->createMessage(2, 90, null);
		$unknown = $this->createMessage(3, 80, null);
		$this->mailboxMapper->method('findSpecialUseMailbox')->with($account, 'inbox')->willReturn(new Mailbox());
		$this->messageMapper->method('findIdsByQuery')->willReturn([1, 2, 3, 4]);
		$this->messageMapper->method('findByIds')->willReturn([
			$reply,
			$skipped,
			$unknown,
			$this->createMessage(4, 70, 'invoice'),
		]);
		$this->aiService->expects(self::once())
			->method('triageMessages')
			->with($account, [$reply, $skipped, $unknown])
			->willReturn([1 => 'reply', 3 => 'spam']);
		$this->messageMapper->expects(self::exactly(3))->method('update');

		$this->service->classify($account);

		self::assertSame('reply', $reply->getTriageCategory());
		self::assertSame('fyi', $skipped->getTriageCategory());
		self::assertSame('fyi', $unknown->getTriageCategory());
	}

	public function testClassifyWithoutUnclassifiedMessages(): void {
		$this->mailboxMapper->method('findSpecialUseMailbox')->willReturn(new Mailbox());
		$this->messageMapper->method('findIdsByQuery')->willReturn([1]);
		$this->messageMapper->method('findByIds')->willReturn([$this->createMessage(1, 100, 'fyi')]);
		$this->aiService->expects(self::never())->method('triageMessages');

		$this->service->classify($this->createAccount(1, true));
	}

	public function testMoveMessageRemembersSender(): void {
		$message = $this->createMessage(1, 100, 'fyi', 'Tom@Example.com');
		$this->preferences = $this->createMock(IUserPreferences::class);
		$this->preferences->method('getPreference')->willReturn('{"tom@example.com":"fyi","anna@example.com":"invoice"}');
		$service = new InboxTriageService(
			$this->aiService,
			$this->accountService,
			$this->mailboxMapper,
			$this->messageMapper,
			$this->jobList,
			$this->createMock(ITimeFactory::class),
			$this->preferences,
			$this->draftsService,
		);
		$this->messageMapper->expects(self::once())->method('update')->with($message);
		$this->preferences->expects(self::once())
			->method('setPreference')
			->with('alice', 'inbox-triage-senders', '{"anna@example.com":"invoice","tom@example.com":"reply"}');

		$service->moveMessage('alice', $message, 'reply');

		self::assertSame('reply', $message->getTriageCategory());
	}

	public function testClassifyUsesRememberedSenders(): void {
		$account = $this->createAccount(1, true);
		$known = $this->createMessage(1, 100, null, 'news@shop.example');
		$unknown = $this->createMessage(2, 90, null);
		$this->preferences = $this->createMock(IUserPreferences::class);
		$this->preferences->method('getPreference')->willReturn('{"news@shop.example":"newsletter","bad@example.com":"spam"}');
		$timeFactory = $this->createMock(ITimeFactory::class);
		$timeFactory->method('getDateTime')->willReturnCallback(static fn () => new DateTime('2026-12-10 08:00:00'));
		$service = new InboxTriageService(
			$this->aiService,
			$this->accountService,
			$this->mailboxMapper,
			$this->messageMapper,
			$this->jobList,
			$timeFactory,
			$this->preferences,
			$this->draftsService,
		);
		$this->mailboxMapper->method('findSpecialUseMailbox')->willReturn(new Mailbox());
		$this->messageMapper->method('findIdsByQuery')->willReturn([1, 2]);
		$this->messageMapper->method('findByIds')->willReturn([$known, $unknown]);
		$this->aiService->expects(self::once())
			->method('triageMessages')
			->with($account, [$unknown])
			->willReturn([2 => 'reply']);

		$service->classify($account);

		self::assertSame('newsletter', $known->getTriageCategory());
		self::assertSame('reply', $unknown->getTriageCategory());
	}

	public function testDraftReply(): void {
		$account = $this->createAccount(1, true);
		$mailbox = new Mailbox();
		$message = $this->createMessage(4, 100, 'reply', 'tom@example.com');
		$message->setSubject('Budget numbers');
		$message->setMessageId('<budget@example.com>');
		$this->aiService->method('generateReplyDraft')
			->with($account, $mailbox, $message)
			->willReturn('Hi Tom, I will check them.');
		$this->draftsService->expects(self::once())
			->method('saveMessage')
			->with(
				$account,
				self::callback(static fn (LocalMessage $draft) => $draft->getType() === LocalMessage::TYPE_DRAFT
					&& $draft->getAccountId() === 1
					&& $draft->getSubject() === 'Re: Budget numbers'
					&& $draft->getBodyPlain() === 'Hi Tom, I will check them.'
					&& $draft->getInReplyToMessageId() === '<budget@example.com>'
					&& $draft->isAiGenerated() === true),
				[['label' => 'tom@example.com', 'email' => 'tom@example.com']],
				[],
				[],
			)
			->willReturnArgument(1);

		$draft = $this->service->draftReply($account, $mailbox, $message);

		self::assertFalse($draft->isHtml());
	}

	public function testDraftReplyKeepsReplySubject(): void {
		$message = $this->createMessage(4, 100, 'reply');
		$message->setSubject('RE: Budget numbers');
		$this->aiService->method('generateReplyDraft')->willReturn('Thanks!');
		$this->draftsService->method('saveMessage')->willReturnArgument(1);

		$draft = $this->service->draftReply($this->createAccount(1, true), new Mailbox(), $message);

		self::assertSame('RE: Budget numbers', $draft->getSubject());
	}
}
