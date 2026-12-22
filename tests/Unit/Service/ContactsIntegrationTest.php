<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2016-2024 Nextcloud GmbH and Nextcloud contributors
 * SPDX-FileCopyrightText: 2015-2016 ownCloud, Inc.
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Mail\Tests\Unit\Service;

use ChristophWurst\Nextcloud\Testing\TestCase;
use OCA\Mail\Service\ContactsIntegration;
use OCP\Contacts\IManager;
use OCP\IConfig;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\MockObject\MockObject;

final class ContactsIntegrationTest extends TestCase {
	private IManager&MockObject $contactsManager;

	private IGroupManager&MockObject $groupManager;

	private IUserManager&MockObject $userManager;

	private IConfig&MockObject $config;

	/** @var ContactsIntegration */
	private $contactsIntegration;

	protected function setUp(): void {
		parent::setUp();

		$this->contactsManager = $this->createMock(IManager::class);
		$this->config = $this->createMock(IConfig::class);
		$this->groupManager = $this->createMock(IGroupManager::class);
		$this->userManager = $this->createMock(IUserManager::class);
		$this->contactsIntegration = new ContactsIntegration($this->contactsManager,
			$this->groupManager,
			$this->userManager,
			$this->config);
	}

	public function testDisabledContactsManager(): void {
		$this->contactsManager->expects($this->once())
			->method('isEnabled')
			->willReturn(false);
		$this->contactsManager->expects($this->never())
			->method('search');

		$expected = [];
		$actual = $this->contactsIntegration->getMatchingRecipient('', 'abc');

		$this->assertEquals($expected, $actual);
	}

	public function testGetMatchingRecipient(): void {
		$term = 'jo'; // searching for: John Doe
		$searchResult = [
			[
				// Simple match
				'UID' => 'jf',
				'FN' => 'Jonathan Frakes',
				'EMAIL' => 'jonathan@frakes.com',
			],
			[
				// Array of addresses
				'UID' => 'jd',
				'FN' => 'John Doe',
				'EMAIL' => [
					'john@doe.info',
					'doe@john.info',
				],
			],
			[
				// Johann Strauss II didn't have a email address ;-)
				'UID' => 'js',
				'FN' => 'Johann Strauss II',
			]
		];

		$this->common($term, $searchResult, false, false, false);

		$expected = [
			[
				'id' => 'jf',
				'label' => 'Jonathan Frakes',
				'email' => 'jonathan@frakes.com',
				'photo' => null,
				'source' => 'contacts'
			],
			[
				'id' => 'jd',
				'label' => 'John Doe',
				'email' => 'john@doe.info',
				'photo' => null,
				'source' => 'contacts'
			],
			[
				'id' => 'jd',
				'label' => 'John Doe',
				'email' => 'doe@john.info',
				'photo' => null,
				'source' => 'contacts'
			],
		];

		$actual = $this->contactsIntegration->getMatchingRecipient('', $term);

		$this->assertEquals($expected, $actual);
	}

	public function testGetMatchingRecipientContactWithoutUid(): void {
		$term = 'jo';
		$searchResult = [
			[
				'FN' => 'John Doe',
				'EMAIL' => 'john@doe.com',
			],
		];
		$this->common($term, $searchResult, false, false, false);
		$expected = [
			[
				'id' => null,
				'label' => 'John Doe',
				'email' => 'john@doe.com',
				'photo' => null,
				'source' => 'contacts',
			],
		];

		$actual = $this->contactsIntegration->getMatchingRecipient('', $term);

		$this->assertSame($expected, $actual);
	}

