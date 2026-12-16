<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Unit\UserMigration\Service;

use ChristophWurst\Nextcloud\Testing\ServiceMockObject;
use ChristophWurst\Nextcloud\Testing\TestCase;
use OCA\Mail\Db\Actions;
use OCA\Mail\Db\ActionStep;
use OCA\Mail\Exception\ServiceException;
use OCA\Mail\Tests\Unit\UserMigration\RecordsConsoleOutput;
use OCA\Mail\UserMigration\Service\QuickActionsMigrationService;
use OCP\IUser;
use OCP\UserMigration\IExportDestination;
use OCP\UserMigration\IImportSource;
use OCP\UserMigration\UserMigrationException;
use PHPUnit\Framework\MockObject\MockObject;
use Symfony\Component\Console\Output\OutputInterface;

final class QuickActionsMigrationServiceTest extends TestCase {
	use RecordsConsoleOutput;

	private const USER_ID = '123';
	private const FIRST_QUICK_STEP_ID = 1;
	private const SECOND_QUICK_STEP_ID = 2;
	private const QUICK_STEP_ACCOUNT_ID = 5;
	private const QUICK_STEP_MAILBOX_ID = 5;
	private const QUICK_STEP_TAG_ID = 2;

	/** Mappings of previously imported accounts and mailboxes, keyed by their id in the export. */
	private const ACCOUNT_MAPPING = [self::QUICK_STEP_ACCOUNT_ID => 100];
	private const MAILBOX_MAPPING = [self::QUICK_STEP_MAILBOX_ID => 200];
	private const TAG_MAPPING = [self::QUICK_STEP_TAG_ID => 22];

	private OutputInterface&MockObject $output;
	private IUser&MockObject $user;
	private IExportDestination&MockObject $exportDestination;
	private IImportSource&MockObject $importSource;
	private ServiceMockObject $serviceMock;
	private QuickActionsMigrationService $migrationService;

	protected function setUp(): void {
		parent::setUp();

		$this->output = $this->createMock(OutputInterface::class);
		$this->exportDestination = $this->createMock(IExportDestination::class);
		$this->importSource = $this->createMock(IImportSource::class);

		$this->user = $this->createMock(IUser::class);
		$this->user->method('getUID')->willReturn(self::USER_ID);

		$this->serviceMock = $this->createServiceMock(QuickActionsMigrationService::class);
		$this->migrationService = $this->serviceMock->getService();
	}

	public function testEstimatedExportSizeCountsActionsAndSteps(): void {
		$quickActions = $this->getQuickActions();
		$this->serviceMock->getParameter('quickActionsService')
			->method('findAll')
			->with(self::USER_ID)
			->willReturn($quickActions);

		$size = $this->migrationService->getEstimatedExportSize($this->user);

		$expectedSteps = array_sum(array_map(
			static fn (Actions $quickAction): int => count($quickAction->jsonSerialize()['actionSteps']),
			$quickActions,
		));
		self::assertSame(
			count($quickActions) * QuickActionsMigrationService::ESTIMATED_QUICK_ACTION_SIZE
				+ $expectedSteps * QuickActionsMigrationService::ESTIMATED_ACTION_STEP_SIZE,
			$size,
		);
	}

	public function testExportsMultipleQuickActions(): void {
		$quickActions = $this->getQuickActions();
		$this->exportDestination->expects(self::once())
			->method('addFileContents')
			->with(QuickActionsMigrationService::QUICK_ACTIONS_FILE, json_encode($quickActions));

		$this->serviceMock->getParameter('quickActionsService')
			->method('findAll')
			->with(self::USER_ID)
			->willReturn($quickActions);
		$this->migrationService->exportQuickActions($this->user, $this->exportDestination, $this->output);
	}

	public function testExportsNoQuickActions(): void {
		$this->serviceMock->getParameter('quickActionsService')->method('findAll')->with(self::USER_ID)->willReturn([]);
		$this->exportDestination->expects(self::once())
			->method('addFileContents')
			->with(QuickActionsMigrationService::QUICK_ACTIONS_FILE, json_encode([]));

		$this->migrationService->exportQuickActions($this->user, $this->exportDestination, $this->output);
	}

