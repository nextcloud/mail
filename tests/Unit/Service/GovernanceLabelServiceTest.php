<?php

declare(strict_types=1);

/*
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\Service;

use ChristophWurst\Nextcloud\Testing\TestCase;
use NCU\Governance\Exception\LabelPermissionException;
use NCU\Governance\ILabelManager;
use NCU\Governance\LabelModification;
use NCU\Governance\LabelType;
use NCU\Governance\ResourceLabel;
use NCU\Resource\ResourceReference;
use OCA\Mail\Db\LocalMessage;
use OCA\Mail\Db\Message;
use OCA\Mail\Exception\ServiceException;
use OCA\Mail\Resource\MessageResourceType;
use OCA\Mail\Service\GovernanceLabelService;
use OCP\Actor\Actor;
use OCP\Actor\Principal;
use OCP\Security\ICrypto;
use OCP\Security\ISecureRandom;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use function hash_hmac;
use function str_repeat;
use function str_replace;

class GovernanceLabelServiceTest extends TestCase {
	private const REF = 'abcdefghijklmnopqrstuvwxyz012345';

	private ILabelManager&MockObject $labelManager;
	private ISecureRandom&MockObject $secureRandom;
	private GovernanceLabelService $service;

	protected function setUp(): void {
		parent::setUp();

		$this->labelManager = $this->createMock(ILabelManager::class);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')
			->with(ILabelManager::class)
			->willReturn($this->labelManager);
		$crypto = $this->createMock(ICrypto::class);
		$crypto->method('calculateHMAC')
			->willReturnCallback(static fn (string $message): string => hash_hmac('sha512', $message, 'secret', true));
		$this->secureRandom = $this->createMock(ISecureRandom::class);
		$this->service = new GovernanceLabelService(
			$container,
			$crypto,
			$this->secureRandom,
			$this->createMock(LoggerInterface::class),
		);
	}

	private function createLabel(string $id, ?string $color, LabelModification $canAssign, LabelType $type = LabelType::Sensitivity): ResourceLabel {
		return new ResourceLabel(
			$id,
			$type,
			'Label ' . $id,
			null,
			$color,
			1,
			false,
			$canAssign,
			LabelModification::No,
		);
	}

	private static function isAlice(): callable {
		return static fn (Actor $actor): bool => $actor->principal->equals(Principal::user('alice'));
	}

	public function testIsGovernanceAvailable(): void {
		$this->labelManager->method('isAvailable')
			->willReturn(true);

		$available = $this->service->isGovernanceAvailable();

		self::assertTrue($available);
	}

	public function testIsGovernanceAvailableWithoutGovernanceApp(): void {
		$this->labelManager->method('isAvailable')
			->willReturn(false);

		$available = $this->service->isGovernanceAvailable();

		self::assertFalse($available);
	}

	public function testGetAssignableLabels(): void {
		$this->labelManager->method('isAvailable')
			->willReturn(true);
		$this->labelManager->expects(self::once())
			->method('getAssignableLabelsForResourceType')
			->with(self::callback(self::isAlice()), MessageResourceType::ID, null, LabelType::Sensitivity)
			->willReturn([
				$this->createLabel('42', 'ff0000', LabelModification::Yes),
				$this->createLabel('43', '#0082c9', LabelModification::WithReason),
				$this->createLabel('44', null, LabelModification::No),
			]);

		$labels = $this->service->getAssignableLabels('alice');

		self::assertEquals([
			[
				'id' => '42',
				'name' => 'Label 42',
				'description' => null,
				'color' => '#ff0000',
				'priority' => 1,
				'reasonRequired' => false,
			],
			[
				'id' => '43',
				'name' => 'Label 43',
				'description' => null,
				'color' => '#0082c9',
				'priority' => 1,
				'reasonRequired' => true,
			],
		], $labels);
	}

	public function testGetAssignableLabelsWithoutGovernance(): void {
		$this->labelManager->method('isAvailable')
			->willReturn(false);
		$this->labelManager->expects(self::never())
			->method('getAssignableLabelsForResourceType');

		$labels = $this->service->getAssignableLabels('alice');

		self::assertSame([], $labels);
	}

	public function testSetLabelCreatesReference(): void {
		$message = new LocalMessage();
		$this->secureRandom->expects(self::once())
			->method('generate')
			->with(GovernanceLabelService::REF_LENGTH, ISecureRandom::CHAR_ALPHANUMERIC)
			->willReturn(self::REF);

		$this->service->setLabel($message, '42', '');

		self::assertSame('42', $message->getGovernanceLabelId());
		self::assertNull($message->getGovernanceLabelReason());
		self::assertSame(self::REF, $message->getGovernanceRef());
	}

	public function testSetLabelKeepsReference(): void {
		$message = new LocalMessage();
		$message->setGovernanceRef(self::REF);
		$this->secureRandom->expects(self::never())
			->method('generate');

		$this->service->setLabel($message, '43', 'Contains customer data');

		self::assertSame('43', $message->getGovernanceLabelId());
		self::assertSame('Contains customer data', $message->getGovernanceLabelReason());
		self::assertSame(self::REF, $message->getGovernanceRef());
	}

	public function testSetLabelRemovesLabel(): void {
		$message = new LocalMessage();
		$message->setGovernanceLabelId('42');
		$message->setGovernanceLabelReason('reason');
		$message->setGovernanceRef(self::REF);

		$this->service->setLabel($message, null, 'reason');

		self::assertNull($message->getGovernanceLabelId());
		self::assertNull($message->getGovernanceLabelReason());
		self::assertNull($message->getGovernanceRef());
	}

	public function testAssignLabel(): void {
		$message = new LocalMessage();
		$message->setGovernanceLabelId('43');
		$message->setGovernanceLabelReason('Contains customer data');
		$message->setGovernanceRef(self::REF);
		$this->labelManager->method('isAvailable')
			->willReturn(true);
		$this->labelManager->expects(self::once())
			->method('assignLabel')
			->with(
				self::callback(self::isAlice()),
				new ResourceReference(MessageResourceType::ID, self::REF),
				'43',
				'Contains customer data',
			);

		$this->service->assignLabel('alice', $message);
	}

	public function testAssignLabelWithoutLabel(): void {
		$this->labelManager->expects(self::never())
			->method('assignLabel');

		$this->service->assignLabel('alice', new LocalMessage());
	}

	public function testAssignLabelWithoutGovernance(): void {
		$message = new LocalMessage();
		$message->setGovernanceLabelId('42');
		$message->setGovernanceRef(self::REF);
		$this->labelManager->method('isAvailable')
			->willReturn(false);
		$this->labelManager->expects(self::never())
			->method('assignLabel');

		$this->expectException(ServiceException::class);

		$this->service->assignLabel('alice', $message);
	}

	public function testAssignLabelDenied(): void {
		$message = new LocalMessage();
		$message->setGovernanceLabelId('42');
		$message->setGovernanceRef(self::REF);
		$this->labelManager->method('isAvailable')
			->willReturn(true);
		$denied = new LabelPermissionException('denied');
		$this->labelManager->method('assignLabel')
			->willThrowException($denied);

		try {
			$this->service->assignLabel('alice', $message);
			self::fail('Expected a ServiceException');
		} catch (ServiceException $e) {
			self::assertSame($denied, $e->getPrevious());
		}
	}

	public function testParseSignedHeader(): void {
		$header = $this->service->buildHeaderValue(self::REF, 'alice smith@example.com');

		$parsed = $this->service->parseHeader(' ' . $header);

		self::assertSame(['ref' => self::REF, 'sender' => 'alice smith@example.com'], $parsed);
	}

	public function testParseHeaderWithChangedSender(): void {
		$header = $this->service->buildHeaderValue(self::REF, 'alice');

		$parsed = $this->service->parseHeader(str_replace('by=alice', 'by=bob', $header));

		self::assertNull($parsed);
	}

	public function testParseHeaderWithChangedReference(): void {
		$header = $this->service->buildHeaderValue(self::REF, 'alice');

		$parsed = $this->service->parseHeader(str_replace(self::REF, str_repeat('a', GovernanceLabelService::REF_LENGTH), $header));

		self::assertNull($parsed);
	}

	public function testParseHeaderWithForeignSignature(): void {
		$parsed = $this->service->parseHeader('ref=' . self::REF . '; by=alice; sig=' . hash_hmac('sha512', 'forged', 'other secret'));

		self::assertNull($parsed);
	}

	public function testParseHeaderWithGarbage(): void {
		self::assertNull($this->service->parseHeader('id=42; origin=abc123'));
		self::assertNull($this->service->parseHeader(null));
	}

	public function testApplyAssignedLabels(): void {
		$labelled = new Message();
		$labelled->setGovernanceRef(self::REF);
		$unlabelled = new Message();
		$this->labelManager->method('isAvailable')
			->willReturn(true);
		$resource = new ResourceReference(MessageResourceType::ID, self::REF);
		$this->labelManager->expects(self::once())
			->method('getAssignedLabelsForResources')
			->with(self::callback(self::isAlice()), [$resource])
			->willReturn([
				$resource->key() => [
					$this->createLabel('7', null, LabelModification::No, LabelType::Retention),
					$this->createLabel('42', 'ff0000', LabelModification::No),
				],
			]);

		$this->service->applyAssignedLabels('alice', [$labelled, $unlabelled]);

		self::assertSame([
			'id' => '42',
			'name' => 'Label 42',
			'description' => null,
			'color' => '#ff0000',
		], $labelled->jsonSerialize()['governanceLabel']);
		self::assertNull($unlabelled->jsonSerialize()['governanceLabel']);
	}

	public function testApplyAssignedLabelsWithoutReferences(): void {
		$this->labelManager->expects(self::never())
			->method('getAssignedLabelsForResources');

		$this->service->applyAssignedLabels('alice', [new Message()]);
	}
}
