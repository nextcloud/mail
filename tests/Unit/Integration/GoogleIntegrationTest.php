<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\Integration;

use ChristophWurst\Nextcloud\Testing\TestCase;
use OCA\Mail\AppInfo\Application;
use OCA\Mail\AuditLog\AuditLogger;
use OCA\Mail\ConfigLexicon;
use OCA\Mail\Integration\GoogleIntegration;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Http\Client\IClientService;
use OCP\IAppConfig;
use OCP\IURLGenerator;
use OCP\Security\ICrypto;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;

final class GoogleIntegrationTest extends TestCase {
	private IAppConfig&MockObject $appConfig;
	private ICrypto&MockObject $crypto;
	private AuditLogger&MockObject $auditLogger;
	private GoogleIntegration $integration;

	protected function setUp(): void {
		parent::setUp();

		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->crypto = $this->createMock(ICrypto::class);
		$this->auditLogger = $this->createMock(AuditLogger::class);

		$this->integration = new GoogleIntegration(
			$this->createMock(ITimeFactory::class),
			$this->appConfig,
			$this->crypto,
			$this->createMock(IClientService::class),
			$this->createMock(IURLGenerator::class),
			$this->createMock(LoggerInterface::class),
			$this->auditLogger,
		);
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

	public function testConfigure(): void {
		$this->crypto->method('encrypt')
			->with('secret')
			->willReturn('encrypted-secret');
		$this->appConfig->expects($this->exactly(2))
			->method('setValueString')
			->willReturnCallback(fn (string $app, string $key, string $value): bool => match ([$key, $value]) {
				[ConfigLexicon::GOOGLE_OAUTH_CLIENT_ID, 'client-id'], [ConfigLexicon::GOOGLE_OAUTH_CLIENT_SECRET, 'encrypted-secret'] => true,
			});
		$this->auditLogger->expects($this->once())
			->method('googleOauthConfigured')
			->with('client-id');

		$this->integration->configure('client-id', 'secret');
	}

	public function testUnlink(): void {
		$this->appConfig->expects($this->exactly(2))
			->method('deleteKey')
			->willReturnCallback(fn (string $app, string $key): bool => match ($key) {
				ConfigLexicon::GOOGLE_OAUTH_CLIENT_ID, ConfigLexicon::GOOGLE_OAUTH_CLIENT_SECRET => true,
			});
		$this->auditLogger->expects($this->once())
			->method('googleOauthDeleted');

		$this->integration->unlink();
	}
}
