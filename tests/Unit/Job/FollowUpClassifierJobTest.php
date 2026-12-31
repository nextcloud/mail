<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2024 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Unit\Job;

use ChristophWurst\Nextcloud\Testing\TestCase;
use OCA\Mail\Account;
use OCA\Mail\BackgroundJob\FollowUpClassifierJob;
use OCA\Mail\Db\MailAccount;
use OCA\Mail\Db\Mailbox;
use OCA\Mail\Db\Message;
use OCA\Mail\Db\Tag;
use OCA\Mail\Db\ThreadMapper;
use OCA\Mail\Exception\ClientException;
use OCA\Mail\Exception\ServiceException;
use OCA\Mail\Protocol\ProtocolFactory;
use OCA\Mail\Service\AccountService;
use OCA\Mail\Service\AiIntegrations\AiIntegrationsService;
use OCA\Mail\Service\MailManager;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;

final class FollowUpClassifierJobTest extends TestCase {
	private ProtocolFactory&MockObject $protocolFactory;

	private FollowUpClassifierJob $job;

	private ITimeFactory&MockObject $time;

	private LoggerInterface&MockObject $logger;

	private AccountService&MockObject $accountService;

	private MailManager&MockObject $mailManager;

	private AiIntegrationsService&MockObject $aiService;

	private ThreadMapper&MockObject $threadMapper;

