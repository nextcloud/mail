<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2021 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Mail\Tests\Unit\Controller;

use ChristophWurst\Nextcloud\Testing\ServiceMockObject;
use Horde\ManageSieve\Exception;
use OCA\Mail\AuditLog\AuditLogger;
use OCA\Mail\Controller\SieveController;
use OCA\Mail\Db\MailAccount;
use OCA\Mail\Db\MailAccountMapper;
use OCA\Mail\Exception\CouldNotConnectException;
use OCA\Mail\Exception\DelegationForbiddenException;
use OCA\Mail\Service\DelegationService;
use OCA\Mail\Service\SieveService;
use OCA\Mail\Sieve\NamedSieveScript;
use OCA\Mail\Sieve\SieveClientFactory;
use OCA\Mail\Tests\Integration\TestCase;
use OCP\IRequest;
use OCP\Security\ICrypto;
use OCP\Security\IRemoteHostValidator;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;

final class SieveControllerTest extends TestCase {
	private IRemoteHostValidator&MockObject $remoteHostValidator;

	/** @var ServiceMockObject */
	private $serviceMock;

	/** @var SieveController */
	private $sieveController;

	private string $userId = 'testUser';

	protected function setUp(): void {
		parent::setUp();

		$this->remoteHostValidator = $this->createMock(IRemoteHostValidator::class);
		$this->remoteHostValidator->method('isValid')->willReturn(true);

		$this->serviceMock = $this->createServiceMock(
			SieveController::class,
			[
				'hostValidator' => $this->remoteHostValidator,
				'userId' => $this->userId,
			]
		);
		$this->serviceMock->getParameter('delegationService')
			->method('resolveAccountUserId')
			->willReturn($this->userId);
		$this->sieveController = $this->serviceMock->getService();
	}

	public function testUpdateAccountDisable(): void {
		$mailAccount = new MailAccount();
		$mailAccountMapper = $this->serviceMock->getParameter('mailAccountMapper');
		$mailAccountMapper->expects($this->once())
			->method('find')
			->with($this->userId, 2)
			->willReturn($mailAccount);
		$mailAccountMapper->expects($this->once())
			->method('save');
		$this->serviceMock->getParameter('auditLogger')
			->expects($this->once())
			->method('sieveAccountUpdated')
			->with($mailAccount);

		$response = $this->sieveController->updateAccount(2, false, '', 0, '', '', '');

		$this->assertEquals(200, $response->getStatus());
		$this->assertEquals(false, $response->getData()['sieveEnabled']);
	}

	public function testUpdateAccountEnable(): void {
		$mailAccount = new MailAccount();
		$mailAccountMapper = $this->serviceMock->getParameter('mailAccountMapper');
		$mailAccountMapper->expects($this->once())
			->method('find')
			->with($this->userId, 2)
			->willReturn($mailAccount);
		$mailAccountMapper->expects($this->once())
			->method('save');
		$this->serviceMock->getParameter('auditLogger')
			->expects($this->once())
			->method('sieveAccountUpdated')
			->with($mailAccount);

		$response = $this->sieveController->updateAccount(2, true, 'localhost', 4190, 'user', 'password', '');

		$this->assertEquals(200, $response->getStatus());
		$this->assertEquals(true, $response->getData()['sieveEnabled']);
	}

	public function testUpdateAccountEnableImapCredentials(): void {
		$mailAccount = new MailAccount();
		$mailAccount->setInboundUser('imap_user');
		$mailAccount->setInboundPassword('imap_password');

		$mailAccountMapper = $this->serviceMock->getParameter('mailAccountMapper');
		$mailAccountMapper->expects($this->once())
			->method('find')
			->with($this->userId, 2)
			->willReturn($mailAccount);
		$mailAccountMapper->expects($this->once())
			->method('save');

		$response = $this->sieveController->updateAccount(2, true, 'localhost', 4190, '', '', '');

		$this->assertEquals(200, $response->getStatus());
		$this->assertEquals(true, $response->getData()['sieveEnabled']);
	}

	public function testUpdateAccountEnableNoConnection(): void {
		$this->expectException(CouldNotConnectException::class);
		$this->expectExceptionMessage('Connection to ManageSieve at localhost:4190 failed. Computer says no');

		$mailAccountMapper = $this->serviceMock->getParameter('mailAccountMapper');
		$mailAccountMapper->expects($this->once())
			->method('find')
			->with($this->userId, 2)
			->willReturn(new MailAccount());

		$sieveClientFactory = $this->serviceMock->getParameter('sieveClientFactory');
		$sieveClientFactory->expects($this->once())
			->method('createClient')
			->willThrowException(new Exception('Computer says no'));

		$response = $this->sieveController->updateAccount(2, true, 'localhost', 4190, 'user', 'password', '');
	}

	public function testUpdateAccountIsForbiddenForDelegates(): void {
		$delegationService = $this->createMock(DelegationService::class);
		$delegationService->expects($this->once())
			->method('resolveAccountUserId')
			->with(2, $this->userId)
			->willReturn('accountOwner');
		$mailAccountMapper = $this->createMock(MailAccountMapper::class);
		$mailAccountMapper->expects($this->never())
			->method('find');
		$sieveClientFactory = $this->createMock(SieveClientFactory::class);
		$sieveClientFactory->expects($this->never())
			->method('createClient');
		$hostValidator = $this->createMock(IRemoteHostValidator::class);
		$hostValidator->method('isValid')
			->willReturn(true);
		$controller = new SieveController(
			$this->createMock(IRequest::class),
			$this->userId,
			$mailAccountMapper,
			$sieveClientFactory,
			$this->createMock(ICrypto::class),
			$hostValidator,
			$this->createMock(LoggerInterface::class),
			$this->createMock(SieveService::class),
			$delegationService,
			$this->createMock(AuditLogger::class),
		);

		$this->expectException(DelegationForbiddenException::class);

		$controller->updateAccount(2, true, 'sieve.example.com', 4190, 'user', 'password', 'none');
	}

	public function testGetActiveScript(): void {
		$sieveService = $this->serviceMock->getParameter('sieveService');
		$sieveService->expects($this->once())
			->method('getActiveScript')
			->with($this->userId, 2)
			->willReturn(new NamedSieveScript('nextcloud', '# foo bar'));

		$response = $this->sieveController->getActiveScript(2);

		$this->assertEquals(200, $response->getStatus());
		$this->assertEquals(['scriptName' => 'nextcloud', 'script' => '# foo bar'], $response->getData());
	}

	public function testUpdateActiveScript(): void {
		$sieveService = $this->serviceMock->getParameter('sieveService');
		$sieveService->expects($this->once())
			->method('updateActiveScript')
			->with($this->userId, 2, 'sieve script');
		$this->serviceMock->getParameter('auditLogger')
			->expects($this->once())
			->method('sieveScriptUpdated')
			->with(2, $this->userId);

		$response = $this->sieveController->updateActiveScript(2, 'sieve script');

		$this->assertEquals(200, $response->getStatus());
		$this->assertEquals([], $response->getData());
	}

	public function testUpdateActiveScriptRejected(): void {
		$this->serviceMock->getParameter('sieveService')
			->expects($this->once())
			->method('updateActiveScript')
			->willThrowException(new Exception('syntax error'));
		$this->serviceMock->getParameter('auditLogger')
			->expects($this->never())
			->method('sieveScriptUpdated');

		$response = $this->sieveController->updateActiveScript(2, 'sieve script');

		$this->assertEquals(422, $response->getStatus());
		$this->assertEquals(['message' => 'syntax error'], $response->getData());
	}
}
