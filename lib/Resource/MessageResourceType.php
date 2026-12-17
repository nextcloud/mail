<?php

declare(strict_types=1);

/*
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Resource;

use NCU\Resource\IResourceType;
use NCU\Resource\Permission\AccessEntry;
use NCU\Resource\Permission\CorePermission;
use OCA\Mail\Db\LocalMessageMapper;
use OCA\Mail\Db\MessageMapper;
use OCA\Mail\Service\GovernanceLabelService;
use OCP\Actor\Actor;
use OCP\Actor\PrincipalType;
use OCP\IL10N;
use function array_keys;
use function in_array;
use function strlen;

/**
 * A sent mail with all its copies, the ID of the resource is the governance reference signed into the mail.
 *
 * The sender has every permission, every other user holding a copy may read, download and forward it.
 */
class MessageResourceType implements IResourceType {
	public const ID = 'mail:message';

	public function __construct(
		private IL10N $l10n,
		private MessageMapper $messageMapper,
		private LocalMessageMapper $localMessageMapper,
	) {
	}

	#[\Override]
	public function getId(): string {
		return self::ID;
	}

	#[\Override]
	public function getDisplayName(): string {
		return $this->l10n->t('Email');
	}

	#[\Override]
	public function getPermissionIds(): array {
		return [
			CorePermission::Read->value,
			CorePermission::DOWNLOAD,
			CorePermission::Update->value,
			CorePermission::Delete->value,
			CorePermission::Share->value,
		];
	}

	#[\Override]
	public function getAccess(Actor $actor, array $resources): array {
		$principal = $actor->principal;
		if ($principal->type !== PrincipalType::User || $principal->origin !== null) {
			return [];
		}

		$keysByRef = [];
		foreach ($resources as $resource) {
			if (strlen($resource->id) === GovernanceLabelService::REF_LENGTH) {
				$keysByRef[$resource->id] = $resource->key();
			}
		}
		if ($keysByRef === []) {
			return [];
		}

		$userId = $principal->id;
		$refs = array_keys($keysByRef);
		$sender = [$this->getAccessEntry($userId, true)];
		$recipient = [$this->getAccessEntry($userId, false)];

		$access = [];
		foreach ($this->localMessageMapper->findGovernanceRefsByUserId($userId, $refs) as $ref) {
			if (isset($keysByRef[$ref])) {
				$access[$keysByRef[$ref]] = $sender;
			}
		}
		foreach ($this->messageMapper->findGovernanceSendersByUserId($userId, $refs) as $ref => $senders) {
			$key = $keysByRef[$ref] ?? null;
			if ($key !== null && !isset($access[$key])) {
				$access[$key] = in_array($userId, $senders, true) ? $sender : $recipient;
			}
		}

		return $access;
	}

	/**
	 * Access of a user holding a copy of the mail, only the sender may change it.
	 *
	 * @param non-empty-string $userId
	 */
	public function getAccessEntry(string $userId, bool $isSender): AccessEntry {
		return new AccessEntry(
			AccessEntry::RECIPIENT_USER,
			$userId,
			$isSender ? $this->getPermissionIds() : [CorePermission::Read->value, CorePermission::DOWNLOAD, CorePermission::Share->value],
		);
	}
}