	public function testGetMatchingRecipientRestrictedToGroup(): void {
		$term = 'jo'; // searching for: John Doe
		$searchResult = [
			[
				// Simple match
				'UID' => 'jf',
				'FN' => 'Jonathan Frakes',
				'EMAIL' => 'jonathan@frakes.com',
				'isLocalSystemBook' => true,
			],
			[
				// Array of addresses
				'UID' => 'jd',
				'FN' => 'John Doe',
				'EMAIL' => [
					'john@doe.info',
					'doe@john.info',
				],
				'isLocalSystemBook' => true,
			],
			[
				'UID' => 'js',
				'FN' => 'Johann Strauss II',
				'EMAIL' => 'johann@strauss.com',
			],
		];

		$this->common($term, $searchResult, true, true, false, false, false);
		$user = $this->createStub(IUser::class);
		$this->userManager->expects($this->once())
			->method('get')
			->with('auser')
			->willReturn($user);
		$this->groupManager->expects($this->once())
			->method('getUserGroupIds')
			->willReturn(['agroup']);
		$this->groupManager->expects(self::exactly(2))
			->method('isInGroup')
			->withConsecutive(['jf', 'agroup'], ['jd', 'agroup'])
			->willReturnOnConsecutiveCalls(false, true);

		$expected = [
			[
				'id' => 'jd',
				'label' => 'John Doe',
				'email' => 'john@doe.info',
				'photo' => null,
				'source' => 'contacts'
			],
			[
				'id' => 'jd',
				'label' => 'John Doe',
				'email' => 'doe@john.info',
				'photo' => null,
				'source' => 'contacts',
			],
			[
				'id' => 'js',
				'label' => 'Johann Strauss II',
				'email' => 'johann@strauss.com',
				'photo' => null,
				'source' => 'contacts',
			],
		];

		$actual = $this->contactsIntegration->getMatchingRecipient('auser', $term);

		$this->assertEquals($expected, $actual);
	}

	public function testGetMatchingRecipientRestrictedToGroupFullMatchUserId(): void {
		$term = 'jf'; // searching for: Jonathan Frakes
		$searchResult = [
			[
				// Simple match
				'UID' => 'jf',
				'FN' => 'Jonathan Frakes',
				'EMAIL' => 'jonathan@frakes.com',
				'isLocalSystemBook' => true,
			],
		];

		$this->common($term, $searchResult, true, true, true);
		$user = $this->createStub(IUser::class);
		$this->userManager->expects($this->once())
			->method('get')
			->with('auser')
			->willReturn($user);
		$this->groupManager->expects($this->once())
			->method('getUserGroupIds')
			->willReturn(['agroup']);
		$this->groupManager->expects(self::exactly(1))
			->method('isInGroup')
			->withConsecutive(['jf', 'agroup'])
			->willReturnOnConsecutiveCalls(false);

		$expected = [
			[
				'id' => 'jf',
				'label' => 'Jonathan Frakes',
				'email' => 'jonathan@frakes.com',
				'photo' => null,
				'source' => 'contacts',
			],
		];

		$actual = $this->contactsIntegration->getMatchingRecipient('auser', $term);

		$this->assertEquals($expected, $actual);
	}

	public function testGetMatchingRecipientRestrictedToGroupFullMatchFullName(): void {
		$term = 'Jonathan Frakes'; // searching for: Jonathan Frakes
		$searchResult = [
			[
				// Simple match
				'UID' => 'jf',
				'FN' => 'Jonathan Frakes',
				'EMAIL' => 'jonathan@frakes.com',
				'isLocalSystemBook' => true,
			],
		];

		$this->common($term, $searchResult, true, true, true);
		$user = $this->createStub(IUser::class);
		$this->userManager->expects($this->once())
			->method('get')
			->with('auser')
			->willReturn($user);
		$this->groupManager->expects($this->once())
			->method('getUserGroupIds')
			->willReturn(['agroup']);
		$this->groupManager->expects(self::exactly(1))
			->method('isInGroup')
			->withConsecutive(['jf', 'agroup'])
			->willReturnOnConsecutiveCalls(false);

		$expected = [
			[
				'id' => 'jf',
				'label' => 'Jonathan Frakes',
				'email' => 'jonathan@frakes.com',
				'photo' => null,
				'source' => 'contacts',
			],
		];

		$actual = $this->contactsIntegration->getMatchingRecipient('auser', $term);

		$this->assertEquals($expected, $actual);
	}

	public function testGetMatchingRecipientRestrictedToGroupFullMatchEmail(): void {
		$term = 'jonathan@frakes.com'; // searching for: Jonathan Frakes
		$searchResult = [
			[
				// Simple match
				'UID' => 'jf',
				'FN' => 'Jonathan Frakes',
				'EMAIL' => 'jonathan@frakes.com',
				'isLocalSystemBook' => true,
			],
		];

		$this->common($term, $searchResult, true, true, true);
		$user = $this->createStub(IUser::class);
		$this->userManager->expects($this->once())
			->method('get')
			->with('auser')
			->willReturn($user);
		$this->groupManager->expects($this->once())
			->method('getUserGroupIds')
			->willReturn(['agroup']);
		$this->groupManager->expects(self::exactly(1))
			->method('isInGroup')
			->withConsecutive(['jf', 'agroup'])
			->willReturnOnConsecutiveCalls(false);

		$expected = [
			[
				'id' => 'jf',
				'label' => 'Jonathan Frakes',
				'email' => 'jonathan@frakes.com',
				'photo' => null,
				'source' => 'contacts',
			],
		];

		$actual = $this->contactsIntegration->getMatchingRecipient('auser', $term);

		$this->assertEquals($expected, $actual);
	}

