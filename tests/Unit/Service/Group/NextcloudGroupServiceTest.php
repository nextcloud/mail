<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2018 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Mail\Tests\Unit\Service\Group;

use ChristophWurst\Nextcloud\Testing\TestCase;
use OCA\Mail\Exception\ServiceException;
use OCA\Mail\Service\Group\NextcloudGroupService;
use OCA\Mail\Service\SharingRestrictionService;
use OCP\IConfig;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IUser;
use PHPUnit\Framework\MockObject\MockObject;

final class NextcloudGroupServiceTest extends TestCase {
	private IGroupManager&MockObject $groupsManager;
	private IConfig&MockObject $config;
	/**
	 * @var NextcloudGroupService
	 */
	private $groupService;

	private SharingRestrictionService&MockObject $sharingRestrictionService;

	protected function setUp(): void {
		parent::setUp();

		$this->groupsManager = $this->createMock(IGroupManager::class);
		$this->config = $this->createMock(IConfig::class);
		$this->sharingRestrictionService = $this->createMock(SharingRestrictionService::class);
		$this->groupService = new NextcloudGroupService($this->groupsManager, $this->config, $this->sharingRestrictionService);
	}

	private function createTestGroup($id, $name, $users = []): IGroup&MockObject {
		$mockGroup = $this->createMock(IGroup::class);
		$mockGroup->expects($this->any())
			->method('getGID')
			->willReturn($id);
		$mockGroup->expects($this->any())
			->method('getDisplayName')
			->willReturn($name);
		$mockGroup->expects($this->any())
			->method('getUsers')
			->willReturn($users);
		return $mockGroup;
	}

	private function createTestUser($id, $name, $email, bool $enabled = true): IUser&MockObject {
		$mockUser = $this->createMock(IUser::class);
		$mockUser->expects($this->any())
			->method('getUID')
			->willReturn($id);
		$mockUser->expects($this->any())
			->method('getDisplayName')
			->willReturn($name);
		$mockUser->expects($this->any())
			->method('getEMailAddress')
			->willReturn($email);
		$mockUser->expects($this->any())
			->method('isEnabled')
			->willReturn($enabled);
		return $mockUser;
	}

	public function dataForTestSearch(): \Iterator {
		yield ['yes', 'no', [
			[
				'id' => 'testgroup',
				'name' => 'first test group',
			],
			[
				'id' => 'testgroup2',
				'name' => 'second test group',
			]
		]];
		yield ['no', 'yes', []];
		yield ['no', 'no', []];
		yield ['yes', 'yes', []];
	}

	/**
	 * @dataProvider dataForTestSearch
	 * @param string $allowGroupSharing
	 * @param array $expected
	 */
	public function testSearch(string $allowGroupSharing, string $restrictSharingToGroups, array $expected): void {
		$term = 'te'; // searching for: John Doe
		$searchResult = [
			$this->createTestGroup('testgroup', 'first test group'),
			$this->createTestGroup('testgroup2', 'second test group'),
		];

		$this->groupsManager->expects(($allowGroupSharing === 'yes' && $restrictSharingToGroups === 'no') ? self::once() : self::never())
			->method('search')
			->with($term)
			->willReturn($searchResult);

		$this->config->expects(self::exactly(2))
			->method('getAppValue')
			->willReturnMap([
				['core', 'shareapi_allow_group_sharing', 'yes', $allowGroupSharing],
				['core', 'shareapi_only_share_with_group_members', 'no', $restrictSharingToGroups],
			]);

		$actual = $this->groupService->search($term);

		self::assertEquals($expected, $actual);
	}

	public function testGetUsers(): void {
		$users = [
			$this->createTestUser('bob', 'Bobby', 'bob@smith.net'),
			$this->createTestUser('alice', 'Alice', 'alice@smith.net')
		];
		$group = $this->createTestGroup('testgroup', 'first test group', $users);

		$this->groupsManager->expects($this->once())
			->method('groupExists')
			->willReturn(true);

		$this->groupsManager->expects($this->once())
			->method('get')
			->with('testgroup')
			->willReturn($group);

		$this->sharingRestrictionService->expects($this->once())
			->method('canShareWithGroup')
			->with('sender', 'testgroup')
			->willReturn(true);

		$actual = $this->groupService->getUsers('testgroup', 'sender');

		$expected = [
			[
				'id' => 'bob',
				'name' => 'Bobby',
				'email' => 'bob@smith.net'
			],
			[
				'id' => 'alice',
				'name' => 'Alice',
				'email' => 'alice@smith.net'
			]
		];

		$this->assertEquals($expected, $actual);
	}

	public function testGetUsersSkipsDisabledAccounts(): void {
		$users = [
			$this->createTestUser('bob', 'Bobby', 'bob@smith.net'),
			$this->createTestUser('carol', 'Carol', 'carol@smith.net', false),
			$this->createTestUser('alice', 'Alice', 'alice@smith.net')
		];
		$group = $this->createTestGroup('testgroup', 'first test group', $users);

		$this->groupsManager->expects($this->once())
			->method('groupExists')
			->willReturn(true);

		$this->groupsManager->expects($this->once())
			->method('get')
			->with('testgroup')
			->willReturn($group);

		$this->sharingRestrictionService->expects($this->once())
			->method('canShareWithGroup')
			->with('sender', 'testgroup')
			->willReturn(true);

		$actual = $this->groupService->getUsers('testgroup', 'sender');

		$expected = [
			[
				'id' => 'bob',
				'name' => 'Bobby',
				'email' => 'bob@smith.net'
			],
			[
				'id' => 'alice',
				'name' => 'Alice',
				'email' => 'alice@smith.net'
			]
		];

		$this->assertEquals($expected, $actual);
	}

	public function testGetUsersWrong(): void {
		$this->expectException(ServiceException::class);

		$this->groupsManager->expects($this->once())
			->method('groupExists')
			->willReturn(false);

		$this->groupService->getUsers('nogroup', 'sender');
	}

	public function testGetUsersRestricted(): void {
		$this->groupsManager->method('groupExists')->willReturn(true);
		$this->sharingRestrictionService->expects($this->once())
			->method('canShareWithGroup')
			->with('sender', 'testgroup')
			->willReturn(false);
		$this->groupsManager->expects($this->never())->method('get');

		$this->expectException(ServiceException::class);
		$this->expectExceptionMessage('testgroup (Nextcloud) does not exist');

		$this->groupService->getUsers('testgroup', 'sender');
	}
}
