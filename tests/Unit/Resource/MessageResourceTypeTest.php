<?php

declare(strict_types=1);

/*
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\Resource;

use ChristophWurst\Nextcloud\Testing\TestCase;
use NCU\Resource\IResourceType;
use NCU\Resource\Permission\AccessEntry;
use NCU\Resource\Permission\CorePermission;
use NCU\Resource\ResourceReference;
use OCA\Mail\Db\LocalMessageMapper;
use OCA\Mail\Db\MessageMapper;
use OCA\Mail\Resource\MessageResourceType;
use OCP\Actor\Actor;
use OCP\Actor\Principal;
use OCP\IL10N;
use PHPUnit\Framework\MockObject\MockObject;
use function str_repeat;

final class MessageResourceTypeTest extends TestCase {
	private MessageMapper&MockObject $messageMapper;
	private LocalMessageMapper&MockObject $localMessageMapper;
	private MessageResourceType $resourceType;

	protected function setUp(): void {
		parent::setUp();

		if (!interface_exists(IResourceType::class)) {
			$this->markTestSkipped();
		}

		$this->messageMapper = $this->createMock(MessageMapper::class);
		$this->localMessageMapper = $this->createMock(LocalMessageMapper::class);
		$this->resourceType = new MessageResourceType(
			$this->createMock(IL10N::class),
			$this->messageMapper,
			$this->localMessageMapper,
		);
	}

	private static function resource(string $char): ResourceReference {
		return new ResourceReference(MessageResourceType::ID, str_repeat($char, 32));
	}

	private static function senderAccess(string $userId): array {
		return [new AccessEntry(AccessEntry::RECIPIENT_USER, $userId, [
			CorePermission::Read->value,
			CorePermission::DOWNLOAD,
			CorePermission::Update->value,
			CorePermission::Delete->value,
			CorePermission::Share->value,
		])];
	}

	private static function recipientAccess(string $userId): array {
		return [new AccessEntry(AccessEntry::RECIPIENT_USER, $userId, [CorePermission::Read->value, CorePermission::DOWNLOAD, CorePermission::Share->value])];
	}

	public function testGetAccess(): void {
		$outgoing = self::resource('a');
		$sent = self::resource('b');
		$received = self::resource('c');
		$foreign = self::resource('d');
		$refs = [$outgoing->id, $sent->id, $received->id, $foreign->id];
		$this->localMessageMapper->expects(self::once())
			->method('findGovernanceRefsByUserId')
			->with('alice', $refs)
			->willReturn([$outgoing->id]);
		$this->messageMapper->expects(self::once())
			->method('findGovernanceSendersByUserId')
			->with('alice', $refs)
			->willReturn([
				$outgoing->id => ['bob'],
				$sent->id => ['alice', 'alice'],
				$received->id => ['bob'],
			]);

		$access = $this->resourceType->getAccess(Actor::of(Principal::user('alice')), [$outgoing, $sent, $received, $foreign]);

		self::assertEquals([
			$outgoing->key() => self::senderAccess('alice'),
			$sent->key() => self::senderAccess('alice'),
			$received->key() => self::recipientAccess('alice'),
		], $access);
	}

	public function testGetAccessIgnoresInvalidIds(): void {
		$this->localMessageMapper->expects(self::never())
			->method('findGovernanceRefsByUserId');
		$this->messageMapper->expects(self::never())
			->method('findGovernanceSendersByUserId');

		$access = $this->resourceType->getAccess(Actor::of(Principal::user('alice')), [
			new ResourceReference(MessageResourceType::ID, '12'),
		]);

		self::assertSame([], $access);
	}

	public function testGetAccessOfFederatedUser(): void {
		$this->messageMapper->expects(self::never())
			->method('findGovernanceSendersByUserId');

		$access = $this->resourceType->getAccess(
			Actor::of(Principal::user('alice', 'https://cloud.example.com')),
			[self::resource('a')],
		);

		self::assertSame([], $access);
	}
}