	public function testGetMatchingRecipientRestrictedToGroupFullMatchFalse(): void {
		$term = 'jf'; // searching for: Jonathan Frakes

		$searchResult = [
			[
				// Simple match
				'UID' => 'jf',
				'FN' => 'Jonathan Frakes',
				'EMAIL' => 'jonathan@frakes.com',
				'isLocalSystemBook' => true,
			],
		];

		$this->common($term, $searchResult, true, true, false, false, false);

		$user = $this->createStub(IUser::class);
		$this->userManager->expects($this->once())
			->method('get')
			->with('auser')
			->willReturn($user);
		$this->groupManager->expects($this->once())
			->method('getUserGroupIds')
			->willReturn(['agroup']);
		$this->groupManager->expects(self::exactly(1))
			->method('isInGroup')
			->withConsecutive(['jf', 'agroup'])
			->willReturnOnConsecutiveCalls(false);

		$expected = [];

		$actual = $this->contactsIntegration->getMatchingRecipient('auser', $term);
		$this->assertEquals($expected, $actual);
	}

	public function common($term, $searchResult, $allowSystemUsers, $allowSystemUsersInGroupOnly, $shareeEnumerationFullMatch, $shareeEnumerationFullMatchDisplayName = true, $shareeEnumerationFullMatchUserId = true, $shareeEnumerationFullMatchEmail = true) {
		$this->config->expects(self::atLeast(3))
			->method('getAppValue')
			->withConsecutive(
				['core', 'shareapi_allow_share_dialog_user_enumeration', 'yes'],
				['core', 'shareapi_restrict_user_enumeration_to_group', 'no'],
				['core', 'shareapi_restrict_user_enumeration_full_match', 'yes'],
				['core', 'shareapi_restrict_user_enumeration_full_match_displayname', 'yes'],
				['core', 'shareapi_restrict_user_enumeration_full_match_user_id', 'yes'],
				['core', 'shareapi_restrict_user_enumeration_full_match_email', 'yes'],
			)
			->willReturnOnConsecutiveCalls(
				$allowSystemUsers ? 'yes' : ' no',
				$allowSystemUsersInGroupOnly ? 'yes' : ' no',
				$shareeEnumerationFullMatch ? 'yes' : ' no',
				$shareeEnumerationFullMatchDisplayName ? 'yes' : 'no',
				$shareeEnumerationFullMatchUserId ? 'yes' : 'no',
				$shareeEnumerationFullMatchEmail ? 'yes' : ' no');
		$this->contactsManager->expects($this->once())
			->method('isEnabled')
			->willReturn(true);
		$this->contactsManager->expects($this->once())
			->method('search')
			->with(
				$term,
				['UID', 'FN', 'EMAIL'],
				[
					'enumeration' => $allowSystemUsers,
					'fullmatch' => $shareeEnumerationFullMatch,
					'limit' => 20,
				])
			->willReturn($searchResult);
	}

	public function testGetContactsWithName(): void {
		$name = 'John';
		$searchResult = [
			[
				'UID' => 'jd',
				'FN' => 'John Doe',
				'EMAIL' => 'john@doe.com',
			],
			[
				'UID' => 'js',
				'FN' => 'John Smith',
				'EMAIL' => ['john@smith.com', 'jsmith@example.com'],
			],
		];

		$this->contactsManager->expects($this->once())
			->method('isEnabled')
			->willReturn(true);
		$this->config->expects(self::exactly(3))
			->method('getAppValue')
			->withConsecutive(
				['core', 'shareapi_allow_share_dialog_user_enumeration', 'yes'],
				['core', 'shareapi_restrict_user_enumeration_to_group', 'no'],
				['core', 'shareapi_restrict_user_enumeration_full_match', 'yes'],
			)
			->willReturnOnConsecutiveCalls('yes', 'no', 'no');
		$this->contactsManager->expects($this->once())
			->method('search')
			->with($name, ['FN'], [
				'enumeration' => true,
				'fullmatch' => false,
				'strict_search' => false,
				'limit' => 20,
			])
			->willReturn($searchResult);

		$expected = [
			[
				'id' => 'jd',
				'label' => 'John Doe',
				'email' => 'john@doe.com',
			],
			[
				'id' => 'js',
				'label' => 'John Smith',
				'email' => ['john@smith.com', 'jsmith@example.com'],
			],
		];

		$actual = $this->contactsIntegration->getContactsWithName('currentUser', $name);

		$this->assertEquals($expected, $actual);
	}

