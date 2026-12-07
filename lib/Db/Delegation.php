<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Db;

use JsonSerializable;
use OCP\AppFramework\Db\Entity;
use ReturnTypeWillChange;

/**
 * @method int getAccountId()
 * @method void setAccountId(int $accountId)
 * @method string getUserId()
 * @method void setUserId(string $userId)
 * @method void setSignature(string|null $signature)
 * @method string|null getSignature()
 * @method void setSignatureOverride(bool $signatureOverride)
 * @method bool|null getSignatureOverride()
 */
class Delegation extends Entity implements JsonSerializable {
	protected $accountId;
	protected $userId;
	protected $signature;
	protected $signatureOverride;

	private ?string $displayName = null;

	public function __construct() {
		$this->addType('userId', 'string');
		$this->addType('accountId', 'integer');
		$this->addType('signature', 'string');
		$this->addType('signatureOverride', 'boolean');
	}

	public function hasSignatureOverride(): bool {
		return $this->getSignatureOverride() === true;
	}

	public function getDisplayName(): ?string {
		return $this->displayName;
	}

	public function setDisplayName(?string $displayName): void {
		$this->displayName = $displayName;
	}

	#[\Override]
	#[ReturnTypeWillChange]
	public function jsonSerialize() {
		return [
			'id' => $this->getId(),
			'accountId' => $this->getAccountId(),
			'userId' => $this->getUserId(),
			'displayName' => $this->displayName ?? $this->getUserId(),
		];
	}
}
