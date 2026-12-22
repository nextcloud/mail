<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\Service\ContextChat;

use ChristophWurst\Nextcloud\Testing\TestCase;
use OCA\Mail\ContextChat\ContextChatProvider;
use OCA\Mail\Db\ContextChat\Task;
use OCA\Mail\Db\ContextChat\TaskMapper;
use OCA\Mail\Db\Mailbox;
use OCA\Mail\Db\MailboxMapper;
use OCA\Mail\Db\MessageMapper;
use OCA\Mail\Service\ContextChat\TaskService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\DB\Exception;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;

final class TaskServiceTest extends TestCase {
	private const NOW = 100_000_000;

	private TaskMapper&MockObject $taskMapper;
	private MailboxMapper&MockObject $mailboxMapper;
	private MessageMapper&MockObject $messageMapper;
	private IDBConnection&MockObject $db;
	private TaskService $taskService;

	protected function setUp(): void {
		parent::setUp();

		$this->taskMapper = $this->createMock(TaskMapper::class);
		$this->mailboxMapper = $this->createMock(MailboxMapper::class);
		$this->messageMapper = $this->createMock(MessageMapper::class);
		$this->db = $this->createMock(IDBConnection::class);
		$timeFactory = $this->createMock(ITimeFactory::class);
		$timeFactory->method('getTime')
			->willReturn(self::NOW);

		$this->taskService = new TaskService(
			$this->taskMapper,
			$this->mailboxMapper,
			$this->messageMapper,
			$timeFactory,
			$this->db,
		);
	}

	private function createCachedMailbox(): Mailbox {
		$mailbox = new Mailbox();
		$mailbox->setId(7);
		$mailbox->setSelectable(true);
		$mailbox->setSyncNewToken('new');
		$mailbox->setSyncChangedToken('changed');
		$mailbox->setSyncVanishedToken('vanished');
		return $mailbox;
	}

	private function mockRecentMessageIds(Mailbox $mailbox, array $ids): void {
		$this->messageMapper->method('findIdsAfter')
			->with($mailbox, 0, self::NOW - ContextChatProvider::CONTEXT_CHAT_MESSAGE_MAX_AGE, 1)
			->willReturn($ids);
	}

	private function mockMarking(bool $marked): void {
		$this->mailboxMapper->expects(self::once())
			->method('markContextChatImportScheduled')
			->with(7)
			->willReturn($marked);
	}

	public function testScheduleImportQueuesTheMailboxFromTheStart(): void {
		$mailbox = $this->createCachedMailbox();
		$this->mockRecentMessageIds($mailbox, [70]);
		$this->taskMapper->method('findByMailbox')
			->with(7)
			->willThrowException(new DoesNotExistException(''));
		$this->taskMapper->expects(self::once())
			->method('insert')
			->with($this->callback(static fn (Task $task): bool => $task->getMailboxId() === 7
				&& $task->getLastMessageId() === 0))
			->willReturnArgument(0);
		$this->mockMarking(true);
		$this->db->expects(self::once())
			->method('commit');

		$this->taskService->scheduleImport($mailbox);
	}

	public function testScheduleImportRestartsAnExistingTaskFromTheStart(): void {
		$mailbox = $this->createCachedMailbox();
		$this->mockRecentMessageIds($mailbox, [70]);
		$task = new Task();
		$task->setMailboxId(7);
		$task->setLastMessageId(50);
		$this->taskMapper->method('findByMailbox')
			->with(7)
			->willReturn($task);
		$this->taskMapper->expects(self::once())
			->method('update')
			->with($this->callback(static fn (Task $task): bool => $task->getLastMessageId() === 0))
			->willReturnArgument(0);
		$this->mockMarking(true);

		$this->taskService->scheduleImport($mailbox);
	}

	public function testScheduleImportMarksAMailboxWithoutRecentMailWithoutATask(): void {
		$mailbox = $this->createCachedMailbox();
		$this->mockRecentMessageIds($mailbox, []);
		$this->taskMapper->expects(self::never())
			->method('insert');
		$this->taskMapper->expects(self::never())
			->method('update');
		$this->mockMarking(true);

		$this->taskService->scheduleImport($mailbox);
	}

	public function testScheduleImportQueuesNothingWhenTheMailboxWasResetOrMarkedMeanwhile(): void {
		$mailbox = $this->createCachedMailbox();
		$this->mockMarking(false);
		$this->messageMapper->expects(self::never())
			->method('findIdsAfter');
		$this->taskMapper->expects(self::never())
			->method('insert');

		$this->taskService->scheduleImport($mailbox);
	}

	public static function provideMailboxesToSkip(): \Iterator {
		yield 'already scheduled' => ['setContextChatImportScheduled', true];
		yield 'not selectable' => ['setSelectable', false];
		yield 'not synced' => ['setSyncNewToken', null];
	}

	/**
	 * @dataProvider provideMailboxesToSkip
	 */
	public function testScheduleImportSkipsTheMailbox(string $setter, ?bool $value): void {
		$mailbox = $this->createCachedMailbox();
		$mailbox->$setter($value);
		$this->messageMapper->expects(self::never())
			->method('findIdsAfter');
		$this->taskMapper->expects(self::never())
			->method('insert');
		$this->mailboxMapper->expects(self::never())
			->method('markContextChatImportScheduled');

		$this->taskService->scheduleImport($mailbox);
	}

	public function testScheduleImportLeavesTheMailboxUnmarkedWhenTheTaskCannotBeCreated(): void {
		$mailbox = $this->createCachedMailbox();
		$this->mockRecentMessageIds($mailbox, [70]);
		$this->taskMapper->method('findByMailbox')
			->willThrowException(new DoesNotExistException(''));
		$this->taskMapper->method('insert')
			->willThrowException(new Exception('insert failed'));
		$this->mockMarking(true);
		$this->db->expects(self::once())
			->method('rollBack');
		$this->db->expects(self::never())
			->method('commit');
		$this->expectException(Exception::class);

		$this->taskService->scheduleImport($mailbox);
	}
}
