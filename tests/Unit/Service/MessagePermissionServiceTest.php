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
use OCA\Mail\Db\Message;
use OCA\Mail\Db\MessageMapper;
use OCA\Mail\Resource\MessageResourceType;
use OCA\Mail\Service\MessagePermissionService;
use OCP\Actor\Actor;
use OCP\IL10N;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Container\ContainerInterface;

class MessagePermissionServiceTest extends TestCase {
	private IPermissionManager&MockObject $permissionManager;
	private MessagePermissionService $service;

	protected function setUp(): void {
		parent::setUp();

		$this->permissionManager = $this->createMock(IPermissionManager::class);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')
			->with(IPermissionManager::class)
			->willReturn($this->permissionManager);
		$this->service = new MessagePermissionService(
			$container,
			new MessageResourceType($this->createMock(IL10N::class), $this->createMock(MessageMapper::class)),
		);
	}

	private function createMessage(int $id): Message {
		$message = new Message();
		$message->setId($id);
		return $message;
	}

	/**
	 * @param list<int> $restrictedIds
	 */
	private function restrictDownload(array $restrictedIds): void {
		$this->permissionManager->method('checkAll')
			->willReturnCallback(static function (Actor $actor, array $accesses) use ($restrictedIds): array {
				$result = [];
				/** @var ResourceAccess $access */
				foreach ($accesses as $access) {
					$permissionIds = [];
					foreach ($access->entries ?? [] as $entry) {
						$permissionIds = [...$permissionIds, ...$entry->permissionIds];
					}
					if (in_array((int)$access->resource->id, $restrictedIds, true)) {
						$permissionIds = array_values(array_diff($permissionIds, [CorePermission::DOWNLOAD]));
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

	public function testCanDownloadPassesOwnerAccess(): void {
		$this->permissionManager->expects(self::once())
			->method('checkAll')
			->with(
				self::callback(static fn (Actor $actor): bool => $actor->principal->id === 'alice'),
				self::callback(static function (array $accesses): bool {
					/** @var list<ResourceAccess> $accesses */
					return count($accesses) === 1
						&& $accesses[0]->resource->key() === 'mail:message/12'
						&& $accesses[0]->entries !== null
						&& $accesses[0]->entries[0]->recipientKind === AccessEntry::RECIPIENT_USER
						&& $accesses[0]->entries[0]->recipientId === 'alice'
						&& in_array(CorePermission::DOWNLOAD, $accesses[0]->entries[0]->permissionIds, true);
				}),
			)
			->willReturn(['mail:message/12' => new EffectivePermissions([CorePermission::DOWNLOAD])]);

		$canDownload = $this->service->canDownload('alice', $this->createMessage(12));

		self::assertTrue($canDownload);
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

	public function testApplyDownloadAllowed(): void {
		$this->restrictDownload([13]);
		$allowed = $this->createMessage(12);
		$restricted = $this->createMessage(13);

		$this->service->applyDownloadAllowed('alice', [$allowed, $restricted]);

		self::assertTrue($allowed->isDownloadAllowed());
		self::assertFalse($restricted->isDownloadAllowed());
		self::assertFalse($restricted->jsonSerialize()['downloadAllowed']);
	}

	public function testApplyDownloadAllowedWithoutMessages(): void {
		$this->permissionManager->expects(self::never())
			->method('checkAll');

		$this->service->applyDownloadAllowed('alice', []);
	}
}
