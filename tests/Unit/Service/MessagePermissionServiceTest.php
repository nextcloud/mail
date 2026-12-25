<?php

declare(strict_types=1);

/*
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\Service;

use ChristophWurst\Nextcloud\Testing\TestCase;
use NCU\Resource\Permission\AccessEntry;
use NCU\Resource\Permission\CorePermission;
use NCU\Resource\Permission\EffectivePermissions;
use NCU\Resource\Permission\IPermissionManager;
use NCU\Resource\Permission\ResourceAccess;
use OCA\Mail\Attachment;
use OCA\Mail\Db\LocalMessageMapper;
use OCA\Mail\Db\Message;
use OCA\Mail\Db\MessageMapper;
use OCA\Mail\Resource\MessageResourceType;
use OCA\Mail\Service\MessagePermissionService;
use OCP\Actor\Actor;
use OCP\Actor\Principal;
use OCP\IL10N;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Container\ContainerInterface;

final class MessagePermissionServiceTest extends TestCase {
	private IPermissionManager&MockObject $permissionManager;
	private MessageMapper&MockObject $messageMapper;
	private MessagePermissionService $service;

	protected function setUp(): void {
		parent::setUp();

		if (!interface_exists(IPermissionManager::class)) {
			$this->markTestSkipped();
		}

		$this->permissionManager = $this->createMock(IPermissionManager::class);
		$resourceType = new MessageResourceType($this->createMock(IL10N::class), $this->createMock(MessageMapper::class), $this->createMock(LocalMessageMapper::class));
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')
			->willReturnCallback(fn (string $id): object => match ($id) {
				IPermissionManager::class => $this->permissionManager,
				MessageResourceType::class => $resourceType,
			});
		$this->messageMapper = $this->createMock(MessageMapper::class);
		$this->service = new MessagePermissionService($container, $this->messageMapper);
	}

	private function createMessage(int $id, ?string $sender = 'bob'): Message {
		$message = new Message();
		$message->setId($id);
		if ($sender !== null) {
			$message->setGovernanceRef(self::ref($id));
			$message->setGovernanceSender($sender);
		}
		return $message;
	}

	private static function ref(int $id): string {
		return str_pad((string)$id, 32, 'r');
	}

	/**
	 * @param list<int> $restrictedIds
	 */
	private function restrictDownload(array $restrictedIds): void {
		$this->restrict($restrictedIds, CorePermission::DOWNLOAD);
	}

	/**
	 * @param list<int> $restrictedIds
	 */
	private function restrict(array $restrictedIds, string $permissionId): void {
		$this->permissionManager->method('checkAll')
			->willReturnCallback(static function (Actor $actor, array $accesses) use ($restrictedIds, $permissionId): array {
				$result = [];
				/** @var ResourceAccess $access */
				foreach ($accesses as $access) {
					$permissionIds = [];
					foreach ($access->entries ?? [] as $entry) {
						$permissionIds = [...$permissionIds, ...$entry->permissionIds];
					}
					if (in_array((int)rtrim($access->resource->id, 'r'), $restrictedIds, true)) {
						$permissionIds = array_values(array_diff($permissionIds, [$permissionId]));
					}
					$result[$access->resource->key()] = new EffectivePermissions($permissionIds);
				}
				return $result;
			});
	}

	public function testCanDownload(): void {
		$this->restrictDownload([]);

		$canDownload = $this->service->canDownload('alice', $this->createMessage(12));

		self::assertTrue($canDownload);
	}

	public function testCanDownloadRestricted(): void {
		$this->restrictDownload([12]);

		$canDownload = $this->service->canDownload('alice', $this->createMessage(12));

		self::assertFalse($canDownload);
	}

	public function testCanDownloadPassesRecipientAccessAndSender(): void {
		$key = MessageResourceType::ID . '/' . self::ref(12);
		$this->permissionManager->expects(self::once())
			->method('checkAll')
			->with(
				self::callback(static fn (Actor $actor): bool => $actor->principal->id === 'alice'),
				self::callback(static function (array $accesses) use ($key): bool {
					/** @var list<ResourceAccess> $accesses */
					return count($accesses) === 1
						&& $accesses[0]->resource->key() === $key
						&& $accesses[0]->resource->owner?->equals(Principal::user('bob')) === true
						&& $accesses[0]->entries !== null
						&& $accesses[0]->entries[0]->recipientKind === AccessEntry::RECIPIENT_USER
						&& $accesses[0]->entries[0]->recipientId === 'alice'
						&& $accesses[0]->entries[0]->permissionIds === [CorePermission::Read->value, CorePermission::DOWNLOAD, CorePermission::Share->value];
				}),
			)
			->willReturn([$key => new EffectivePermissions([CorePermission::DOWNLOAD])]);

		$canDownload = $this->service->canDownload('alice', $this->createMessage(12));

		self::assertTrue($canDownload);
	}

	public function testUnlabelledMessagesAreNotChecked(): void {
		$this->permissionManager->expects(self::never())
			->method('checkAll');

		$canDownload = $this->service->canDownload('alice', $this->createMessage(12, null));

		self::assertTrue($canDownload);
	}

	public function testCopiesOfOneMailAreCheckedOnce(): void {
		$this->permissionManager->expects(self::once())
			->method('checkAll')
			->with(self::anything(), self::countOf(1))
			->willReturn([MessageResourceType::ID . '/' . self::ref(12) => new EffectivePermissions([])]);
		$inbox = $this->createMessage(12);
		$archive = $this->createMessage(12);
		$archive->setId(13);

		$this->service->applyPermissions('alice', [$inbox, $archive]);

		self::assertFalse($inbox->isDownloadAllowed());
		self::assertFalse($archive->isDownloadAllowed());
	}

	public function testCanDownloadInlineAttachmentOfRestrictedMessage(): void {
		$this->restrictDownload([12]);
		$attachment = new Attachment('2', null, 'image/png', 'bytes', 5, '<logo@example.com>', 'inline');

		$canDownload = $this->service->canDownloadAttachment('alice', $this->createMessage(12), $attachment);

		self::assertTrue($canDownload);
	}

	public function testCanDownloadAttachmentOfRestrictedMessage(): void {
		$this->restrictDownload([12]);
		$attachment = new Attachment('2', 'report.pdf', 'application/pdf', 'bytes', 5, '<report@example.com>', 'attachment');

		$canDownload = $this->service->canDownloadAttachment('alice', $this->createMessage(12), $attachment);

		self::assertFalse($canDownload);
	}

	public function testApplyPermissionsRestrictsDownload(): void {
		$this->restrictDownload([13]);
		$allowed = $this->createMessage(12);
		$restricted = $this->createMessage(13);

		$this->service->applyPermissions('alice', [$allowed, $restricted]);

		self::assertTrue($allowed->isDownloadAllowed());
		self::assertFalse($restricted->isDownloadAllowed());
		self::assertTrue($restricted->isForwardAllowed());
		self::assertFalse($restricted->jsonSerialize()['downloadAllowed']);
	}

	public function testApplyPermissionsRestrictsForwarding(): void {
		$this->restrict([13], CorePermission::Share->value);
		$allowed = $this->createMessage(12);
		$restricted = $this->createMessage(13);

		$this->service->applyPermissions('alice', [$allowed, $restricted]);

		self::assertTrue($allowed->isForwardAllowed());
		self::assertFalse($restricted->isForwardAllowed());
		self::assertTrue($restricted->isDownloadAllowed());
		self::assertFalse($restricted->jsonSerialize()['forwardAllowed']);
	}

	public function testApplyPermissionsWithoutMessages(): void {
		$this->permissionManager->expects(self::never())
			->method('checkAll');

		$this->service->applyPermissions('alice', []);
	}

	public function testCanForwardAsAttachmentRestrictedForwarding(): void {
		$this->restrict([12], CorePermission::Share->value);

		$canForward = $this->service->canForwardAsAttachment('alice', $this->createMessage(12));

		self::assertFalse($canForward);
	}

	public function testCanForwardAsAttachmentRestrictedDownload(): void {
		$this->restrictDownload([12]);

		$canForward = $this->service->canForwardAsAttachment('alice', $this->createMessage(12));

		self::assertFalse($canForward);
	}

	public function testCanForwardAsAttachment(): void {
		$this->restrict([], CorePermission::Share->value);

		$canForward = $this->service->canForwardAsAttachment('alice', $this->createMessage(12));

		self::assertTrue($canForward);
	}

	public function testCanForwardInlineAttachmentOfRestrictedMessage(): void {
		$this->restrict([12], CorePermission::Share->value);
		$attachment = new Attachment('2', null, 'image/png', 'bytes', 5, '<logo@example.com>', 'inline');

		$canForward = $this->service->canForwardAttachment('alice', $this->createMessage(12), $attachment);

		self::assertTrue($canForward);
	}

	public function testCanForwardAttachmentOfRestrictedMessage(): void {
		$this->restrict([12], CorePermission::Share->value);
		$attachment = new Attachment('2', 'report.pdf', 'application/pdf', 'bytes', 5, '<report@example.com>', 'attachment');

		$canForward = $this->service->canForwardAttachment('alice', $this->createMessage(12), $attachment);

		self::assertFalse($canForward);
	}

	public function testCanForwardRestricted(): void {
		$this->messageMapper->method('findGovernanceSendersByUserId')
			->willReturn([self::ref(12) => ['bob'], self::ref(13) => ['bob']]);
		$this->restrict([13], CorePermission::Share->value);

		$canForward = $this->service->canForward('alice', [self::ref(12), self::ref(13)]);

		self::assertFalse($canForward);
	}

	public function testCanForwardPassesSenderAccessOfOwnMail(): void {
		$this->messageMapper->expects(self::once())
			->method('findGovernanceSendersByUserId')
			->with('alice', [self::ref(12)])
			->willReturn([self::ref(12) => ['bob', 'alice']]);
		$key = MessageResourceType::ID . '/' . self::ref(12);
		$this->permissionManager->expects(self::once())
			->method('checkAll')
			->with(
				self::anything(),
				self::callback(static function (array $accesses): bool {
					/** @var list<ResourceAccess> $accesses */
					return count($accesses) === 1
						&& $accesses[0]->resource->owner?->equals(Principal::user('alice')) === true
						&& $accesses[0]->entries !== null
						&& in_array(CorePermission::Update->value, $accesses[0]->entries[0]->permissionIds, true);
				}),
			)
			->willReturn([$key => new EffectivePermissions([CorePermission::Share->value])]);

		$canForward = $this->service->canForward('alice', [self::ref(12)]);

		self::assertTrue($canForward);
	}

	public function testCanForwardWithoutReferences(): void {
		$this->messageMapper->expects(self::never())
			->method('findGovernanceSendersByUserId');
		$this->permissionManager->expects(self::never())
			->method('checkAll');

		$canForward = $this->service->canForward('alice', []);

		self::assertTrue($canForward);
	}
}
