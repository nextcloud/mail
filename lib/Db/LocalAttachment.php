<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2017 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Mail\Db;

use JsonSerializable;
use OCP\AppFramework\Db\Entity;
use ReturnTypeWillChange;

/**
 * @method string getUserId()
 * @method void setUserId(string $userId)
 * @method string getFileName()
 * @method string getMimeType()
 * @method void setMimeType(string $mimeType)
 * @method string|null getContentId()
 * @method void setContentId(?string $contentId)
 * @method string|null getDisposition()
 * @method void setDisposition(?string $disposition)
 * @method int|null getCreatedAt()
 * @method void setCreatedAt(int $createdAt)
 * @method int|null getLocalMessageId()
 * @method void setLocalMessageId(int $localMessageId)
 */
class LocalAttachment extends Entity implements JsonSerializable {
	public const DISPOSITION_ATTACHMENT = 'attachment';
	public const DISPOSITION_INLINE = 'inline';
	public const DISPOSITION_OMIT = null;
	public const FILE_NAME_MAX_LENGTH = 255;
	private const FILE_EXTENSION_MAX_LENGTH = 16;

	/** @var string */
	protected $userId;

	/** @var string */
	protected $fileName;

	/** @var string */
	protected $mimeType;

	/** @var ?string */
	protected $contentId;

	/** @var ?string */
	protected $disposition;

	/** @var int|null */
	protected $createdAt;

	/** @var int|null */
	protected $localMessageId;

	private ?int $size = null;

	public function setSize(int $size): void {
		$this->size = $size;
	}

	public function getSize(): ?int {
		return $this->size;
	}

	public function setFileName(string $fileName): void {
		$this->setter('fileName', [self::truncateFileName($fileName)]);
	}

	private static function truncateFileName(string $fileName): string {
		if (mb_strlen($fileName) <= self::FILE_NAME_MAX_LENGTH) {
			return $fileName;
		}

		$dot = mb_strrpos($fileName, '.');
		$extension = $dot === false || $dot === 0 ? '' : mb_substr($fileName, $dot);
		if ($extension === '' || mb_strlen($extension) > self::FILE_EXTENSION_MAX_LENGTH) {
			return mb_substr($fileName, 0, self::FILE_NAME_MAX_LENGTH);
		}

		return mb_substr($fileName, 0, self::FILE_NAME_MAX_LENGTH - mb_strlen($extension)) . $extension;
	}

	#[\Override]
	#[ReturnTypeWillChange]
	public function jsonSerialize() {
		return [
			'id' => $this->id,
			'type' => 'local',
			'fileName' => $this->fileName,
			'mimeType' => $this->mimeType,
			'size' => $this->size,
			'contentId' => $this->contentId,
			'disposition' => $this->disposition,
			'createdAt' => $this->createdAt,
			'localMessageId' => $this->localMessageId
		];
	}

	public function isDispositionAttachmentOrInline(): bool {
		return $this->disposition === self::DISPOSITION_ATTACHMENT || $this->disposition === self::DISPOSITION_INLINE;
	}
}
