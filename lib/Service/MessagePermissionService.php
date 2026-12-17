<?php

declare(strict_types=1);

/*
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Service;

use InvalidArgumentException;
use NCU\Resource\Permission\CorePermission;
use NCU\Resource\Permission\EffectivePermissions;
use NCU\Resource\Permission\IPermissionManager;
use NCU\Resource\Permission\ResourceAccess;
use NCU\Resource\ResourceReference;
use OCA\Mail\Attachment;
use OCA\Mail\Db\Message;
use OCA\Mail\Db\MessageMapper;
use OCA\Mail\Resource\MessageResourceType;
use OCP\Actor\Actor;
use OCP\Actor\Principal;
use Psr\Container\ContainerInterface;
use function array_values;
use function in_array;
use function interface_exists;

/**
 * Checks the permissions other apps, e.g. the governance app, leave on the messages of a user.
 *
 * The messages passed have to belong to an account of the user. Messages without a governance
 * reference are not a resource other apps can restrict.
 */
class MessagePermissionService {
	public function __construct(
		private ContainerInterface $container,
		private MessageMapper $messageMapper,
	) {
	}

	/**
	 * Whether the user may take the message or its attachments out of Mail,
	 * e.g. download, export or print them.
	 */
	public function canDownload(string $userId, Message $message): bool {
		$permissions = $this->getPermissions($userId, [$message])[$message->getId()] ?? null;
		return $permissions?->isAllowed(CorePermission::DOWNLOAD) ?? true;
	}

	/**
	 * Whether the user may download the attachment. Inline parts referenced by the
	 * HTML body can always be fetched, as they are displayed with the message.
	 */
	public function canDownloadAttachment(string $userId, Message $message, Attachment $attachment): bool {
		return $attachment->isInlineImage() || $this->canDownload($userId, $message);
	}

	/**
	 * Whether the user may send the message as an attachment to others.
	 */
	public function canForwardAsAttachment(string $userId, Message $message): bool {
		$permissions = $this->getPermissions($userId, [$message])[$message->getId()] ?? null;
		return $permissions === null
			|| ($permissions->isAllowed(CorePermission::DOWNLOAD) && $permissions->isAllowed(CorePermission::Share));
	}

	/**
	 * Whether the user may send the attachment to others. Inline parts referenced by the
	 * HTML body are sent with the quoted body, e.g. of a reply.
	 */
	public function canForwardAttachment(string $userId, Message $message, Attachment $attachment): bool {
		return $attachment->isInline() || $this->canForwardAsAttachment($userId, $message);
	}

	/**
	 * Whether the user may forward the mails with the governance references.
	 *
	 * @param list<non-empty-string> $refs
	 */
	public function canForward(string $userId, array $refs): bool {
		if ($refs === []) {
			return true;
		}

		$sendersByRef = [];
		$senders = $this->messageMapper->findGovernanceSendersByUserId($userId, $refs);
		foreach ($refs as $ref) {
			$refSenders = $senders[$ref] ?? [];
			$sendersByRef[$ref] = in_array($userId, $refSenders, true) ? $userId : ($refSenders[0] ?? null);
		}

		foreach ($this->check($userId, $sendersByRef) as $permissions) {
			if (!$permissions->isAllowed(CorePermission::Share)) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Set whether the user may download and forward each of the messages.
	 *
	 * @param Message[] $messages
	 */
	public function applyPermissions(string $userId, array $messages): void {
		$permissions = $this->getPermissions($userId, $messages);
		foreach ($messages as $message) {
			$messagePermissions = $permissions[$message->getId()] ?? null;
			$message->setDownloadAllowed($messagePermissions?->isAllowed(CorePermission::DOWNLOAD) ?? true);
			$message->setForwardAllowed($messagePermissions?->isAllowed(CorePermission::Share) ?? true);
		}
	}

	/**
	 * @param Message[] $messages
	 * @return array<int, EffectivePermissions> by message ID, only for messages other apps can restrict
	 */
	private function getPermissions(string $userId, array $messages): array {
		$sendersByRef = [];
		foreach ($messages as $message) {
			$ref = $message->getGovernanceRef();
			if ($ref !== null) {
				$sendersByRef[$ref] = $message->getGovernanceSender();
			}
		}

		$permissionsByRef = $this->check($userId, $sendersByRef);
		$permissions = [];
		foreach ($messages as $message) {
			$ref = $message->getGovernanceRef();
			if ($ref !== null && isset($permissionsByRef[$ref])) {
				$permissions[$message->getId()] = $permissionsByRef[$ref];
			}
		}

		return $permissions;
	}

	/**
	 * @param array<string, ?string> $sendersByRef sender of the mail by governance reference
	 * @return array<string, EffectivePermissions> by governance reference, empty if no app restricts messages
	 * @throws InvalidArgumentException
	 */
	private function check(string $userId, array $sendersByRef): array {
		if ($sendersByRef === []) {
			return [];
		}
		$permissionManager = $this->getPermissionManager();
		if ($permissionManager === null) {
			return [];
		}
		if ($userId === '') {
			throw new InvalidArgumentException('Message permissions need a user');
		}

		$resourceType = $this->container->get(MessageResourceType::class);
		$accesses = [];
		foreach ($sendersByRef as $ref => $sender) {
			$ref = (string)$ref;
			if ($ref === '') {
				continue;
			}
			$accesses[$ref] = ResourceAccess::entries(
				new ResourceReference(MessageResourceType::ID, $ref, $sender === null || $sender === '' ? null : Principal::user($sender)),
				[$resourceType->getAccessEntry($userId, $sender === $userId)],
			);
		}
		if ($accesses === []) {
			return [];
		}

		$permissions = $permissionManager->checkAll(Actor::of(Principal::user($userId)), array_values($accesses));
		$permissionsByRef = [];
		foreach ($accesses as $ref => $access) {
			$permissionsByRef[$ref] = $permissions[$access->resource->key()];
		}

		return $permissionsByRef;
	}

	private function getPermissionManager(): ?IPermissionManager {
		if (!interface_exists(IPermissionManager::class)) {
			return null;
		}

		return $this->container->get(IPermissionManager::class);
	}
}
