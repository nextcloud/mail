<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Db;

use OCP\AppFramework\Db\Entity;

/**
 * @method int getDelegationId()
 * @method void setDelegationId(int $delegationId)
 * @method int getAliasId()
 * @method void setAliasId(int $aliasId)
 * @method string|null getSignature()
 * @method void setSignature(string|null $signature)
 */
class DelegationAliasSignature extends Entity {
	protected $delegationId;
	protected $aliasId;
	protected $signature;

	public function __construct() {
		$this->addType('delegationId', 'integer');
		$this->addType('aliasId', 'integer');
		$this->addType('signature', 'string');
	}
}
