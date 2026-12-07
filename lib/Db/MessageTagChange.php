<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Db;

use OCP\AppFramework\Db\Entity;

/**
 * @method string getUserId()
 * @method void setUserId(string $userId)
 * @method string getMessageId()
 * @method void setMessageId(string $messageId)
 * @method int getChangedAt()
 * @method void setChangedAt(int $changedAt)
 */
class MessageTagChange extends Entity {
	/** @var string */
	protected $userId;

	/** @var string */
	protected $messageId;

	/** @var int */
	protected $changedAt;

	public function __construct() {
		$this->addType('changedAt', 'integer');
	}
}