	public function testGetContactsWithNameFiltersSystemUsersWhenDisabled(): void {
		$name = 'John';
		// When enumeration is disabled the contacts manager filters system users;
		// only non-system contacts are returned.
		$searchResult = [
			[
				'UID' => 'js',
				'FN' => 'John Smith',
				'EMAIL' => 'john@smith.com',
			],
		];

		$this->contactsManager->expects($this->once())
			->method('isEnabled')
			->willReturn(true);
		$this->config->expects(self::exactly(3))
			->method('getAppValue')
			->withConsecutive(
				['core', 'shareapi_allow_share_dialog_user_enumeration', 'yes'],
				['core', 'shareapi_restrict_user_enumeration_to_group', 'no'],
				['core', 'shareapi_restrict_user_enumeration_full_match', 'yes'],
			)
			->willReturnOnConsecutiveCalls('no', 'no', 'no');
		$this->contactsManager->expects($this->once())
			->method('search')
			->with($name, ['FN'], [
				'enumeration' => false,
				'fullmatch' => false,
				'strict_search' => false,
				'limit' => 20,
			])
			->willReturn($searchResult);

		$expected = [
			[
				'id' => 'js',
				'label' => 'John Smith',
				'email' => 'john@smith.com',
			],
		];

		$actual = $this->contactsIntegration->getContactsWithName('currentUser', $name);

		$this->assertEquals($expected, $actual);
	}

	public function testGetContactsWithNameNoResults(): void {
		$name = 'Nonexistent';

		$this->contactsManager->expects($this->once())
			->method('isEnabled')
			->willReturn(true);
		$this->config->expects(self::exactly(3))
			->method('getAppValue')
			->withConsecutive(
				['core', 'shareapi_allow_share_dialog_user_enumeration', 'yes'],
				['core', 'shareapi_restrict_user_enumeration_to_group', 'no'],
				['core', 'shareapi_restrict_user_enumeration_full_match', 'yes'],
			)
			->willReturnOnConsecutiveCalls('yes', 'no', 'no');
		$this->contactsManager->expects($this->once())
			->method('search')
			->with($name, ['FN'], [
				'enumeration' => true,
				'fullmatch' => false,
				'strict_search' => false,
				'limit' => 20,
			])
			->willReturn([]);

		$actual = $this->contactsIntegration->getContactsWithName('currentUser', $name);

		$this->assertEquals([], $actual);
	}

	public function testGetContactsWithNameNoEmail(): void {
		$name = 'John';
		$searchResult = [
			[
				'UID' => 'jd',
				'FN' => 'John Doe',
			],
		];

		$this->contactsManager->expects($this->once())
			->method('isEnabled')
			->willReturn(true);
		$this->config->expects(self::exactly(3))
			->method('getAppValue')
			->withConsecutive(
				['core', 'shareapi_allow_share_dialog_user_enumeration', 'yes'],
				['core', 'shareapi_restrict_user_enumeration_to_group', 'no'],
				['core', 'shareapi_restrict_user_enumeration_full_match', 'yes'],
			)
			->willReturnOnConsecutiveCalls('yes', 'no', 'no');
		$this->contactsManager->expects($this->once())
			->method('search')
			->with($name, ['FN'], [
				'enumeration' => true,
				'fullmatch' => false,
				'strict_search' => false,
				'limit' => 20,
			])
			->willReturn($searchResult);

		$expected = [
			[
				'id' => 'jd',
				'label' => 'John Doe',
				'email' => null,
			],
		];

		$actual = $this->contactsIntegration->getContactsWithName('currentUser', $name);

		$this->assertEquals($expected, $actual);
	}