	public function testImportMultipleQuickActions(): void {
		$quickActions = $this->getQuickActions();
		$this->importSource->expects(self::once())
			->method('getFileContents')
			->with(QuickActionsMigrationService::QUICK_ACTIONS_FILE)
			->willReturn(json_encode($quickActions));

		$accountMapping = [self::QUICK_STEP_ACCOUNT_ID => random_int(100, 199)];
		$mailboxMapping = [self::QUICK_STEP_MAILBOX_ID => random_int(200, 299)];
		$tagMapping = [2 => random_int(300, 399)];

		$createdIds = [];
		$createCallCount = 0;
		$expectedActions = $this->getQuickActions();
		$this->serviceMock
			->getParameter('quickActionsService')->expects(self::exactly(2))->method('create')
			->willReturnCallback(function (string $name, int $accountId) use (
				&$createCallCount,
				&$createdIds,
				$expectedActions,
				$accountMapping
			): Actions {
				$expected = $expectedActions[$createCallCount];
				self::assertSame($expected->getName(), $name);
				self::assertSame($accountMapping[$expected->getAccountId()], $accountId);
				$newActions = new Actions();
				$newActions->setId(random_int(400, 499));
				$newActions->setName($name);
				$newActions->setAccountId($accountId);
				$createdIds[] = $newActions->getId();
				$createCallCount++;
				return $newActions;
			});

		$expectedSteps = [
			['name' => 'markAsRead', 'order' => 1, 'actionIndex' => 0, 'tagId' => null, 'mailboxId' => null],
			['name' => 'moveThread', 'order' => 2, 'actionIndex' => 0, 'tagId' => null, 'mailboxId' => $mailboxMapping[self::QUICK_STEP_MAILBOX_ID]],
			['name' => 'markAsImportant', 'order' => 1, 'actionIndex' => 1, 'tagId' => null, 'mailboxId' => null],
			['name' => 'applyTag', 'order' => 2, 'actionIndex' => 1, 'tagId' => $tagMapping[2], 'mailboxId' => null],
		];
		$createStepCallCount = 0;
		$this->serviceMock
			->getParameter('quickActionsService')->expects(self::exactly(4))->method('createActionStep')
			->willReturnCallback(function (string $name, int $order, int $actionId, ?int $tagId, ?int $mailboxId) use (
				&
				$createStepCallCount,
				&$createdIds,
				$expectedSteps
			): ActionStep {
				$expected = $expectedSteps[$createStepCallCount];
				self::assertSame($expected['name'], $name);
				self::assertSame($expected['order'], $order);
				self::assertSame($createdIds[$expected['actionIndex']], $actionId);
				self::assertSame($expected['tagId'], $tagId);
				self::assertSame($expected['mailboxId'], $mailboxId);
				$newStep = new ActionStep();
				$newStep->setId(random_int(500, 599));
				$createStepCallCount++;
				return $newStep;
			});

		$this->migrationService->importQuickActions($this->user, $this->importSource, $this->output, $accountMapping,
			$mailboxMapping, $tagMapping);
	}

	public function testImportNoQuickActions(): void {
		$this->importSource->expects(self::once())
			->method('getFileContents')
			->with(QuickActionsMigrationService::QUICK_ACTIONS_FILE)
			->willReturn(json_encode([]));
		$this->serviceMock->getParameter('quickActionsService')->expects(self::never())->method('create');
		$this->serviceMock->getParameter('quickActionsService')->expects(self::never())->method('createActionStep');
		$this->migrationService->importQuickActions($this->user, $this->importSource, $this->output,
			self::ACCOUNT_MAPPING, self::MAILBOX_MAPPING, []);
	}

	public static function provideFileContentsWithNoQuickActionsImported(): \Iterator {
		yield 'empty list' => [json_encode([])];
		yield 'invalid JSON' => ['this is not valid json {{{'];
		yield 'JSON object instead of list' => [json_encode(['unexpected' => 'object'])];
	}

