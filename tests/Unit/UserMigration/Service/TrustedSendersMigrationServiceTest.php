<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Unit\UserMigration\Service;

use ChristophWurst\Nextcloud\Testing\ServiceMockObject;
use ChristophWurst\Nextcloud\Testing\TestCase;
use OCA\Mail\Db\TrustedSender;
use OCA\Mail\Exception\InvalidAddressException;
use OCA\Mail\Tests\Unit\UserMigration\RecordsConsoleOutput;
use OCA\Mail\UserMigration\Service\TrustedSendersMigrationService;
use OCP\IUser;
use OCP\UserMigration\IExportDestination;
use OCP\UserMigration\IImportSource;
use OCP\UserMigration\UserMigrationException;
use PHPUnit\Framework\MockObject\MockObject;
use Symfony\Component\Console\Output\OutputInterface;

final class TrustedSendersMigrationServiceTest extends TestCase {
	use RecordsConsoleOutput;

	private const USER_ID = '123';
	private OutputInterface&MockObject $output;
	private IUser&MockObject $user;
	private IExportDestination&MockObject $exportDestination;
	private IImportSource&MockObject $importSource;
	private ServiceMockObject $serviceMock;
	private TrustedSendersMigrationService $migrationService;

	protected function setUp(): void {
		parent::setUp();

		$this->output = $this->createMock(OutputInterface::class);
		$this->exportDestination = $this->createMock(IExportDestination::class);
		$this->importSource = $this->createMock(IImportSource::class);

		$this->user = $this->createMock(IUser::class);
		$this->user->method('getUID')->willReturn(self::USER_ID);

		$this->serviceMock = $this->createServiceMock(TrustedSendersMigrationService::class);
		$this->migrationService = $this->serviceMock->getService();
	}

	public function testEstimatedExportSizeScalesWithSenderCount(): void {
		$this->serviceMock->getParameter('trustedSenderService')
			->method('getTrusted')
			->with(self::USER_ID)
			->willReturn([$this->getTrustedIndividual(), $this->getTrustedDomain()]);

		$size = $this->migrationService->getEstimatedExportSize($this->user);

		self::assertSame(2 * TrustedSendersMigrationService::ESTIMATED_TRUSTED_SENDER_SIZE, $size);
	}

	public function testExportsMultipleTrustedSenders(): void {
		$trustedSendersList = [$this->getTrustedIndividual(), $this->getTrustedDomain()];
		$this->exportDestination->expects(self::once())
			->method('addFileContents')
			->with(TrustedSendersMigrationService::TRUSTED_SENDERS_FILE, json_encode($trustedSendersList));

		$this->serviceMock->getParameter('trustedSenderService')
			->method('getTrusted')
			->with(self::USER_ID)
			->willReturn($trustedSendersList);
		$this->migrationService->exportTrustedSenders($this->user, $this->exportDestination, $this->output);
	}

	public function testExportsNoneTrustedSenders(): void {
		$trustedSendersList = [];
		$this->exportDestination->expects(self::once())
			->method('addFileContents')
			->with(TrustedSendersMigrationService::TRUSTED_SENDERS_FILE, json_encode($trustedSendersList));

		$this->serviceMock->getParameter('trustedSenderService')
			->method('getTrusted')
			->with(self::USER_ID)
			->willReturn($trustedSendersList);
		$this->migrationService->exportTrustedSenders($this->user, $this->exportDestination, $this->output);
	}

	public function testImportMultipleTrustedSenders(): void {
		$trustedIndividual = $this->getTrustedIndividual();
		$trustedDomain = $this->getTrustedDomain();
		$trustedSendersList = [$trustedIndividual, $trustedDomain];
		$this->importSource->expects(self::once())
			->method('getFileContents')
			->with(TrustedSendersMigrationService::TRUSTED_SENDERS_FILE)
			->willReturn(json_encode($trustedSendersList));

		$callCount = 0;
		$expectedSenders = [$trustedIndividual, $trustedDomain];
		$this->serviceMock->getParameter('trustedSenderService')
			->expects(self::exactly(2))
			->method('trust')
			->willReturnCallback(function (string $uid, string $email, string $type) use (&$callCount, $expectedSenders): void {
				$expectedSender = $expectedSenders[$callCount];
				self::assertSame(self::USER_ID, $uid);
				self::assertEquals([$expectedSender->getEmail(), $expectedSender->getType()], [$email, $type]);
				$callCount++;
			});

		$this->migrationService->importTrustedSenders($this->user, $this->importSource, $this->output);
	}

