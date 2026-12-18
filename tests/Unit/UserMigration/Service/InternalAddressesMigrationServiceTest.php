<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace Unit\UserMigration\Service;

use ChristophWurst\Nextcloud\Testing\ServiceMockObject;
use ChristophWurst\Nextcloud\Testing\TestCase;
use OCA\Mail\Db\InternalAddress;
use OCA\Mail\Exception\InvalidAddressException;
use OCA\Mail\Tests\Unit\UserMigration\RecordsConsoleOutput;
use OCA\Mail\UserMigration\Service\InternalAddressesMigrationService;
use OCP\IUser;
use OCP\UserMigration\IExportDestination;
use OCP\UserMigration\IImportSource;
use OCP\UserMigration\UserMigrationException;
use PHPUnit\Framework\MockObject\MockObject;
use Symfony\Component\Console\Output\OutputInterface;

final class InternalAddressesMigrationServiceTest extends TestCase {
	use RecordsConsoleOutput;

	private const USER_ID = '123';
	private OutputInterface&MockObject $output;
	private IUser&MockObject $user;
	private IExportDestination&MockObject $exportDestination;
	private IImportSource&MockObject $importSource;
	private ServiceMockObject $serviceMock;
	private InternalAddressesMigrationService $migrationService;

	protected function setUp(): void {
		parent::setUp();

		$this->serviceMock = $this->createServiceMock(InternalAddressesMigrationService::class);
		$this->migrationService = $this->serviceMock->getService();

		$this->user = $this->createMock(IUser::class);
		$this->user->method('getUID')->willReturn(self::USER_ID);

		$this->output = $this->createMock(OutputInterface::class);
		$this->exportDestination = $this->createMock(IExportDestination::class);
		$this->importSource = $this->createMock(IImportSource::class);
	}

	public function testEstimatedExportSizeScalesWithAddressCount(): void {
		$this->serviceMock->getParameter('internalAddressService')
			->method('getInternalAddresses')
			->with(self::USER_ID)
			->willReturn([$this->getTrustedIndividual(), $this->getTrustedDomain()]);

		$size = $this->migrationService->getEstimatedExportSize($this->user);

		self::assertSame(2 * InternalAddressesMigrationService::ESTIMATED_INTERNAL_ADDRESS_SIZE, $size);
	}

	public function testExportsMultipleInternalAddresses(): void {
		$trustedSendersList = [$this->getTrustedIndividual(), $this->getTrustedDomain()];
		$this->exportDestination->expects(self::once())
			->method('addFileContents')
			->with(InternalAddressesMigrationService::INTERNAL_ADDRESSES_FILE, json_encode($trustedSendersList));

		$this->serviceMock->getParameter('internalAddressService')
			->method('getInternalAddresses')
			->with(self::USER_ID)
			->willReturn($trustedSendersList);

		$this->migrationService->exportInternalAddresses($this->user, $this->exportDestination, $this->output);
	}

	public function testExportsNoneInternalAddress(): void {
		$trustedSendersList = [];
		$this->exportDestination->expects(self::once())
			->method('addFileContents')
			->with(InternalAddressesMigrationService::INTERNAL_ADDRESSES_FILE, json_encode($trustedSendersList));

		$this->serviceMock->getParameter('internalAddressService')
			->method('getInternalAddresses')
			->with(self::USER_ID)
			->willReturn($trustedSendersList);

		$this->migrationService->exportInternalAddresses($this->user, $this->exportDestination, $this->output);
	}

	public function testImportMultipleInternalAddresses(): void {
		$trustedIndividual = $this->getTrustedIndividual();
		$trustedDomain = $this->getTrustedDomain();
		$trustedSendersList = [$trustedIndividual, $trustedDomain];
		$this->importSource->expects(self::once())
			->method('getFileContents')
			->with(InternalAddressesMigrationService::INTERNAL_ADDRESSES_FILE)
			->willReturn(json_encode($trustedSendersList));

		$callCount = 0;
		$expectedAddresses = [$trustedIndividual, $trustedDomain];
		$this->serviceMock
			->getParameter('internalAddressService')->expects(self::exactly(2))->method('add')
			->willReturnCallback(function (string $uid, string $address, string $type) use (
				&$callCount,
				$expectedAddresses
			): void {
				$expected = $expectedAddresses[$callCount];
				self::assertSame(self::USER_ID, $uid);
				self::assertSame($expected->getAddress(), $address);
				self::assertSame($expected->getType(), $type);
				$callCount++;
			});

		$this->migrationService->importInternalAddresses($this->user, $this->importSource, $this->output);
	}