	public function testGetContactsWithNameContactWithoutUid(): void {
		$name = 'John';
		$this->contactsManager->expects($this->once())
			->method('isEnabled')
			->willReturn(true);
		$this->config->expects($this->atLeast(3))->method('getAppValue')
			->willReturnMap([
				['core', 'shareapi_allow_share_dialog_user_enumeration', 'yes', 'yes'],
				['core', 'shareapi_restrict_user_enumeration_to_group', 'no', 'no'],
				['core', 'shareapi_restrict_user_enumeration_full_match', 'yes', 'no'],
			]);
		$this->contactsManager->expects($this->once())
			->method('search')
			->with($name, ['FN'], [
				'enumeration' => true,
				'fullmatch' => false,
				'strict_search' => false,
				'limit' => 20,
			])
			->willReturn([
				[
					'FN' => 'John Doe',
					'EMAIL' => 'john@doe.com',
				],
			]);
		$expected = [
			[
				'id' => null,
				'label' => 'John Doe',
				'email' => 'john@doe.com',
			],
		];

		$actual = $this->contactsIntegration->getContactsWithName('currentUser', $name);

		$this->assertSame($expected, $actual);
	}

	public function testGetContactsWithMailContactWithoutName(): void {
		$mail = 'john@doe.com';
		$this->contactsManager->expects($this->once())
			->method('isEnabled')
			->willReturn(true);
		$this->config->expects($this->atLeast(3))->method('getAppValue')
			->willReturnMap([
				['core', 'shareapi_allow_share_dialog_user_enumeration', 'yes', 'yes'],
				['core', 'shareapi_restrict_user_enumeration_to_group', 'no', 'no'],
				['core', 'shareapi_restrict_user_enumeration_full_match', 'yes', 'no'],
			]);
		$this->contactsManager->expects($this->once())
			->method('search')
			->with($mail, ['EMAIL'], [
				'enumeration' => true,
				'fullmatch' => false,
				'strict_search' => true,
				'limit' => 20,
			])
			->willReturn([
				[
					'UID' => 'jd',
					'EMAIL' => 'john@doe.com',
				],
			]);
		$expected = [
			[
				'id' => 'jd',
				'label' => null,
				'email' => 'john@doe.com',
			],
		];

		$actual = $this->contactsIntegration->getContactsWithMail('currentUser', $mail);

		$this->assertSame($expected, $actual);
	}

	public function testGetPhotoReturnsUri(): void {
		$email = 'john@doe.com';
		$this->contactsManager->expects($this->once())
			->method('isEnabled')
			->willReturn(true);
		$this->config->expects($this->atLeast(3))->method('getAppValue')
			->willReturnMap([
				['core', 'shareapi_allow_share_dialog_user_enumeration', 'yes', 'yes'],
				['core', 'shareapi_restrict_user_enumeration_to_group', 'no', 'no'],
				['core', 'shareapi_restrict_user_enumeration_full_match', 'yes', 'no'],
			]);
		$this->contactsManager->expects($this->once())
			->method('search')
			->with($email, ['EMAIL'], [
				'enumeration' => true,
				'fullmatch' => false,
				'strict_search' => true,
				'limit' => 20,
			])
			->willReturn([
				[
					'UID' => 'jd',
					'FN' => 'John Doe',
					'PHOTO' => 'VALUE=uri:https://next.cloud/photo.png',
				],
			]);

		$actual = $this->contactsIntegration->getPhoto('currentUser', $email);

		$this->assertSame('https://next.cloud/photo.png', $actual);
	}

	public function testGetPhotoNoMatch(): void {
		$email = 'nobody@example.com';
		$this->contactsManager->expects($this->once())
			->method('isEnabled')
			->willReturn(true);
		$this->config->expects($this->atLeast(3))->method('getAppValue')
			->willReturnMap([
				['core', 'shareapi_allow_share_dialog_user_enumeration', 'yes', 'yes'],
				['core', 'shareapi_restrict_user_enumeration_to_group', 'no', 'no'],
				['core', 'shareapi_restrict_user_enumeration_full_match', 'yes', 'no'],
			]);
		$this->contactsManager->expects($this->once())
			->method('search')
			->willReturn([]);

		$actual = $this->contactsIntegration->getPhoto('currentUser', $email);

		$this->assertNull($actual);
	}

