<?php

declare(strict_types=1);

/*
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\Resource;

use ChristophWurst\Nextcloud\Testing\TestCase;
use NCU\Resource\Permission\AccessEntry;
use NCU\Resource\Permission\CorePermission;
use NCU\Resource\ResourceReference;
use OCA\Mail\Db\MessageMapper;
use OCA\Mail\Resource\MessageResourceType;
use OCP\Actor\Actor;
use OCP\Actor\Principal;
use OCP\IL10N;
use PHPUnit\Framework\MockObject\MockObject;

class MessageResourceTypeTest extends TestCase {
	private MessageMapper&MockObject $messageMapper;
	private MessageResourceType $resourceType;

	protected function setUp(): void {
		parent::setUp();

		$this->messageMapper = $this->createMock(MessageMapper::class);
		$this->resourceType = new MessageResourceType(
			$this->createMock(IL10N::class),
			$this->messageMapper,
		);
	}

	public function testGetAccessOfOwnedMessages(): void {
		$owned = new ResourceReference(MessageResourceType::ID, '12');
		$foreign = new ResourceReference(MessageResourceType::ID, '13');
		$this->messageMapper->expects(self::once())
			->method('findIdsByUserId')
			->with('alice', [12, 13])
			->willReturn([12]);

		$access = $this->resourceType->getAccess(Actor::of(Principal::user('alice')), [$owned, $foreign]);

		self::assertEquals([
			$owned->key() => [
				new AccessEntry(AccessEntry::RECIPIENT_USER, 'alice', [
					CorePermission::Read->value,
					CorePermission::DOWNLOAD,
					CorePermission::Update->value,
					CorePermission::Delete->value,
				]),
			],
		], $access);
	}

	public function testGetAccessIgnoresInvalidIds(): void {
		$this->messageMapper->expects(self::once())
			->method('findIdsByUserId')
			->with('alice', [])
			->willReturn([]);

		$access = $this->resourceType->getAccess(
			Actor::of(Principal::user('alice')),
			[new ResourceReference(MessageResourceType::ID, 'not-a-number')],
		);

		self::assertSame([], $access);
	}

	public function testGetAccessOfFederatedUser(): void {
		$this->messageMapper->expects(self::never())
			->method('findIdsByUserId');

		$access = $this->resourceType->getAccess(
			Actor::of(Principal::user('alice', 'cloud.example')),
			[new ResourceReference(MessageResourceType::ID, '12')],
		);

		self::assertSame([], $access);
	}

	public function testGetAccessOfSystem(): void {
		$this->messageMapper->expects(self::never())
			->method('findIdsByUserId');

		$access = $this->resourceType->getAccess(
			Actor::of(Principal::system('sync', 'mail')),
			[new ResourceReference(MessageResourceType::ID, '12')],
		);

		self::assertSame([], $access);
	}
}