	public static function provideFileContentsWithNoInternalAddressesImported(): \Iterator {
		yield 'empty list' => [json_encode([])];
		yield 'invalid JSON' => ['this is not valid json {{{'];
		yield 'JSON object instead of list' => [json_encode(['unexpected' => 'object'])];
	}

	/**
	 * @dataProvider provideFileContentsWithNoInternalAddressesImported
	 */
	public function testImportEmptyOrInvalidInternalAddresses(string $fileContents): void {
		$this->importSource
			->expects(self::once())->method('getFileContents')
			->with(InternalAddressesMigrationService::INTERNAL_ADDRESSES_FILE)
			->willReturn($fileContents);
		$this->serviceMock->getParameter('internalAddressService')->expects(self::never())->method('add');

		$this->migrationService->importInternalAddresses($this->user, $this->importSource, $this->output);
	}

	public function testImportNoFileIsBeingIgnored(): void {
		$this->importSource
			->expects(self::once())
			->method('getFileContents')
			->with(InternalAddressesMigrationService::INTERNAL_ADDRESSES_FILE)
			->willThrowException(new UserMigrationException());
		$this->serviceMock->getParameter('internalAddressService')->expects(self::never())->method('add');

		$this->migrationService->importInternalAddresses($this->user, $this->importSource, $this->output);
	}

	private function getTrustedIndividual(): InternalAddress {
		$individualSender = new InternalAddress;

		$individualSender->setId(1);
		$individualSender->setUserId(self::USER_ID);
		$individualSender->setAddress('max@mustermann.com');
		$individualSender->setType('individual');

		return $individualSender;
	}

	private function getTrustedDomain(): InternalAddress {
		$domainSender = new InternalAddress();

		$domainSender->setId(2);
		$domainSender->setUserId(self::USER_ID);
		$domainSender->setAddress('nextcloud.com');
		$domainSender->setType('domain');

		return $domainSender;
	}

	public function testImportReportsInvalidInternalAddressesAsANotice(): void {
		$this->recordConsoleOutput();
		$this->importSource->method('getFileContents')
			->with(InternalAddressesMigrationService::INTERNAL_ADDRESSES_FILE)
			->willReturn('this is not valid json {{{');

		$this->migrationService->importInternalAddresses($this->user, $this->importSource, $this->output);

		$this->assertWritten('is invalid and will be skipped', 0);
	}

	public function testImportSkipsOnlyTheMalformedInternalAddress(): void {
		$this->recordConsoleOutput();
		$this->importSource->method('getFileContents')
			->with(InternalAddressesMigrationService::INTERNAL_ADDRESSES_FILE)
			->willReturn(json_encode([
				['id' => 1, 'address' => null, 'uid' => self::USER_ID, 'type' => 'individual'],
				['id' => 2, 'address' => 'jane@doe.com', 'uid' => self::USER_ID, 'type' => 'individual'],
			]));
		$this->serviceMock->getParameter('internalAddressService')
			->expects(self::once())
			->method('add')
			->with(self::USER_ID, 'jane@doe.com', 'individual');

		$this->migrationService->importInternalAddresses($this->user, $this->importSource, $this->output);

		$this->assertWritten('An internal address of ' . self::USER_ID . ' is invalid', 0);
	}

	public function testImportSkipsOnlyTheRejectedInternalAddress(): void {
		$this->recordConsoleOutput();
		$this->importSource->method('getFileContents')
			->with(InternalAddressesMigrationService::INTERNAL_ADDRESSES_FILE)
			->willReturn(json_encode([
				['id' => 1, 'address' => 'not valid', 'uid' => self::USER_ID, 'type' => 'domain'],
				['id' => 2, 'address' => 'alice@example.test', 'uid' => self::USER_ID, 'type' => 'individual'],
			]));
		$imported = [];
		$this->serviceMock->getParameter('internalAddressService')
			->expects(self::exactly(2))
			->method('add')
			->willReturnCallback(static function (string $uid, string $address) use (&$imported): ?InternalAddress {
				if ($address === 'not valid') {
					throw new InvalidAddressException('Invalid domain');
				}
				$imported[] = $address;
				return null;
			});

		$this->migrationService->importInternalAddresses($this->user, $this->importSource, $this->output);

		$this->assertSame(['alice@example.test'], $imported);
		$this->assertWritten('An internal address of ' . self::USER_ID . ' is invalid', 0);
	}
}
