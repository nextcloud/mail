<?php

declare(strict_types=1);

/*
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Service;

use InvalidArgumentException;
use NCU\Resource\Permission\CorePermission;
use NCU\Resource\Permission\IPermissionManager;
use NCU\Resource\Permission\ResourceAccess;
use NCU\Resource\ResourceReference;
use OCA\Mail\Account;
use OCA\Mail\Attachment;
use OCA\Mail\Db\Mailbox;
use OCA\Mail\Db\Message;
use OCA\Mail\Exception\ClientException;
use OCA\Mail\Exception\ServiceException;
use OCA\Mail\Exception\SmimeDecryptException;
use OCA\Mail\Resource\MessageResourceType;
use OCP\Actor\Actor;
use OCP\Actor\Principal;
use Psr\Container\ContainerInterface;
use function in_array;
use function interface_exists;

/**
 * Checks the permissions other apps, e.g. the governance app, leave on the messages of a user.
 *
 * The messages passed have to belong to an account of the user.
 */
class MessagePermissionService {
	public function __construct(
		private ContainerInterface $container,
		private MailManager $mailManager,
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
	 *
	 * @throws ClientException
	 * @throws ServiceException
	 * @throws SmimeDecryptException
	 */
	public function canDownloadAttachment(string $userId, Account $account, Mailbox $mailbox, Message $message, Attachment $attachment): bool {
		if ($this->canDownload($userId, $message)) {
			return true;
		}

		$displayedIds = $this->mailManager
			->getImapMessage($account, $mailbox, $message, true)
			->getDisplayedInlineAttachmentIds($message->getId());
		return in_array($attachment->getId(), $displayedIds, true);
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
	 * Messages without a governance reference are not a resource other apps can restrict.
	 *
	 * @param Message[] $messages
	 * @return array<int, bool> by message ID
	 * @throws InvalidArgumentException
	 */
	private function checkDownload(string $userId, array $messages): array {
		$allowed = [];
		foreach ($messages as $message) {
			$allowed[$message->getId()] = true;
		}

		$permissionManager = $this->getPermissionManager();
		if ($permissionManager === null) {
			return $allowed;
		}
		if ($userId === '') {
			throw new InvalidArgumentException('Message permissions need a user');
		}

		$resourceType = $this->container->get(MessageResourceType::class);
		$refs = [];
		$accesses = [];
		foreach ($messages as $message) {
			$ref = $message->getGovernanceRef();
			if ($ref === null || $ref === '') {
				continue;
			}
			$refs[$message->getId()] = $ref;
			if (isset($accesses[$ref])) {
				continue;
			}
			$sender = $message->getGovernanceSender();
			$accesses[$ref] = ResourceAccess::entries(
				new ResourceReference(MessageResourceType::ID, $ref, $sender === null || $sender === '' ? null : Principal::user($sender)),
				[$resourceType->getAccessEntry($userId, $sender === $userId)],
			);
		}
		if ($accesses === []) {
			return $allowed;
		}

		$permissions = $permissionManager->checkAll(Actor::of(Principal::user($userId)), array_values($accesses));
		foreach ($refs as $messageId => $ref) {
			$allowed[$messageId] = $permissions[$accesses[$ref]->resource->key()]->isAllowed(CorePermission::DOWNLOAD);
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