	/**
	 * @dataProvider provideFileContentsWithNoQuickActionsImported
	 */
	public function testImportEmptyOrInvalidQuickActions(string $fileContents): void {
		$this->importSource
			->expects(self::once())->method('getFileContents')
			->with(QuickActionsMigrationService::QUICK_ACTIONS_FILE)
			->willReturn($fileContents);
		$this->serviceMock->getParameter('quickActionsService')->expects(self::never())->method('create');
		$this->serviceMock->getParameter('quickActionsService')->expects(self::never())->method('createActionStep');
		$this->migrationService->importQuickActions($this->user, $this->importSource, $this->output,
			self::ACCOUNT_MAPPING, self::MAILBOX_MAPPING, []);
	}

	public function testImportNoFileIsBeingIgnored(): void {
		$this->importSource
			->expects(self::once())
			->method('getFileContents')
			->with(QuickActionsMigrationService::QUICK_ACTIONS_FILE)
			->willThrowException(new UserMigrationException());
		$this->serviceMock->getParameter('quickActionsService')->expects(self::never())->method('create');
		$this->serviceMock->getParameter('quickActionsService')->expects(self::never())->method('createActionStep');
		$this->migrationService->importQuickActions($this->user, $this->importSource, $this->output,
			self::ACCOUNT_MAPPING, self::MAILBOX_MAPPING, []);
	}

	public static function provideIncompleteMappings(): \Iterator {
		yield 'no accounts imported' => ['accountMapping' => [], 'mailboxMapping' => self::MAILBOX_MAPPING];
		yield 'nothing imported' => ['accountMapping' => [], 'mailboxMapping' => []];
	}

	/**
	 * @dataProvider provideIncompleteMappings
	 */
	public function testImportReportsEveryQuickActionWithoutImportedAccount(array $accountMapping,
		array $mailboxMapping): void {
		$this->recordConsoleOutput();
		$this->importSource->method('getFileContents')
			->with(QuickActionsMigrationService::QUICK_ACTIONS_FILE)
			->willReturn(json_encode($this->getQuickActions()));
		$this->serviceMock->getParameter('quickActionsService')->expects(self::never())->method('create');
		$this->serviceMock->getParameter('quickActionsService')->expects(self::never())->method('createActionStep');

		$this->migrationService->importQuickActions($this->user, $this->importSource, $this->output, $accountMapping,
			$mailboxMapping, []);

		$this->assertWritten('Skipping quick action First quick action because account', 0);
		$this->assertWritten('Skipping quick action Second quick action because account', 0);
	}

	public function testImportSkipsOnlyTheQuickActionWhoseMailboxIsMissing(): void {
		$this->importSource->method('getFileContents')
			->with(QuickActionsMigrationService::QUICK_ACTIONS_FILE)
			->willReturn(json_encode($this->getQuickActions()));

		$createdNames = [];
		$this->serviceMock->getParameter('quickActionsService')
			->method('create')
			->willReturnCallback(function (string $name, int $accountId) use (&$createdNames): Actions {
				$createdNames[] = $name;
				$created = new Actions();
				$created->setId(count($createdNames));
				return $created;
			});
		$this->serviceMock->getParameter('quickActionsService')
			->expects(self::exactly(2))
			->method('createActionStep')
			->willReturn(new ActionStep());

		// The first action moves a thread into an unmapped mailbox; the second
		// only needs the tag, so it has to survive on its own.
		$this->migrationService->importQuickActions($this->user, $this->importSource, $this->output,
			self::ACCOUNT_MAPPING, [], self::TAG_MAPPING);

		self::assertSame(['Second quick action'], $createdNames);
	}

	public function testImportSortsActionStepsTheArchiveListedOutOfOrder(): void {
		$quickAction = new Actions();
		$quickAction->setId(self::FIRST_QUICK_STEP_ID);
		$quickAction->setAccountId(self::QUICK_STEP_ACCOUNT_ID);
		$quickAction->setName('Out of order');

		$second = new ActionStep();
		$second->setId(2);
		$second->setActionId(self::QUICK_STEP_ACCOUNT_ID);
		$second->setName('markAsImportant');
		$second->setOrder(2);

		$first = new ActionStep();
		$first->setId(1);
		$first->setActionId(self::QUICK_STEP_ACCOUNT_ID);
		$first->setName('markAsRead');
		$first->setOrder(1);

		$quickAction->setActionSteps([$second, $first]);

		$this->importSource->method('getFileContents')
			->with(QuickActionsMigrationService::QUICK_ACTIONS_FILE)
			->willReturn(json_encode([$quickAction]));

		$created = new Actions();
		$created->setId(42);
		$this->serviceMock->getParameter('quickActionsService')->method('create')->willReturn($created);

		$orders = [];
		$this->serviceMock->getParameter('quickActionsService')
			->method('createActionStep')
			->willReturnCallback(function (string $name, int $order) use (&$orders): ActionStep {
				$orders[] = $order;
				return new ActionStep();
			});

		$this->migrationService->importQuickActions($this->user, $this->importSource, $this->output,
			self::ACCOUNT_MAPPING, self::MAILBOX_MAPPING, self::TAG_MAPPING);

		self::assertSame([1, 2], $orders);
	}