	public function testImportNoFileIsBeingIgnored(): void {
		$this->importSource->expects(self::once())
			->method('getFileContents')
			->with(TrustedSendersMigrationService::TRUSTED_SENDERS_FILE)
			->willThrowException(new UserMigrationException());

		$this->serviceMock->getParameter('trustedSenderService')
			->expects(self::never())
			->method('trust');

		$this->migrationService->importTrustedSenders($this->user, $this->importSource, $this->output);
	}

	public static function provideFileContentsWithNoTrustedSendersImported(): \Iterator {
		yield 'empty list' => [json_encode([])];
		yield 'invalid JSON' => ['this is not valid json {{{'];
		yield 'JSON object instead of list' => [json_encode(['unexpected' => 'object'])];
	}

	/**
	 * @dataProvider provideFileContentsWithNoTrustedSendersImported
	 */
	public function testImportEmptyOrInvalidTrustedSenders(string $fileContents): void {
		$this->importSource->expects(self::once())
			->method('getFileContents')
			->with(TrustedSendersMigrationService::TRUSTED_SENDERS_FILE)
			->willReturn($fileContents);

		$this->serviceMock->getParameter('trustedSenderService')
			->expects(self::never())
			->method('trust');

		$this->migrationService->importTrustedSenders($this->user, $this->importSource, $this->output);
	}

	private function getTrustedIndividual(): TrustedSender {
		$individualSender = new TrustedSender;

		$individualSender->setId(1);
		$individualSender->setUserId(self::USER_ID);
		$individualSender->setEmail('max@mustermann.com');
		$individualSender->setType('individual');

		return $individualSender;
	}

	private function getTrustedDomain(): TrustedSender {
		$domainSender = new TrustedSender();

		$domainSender->setId(2);
		$domainSender->setUserId(self::USER_ID);
		$domainSender->setEmail('nextcloud.com');
		$domainSender->setType('domain');

		return $domainSender;
	}

	public function testImportReportsInvalidTrustedSendersAsANotice(): void {
		$this->recordConsoleOutput();
		$this->importSource->method('getFileContents')
			->with(TrustedSendersMigrationService::TRUSTED_SENDERS_FILE)
			->willReturn('this is not valid json {{{');

		$this->migrationService->importTrustedSenders($this->user, $this->importSource, $this->output);

		$this->assertWritten('is invalid and will be skipped', 0);
	}

	public function testImportSkipsOnlyTheMalformedTrustedSender(): void {
		$this->recordConsoleOutput();
		$this->importSource->method('getFileContents')
			->with(TrustedSendersMigrationService::TRUSTED_SENDERS_FILE)
			->willReturn(json_encode([
				['email' => 'malformed@doe.com', 'type' => null],
				['email' => 'jane@doe.com', 'type' => 'individual'],
			]));
		$this->serviceMock->getParameter('trustedSenderService')
			->expects(self::once())
			->method('trust')
			->with(self::USER_ID, 'jane@doe.com', 'individual');

		$this->migrationService->importTrustedSenders($this->user, $this->importSource, $this->output);

		$this->assertWritten('A trusted sender of ' . self::USER_ID . ' is invalid', 0);
	}

	public function testImportSkipsOnlyTheRejectedTrustedSender(): void {
		$this->recordConsoleOutput();
		$this->importSource->method('getFileContents')
			->with(TrustedSendersMigrationService::TRUSTED_SENDERS_FILE)
			->willReturn(json_encode([
				['email' => 'not valid', 'type' => 'domain'],
				['email' => 'alice@example.test', 'type' => 'individual'],
			]));
		$imported = [];
		$this->serviceMock->getParameter('trustedSenderService')
			->expects(self::exactly(2))
			->method('trust')
			->willReturnCallback(static function (string $uid, string $email) use (&$imported): void {
				if ($email === 'not valid') {
					throw new InvalidAddressException('Invalid domain');
				}
				$imported[] = $email;
			});

		$this->migrationService->importTrustedSenders($this->user, $this->importSource, $this->output);

		$this->assertSame(['alice@example.test'], $imported);
		$this->assertWritten('A trusted sender of ' . self::USER_ID . ' is invalid', 0);
	}
}
