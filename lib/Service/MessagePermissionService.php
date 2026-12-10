<?php

declare(strict_types=1);

/*
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Service;

use NCU\Resource\Permission\CorePermission;
use NCU\Resource\Permission\IPermissionManager;
use NCU\Resource\Permission\ResourceAccess;
use NCU\Resource\ResourceReference;
use OCA\Mail\Attachment;
use OCA\Mail\Db\Message;
use OCA\Mail\Resource\MessageResourceType;
use OCP\Actor\Actor;
use OCP\Actor\Principal;
use Psr\Container\ContainerInterface;
use function interface_exists;

/**
 * Checks the permissions other apps, e.g. the governance app, leave on the messages of a user.
 *
 * The messages passed have to belong to an account of the user.
 */
class MessagePermissionService {
	public function __construct(
		private ContainerInterface $container,
		private MessageResourceType $messageResourceType,
	) {
	}

	/**
	 * Whether the user may take the message or its attachments out of Mail,
	 * e.g. download, export, print or forward them as attachments.
	 */
	public function canDownload(string $userId, Message $message): bool {
		return $this->checkDownload($userId, [$message])[$message->getId()];
	}

	/**
	 * Whether the user may download the attachment. Inline parts referenced by the
	 * HTML body can always be fetched, as they are displayed with the message.
	 */
	public function canDownloadAttachment(string $userId, Message $message, Attachment $attachment): bool {
		return $attachment->isInline() || $this->canDownload($userId, $message);
	}

	/**
	 * Set whether the user may download each of the messages.
	 *
	 * @param Message[] $messages
	 */
	public function applyDownloadAllowed(string $userId, array $messages): void {
		$allowed = $this->checkDownload($userId, $messages);
		foreach ($messages as $message) {
			$message->setDownloadAllowed($allowed[$message->getId()]);
		}
	}

	/**
	 * @param Message[] $messages
	 * @return array<int, bool> by message ID
	 */
	private function checkDownload(string $userId, array $messages): array {
		$allowed = [];
		foreach ($messages as $message) {
			$allowed[$message->getId()] = true;
		}

		$permissionManager = $this->getPermissionManager();
		if ($permissionManager === null || $allowed === []) {
			return $allowed;
		}

		$ownerAccess = $this->messageResourceType->getOwnerAccess($userId);
		$accesses = [];
		foreach (array_keys($allowed) as $id) {
			$accesses[$id] = ResourceAccess::entries(
				new ResourceReference(MessageResourceType::ID, (string)$id),
				[$ownerAccess],
			);
		}

		$permissions = $permissionManager->checkAll(Actor::of(Principal::user($userId)), array_values($accesses));
		foreach ($accesses as $id => $access) {
			$allowed[$id] = $permissions[$access->resource->key()]->isAllowed(CorePermission::DOWNLOAD);
		}

		return $allowed;
	}

	private function getPermissionManager(): ?IPermissionManager {
		if (!interface_exists(IPermissionManager::class)) {
			return null;
		}

		return $this->container->get(IPermissionManager::class);
	}
}