	protected function setUp(): void {
		parent::setUp();

		$this->time = $this->createMock(ITimeFactory::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->accountService = $this->createMock(AccountService::class);
		$this->mailManager = $this->createMock(MailManager::class);
		$this->aiService = $this->createMock(AiIntegrationsService::class);
		$this->threadMapper = $this->createMock(ThreadMapper::class);

		$this->protocolFactory = $this->createMock(ProtocolFactory::class);
		$this->job = new FollowUpClassifierJob(
			$this->time,
			$this->logger,
			$this->accountService,
			$this->mailManager,
			$this->aiService,
			$this->threadMapper,
			$this->protocolFactory,
		);
	}

	public function testRun(): void {
		$argument = [
			'messageId' => '<message1@foo.bar>',
			'mailboxId' => 200,
			'userId' => 'user',
		];
		$mailbox = new Mailbox();
		$mailbox->setId(200);
		$mailbox->setAccountId(100);
		$mailbox->setName('sent');
		$mailAccount = new MailAccount();
		$mailAccount->setId(100);
		$account = new Account($mailAccount);
		$message = new Message();
		$message->setMailboxId(200);
		$message->setMessageId('<message1@foo.bar>');
		$messages = [$message];
		$tag = new Tag();
		$tag->setImapLabel('$follow_up');

		$this->aiService->expects(self::once())
			->method('isLlmProcessingEnabled')
			->willReturn(true);
		$this->mailManager->expects(self::once())
			->method('getMailbox')
			->with('user', 200)
			->willReturn($mailbox);
		$this->accountService->expects(self::once())
			->method('find')
			->with('user', 100)
			->willReturn($account);
		$this->mailManager->expects(self::once())
			->method('getByMessageId')
			->with($account, '<message1@foo.bar>')
			->willReturn($messages);
		$this->threadMapper->expects(self::once())
			->method('findNewerMessageIdsInThread')
			->with(100, $message)
			->willReturn([]);
		$this->aiService->expects(self::once())
			->method('requiresFollowUp')
			->with($account, $mailbox, $message, 'user')
			->willReturn(true);
		$this->mailManager->expects(self::once())
			->method('createTag')
			->with('Follow up', '#d77000', 'user')
			->willReturn($tag);
		$this->mailManager->expects(self::once())
			->method('tagMessages')
			->with($account, $mailbox, $tag, true, $message);
		$this->protocolFactory->expects(self::once())
			->method('releaseClients')
			->with($account);

		$this->job->run($argument);
	}

	public function testRunLlmProcessingDisabled(): void {
		$argument = [
			'messageId' => '<message1@foo.bar>',
			'mailboxId' => 200,
			'userId' => 'user',
		];
		$mailbox = new Mailbox();
		$mailbox->setId(200);
		$mailbox->setAccountId(100);
		$mailbox->setName('sent');
		$mailAccount = new MailAccount();
		$mailAccount->setId(100);

		$this->aiService->expects(self::once())
			->method('isLlmProcessingEnabled')
			->willReturn(false);
		$this->mailManager->expects(self::never())
			->method('getMailbox');
		$this->accountService->expects(self::never())
			->method('find');
		$this->mailManager->expects(self::never())
			->method('getByMessageId');
		$this->threadMapper->expects(self::never())
			->method('findNewerMessageIdsInThread');
		$this->aiService->expects(self::never())
			->method('requiresFollowUp');
		$this->mailManager->expects(self::never())
			->method('createTag');
		$this->mailManager->expects(self::never())
			->method('tagMessages');
		$this->protocolFactory->expects(self::never())
			->method('releaseClients');

		$this->job->run($argument);
	}

	public function testRunNoMessages(): void {
		$argument = [
			'messageId' => '<message1@foo.bar>',
			'mailboxId' => 200,
			'userId' => 'user',
		];
		$mailbox = new Mailbox();
		$mailbox->setId(200);
		$mailbox->setAccountId(100);
		$mailbox->setName('sent');
		$mailAccount = new MailAccount();
		$mailAccount->setId(100);
		$account = new Account($mailAccount);
		$messages = [];

		$this->aiService->expects(self::once())
			->method('isLlmProcessingEnabled')
			->willReturn(true);
		$this->mailManager->expects(self::once())
			->method('getMailbox')
			->with('user', 200)
			->willReturn($mailbox);
		$this->accountService->expects(self::once())
			->method('find')
			->with('user', 100)
			->willReturn($account);
		$this->mailManager->expects(self::once())
			->method('getByMessageId')
			->with($account, '<message1@foo.bar>')
			->willReturn($messages);
		$this->threadMapper->expects(self::never())
			->method('findNewerMessageIdsInThread');
		$this->aiService->expects(self::never())
			->method('requiresFollowUp');
		$this->mailManager->expects(self::never())
			->method('createTag');
		$this->mailManager->expects(self::never())
			->method('tagMessages');

		$this->job->run($argument);
	}

	public function testRunMultipleMessages(): void {
		$argument = [
			'messageId' => '<message1@foo.bar>',
			'mailboxId' => 200,
			'userId' => 'user',
		];
		$mailbox = new Mailbox();
		$mailbox->setId(200);
		$mailbox->setAccountId(100);
		$mailbox->setName('sent');
		$mailAccount = new MailAccount();
		$mailAccount->setId(100);
		$account = new Account($mailAccount);
		$message = new Message();
		$message->setMailboxId(200);
		$message->setMessageId('<message1@foo.bar>');
		$message2 = new Message();
		$message2->setMailboxId(200);
		$message2->setMessageId('<message2@foo.bar>');
		$messages = [$message, $message2];
		$tag = new Tag();
		$tag->setImapLabel('$follow_up');

		$this->aiService->expects(self::once())
			->method('isLlmProcessingEnabled')
			->willReturn(true);
		$this->mailManager->expects(self::once())
			->method('getMailbox')
			->with('user', 200)
			->willReturn($mailbox);
		$this->accountService->expects(self::once())
			->method('find')
			->with('user', 100)
			->willReturn($account);
		$this->mailManager->expects(self::once())
			->method('getByMessageId')
			->with($account, '<message1@foo.bar>')
			->willReturn($messages);
		$this->threadMapper->expects(self::once())
			->method('findNewerMessageIdsInThread')
			->with(100, $message)
			->willReturn([]);
		$this->aiService->expects(self::once())
			->method('requiresFollowUp')
			->with($account, $mailbox, $message, 'user')
			->willReturn(true);
		$this->mailManager->expects(self::once())
			->method('createTag')
			->with('Follow up', '#d77000', 'user')
			->willReturn($tag);
		$this->mailManager->expects(self::once())
			->method('tagMessages')
			->with($account, $mailbox, $tag, true, $message);

		$this->job->run($argument);
	}

	public function testRunCreateTag(): void {
		$argument = [
			'messageId' => '<message1@foo.bar>',
			'mailboxId' => 200,
			'userId' => 'user',
		];
		$mailbox = new Mailbox();
		$mailbox->setId(200);
		$mailbox->setAccountId(100);
		$mailbox->setName('sent');
		$mailAccount = new MailAccount();
		$mailAccount->setId(100);
		$account = new Account($mailAccount);
		$message = new Message();
		$message->setMailboxId(200);
		$message->setMessageId('<message1@foo.bar>');
		$messages = [$message];
		$tag = new Tag();
		$tag->setImapLabel('$follow_up');

		$this->aiService->expects(self::once())
			->method('isLlmProcessingEnabled')
			->willReturn(true);
		$this->mailManager->expects(self::once())
			->method('getMailbox')
			->with('user', 200)
			->willReturn($mailbox);
		$this->accountService->expects(self::once())
			->method('find')
			->with('user', 100)
			->willReturn($account);
		$this->mailManager->expects(self::once())
			->method('getByMessageId')
			->with($account, '<message1@foo.bar>')
			->willReturn($messages);
		$this->threadMapper->expects(self::once())
			->method('findNewerMessageIdsInThread')
			->with(100, $message)
			->willReturn([]);
		$this->aiService->expects(self::once())
			->method('requiresFollowUp')
			->with($account, $mailbox, $message, 'user')
			->willReturn(true);
		$this->mailManager->expects(self::once())
			->method('createTag')
			->with('Follow up', '#d77000', 'user')
			->willReturn($tag);
		$this->mailManager->expects(self::once())
			->method('tagMessages')
			->with($account, $mailbox, $tag, true, $message);

		$this->job->run($argument);
	}

	public function testRunNoFollowUp(): void {
		$argument = [
			'messageId' => '<message1@foo.bar>',
			'mailboxId' => 200,
			'userId' => 'user',
		];
		$mailbox = new Mailbox();
		$mailbox->setId(200);
		$mailbox->setAccountId(100);
		$mailbox->setName('sent');
		$mailAccount = new MailAccount();
		$mailAccount->setId(100);
		$account = new Account($mailAccount);
		$message = new Message();
		$message->setMailboxId(200);
		$message->setMessageId('<message1@foo.bar>');
		$messages = [$message];
		$tag = new Tag();
		$tag->setImapLabel('$follow_up');

		$this->aiService->expects(self::once())
			->method('isLlmProcessingEnabled')
			->willReturn(true);
		$this->mailManager->expects(self::once())
			->method('getMailbox')
			->with('user', 200)
			->willReturn($mailbox);
		$this->accountService->expects(self::once())
			->method('find')
			->with('user', 100)
			->willReturn($account);
		$this->mailManager->expects(self::once())
			->method('getByMessageId')
			->with($account, '<message1@foo.bar>')
			->willReturn($messages);
		$this->threadMapper->expects(self::once())
			->method('findNewerMessageIdsInThread')
			->with(100, $message)
			->willReturn([]);
		$this->aiService->expects(self::once())
			->method('requiresFollowUp')
			->with($account, $mailbox, $message, 'user')
			->willReturn(false);
		$this->mailManager->expects(self::never())
			->method('createTag');
		$this->mailManager->expects(self::never())
			->method('tagMessages');

		$this->job->run($argument);
	}

	public function testRunFollowedUp(): void {
		$argument = [
			'messageId' => '<message1@foo.bar>',
			'mailboxId' => 200,
			'userId' => 'user',
		];
		$mailbox = new Mailbox();
		$mailbox->setId(200);
		$mailbox->setAccountId(100);
		$mailbox->setName('sent');
		$mailAccount = new MailAccount();
		$mailAccount->setId(100);
		$account = new Account($mailAccount);
		$message = new Message();
		$message->setMailboxId(200);
		$message->setMessageId('<message1@foo.bar>');
		$messages = [$message];
		$tag = new Tag();
		$tag->setImapLabel('$follow_up');

		$this->aiService->expects(self::once())
			->method('isLlmProcessingEnabled')
			->willReturn(true);
		$this->mailManager->expects(self::once())
			->method('getMailbox')
			->with('user', 200)
			->willReturn($mailbox);
		$this->accountService->expects(self::once())
			->method('find')
			->with('user', 100)
			->willReturn($account);
		$this->mailManager->expects(self::once())
			->method('getByMessageId')
			->with($account, '<message1@foo.bar>')
			->willReturn($messages);
		$this->threadMapper->expects(self::once())
			->method('findNewerMessageIdsInThread')
			->with(100, $message)
			->willReturn([201]);
		$this->aiService->expects(self::never())
			->method('requiresFollowUp');
		$this->mailManager->expects(self::never())
			->method('createTag');
		$this->mailManager->expects(self::never())
			->method('tagMessages');

		$this->job->run($argument);
	}

	public function testRunServiceFailure(): void {
		$argument = [
			'messageId' => '<message1@foo.bar>',
			'mailboxId' => 200,
			'userId' => 'user',
		];
		$mailbox = new Mailbox();
		$mailbox->setId(200);
		$mailbox->setAccountId(100);
		$mailbox->setName('sent');
		$mailAccount = new MailAccount();
		$mailAccount->setId(100);
		$account = new Account($mailAccount);
		$message = new Message();
		$message->setMailboxId(200);
		$message->setMessageId('<message1@foo.bar>');
		$exception = new ServiceException('AI task processing failed');

		$this->aiService->method('isLlmProcessingEnabled')->willReturn(true);
		$this->mailManager
			->method('getMailbox')
			->with('user', 200)
			->willReturn($mailbox);
		$this->accountService
			->method('find')
			->with('user', 100)
			->willReturn($account);
		$this->mailManager
			->method('getByMessageId')
			->with($account, '<message1@foo.bar>')
			->willReturn([$message]);
		$this->threadMapper
			->method('findNewerMessageIdsInThread')
			->with(100, $message)
			->willReturn([]);
		$this->aiService
			->expects(self::once())
			->method('requiresFollowUp')
			->with($account, $mailbox, $message, 'user')
			->willThrowException($exception);
		$this->logger
			->expects(self::once())
			->method('error')
			->with('Failed to classify message for follow-up: AI task processing failed', ['exception' => $exception]);
		$this->mailManager->expects(self::never())->method('createTag');
		$this->mailManager->expects(self::never())->method('tagMessages');
		$this->protocolFactory->expects(self::once())
			->method('releaseClients')
			->with($account);

		$this->job->run($argument);
	}

	public function testRunMessageGoneFromServer(): void {
		$argument = [
			'messageId' => '<message1@foo.bar>',
			'mailboxId' => 200,
			'userId' => 'user',
		];
		$mailbox = new Mailbox();
		$mailbox->setAccountId(100);
		$account = new Account(new MailAccount());
		$message = new Message();
		$message->setMailboxId(200);

		$this->aiService->method('isLlmProcessingEnabled')->willReturn(true);
		$this->mailManager->method('getMailbox')->willReturn($mailbox);
		$this->accountService->method('find')->willReturn($account);
		$this->mailManager->method('getByMessageId')->willReturn([$message]);
		$this->aiService
			->method('requiresFollowUp')
			->willThrowException(new ClientException('Message not found on remote server'));
		$this->logger->expects(self::never())->method('error');

		$this->job->run($argument);
	}

	public function testRunHandleDifferentMailboxes(): void {
		$argument = [
			'messageId' => '<message1@foo.bar>',
			'mailboxId' => 200,
			'userId' => 'user',
		];
		$mailbox = new Mailbox();
		$mailbox->setId(200);
		$mailbox->setAccountId(100);
		$mailbox->setName('Sent');
		$mailAccount = new MailAccount();
		$mailAccount->setId(100);
		$account = new Account($mailAccount);
		$messageA = new Message();
		$messageA->setMailboxId(100);
		$messageA->setMessageId('<messageA@foo.bar>');
		$messageB = new Message();
		$messageB->setMailboxId(200);
		$messageB->setMessageId('<messageB@foo.bar>');
		$messages = [$messageA, $messageB];
		$tag = new Tag();
		$tag->setImapLabel('$follow_up');

		$this->aiService->expects(self::once())
			->method('isLlmProcessingEnabled')
			->willReturn(true);
		$this->mailManager->expects(self::once())
			->method('getMailbox')
			->with('user', 200)
			->willReturn($mailbox);
		$this->accountService->expects(self::once())
			->method('find')
			->with('user', 100)
			->willReturn($account);
		$this->mailManager->expects(self::once())
			->method('getByMessageId')
			->with($account, '<message1@foo.bar>')
			->willReturn($messages);
		$this->threadMapper->expects(self::once())
			->method('findNewerMessageIdsInThread')
			->with(100, $messageB)
			->willReturn([]);
		$this->aiService->expects(self::once())
			->method('requiresFollowUp')
			->with($account, $mailbox, $messageB, 'user')
			->willReturn(true);
		$this->mailManager->expects(self::once())
			->method('createTag')
			->with('Follow up', '#d77000', 'user')
			->willReturn($tag);
		$this->mailManager->expects(self::once())
			->method('tagMessages')
			->with($account, $mailbox, $tag, true, $messageB);

		$this->job->run($argument);
	}
}
