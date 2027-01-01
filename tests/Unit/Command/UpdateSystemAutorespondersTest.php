<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2027 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\Command;

use ChristophWurst\Nextcloud\Testing\TestCase;
use OCA\Mail\Account;
use OCA\Mail\Command\UpdateSystemAutoresponders;
use OCA\Mail\Db\MailAccount;
use OCA\Mail\Db\MailAccountMapper;
use OCA\Mail\Service\AutomationService;
use OCP\IUser;
use OCP\IUserManager;
use Symfony\Component\Console\Tester\CommandTester;

final class UpdateSystemAutorespondersTest extends TestCase {
	public function testUpdatesAccountsOfExistingUsers(): void {
		$mailAccount = new MailAccount();
		$mailAccount->setUserId('user');
		$orphan = new MailAccount();
		$orphan->setUserId('deleted');
		$mapper = $this->createMock(MailAccountMapper::class);
		$mapper->method('findAllWhereOooFollowsSystem')->willReturnCallback(static function () use ($mailAccount, $orphan): \Generator {
			yield $orphan;
			yield $mailAccount;
		});
		$user = $this->createStub(IUser::class);
		$userManager = $this->createMock(IUserManager::class);
		$userManager->method('get')->willReturnCallback(static fn (string $userId): ?IUser => $userId === 'user' ? $user : null);
		$automationService = $this->createMock(AutomationService::class);
		$automationService->expects(self::once())
			->method('saveOutOfOfficeFromSystem')
			->with(new Account($mailAccount), $user);
		$tester = new CommandTester(new UpdateSystemAutoresponders($mapper, $userManager, $automationService));

		$exitCode = $tester->execute([]);

		self::assertSame(0, $exitCode);
		self::assertStringContainsString('User deleted does not exist', (string)$tester->getDisplay());
	}
}