	public function testImportSkipsAQuickActionTheServiceRejects(): void {
		$this->importSource->method('getFileContents')
			->with(QuickActionsMigrationService::QUICK_ACTIONS_FILE)
			->willReturn(json_encode([$this->getFirstQuickAction()]));

		$created = new Actions();
		$created->setId(42);
		$this->serviceMock->getParameter('quickActionsService')->method('create')->willReturn($created);
		$this->serviceMock->getParameter('quickActionsService')
			->method('createActionStep')
			->willThrowException(new ServiceException('Invalid action step order'));

		$this->serviceMock->getParameter('connection')
			->expects(self::once())
			->method('rollBack');
		$this->serviceMock->getParameter('logger')
			->expects(self::once())
			->method('warning');

		// must not escape and abort the rest of the import
		$this->migrationService->importQuickActions($this->user, $this->importSource, $this->output,
			self::ACCOUNT_MAPPING, self::MAILBOX_MAPPING, self::TAG_MAPPING);
	}

	public function testImportSkipsQuickActionsWithAnUnknownStepType(): void {
		$quickAction = new Actions();
		$quickAction->setId(self::FIRST_QUICK_STEP_ID);
		$quickAction->setAccountId(self::QUICK_STEP_ACCOUNT_ID);
		$quickAction->setName('From a newer instance');

		$step = new ActionStep();
		$step->setId(1);
		$step->setActionId(self::QUICK_STEP_ACCOUNT_ID);
		$step->setName('teleportToMars');
		$step->setOrder(1);
		$quickAction->setActionSteps([$step]);

		$this->importSource->method('getFileContents')
			->with(QuickActionsMigrationService::QUICK_ACTIONS_FILE)
			->willReturn(json_encode([$quickAction]));

		$this->serviceMock->getParameter('quickActionsService')
			->expects(self::never())
			->method('create');
		$this->serviceMock->getParameter('quickActionsService')
			->expects(self::never())
			->method('createActionStep');

		$this->migrationService->importQuickActions($this->user, $this->importSource, $this->output,
			self::ACCOUNT_MAPPING, self::MAILBOX_MAPPING, self::TAG_MAPPING);
	}

	public function testImportWithoutMailboxesStillImportsMailboxlessQuickActions(): void {
		$quickAction = new Actions();
		$quickAction->setId(self::FIRST_QUICK_STEP_ID);
		$quickAction->setAccountId(self::QUICK_STEP_ACCOUNT_ID);
		$quickAction->setName('Mark as read');

		$step = new ActionStep();
		$step->setId(1);
		$step->setActionId(self::QUICK_STEP_ACCOUNT_ID);
		$step->setName('markAsRead');
		$step->setOrder(1);
		$quickAction->setActionSteps([$step]);

		$this->importSource->method('getFileContents')
			->with(QuickActionsMigrationService::QUICK_ACTIONS_FILE)
			->willReturn(json_encode([$quickAction]));

		$created = new Actions();
		$created->setId(42);
		$this->serviceMock->getParameter('quickActionsService')
			->expects(self::once())
			->method('create')
			->with('Mark as read', self::ACCOUNT_MAPPING[self::QUICK_STEP_ACCOUNT_ID])
			->willReturn($created);

		$createdSteps = [];
		$this->serviceMock->getParameter('quickActionsService')
			->expects(self::once())
			->method('createActionStep')
			->willReturnCallback(function (string $name,
				int $order,
				int $actionId,
				?int $tagId = null,
				?int $mailboxId = null) use (&$createdSteps): ActionStep {
				$createdSteps[] = ['name' => $name, 'order' => $order, 'actionId' => $actionId,
					'tagId' => $tagId, 'mailboxId' => $mailboxId];
				return new ActionStep();
			});

		$this->migrationService->importQuickActions($this->user, $this->importSource, $this->output,
			self::ACCOUNT_MAPPING, [], []);

		self::assertSame(
			[['name' => 'markAsRead', 'order' => 1, 'actionId' => 42, 'tagId' => null, 'mailboxId' => null]],
			$createdSteps,
		);
	}

