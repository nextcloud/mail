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
use OCA\Mail\Db\MessageMapper;
use OCP\Actor\Actor;
use OCP\Actor\PrincipalType;
use OCP\IL10N;
use function array_keys;
use function ctype_digit;

/**
 * Messages of a mailbox, the ID of the resource is the database ID of the message.
 */
class MessageResourceType implements IResourceType {
	public const ID = 'mail:message';

	public function __construct(
		private IL10N $l10n,
		private MessageMapper $messageMapper,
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
		];
	}

	/**
	 * Only the local user owning the account of a message has access to it.
	 */
	#[\Override]
	public function getAccess(Actor $actor, array $resources): array {
		$principal = $actor->principal;
		if ($principal->type !== PrincipalType::User || $principal->origin !== null) {
			return [];
		}

		$keysById = [];
		foreach ($resources as $resource) {
			if (ctype_digit($resource->id)) {
				$keysById[(int)$resource->id] = $resource->key();
			}
		}

		$access = [];
		foreach ($this->messageMapper->findIdsByUserId($principal->id, array_keys($keysById)) as $id) {
			$access[$keysById[$id]] = [$this->getOwnerAccess($principal->id)];
		}

		return $access;
	}

	/**
	 * Access of the user owning the account of a message.
	 */
	public function getOwnerAccess(string $userId): AccessEntry {
		return new AccessEntry(AccessEntry::RECIPIENT_USER, $userId, $this->getPermissionIds());
	}
}