	public function testGetPhotoContactWithoutPhoto(): void {
		$email = 'john@doe.com';
		$this->contactsManager->expects($this->once())
			->method('isEnabled')
			->willReturn(true);
		$this->config->expects($this->atLeast(3))->method('getAppValue')
			->willReturnMap([
				['core', 'shareapi_allow_share_dialog_user_enumeration', 'yes', 'yes'],
				['core', 'shareapi_restrict_user_enumeration_to_group', 'no', 'no'],
				['core', 'shareapi_restrict_user_enumeration_full_match', 'yes', 'no'],
			]);
		$this->contactsManager->expects($this->once())
			->method('search')
			->willReturn([
				[
					'UID' => 'jd',
					'FN' => 'John Doe',
				],
			]);

		$actual = $this->contactsIntegration->getPhoto('currentUser', $email);

		$this->assertNull($actual);
	}

	public function testGetPhotoDisabledContactsManager(): void {
		$this->contactsManager->expects($this->once())
			->method('isEnabled')
			->willReturn(false);
		$this->contactsManager->expects($this->never())
			->method('search');

		$actual = $this->contactsIntegration->getPhoto('currentUser', 'john@doe.com');

		$this->assertNull($actual);
	}

	public function testGetPhotoFiltersSystemContactOutsideGroup(): void {
		$email = 'victim@example.com';
		$this->contactsManager->expects($this->once())
			->method('isEnabled')
			->willReturn(true);
		$this->config->expects($this->atLeast(3))->method('getAppValue')
			->willReturnMap([
				['core', 'shareapi_allow_share_dialog_user_enumeration', 'yes', 'yes'],
				['core', 'shareapi_restrict_user_enumeration_to_group', 'no', 'yes'],
				['core', 'shareapi_restrict_user_enumeration_full_match', 'yes', 'no'],
			]);
		$this->contactsManager->expects($this->once())
			->method('search')
			->with($email, ['EMAIL'], [
				'enumeration' => true,
				'fullmatch' => false,
				'strict_search' => true,
				'limit' => 20,
			])
			->willReturn([
				[
					'UID' => 'victim',
					'FN' => 'Vic Victim',
					'PHOTO' => 'VALUE=uri:https://next.cloud/victim.png',
					'isLocalSystemBook' => true,
				],
			]);
		$attacker = $this->createMock(IUser::class);
		$this->userManager->expects($this->once())
			->method('get')
			->with('attacker')
			->willReturn($attacker);
		$this->groupManager->expects($this->once())
			->method('getUserGroupIds')
			->with($attacker)
			->willReturn(['grp-attackers']);
		$this->groupManager->method('isInGroup')
			->with('victim', 'grp-attackers')
			->willReturn(false);

		$actual = $this->contactsIntegration->getPhoto('attacker', $email);

		$this->assertNull($actual);
	}

	public function testGetPhotoReturnsSystemContactInSameGroup(): void {
		$email = 'colleague@example.com';
		$this->contactsManager->expects($this->once())
			->method('isEnabled')
			->willReturn(true);
		$this->config->expects($this->atLeast(3))->method('getAppValue')
			->willReturnMap([
				['core', 'shareapi_allow_share_dialog_user_enumeration', 'yes', 'yes'],
				['core', 'shareapi_restrict_user_enumeration_to_group', 'no', 'yes'],
				['core', 'shareapi_restrict_user_enumeration_full_match', 'yes', 'no'],
			]);
		$this->contactsManager->expects($this->once())
			->method('search')
			->willReturn([
				[
					'UID' => 'colleague',
					'FN' => 'Col League',
					'PHOTO' => 'VALUE=uri:https://next.cloud/colleague.png',
					'isLocalSystemBook' => true,
				],
			]);
		$caller = $this->createMock(IUser::class);
		$this->userManager->expects($this->once())
			->method('get')
			->with('caller')
			->willReturn($caller);
		$this->groupManager->expects($this->once())
			->method('getUserGroupIds')
			->with($caller)
			->willReturn(['shared-group']);
		$this->groupManager->method('isInGroup')
			->with('colleague', 'shared-group')
			->willReturn(true);

		$actual = $this->contactsIntegration->getPhoto('caller', $email);

		$this->assertSame('https://next.cloud/colleague.png', $actual);
	}

	public function testNewContactWithoutAnyAddressBook(): void {
		$this->contactsManager->expects($this->once())
			->method('isEnabled')
			->willReturn(true);
		$this->contactsManager->expects($this->once())
			->method('getUserAddressBooks')
			->willReturn([]);
		$this->contactsManager->expects($this->never())
			->method('createOrUpdate');

		$actual = $this->contactsIntegration->newContact('Jane Doe', 'jane@domain.tld');

		$this->assertNull($actual);
	}
}