	private function getFirstQuickAction(): Actions {
		$firstAction = new Actions();

		$firstAction->setId(self::FIRST_QUICK_STEP_ID);
		$firstAction->setAccountId(self::QUICK_STEP_ACCOUNT_ID);
		$firstAction->setName('First quick action');

		$actionSteps = $this->getActionStepsForFirstQuickAction();
		$firstAction->setActionSteps($actionSteps);

		return $firstAction;
	}

	private function getActionStepsForFirstQuickAction(): array {
		$firstStep = new ActionStep();
		$firstStep->setId(1);
		$firstStep->setActionId(self::QUICK_STEP_ACCOUNT_ID);
		$firstStep->setName('markAsRead');
		$firstStep->setOrder(1);

		$secondStep = new ActionStep();
		$secondStep->setId(2);
		$secondStep->setActionId(self::QUICK_STEP_ACCOUNT_ID);
		$secondStep->setMailboxId(self::QUICK_STEP_MAILBOX_ID);
		$secondStep->setName('moveThread');
		$secondStep->setOrder(2);

		return [$firstStep, $secondStep];
	}

	private function getSecondQuickAction(): Actions {
		$secondAction = new Actions();

		$secondAction->setId(self::SECOND_QUICK_STEP_ID);
		$secondAction->setAccountId(self::QUICK_STEP_ACCOUNT_ID);
		$secondAction->setName('Second quick action');

		$actionSteps = $this->getActionStepsForSecondQuickAction();
		$secondAction->setActionSteps($actionSteps);

		return $secondAction;
	}

	private function getActionStepsForSecondQuickAction(): array {
		$firstStep = new ActionStep();
		$firstStep->setId(3);
		$firstStep->setActionId(self::SECOND_QUICK_STEP_ID);
		$firstStep->setName('markAsImportant');
		$firstStep->setOrder(1);

		$secondStep = new ActionStep();
		$secondStep->setId(4);
		$secondStep->setActionId(self::SECOND_QUICK_STEP_ID);
		$secondStep->setTagId(self::QUICK_STEP_TAG_ID);
		$secondStep->setName('applyTag');
		$secondStep->setOrder(2);

		return [$firstStep, $secondStep];
	}

	private function getQuickActions(): array {
		return [$this->getFirstQuickAction(), $this->getSecondQuickAction()];
	}

	public function testImportReportsAQuickActionWithoutImportedAccountAsANotice(): void {
		$this->recordConsoleOutput();
		$quickAction = $this->getFirstQuickAction();
		$quickAction->setName('Archived quick action');
		$quickAction->setAccountId(self::QUICK_STEP_ACCOUNT_ID + 1);
		$this->importSource->method('getFileContents')
			->with(QuickActionsMigrationService::QUICK_ACTIONS_FILE)
			->willReturn(json_encode([$quickAction]));

		$this->migrationService->importQuickActions($this->user, $this->importSource, $this->output,
			self::ACCOUNT_MAPPING, self::MAILBOX_MAPPING, self::TAG_MAPPING);

		$this->assertWritten('Archived quick action', 0);
	}

	public function testImportReportsAQuickActionWithoutImportedMailboxAsANotice(): void {
		$this->recordConsoleOutput();
		$quickAction = $this->getFirstQuickAction();
		$quickAction->setName('Archived quick action');
		$this->importSource->method('getFileContents')
			->with(QuickActionsMigrationService::QUICK_ACTIONS_FILE)
			->willReturn(json_encode([$quickAction]));

		$this->migrationService->importQuickActions($this->user, $this->importSource, $this->output,
			self::ACCOUNT_MAPPING, [], self::TAG_MAPPING);

		$this->assertWritten('Archived quick action', 0);
	}

