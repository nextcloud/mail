<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\Integration;

use ChristophWurst\Nextcloud\Testing\TestCase;
use OCA\Mail\AppInfo\Application;
use OCA\Mail\ConfigLexicon;
use OCA\Mail\Integration\GoogleIntegration;
use OCA\Mail\Tests\Unit\AuditLog\AuditEvents;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\Http\Client\IClientService;
use OCP\IAppConfig;
use OCP\IURLGenerator;
use OCP\Log\Audit\CriticalActionPerformedEvent;
use OCP\Security\ICrypto;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;

final class GoogleIntegrationTest extends TestCase {
	private IAppConfig&MockObject $appConfig;
	private ICrypto&MockObject $crypto;
	private IEventDispatcher&MockObject $eventDispatcher;
	private GoogleIntegration $integration;

	protected function setUp(): void {
		parent::setUp();

		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->crypto = $this->createMock(ICrypto::class);
		$this->eventDispatcher = $this->createMock(IEventDispatcher::class);

		$this->integration = new GoogleIntegration(
			$this->createMock(ITimeFactory::class),
			$this->appConfig,
			$this->crypto,
			$this->createMock(IClientService::class),
			$this->createMock(IURLGenerator::class),
			$this->createMock(LoggerInterface::class),
			$this->eventDispatcher,
		);
	}

	private function expectAuditEvent(string $operation, string $message, array $parameters): void {
		$this->eventDispatcher
			->expects(self::once())
			->method('dispatchTyped')
			->with(self::callback(fn (CriticalActionPerformedEvent $event): bool => AuditEvents::hasOperation($event, $operation)
				&& $event->getLogMessage() === $message
				&& $event->getParameters() === $parameters));
	}

	public function testGetClientId(): void {
		$this->appConfig->expects($this->once())
			->method('getValueString')
			->with(Application::APP_ID, ConfigLexicon::GOOGLE_OAUTH_CLIENT_ID)
			->willReturn('client-id');

		$this->assertSame('client-id', $this->integration->getClientId());
	}

	public function testGetClientIdNotConfigured(): void {
		$this->appConfig->expects($this->once())
			->method('getValueString')
			->with(Application::APP_ID, ConfigLexicon::GOOGLE_OAUTH_CLIENT_ID)
			->willReturn('');

		$this->assertSame('', $this->integration->getClientId());
	}

	public function testConfigureLogsClientIdWithoutSecret(): void {
		$this->crypto
			->method('encrypt')
			->with('secret')
			->willReturn('encrypted');
		$this->appConfig
			->expects(self::exactly(2))
			->method('setValueString');
		$this->expectAuditEvent(
			'mail.google_oauth.configured',
			'Google OAuth client "%s" was configured for mail accounts',
			['clientId' => 'client-id'],
		);

		$this->integration->configure('client-id', 'secret');
	}

	public function testUnlink(): void {
		$this->appConfig
			->expects(self::exactly(2))
			->method('deleteKey');
		$this->expectAuditEvent('mail.google_oauth.deleted', 'Google OAuth client for mail accounts was removed', []);

		$this->integration->unlink();
	}
}
