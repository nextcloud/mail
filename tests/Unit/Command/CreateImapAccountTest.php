<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2016-2024 Nextcloud GmbH and Nextcloud contributors
 * SPDX-FileCopyrightText: 2016 ownCloud, Inc.
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Mail\Tests\Unit\Command;

use ChristophWurst\Nextcloud\Testing\TestCase;
use OCA\Mail\Command\CreateImapAccount;
use OCA\Mail\Service\AccountService;
use OCA\Mail\Service\Classification\ClassificationSettingsService;
use OCP\IUserManager;
use OCP\Security\ICrypto;
use PHPUnit\Framework\MockObject\MockObject;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

final class CreateImapAccountTest extends TestCase {
	private AccountService&MockObject $service;
	private ICrypto&MockObject $crypto;
	private IUserManager&MockObject $userManager;
	private ClassificationSettingsService&MockObject $classificationSettingsService;
	private $command;
	private $args = [
		'user-id',
		'name',
		'email',
		'imap-host',
		'imap-port',
		'imap-ssl-mode',
		'imap-user',
		'imap-password',
		'smtp-host',
		'smtp-port',
		'smtp-ssl-mode',
		'smtp-user',
		'smtp-password',
		'auth-method',
	];

	protected function setUp(): void {
		parent::setUp();

		$this->service = $this->getMockBuilder(AccountService::class)
			->disableOriginalConstructor()
			->getMock();
		$this->crypto = $this->getMockBuilder(ICrypto::class)->getMock();
		$this->userManager = $this->createMock(IUserManager::class);
		$this->classificationSettingsService = $this->createMock(ClassificationSettingsService::class);

		$this->command = new CreateImapAccount($this->service, $this->crypto, $this->userManager, $this->classificationSettingsService);
	}

	public function testName(): void {
		$this->assertSame('mail:account:create-imap', $this->command->getName());
	}

	public function testAlias(): void {
		$this->assertSame(['mail:account:create'], $this->command->getAliases());
	}

	public function testDescription(): void {
		$this->assertSame('creates an IMAP mail account', $this->command->getDescription());
	}

	public function testArguments(): void {
		$actual = $this->command->getDefinition()->getArguments();

		foreach ($actual as $actArg) {
			if ($actArg->getName() === 'auth-method') {
				self::assertFalse($actArg->isRequired());
			} else {
				self::assertTrue($actArg->isRequired());
			}
			self::assertContains($actArg->getName(), $this->args);
		}
	}

	public function testInvalidUserId(): void {
		$userId = 'invalidUser';
		$data = [
			'user-id' => $userId,
			'name' => '',
			'email' => '',
			'imap-host' => '',
			'imap-port' => 0,
			'imap-ssl-mode' => '',
			'imap-user' => '',
			'imap-password' => '',
			'smtp-host' => '',
			'smtp-port' => 0,
			'smtp-ssl-mode' => '',
			'smtp-user' => '',
			'smtp-password' => '',
		];

		$input = $this->createMock(InputInterface::class);
		$input->method('getArgument')
			->willReturnCallback(fn ($arg) => $data[$arg] ?? null);
		$output = $this->createMock(OutputInterface::class);
		$output->expects($this->once())
			->method('writeln')
			->with("<error>User $userId does not exist</error>");

		$this->userManager->expects($this->once())
			->method('userExists')
			->with($userId)
			->willReturn(false);

		$this->assertEquals(1, $this->command->run($input, $output));
	}
}