	public function testImportReportsAQuickActionTheServiceRejectsAsANotice(): void {
		$this->recordConsoleOutput();
		$quickAction = $this->getFirstQuickAction();
		$quickAction->setName('Archived quick action');
		$this->importSource->method('getFileContents')
			->with(QuickActionsMigrationService::QUICK_ACTIONS_FILE)
			->willReturn(json_encode([$quickAction]));
		$created = new Actions();
		$created->setId(42);
		$this->serviceMock->getParameter('quickActionsService')->method('create')->willReturn($created);
		$this->serviceMock->getParameter('quickActionsService')
			->method('createActionStep')
			->willThrowException(new ServiceException('Invalid action step order'));

		$this->migrationService->importQuickActions($this->user, $this->importSource, $this->output,
			self::ACCOUNT_MAPPING, self::MAILBOX_MAPPING, self::TAG_MAPPING);

		$this->assertWritten('Archived quick action', 0);
	}

	public function testImportReportsInvalidQuickActionsAsANotice(): void {
		$this->recordConsoleOutput();
		$this->importSource->method('getFileContents')
			->with(QuickActionsMigrationService::QUICK_ACTIONS_FILE)
			->willReturn('this is not valid json {{{');

		$this->migrationService->importQuickActions($this->user, $this->importSource, $this->output,
			self::ACCOUNT_MAPPING, self::MAILBOX_MAPPING, self::TAG_MAPPING);

		$this->assertWritten('is invalid and will be skipped', 0);
	}

	public function testImportSkipsANameLongerThanTheColumn(): void {
		$this->recordConsoleOutput();
		$tooLong = $this->getFirstQuickAction();
		$tooLong->setName(str_repeat('ä', Actions::NAME_MAX_LENGTH + 1));
		$fits = $this->getSecondQuickAction();
		$fits->setName(str_repeat('ä', Actions::NAME_MAX_LENGTH));
		$this->importSource->method('getFileContents')
			->with(QuickActionsMigrationService::QUICK_ACTIONS_FILE)
			->willReturn(json_encode([$tooLong, $fits]));
		$created = new Actions();
		$created->setId(42);
		$this->serviceMock->getParameter('quickActionsService')
			->expects(self::once())
			->method('create')
			->with(str_repeat('ä', Actions::NAME_MAX_LENGTH), self::ACCOUNT_MAPPING[self::QUICK_STEP_ACCOUNT_ID])
			->willReturn($created);
		$this->serviceMock->getParameter('quickActionsService')
			->method('createActionStep')
			->willReturn(new ActionStep());

		$this->migrationService->importQuickActions($this->user, $this->importSource, $this->output,
			self::ACCOUNT_MAPPING, self::MAILBOX_MAPPING, self::TAG_MAPPING);

		$this->assertWritten('A quick action of ' . self::USER_ID . ' is invalid', 0);
	}

	public function testImportSkipsOnlyTheMalformedQuickAction(): void {
		$this->recordConsoleOutput();
		$malformedQuickAction = array_merge(
			json_decode(json_encode($this->getFirstQuickAction()), true),
			['accountId' => 'not an id'],
		);
		$this->importSource->method('getFileContents')
			->with(QuickActionsMigrationService::QUICK_ACTIONS_FILE)
			->willReturn(json_encode([$malformedQuickAction, $this->getSecondQuickAction()]));
		$created = new Actions();
		$created->setId(42);
		$this->serviceMock->getParameter('quickActionsService')
			->expects(self::once())
			->method('create')
			->with('Second quick action', self::ACCOUNT_MAPPING[self::QUICK_STEP_ACCOUNT_ID])
			->willReturn($created);
		$this->serviceMock->getParameter('quickActionsService')
			->method('createActionStep')
			->willReturn(new ActionStep());

		$this->migrationService->importQuickActions($this->user, $this->importSource, $this->output,
			self::ACCOUNT_MAPPING, self::MAILBOX_MAPPING, self::TAG_MAPPING);

		$this->assertWritten('A quick action of ' . self::USER_ID . ' is invalid', 0);
	}
}
