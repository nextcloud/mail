<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2025 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Mail\Tests\Unit\Service;

use OCA\Mail\Db\TextBlock;
use OCA\Mail\Db\TextBlockMapper;
use OCA\Mail\Db\TextBlockShare;
use OCA\Mail\Db\TextBlockShareMapper;
use OCA\Mail\Exception\UserNotFoundException;
use OCA\Mail\Service\SharingRestrictionService;
use OCA\Mail\Service\TextBlockService;
use OCA\Mail\Tests\Unit\AuditLog\AuditEvents;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\Log\Audit\CriticalActionPerformedEvent;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class TextBlockServiceTest extends TestCase {
	private TextBlockMapper&MockObject $textBlockMapper;

	private TextBlockShareMapper&MockObject $textBlockShareMapper;

	private IUserManager&MockObject $userManager;

	private IGroupManager&MockObject $groupManager;

	private SharingRestrictionService&MockObject $sharingRestrictionService;

	private IEventDispatcher&MockObject $eventDispatcher;

	/** @var TextBlockService */
	private $textBlockService;

	protected function setUp(): void {
		$this->textBlockMapper = $this->createMock(TextBlockMapper::class);
		$this->textBlockShareMapper = $this->createMock(TextBlockShareMapper::class);
		$this->userManager = $this->createMock(IUserManager::class);
		$this->groupManager = $this->createMock(IGroupManager::class);
		$this->sharingRestrictionService = $this->createMock(SharingRestrictionService::class);
		$this->eventDispatcher = $this->createMock(IEventDispatcher::class);

		$this->textBlockService = new TextBlockService(
			$this->textBlockMapper,
			$this->textBlockShareMapper,
			$this->groupManager,
			$this->userManager,
			$this->sharingRestrictionService,
			$this->eventDispatcher,
		);
	}

	private function allowSharing(): void {
		$this->sharingRestrictionService->method('canShareWithUser')->willReturn(true);
		$this->sharingRestrictionService->method('canShareWithGroup')->willReturn(true);
	}

	private function expectShareAuditEvent(string $operation, string $message, string $shareType, string $sharedWith): void {
		$this->eventDispatcher->expects($this->once())
			->method('dispatchTyped')
			->with($this->callback(fn (CriticalActionPerformedEvent $event): bool => AuditEvents::hasOperation($event, $operation)
				&& $event->getLogMessage() === $message
				&& $event->getParameters() === [
					'textBlockId' => 1,
					'shareType' => $shareType,
					'sharedWith' => $sharedWith,
				]));
	}

	public function testFindAll(): void {
		$userId = 'bob';
		$textBlocks = [new TextBlock(), new TextBlock()];

		$this->textBlockMapper->expects($this->once())
			->method('findAll')
			->with($userId)
			->willReturn($textBlocks);

		$result = $this->textBlockService->findAll($userId);

		$this->assertSame($textBlocks, $result);
	}

	public function testCreate(): void {
		$userId = 'bob';
		$title = 'Test Text Block';
		$content = '<p>This is content</p>';
		$textBlock = new TextBlock();

		$this->textBlockMapper->expects($this->once())
			->method('insert')
			->willReturnCallback(function (TextBlock $s) use ($userId, $title, $content, $textBlock): TextBlock {
				$this->assertSame($userId, $s->getOwner());
				$this->assertSame($title, $s->getTitle());
				$this->assertSame($content, $s->getContent());
				$this->assertSame('This is content', $s->getPreview());
				return $textBlock;
			});

		$result = $this->textBlockService->create($userId, $title, $content);

		$this->assertSame($textBlock, $result);
	}

	public function testUpdate(): void {
		$textBlockId = 1;
		$userId = 'bob';
		$title = 'Updated Title';
		$content = 'Updated Content';
		$textBlock = new TextBlock();
		$textBlock->setId($textBlockId);
		$textBlock->setOwner($userId);
		$this->textBlockMapper->expects($this->once())
			->method('update')
			->willReturnCallback(function (TextBlock $s) use ($title, $content, $textBlock): TextBlock {
				$this->assertSame($title, $s->getTitle());
				$this->assertSame($content, $s->getContent());
				return $textBlock;
			});

		$result = $this->textBlockService->update($textBlock, $userId, $title, $content);

		$this->assertSame($textBlock, $result);
	}

	public function testDelete(): void {
		$textBlockId = 1;
		$userId = 'bob';
		$textBlock = new TextBlock();

		$this->textBlockMapper->expects($this->once())
			->method('find')
			->with($textBlockId, $userId)
			->willReturn($textBlock);

		$this->textBlockMapper->expects($this->once())
			->method('delete')
			->with($textBlock);

		$this->textBlockShareMapper->expects($this->once())
			->method('deleteByTextBlockId')
			->with($textBlockId);

		$this->textBlockService->delete($textBlockId, $userId);
	}

	public function testDeleteTextBlockDoesNotExist(): void {
		$textBlockId = 1;
		$userId = 'bob';

		$this->textBlockMapper->expects($this->once())
			->method('find')
			->with($textBlockId, $userId)
			->willThrowException(new \OCP\AppFramework\Db\DoesNotExistException('Text block does not exist'));

		$this->expectException(\OCP\AppFramework\Db\DoesNotExistException::class);
		$this->expectExceptionMessage('Text block does not exist');

		$this->textBlockService->delete($textBlockId, $userId);
	}

	public function testShare(): void {
		$textBlockId = 1;
		$shareWith = 'alice';
		$this->allowSharing();

		$this->userManager->expects($this->once())
			->method('get')
			->with($shareWith)
			->willReturn($this->createStub(\OCP\IUser::class));

		$this->textBlockShareMapper->expects($this->once())
			->method(constraint: 'shareExists')
			->with($textBlockId, $shareWith)
			->willReturn(false);

		$this->textBlockShareMapper->expects($this->once())
			->method('insert')
			->with($this->callback(function (TextBlockShare $s) use ($textBlockId, $shareWith): bool {
				$this->assertSame($textBlockId, $s->getTextBlockId());
				$this->assertSame($shareWith, $s->getShareWith());
				$this->assertSame(TextBlockShare::TYPE_USER, $s->getType());
				return true;
			}));
		$this->expectShareAuditEvent('mail.text_block_share.created', 'Text block %s was shared with %s "%s"', TextBlockShare::TYPE_USER, $shareWith);

		$this->textBlockService->share($textBlockId, 'bob', $shareWith);
	}

	public function testShareExits(): void {
		$this->eventDispatcher->expects($this->never())->method('dispatchTyped');
		$textBlockId = 1;
		$shareWith = 'alice';
		$this->allowSharing();

		$this->userManager->expects($this->once())
			->method('get')
			->with($shareWith)
			->willReturn($this->createStub(\OCP\IUser::class));

		$this->textBlockShareMapper->expects($this->once())
			->method('shareExists')
			->with($textBlockId, $shareWith)
			->willReturn(true);

		$this->expectException(\OCA\Mail\Exception\ShareeAlreadyExistsException::class);

		$this->textBlockService->share($textBlockId, 'bob', $shareWith);
	}

	public function testShareShareeDoesntExits(): void {
		$textBlockId = 1;
		$shareWith = 'alice';

		$this->userManager->expects($this->once())
			->method('get')
			->with($shareWith)
			->willReturn(null);

		$this->expectException(\OCA\Mail\Exception\UserNotFoundException::class);
		$this->expectExceptionMessage('Sharee does not exist');

		$this->textBlockService->share($textBlockId, 'bob', $shareWith);
	}

	public function testShareWithGroupGroupDoesNotExist(): void {
		$textBlockId = 1;
		$groupId = 'nonexistent-group';

		$this->groupManager->expects($this->once())
			->method('groupExists')
			->with($groupId)
			->willReturn(false);

		$this->expectException(\OCA\Mail\Exception\UserNotFoundException::class);
		$this->expectExceptionMessage('Group does not exist');

		$this->textBlockService->shareWithGroup($textBlockId, 'bob', $groupId);
	}

	public function testShareWithGroupAlreadyExists(): void {
		$this->eventDispatcher->expects($this->never())->method('dispatchTyped');
		$textBlockId = 1;
		$groupId = 'existing-group';
		$this->allowSharing();

		$this->groupManager->expects($this->once())
			->method('groupExists')
			->with($groupId)
			->willReturn(true);

		$this->textBlockShareMapper->expects($this->once())
			->method('shareExists')
			->with($textBlockId, $groupId)
			->willReturn(true);

		$this->expectException(\OCA\Mail\Exception\ShareeAlreadyExistsException::class);

		$this->textBlockService->shareWithGroup($textBlockId, 'bob', $groupId);
	}

	public function testShareWithGroup(): void {
		$textBlockId = 1;
		$groupId = 'valid-group';
		$this->allowSharing();

		$this->groupManager->expects($this->once())
			->method('groupExists')
			->with($groupId)
			->willReturn(true);

		$this->textBlockShareMapper->expects($this->once())
			->method('shareExists')
			->with($textBlockId, $groupId)
			->willReturn(false);

		$this->textBlockShareMapper->expects($this->once())
			->method('insert')
			->with($this->callback(function (TextBlockShare $share) use ($textBlockId, $groupId): bool {
				$this->assertSame($textBlockId, $share->getTextBlockId());
				$this->assertSame($groupId, $share->getShareWith());
				$this->assertSame(TextBlockShare::TYPE_GROUP, $share->getType());
				return true;
			}));
		$this->expectShareAuditEvent('mail.text_block_share.created', 'Text block %s was shared with %s "%s"', TextBlockShare::TYPE_GROUP, $groupId);

		$this->textBlockService->shareWithGroup($textBlockId, 'bob', $groupId);
	}

	public function testShareRestricted(): void {
		$sharee = $this->createStub(IUser::class);
		$this->userManager->method('get')->with('alice')->willReturn($sharee);
		$this->sharingRestrictionService->expects($this->once())
			->method('canShareWithUser')
			->with('bob', $sharee)
			->willReturn(false);
		$this->textBlockShareMapper->expects($this->never())->method('insert');

		$this->expectException(UserNotFoundException::class);
		$this->expectExceptionMessage('Sharee does not exist');

		$this->textBlockService->share(1, 'bob', 'alice');
	}

	public function testShareWithGroupRestricted(): void {
		$this->groupManager->method('groupExists')->with('group-a')->willReturn(true);
		$this->sharingRestrictionService->expects($this->once())
			->method('canShareWithGroup')
			->with('bob', 'group-a')
			->willReturn(false);
		$this->textBlockShareMapper->expects($this->never())->method('insert');

		$this->expectException(UserNotFoundException::class);
		$this->expectExceptionMessage('Group does not exist');

		$this->textBlockService->shareWithGroup(1, 'bob', 'group-a');
	}

	public function testUnshare(): void {
		$textBlockId = 1;
		$shareWith = 'alice';
		$textBlockShare = new TextBlockShare();
		$textBlockShare->setTextBlockId($textBlockId);
		$textBlockShare->setShareWith($shareWith);
		$textBlockShare->setType(TextBlockShare::TYPE_USER);

		$this->textBlockShareMapper->expects($this->once())
			->method('find')
			->with($textBlockId, $shareWith)
			->willReturn($textBlockShare);

		$this->textBlockShareMapper->expects($this->once())
			->method('delete')
			->with($textBlockShare);
		$this->expectShareAuditEvent('mail.text_block_share.deleted', 'Text block %s was no longer shared with %s "%s"', TextBlockShare::TYPE_USER, $shareWith);

		$this->textBlockService->unshare($textBlockId, $shareWith);
	}

	public function testFindAllSharedWithMe(): void {
		$userId = 'alice';
		$user = $this->createStub(\OCP\IUser::class);
		$shares = [new TextBlockShare(), new TextBlockShare()];

		$this->userManager->expects($this->once())
			->method('get')
			->with($userId)
			->willReturn($user);
		$this->groupManager->expects($this->once())
			->method('getUserGroupIds')
			->with($user)
			->willReturn([]);

		$this->textBlockMapper->expects($this->once())
			->method('findSharedWithMe')
			->with($userId, [])
			->willReturn($shares);

		$result = $this->textBlockService->findAllSharedWithMe($userId);

		$this->assertSame($shares, $result);
	}

	public function testFindAllSharedWithMeNoUser(): void {
		$userId = 'alice';
		$shares = [new TextBlockShare(), new TextBlockShare()];

		$this->userManager->expects($this->once())
			->method('get')
			->with($userId)
			->willReturn(null);

		$this->textBlockMapper->expects($this->never())
			->method('findSharedWithMe');

		$this->expectException(\OCA\Mail\Exception\UserNotFoundException::class);
		$this->textBlockService->findAllSharedWithMe($userId);

	}

	public function testFind(): void {
		$textBlockId = 1;
		$userId = 'alice';
		$textBlock = new TextBlock();

		$this->textBlockMapper->expects($this->once())
			->method('find')
			->with($textBlockId, $userId)
			->willReturn($textBlock);

		$result = $this->textBlockService->find($textBlockId, $userId);

		$this->assertSame($textBlock, $result);
	}

	public function testGetShares(): void {
		$textBlockId = 1;
		$shares = [new TextBlockShare(), new TextBlockShare()];

		$this->textBlockShareMapper->expects($this->once())
			->method('findTextBlockShares')
			->with($textBlockId)
			->willReturn($shares);

		$result = $this->textBlockService->getShares($textBlockId);

		$this->assertSame($shares, $result);
	}

	public function testDeleteByUserId(): void {
		$userId = 'toBeDeleted';
		$this->textBlockMapper->expects($this->once())
			->method('deleteByUserId')
			->with($userId);
		$this->textBlockService->deleteByUserId($userId);
	}

}
