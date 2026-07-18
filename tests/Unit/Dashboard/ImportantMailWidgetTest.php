<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2025 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Unit\Dashboard;

use ChristophWurst\Nextcloud\Testing\TestCase;
use OCA\Mail\Account;
use OCA\Mail\AddressList;
use OCA\Mail\Dashboard\ImportantMailWidget;
use OCA\Mail\Db\MailAccount;
use OCA\Mail\Db\Message;
use OCA\Mail\Service\AccountService;
use OCA\Mail\Service\Search\GlobalSearchQuery;
use OCA\Mail\Service\Search\MailSearch;
use OCA\Mail\Service\Search\SearchQuery as MailSearchQuery;
use OCP\AppFramework\Services\IInitialState;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\MockObject\MockObject;

final class ImportantMailWidgetTest extends TestCase {

	private IL10N&MockObject $l10n;
	private IURLGenerator&MockObject $urlGenerator;
	private IUserManager&MockObject $userManager;
	private AccountService&MockObject $accountService;
	private MailSearch&MockObject $mailSearch;
	private IInitialState&MockObject $initialState;
	private ImportantMailWidget $widget;

	protected function setUp(): void {
		parent::setUp();

		$this->l10n = $this->createMock(IL10N::class);
		$this->urlGenerator = $this->createMock(IURLGenerator::class);
		$this->userManager = $this->createMock(IUserManager::class);
		$this->accountService = $this->createMock(AccountService::class);
		$this->mailSearch = $this->createMock(MailSearch::class);
		$this->initialState = $this->createMock(IInitialState::class);

		$this->widget = new ImportantMailWidget(
			$this->l10n,
			$this->urlGenerator,
			$this->userManager,
			$this->accountService,
			$this->mailSearch,
			$this->initialState,
			'bob'
		);
	}

	public function testGetItems(): void {
		$user = $this->createStub(IUser::class);
		$this->userManager->expects($this->once())
			->method('get')
			->willReturn($user);
		$message1 = new Message();
		$message1->setSubject('Important');
		$message1->setMailboxId(1);
		$message2 = new Message();
		$message2->setSubject('Also important');
		$message2->setMailboxId(2);
		$this->mailSearch->expects($this->once())
			->method('findMessagesGlobally')
			->with($user, $this->callback(function (GlobalSearchQuery $query) {
				self::assertCount(1, $query->getFlags());
				self::assertNull($query->getStart());
				return true;
			}))
			->willReturn([$message1, $message2]);
		$mailAccount = new MailAccount();
		$account = new Account($mailAccount);
		$this->accountService->expects($this->once())
			->method('findByUserId')
			->willReturn([$account]);

		$items = $this->widget->getItems('bob', null, 7);

		$this->assertCount(2, $items);
	}

	public function testGetItemsWithAvatars(): void {
		$user = $this->createStub(IUser::class);
		$this->userManager->expects($this->once())
			->method('get')
			->willReturn($user);

		$message1 = new Message();
		$message1->setSubject('Important');
		$message1->setMailboxId(1);
		$message1->setFrom(AddressList::fromRow([
			'label' => 'John Doe',
			'email' => 'x/y@doe.com',
		]));

		$this->mailSearch->expects($this->once())
			->method('findMessagesGlobally')
			->with($user, $this->callback(function (GlobalSearchQuery $query) {
				self::assertCount(1, $query->getFlags());
				self::assertNull($query->getStart());
				return true;
			}))
			->willReturn([$message1]);

		$mailAccount = new MailAccount();
		$account = new Account($mailAccount);
		$this->accountService->expects($this->once())
			->method('findByUserId')
			->willReturn([$account]);

		$this->urlGenerator->method('linkToRouteAbsolute')
			->willReturnCallback(function (string $route, array $params) {
				if ($route === 'mail.avatars.avatar') {
					self::assertSame(['name' => 'John Doe', 'email' => 'x/y@doe.com'], $params);
					return 'https://example/avatar?email=x%2Fy%40doe.com&name=John+Doe';
				}
				return 'https://example/apps/mail/box/1/thread/1';
			});

		$items = $this->widget->getItems('bob', null, 7);

		$this->assertCount(1, $items);
		$this->assertSame('John Doe', $items[0]->getTitle());
		$this->assertSame('https://example/avatar?email=x%2Fy%40doe.com&name=John+Doe', $items[0]->getIconUrl());
	}

	public function testGetItemsWithoutSender(): void {
		$user = $this->createStub(IUser::class);
		$this->userManager->method('get')
			->willReturn($user);
		$message = new Message();
		$message->setSubject('Important');
		$message->setMailboxId(1);
		$this->mailSearch->method('findMessagesGlobally')
			->willReturn([$message]);
		$this->accountService->method('findByUserId')
			->willReturn([new Account(new MailAccount())]);
		$this->urlGenerator->method('linkToRouteAbsolute')
			->willReturnCallback(function (string $route, array $params) {
				if ($route === 'mail.avatars.avatar') {
					self::assertSame(['name' => '', 'email' => ''], $params);
					return 'https://example/avatar?email=&name=';
				}
				return 'https://example/apps/mail/box/1/thread/1';
			});

		$items = $this->widget->getItems('bob', null, 7);

		$this->assertCount(1, $items);
		$this->assertSame('', $items[0]->getTitle());
		$this->assertSame('https://example/avatar?email=&name=', $items[0]->getIconUrl());
	}

	public function testGetItemsWithSince(): void {
		$user = $this->createStub(IUser::class);
		$this->userManager->expects($this->once())
			->method('get')
			->willReturn($user);
		$message1 = new Message();
		$message1->setSubject('Important');
		$message1->setMailboxId(1);
		$message2 = new Message();
		$message2->setSubject('Also important');
		$message2->setMailboxId(2);
		$this->mailSearch->expects($this->once())
			->method('findMessagesGlobally')
			->with($user, $this->callback(function (MailSearchQuery $query) {
				self::assertCount(1, $query->getFlags());
				self::assertNotNull($query->getStart());
				return true;
			}))
			->willReturn([$message1, $message2]);
		$mailAccount = new MailAccount();
		$account = new Account($mailAccount);
		$this->accountService->expects($this->once())
			->method('findByUserId')
			->willReturn([$account]);

		$items = $this->widget->getItems('bob', '1745340000', 7);

		$this->assertCount(2, $items);
	}
}
