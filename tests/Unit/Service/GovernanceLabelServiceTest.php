<?php

declare(strict_types=1);

/*
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\Service;

use ChristophWurst\Nextcloud\Testing\TestCase;
use NCU\Governance\ILabelManager;
use NCU\Governance\LabelModification;
use NCU\Governance\LabelType;
use NCU\Governance\ResourceLabel;
use OCA\Mail\Resource\MessageResourceType;
use OCA\Mail\Service\GovernanceLabelService;
use OCP\Actor\Actor;
use OCP\Actor\Principal;
use OCP\IConfig;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Container\ContainerInterface;

class GovernanceLabelServiceTest extends TestCase {
	private ILabelManager&MockObject $labelManager;
	private IConfig&MockObject $config;
	private GovernanceLabelService $service;

	protected function setUp(): void {
		parent::setUp();

		$this->labelManager = $this->createMock(ILabelManager::class);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')
			->with(ILabelManager::class)
			->willReturn($this->labelManager);
		$this->config = $this->createMock(IConfig::class);
		$this->config->method('getSystemValueString')
			->with('instanceid')
			->willReturn('abc123');
		$this->service = new GovernanceLabelService(
			$container,
			$this->config,
		);
	}

	private function createLabel(string $id, ?string $color, LabelModification $canAssign): ResourceLabel {
		return new ResourceLabel(
			$id,
			LabelType::Sensitivity,
			'Label ' . $id,
			null,
			$color,
			1,
			false,
			$canAssign,
			LabelModification::No,
		);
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

	public function testGetLabels(): void {
		$this->labelManager->expects(self::once())
			->method('getAssignableLabelsForResourceType')
			->with(
				self::callback(static fn (Actor $actor): bool => $actor->principal->equals(Principal::user('alice'))),
				MessageResourceType::ID,
				LabelType::Sensitivity,
			)
			->willReturn([
				$this->createLabel('42', 'ff0000', LabelModification::Yes),
				$this->createLabel('43', null, LabelModification::WithReason),
			]);

		$labels = $this->service->getLabels('alice');

		self::assertEquals([
			'42' => [
				'id' => '42',
				'name' => 'Label 42',
				'description' => null,
				'color' => '#ff0000',
				'priority' => 1,
				'assignable' => true,
			],
			'43' => [
				'id' => '43',
				'name' => 'Label 43',
				'description' => null,
				'color' => null,
				'priority' => 1,
				'assignable' => false,
			],
		], $labels);
	}

	public function testGetLabelsKeepsPrefixedColor(): void {
		$this->labelManager->method('getAssignableLabelsForResourceType')
			->willReturn([$this->createLabel('42', '#0082c9', LabelModification::Yes)]);

		$labels = $this->service->getLabels('alice');

		self::assertSame('#0082c9', $labels['42']['color']);
	}

	public function testGetLabelsPerUser(): void {
		$this->labelManager->expects(self::exactly(2))
			->method('getAssignableLabelsForResourceType')
			->willReturnCallback(fn (Actor $actor): array => match ($actor->principal->id) {
				'alice' => [$this->createLabel('42', null, LabelModification::Yes)],
				'bob' => [],
			});

		$aliceLabels = $this->service->getLabels('alice');
		$bobLabels = $this->service->getLabels('bob');
		$this->service->getLabels('alice');

		self::assertCount(1, $aliceLabels);
		self::assertSame([], $bobLabels);
	}

	public function testCanAssign(): void {
		$this->labelManager->method('getAssignableLabelsForResourceType')
			->willReturn([$this->createLabel('42', null, LabelModification::Yes)]);

		$canAssign = $this->service->canAssign('alice', '42');

		self::assertTrue($canAssign);
	}

	public function testCanAssignLabelThatMayNotBeAssigned(): void {
		$this->labelManager->method('getAssignableLabelsForResourceType')
			->willReturn([$this->createLabel('42', null, LabelModification::No)]);

		$canAssign = $this->service->canAssign('alice', '42');

		self::assertFalse($canAssign);
	}

	public function testCanAssignLabelOutsideOfThePoliciesOfTheUser(): void {
		$this->labelManager->method('getAssignableLabelsForResourceType')
			->willReturn([]);

		$canAssign = $this->service->canAssign('alice', '42');

		self::assertFalse($canAssign);
	}

	public function testBuildHeaderValue(): void {
		$value = $this->service->buildHeaderValue('42');

		self::assertSame('id=42; origin=abc123', $value);
	}

	public function testParseHeaderLabelId(): void {
		$labelId = $this->service->parseHeaderLabelId('id=42; origin=abc123');

		self::assertSame('42', $labelId);
	}

	public function testParseHeaderLabelIdWithForeignOrigin(): void {
		$labelId = $this->service->parseHeaderLabelId('id=42; origin=otherinstance');

		self::assertNull($labelId);
	}

	public function testParseHeaderLabelIdWithGarbage(): void {
		$labelId = $this->service->parseHeaderLabelId('not a valid header');

		self::assertNull($labelId);
	}

	public function testParseHeaderLabelIdWithNull(): void {
		$labelId = $this->service->parseHeaderLabelId(null);

		self::assertNull($labelId);
	}
}
