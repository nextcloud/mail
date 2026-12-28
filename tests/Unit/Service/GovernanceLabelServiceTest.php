<?php

declare(strict_types=1);

/*
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\Service;

use ChristophWurst\Nextcloud\Testing\TestCase;
use NCU\Governance\Exception\GovernanceUnavailableException;
use NCU\Governance\Exception\LabelPermissionException;
use NCU\Governance\ILabelManager;
use NCU\Governance\LabelModification;
use NCU\Governance\LabelType;
use NCU\Governance\ResourceLabel;
use NCU\Resource\ResourceReference;
use OCA\Mail\Account;
use OCA\Mail\Db\LocalMessage;
use OCA\Mail\Db\MailAccount;
use OCA\Mail\Db\Mailbox;
use OCA\Mail\Db\Message;
use OCA\Mail\Db\MessageMapper;
use OCA\Mail\Exception\GovernanceLabelNotAssignableException;
use OCA\Mail\Exception\GovernanceLabelNotInheritableException;
use OCA\Mail\Exception\ServiceException;
use OCA\Mail\Model\IMAPMessage;
use OCA\Mail\Resource\MessageResourceType;
use OCA\Mail\Service\GovernanceLabelService;
use OCA\Mail\Service\MailManager;
use OCA\Mail\Service\MessagePermissionService;
use OCP\Actor\Actor;
use OCP\Actor\Principal;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IL10N;
use OCP\Security\ICrypto;
use OCP\Security\ISecureRandom;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use function array_key_exists;
use function array_map;
use function hash_hmac;
use function str_repeat;
use function str_replace;

final class GovernanceLabelServiceTest extends TestCase {
	private const REF = 'abcdefghijklmnopqrstuvwxyz012345';
	private const SOURCE_REF = 'ZYXWVUTSRQPONMLKJIHGFEDCBA987654';
	private const OTHER_SOURCE_REF = '0123456789abcdefghijklmnopqrstuv';

	private ILabelManager&MockObject $labelManager;
	private ISecureRandom&MockObject $secureRandom;
	private MessageMapper&MockObject $messageMapper;
	private MailManager&MockObject $mailManager;
	private MessagePermissionService&MockObject $messagePermissionService;
	private bool $forwardAllowed = true;
	private GovernanceLabelService $service;

	protected function setUp(): void {
		parent::setUp();

		if (!interface_exists(ILabelManager::class)) {
			$this->markTestSkipped();
		}

		$this->labelManager = $this->createMock(ILabelManager::class);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')
			->with(ILabelManager::class)
			->willReturn($this->labelManager);
		$crypto = $this->createMock(ICrypto::class);
		$crypto->method('calculateHMAC')
			->willReturnCallback(static fn (string $message): string => hash_hmac('sha512', $message, 'secret', true));
		$this->secureRandom = $this->createMock(ISecureRandom::class);
		$this->messageMapper = $this->createMock(MessageMapper::class);
		$this->mailManager = $this->createMock(MailManager::class);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')
			->willReturnArgument(0);
		$this->messagePermissionService = $this->createMock(MessagePermissionService::class);
		$this->messagePermissionService->method('canForward')
			->willReturnCallback(fn (): bool => $this->forwardAllowed);
		$this->service = new GovernanceLabelService(
			$container,
			$crypto,
			$this->secureRandom,
			$this->createMock(LoggerInterface::class),
			$this->messageMapper,
			$this->mailManager,
			$l10n,
			$this->messagePermissionService,
		);
	}

	/**
	 * @param array<int, ?string> $refsById governance references of alice's mails by database ID
	 */
	private function mockForwardedMessages(array $refsById): void {
		$this->messageMapper->method('findByUserId')
			->willReturnCallback(static function (string $userId, int $id) use ($refsById): Message {
				if ($userId !== 'alice' || !array_key_exists($id, $refsById)) {
					throw new DoesNotExistException('not found');
				}
				$message = new Message();
				$message->setGovernanceRef($refsById[$id]);
				return $message;
			});
	}

	/**
	 * @param array<string, ?string> $labelIdsByRef assigned sensitivity label by governance reference
	 * @param list<string> $publishedLabelIds labels alice may assign
	 */
	private function mockGovernance(array $labelIdsByRef, array $publishedLabelIds): void {
		$this->labelManager->method('isAvailable')
			->willReturn(true);
		$this->labelManager->method('getAssignedLabelsForResources')
			->willReturnCallback(function (Actor $actor, array $resources) use ($labelIdsByRef): array {
				$assigned = [];
				foreach ($resources as $resource) {
					$labelId = $labelIdsByRef[$resource->id] ?? null;
					$assigned[$resource->key()] = $labelId === null ? [] : [$this->createLabel($labelId, null, LabelModification::No)];
				}
				return $assigned;
			});
		$this->labelManager->method('getAssignableLabelsForResourceType')
			->willReturn(array_map(fn (string $id) => $this->createLabel($id, null, LabelModification::Yes), $publishedLabelIds));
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

	public function testGetAssignableLabelsWhenGovernanceFails(): void {
		$this->labelManager->method('isAvailable')
			->willReturn(true);
		$this->labelManager->method('getAssignableLabelsForResourceType')
			->willThrowException(new GovernanceUnavailableException('down'));

		$labels = $this->service->getAssignableLabels('alice');

		self::assertSame([], $labels);
	}

	public function testGetAssignableLabelsWhenResourceTypeIsNotRegistered(): void {
		$this->labelManager->method('isAvailable')
			->willReturn(true);
		$this->labelManager->method('getAssignableLabelsForResourceType')
			->willThrowException(new \InvalidArgumentException('mail:message is not registered'));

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

	public function testSetRequestedLabelInheritsLabelOfForwardedMessage(): void {
		$message = new LocalMessage();
		$this->mockForwardedMessages([1 => self::SOURCE_REF]);
		$this->mockGovernance([self::SOURCE_REF => '42'], ['42', '43']);
		$this->secureRandom->method('generate')
			->willReturn(self::REF);

		$this->service->setRequestedLabel('alice', $message, '43', null, [1], []);

		self::assertSame('42', $message->getGovernanceLabelId());
		self::assertSame(self::REF, $message->getGovernanceRef());
		self::assertSame(self::SOURCE_REF, $message->getGovernanceSourceRefs());
	}

	public function testSetRequestedLabelInheritsLabelOfMessageAttachment(): void {
		$message = new LocalMessage();
		$this->mockForwardedMessages([1 => self::SOURCE_REF]);
		$this->mockGovernance([self::SOURCE_REF => '42'], ['42', '43']);
		$this->secureRandom->method('generate')
			->willReturn(self::REF);

		$this->service->setRequestedLabel('alice', $message, null, null, null, [['type' => 'message', 'id' => '1']]);

		self::assertSame('42', $message->getGovernanceLabelId());
		self::assertSame(self::SOURCE_REF, $message->getGovernanceSourceRefs());
	}

	public function testSetRequestedLabelInheritsLabelOfMessageAttachmentAndForwardedMessages(): void {
		$message = new LocalMessage();
		$this->mockForwardedMessages([1 => self::SOURCE_REF, 2 => self::OTHER_SOURCE_REF]);
		$this->mockGovernance([self::SOURCE_REF => '42', self::OTHER_SOURCE_REF => '42'], ['42']);
		$this->secureRandom->method('generate')
			->willReturn(self::REF);

		$this->service->setRequestedLabel('alice', $message, null, null, [1], [['type' => 'message/rfc822', 'id' => 2], ['type' => 'message', 'id' => 1]]);

		self::assertSame('42', $message->getGovernanceLabelId());
		self::assertSame(self::SOURCE_REF . ',' . self::OTHER_SOURCE_REF, $message->getGovernanceSourceRefs());
	}

	public function testSetRequestedLabelRejectsMessageAttachmentWithDifferentLabel(): void {
		$message = new LocalMessage();
		$this->mockForwardedMessages([1 => self::SOURCE_REF, 2 => self::OTHER_SOURCE_REF]);
		$this->mockGovernance([self::SOURCE_REF => '42', self::OTHER_SOURCE_REF => '43'], ['42', '43']);

		$this->expectException(GovernanceLabelNotInheritableException::class);

		$this->service->setRequestedLabel('alice', $message, null, null, [1], [['type' => 'message', 'id' => 2]]);
	}

	public function testSetRequestedLabelIgnoresOtherAttachments(): void {
		$message = new LocalMessage();
		$this->messageMapper->expects(self::never())
			->method('findByUserId');
		$this->labelManager->method('isAvailable')
			->willReturn(true);
		$this->labelManager->method('getAssignableLabelsForResourceType')
			->willReturn([$this->createLabel('43', null, LabelModification::Yes)]);
		$this->secureRandom->method('generate')
			->willReturn(self::REF);

		$this->service->setRequestedLabel('alice', $message, '43', null, null, [['type' => 'local', 'id' => 1], ['type' => 'message-attachment', 'id' => 1, 'messageId' => 1]]);

		self::assertSame('43', $message->getGovernanceLabelId());
		self::assertNull($message->getGovernanceSourceRefs());
	}

	public function testSetRequestedLabelKeepsInheritedLabelOnUpdate(): void {
		$message = new LocalMessage();
		$message->setGovernanceLabelId('42');
		$message->setGovernanceRef(self::REF);
		$message->setGovernanceSourceRefs(self::SOURCE_REF);
		$this->mockGovernance([self::SOURCE_REF => '42'], ['42']);

		$this->service->setRequestedLabel('alice', $message, null, null, null, []);

		self::assertSame('42', $message->getGovernanceLabelId());
		self::assertSame(self::REF, $message->getGovernanceRef());
		self::assertSame(self::SOURCE_REF, $message->getGovernanceSourceRefs());
	}

	public function testSetRequestedLabelChecksLabelsOfAccountOwner(): void {
		$message = new LocalMessage();
		$this->labelManager->method('isAvailable')
			->willReturn(true);
		$this->labelManager->expects(self::once())
			->method('getAssignableLabelsForResourceType')
			->with(self::callback(static fn (Actor $actor): bool => $actor->principal->equals(Principal::user('amy'))))
			->willReturn([$this->createLabel('43', null, LabelModification::Yes)]);
		$this->secureRandom->method('generate')
			->willReturn(self::REF);

		$this->service->setRequestedLabel('amy', $message, '43', null, null, []);

		self::assertSame('43', $message->getGovernanceLabelId());
	}

	public function testSetRequestedLabelRejectsLabelNotAssignableByAccountOwner(): void {
		$message = new LocalMessage();
		$this->mockGovernance([], ['42']);

		$this->expectException(GovernanceLabelNotAssignableException::class);
		$this->expectExceptionMessage('This sensitivity label cannot be used for messages sent from this account.');

		$this->service->setRequestedLabel('alice', $message, '43', null, null, []);
	}

	public function testSetRequestedLabelKeepsLabelWhileGovernanceIsUnavailable(): void {
		$message = new LocalMessage();
		$this->labelManager->method('isAvailable')
			->willReturn(false);
		$this->secureRandom->method('generate')
			->willReturn(self::REF);

		$this->service->setRequestedLabel('alice', $message, '43', null, null, []);

		self::assertSame('43', $message->getGovernanceLabelId());
	}

	public function testSetRequestedLabelKeepsUnpublishedLabelOfImapDraft(): void {
		$this->mockGovernance([], []);
		$labelled = new LocalMessage();
		$labelled->setGovernanceLabelId('43');
		$this->mockImapDraft(7, $this->service->buildDraftHeaderValue($labelled, 'alice'));
		$this->secureRandom->method('generate')
			->willReturn(self::REF);
		$message = new LocalMessage();
		$this->service->restoreDraftLabel($this->createAccount('alice'), $message, 7);

		$this->service->setRequestedLabel('alice', $message, '43', null, null, []);

		self::assertSame('43', $message->getGovernanceLabelId());
	}

	public function testSetRequestedLabelKeepsSavedLabelWithoutCheck(): void {
		$message = new LocalMessage();
		$message->setGovernanceLabelId('43');
		$message->setGovernanceRef(self::REF);
		$this->labelManager->expects(self::never())
			->method('getAssignableLabelsForResourceType');

		$this->service->setRequestedLabel('alice', $message, '43', 'reason', null, []);

		self::assertSame('43', $message->getGovernanceLabelId());
		self::assertSame('reason', $message->getGovernanceLabelReason());
	}

	public function testSetRequestedLabelLetsUserPickForUnlabelledForwardedMessage(): void {
		$message = new LocalMessage();
		$this->mockForwardedMessages([1 => null]);
		$this->labelManager->method('isAvailable')
			->willReturn(true);
		$this->labelManager->method('getAssignableLabelsForResourceType')
			->willReturn([$this->createLabel('43', null, LabelModification::Yes)]);
		$this->labelManager->expects(self::never())
			->method('getAssignedLabelsForResources');
		$this->secureRandom->method('generate')
			->willReturn(self::REF);

		$this->service->setRequestedLabel('alice', $message, '43', null, [1], []);

		self::assertSame('43', $message->getGovernanceLabelId());
		self::assertNull($message->getGovernanceSourceRefs());
	}

	public function testSetRequestedLabelInheritsSharedLabelOfSeveralMessages(): void {
		$message = new LocalMessage();
		$this->mockForwardedMessages([1 => self::SOURCE_REF, 2 => self::OTHER_SOURCE_REF, 3 => null]);
		$this->mockGovernance([self::SOURCE_REF => '42', self::OTHER_SOURCE_REF => '42'], ['42']);
		$this->secureRandom->method('generate')
			->willReturn(self::REF);

		$this->service->setRequestedLabel('alice', $message, null, null, [1, 2, 3], []);

		self::assertSame('42', $message->getGovernanceLabelId());
		self::assertSame(self::SOURCE_REF . ',' . self::OTHER_SOURCE_REF, $message->getGovernanceSourceRefs());
	}

	public function testSetRequestedLabelRejectsDifferentLabels(): void {
		$message = new LocalMessage();
		$this->mockForwardedMessages([1 => self::SOURCE_REF, 2 => self::OTHER_SOURCE_REF]);
		$this->mockGovernance([self::SOURCE_REF => '42', self::OTHER_SOURCE_REF => '43'], ['42', '43']);

		$this->expectException(GovernanceLabelNotInheritableException::class);
		$this->expectExceptionMessage('The messages have different sensitivity labels and cannot be forwarded together.');

		$this->service->setRequestedLabel('alice', $message, null, null, [1, 2], []);
	}

	public function testSetRequestedLabelRejectsUnpublishedLabel(): void {
		$message = new LocalMessage();
		$this->mockForwardedMessages([1 => self::SOURCE_REF]);
		$this->mockGovernance([self::SOURCE_REF => '42'], ['43']);

		$this->expectException(GovernanceLabelNotInheritableException::class);
		$this->expectExceptionMessage('The sensitivity label of the forwarded message is not available to you, so it cannot be forwarded.');

		$this->service->setRequestedLabel('alice', $message, null, null, [1], []);
	}

	public function testSetRequestedLabelRejectsLabelHiddenFromUser(): void {
		$message = new LocalMessage();
		$this->mockForwardedMessages([1 => self::SOURCE_REF, 2 => self::OTHER_SOURCE_REF]);
		$this->mockGovernance([self::SOURCE_REF => '42', self::OTHER_SOURCE_REF => null], ['42']);

		$this->expectException(GovernanceLabelNotInheritableException::class);
		$this->expectExceptionMessage('The sensitivity label of the forwarded message is not available to you, so it cannot be forwarded.');

		$this->service->setRequestedLabel('alice', $message, null, null, [1, 2], []);
	}

	public function testSetRequestedLabelRejectsMessageNotAllowedToForward(): void {
		$message = new LocalMessage();
		$this->mockForwardedMessages([1 => self::SOURCE_REF, 2 => null]);
		$this->mockGovernance([self::SOURCE_REF => '42'], ['42']);
		$this->forwardAllowed = false;

		$this->expectException(GovernanceLabelNotInheritableException::class);
		$this->expectExceptionMessage('The sensitivity label of the message does not allow you to forward it.');

		$this->service->setRequestedLabel('alice', $message, null, null, [1, 2], []);
	}

	public function testSetRequestedLabelChecksForwardingOfLabelledMessages(): void {
		$message = new LocalMessage();
		$this->mockForwardedMessages([1 => self::SOURCE_REF, 2 => null]);
		$this->mockGovernance([self::SOURCE_REF => '42'], ['42']);
		$this->messagePermissionService->expects(self::once())
			->method('canForward')
			->with('alice', [self::SOURCE_REF])
			->willReturn(true);

		$this->service->setRequestedLabel('alice', $message, null, null, [1, 2], []);
	}

	public function testSetRequestedLabelRejectsForeignMessage(): void {
		$message = new LocalMessage();
		$this->mockForwardedMessages([1 => self::SOURCE_REF]);

		$this->expectException(GovernanceLabelNotInheritableException::class);
		$this->expectExceptionMessage('A forwarded message could not be found.');

		$this->service->setRequestedLabel('bob', $message, null, null, [1], []);
	}

	public function testSetRequestedLabelRejectsWithoutGovernance(): void {
		$message = new LocalMessage();
		$this->mockForwardedMessages([1 => self::SOURCE_REF]);
		$this->labelManager->method('isAvailable')
			->willReturn(false);

		$this->expectException(GovernanceLabelNotInheritableException::class);
		$this->expectExceptionMessage('The sensitivity label of the forwarded message cannot be read right now. Please try again later.');

		$this->service->setRequestedLabel('alice', $message, null, null, [1], []);
	}

	public function testSetRequestedLabelRejectsWhenGovernanceFails(): void {
		$message = new LocalMessage();
		$this->mockForwardedMessages([1 => self::SOURCE_REF]);
		$this->labelManager->method('isAvailable')
			->willReturn(true);
		$this->labelManager->method('getAssignedLabelsForResources')
			->willThrowException(new GovernanceUnavailableException('down'));

		$this->expectException(GovernanceLabelNotInheritableException::class);

		$this->service->setRequestedLabel('alice', $message, null, null, [1], []);
	}

	public function testVerifyInheritedLabelFailsWhenTheLabelChanged(): void {
		$message = new LocalMessage();
		$message->setGovernanceLabelId('42');
		$message->setGovernanceSourceRefs(self::SOURCE_REF);
		$this->mockGovernance([self::SOURCE_REF => '43'], ['42', '43']);

		$this->expectException(ServiceException::class);

		$this->service->verifyInheritedLabel('alice', $message);
	}

	public function testVerifyInheritedLabelFailsWhenTheLabelWasUnpublished(): void {
		$message = new LocalMessage();
		$message->setGovernanceLabelId('42');
		$message->setGovernanceSourceRefs(self::SOURCE_REF);
		$this->mockGovernance([self::SOURCE_REF => '42'], []);

		$this->expectException(ServiceException::class);

		$this->service->verifyInheritedLabel('alice', $message);
	}

	public function testVerifyInheritedLabelFailsWhenForwardingIsNoLongerAllowed(): void {
		$message = new LocalMessage();
		$message->setGovernanceLabelId('42');
		$message->setGovernanceSourceRefs(self::SOURCE_REF);
		$this->mockGovernance([self::SOURCE_REF => '42'], ['42']);
		$this->forwardAllowed = false;

		$this->expectException(ServiceException::class);

		$this->service->verifyInheritedLabel('alice', $message);
	}

	public function testVerifyInheritedLabelSkipsOwnLabels(): void {
		$message = new LocalMessage();
		$message->setGovernanceLabelId('42');
		$this->labelManager->expects(self::never())
			->method('getAssignedLabelsForResources');

		$this->service->verifyInheritedLabel('alice', $message);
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

	public function testParseSignedDraftHeader(): void {
		$message = new LocalMessage();
		$message->setGovernanceLabelId('confidential; v2');
		$message->setGovernanceLabelReason('Board meeting; Q4 numbers');
		$message->setGovernanceSourceRefs(self::SOURCE_REF . ',' . self::OTHER_SOURCE_REF);
		$header = $this->service->buildDraftHeaderValue($message, 'alice smith@example.com');

		$parsed = $this->service->parseDraftHeader(' ' . $header, 'alice smith@example.com');

		self::assertSame([
			'labelId' => 'confidential; v2',
			'labelReason' => 'Board meeting; Q4 numbers',
			'sourceRefs' => [self::SOURCE_REF, self::OTHER_SOURCE_REF],
		], $parsed);
	}

	public function testParseDraftHeaderWithoutReasonAndSources(): void {
		$message = new LocalMessage();
		$message->setGovernanceLabelId('42');
		$header = $this->service->buildDraftHeaderValue($message, 'alice');

		$parsed = $this->service->parseDraftHeader($header, 'alice');

		self::assertSame(['labelId' => '42', 'labelReason' => null, 'sourceRefs' => []], $parsed);
	}

	public function testBuildDraftHeaderWithoutLabel(): void {
		self::assertNull($this->service->buildDraftHeaderValue(new LocalMessage(), 'alice'));
	}

	public function testParseDraftHeaderOfOtherUser(): void {
		$message = new LocalMessage();
		$message->setGovernanceLabelId('42');
		$header = $this->service->buildDraftHeaderValue($message, 'bob');

		self::assertNull($this->service->parseDraftHeader($header, 'alice'));
		self::assertNull($this->service->parseDraftHeader(str_replace('by=bob', 'by=alice', $header), 'alice'));
	}

	public function testParseDraftHeaderWithRemovedSources(): void {
		$message = new LocalMessage();
		$message->setGovernanceLabelId('42');
		$message->setGovernanceSourceRefs(self::SOURCE_REF);
		$header = $this->service->buildDraftHeaderValue($message, 'alice');

		$parsed = $this->service->parseDraftHeader(str_replace('sources=' . self::SOURCE_REF, 'sources=', $header), 'alice');

		self::assertNull($parsed);
	}

	public function testParseDraftHeaderWithGarbage(): void {
		self::assertNull($this->service->parseDraftHeader('label=42', 'alice'));
		self::assertNull($this->service->parseDraftHeader(null, 'alice'));
	}

	public function testRestoreDraftLabel(): void {
		$this->mockGovernance([], []);
		$labelled = new LocalMessage();
		$labelled->setGovernanceLabelId('42');
		$labelled->setGovernanceSourceRefs(self::SOURCE_REF);
		$this->mockImapDraft(7, $this->service->buildDraftHeaderValue($labelled, 'alice'));
		$message = new LocalMessage();

		$this->service->restoreDraftLabel($this->createAccount('alice'), $message, 7);

		self::assertSame('42', $message->getGovernanceLabelId());
		self::assertSame(self::SOURCE_REF, $message->getGovernanceSourceRefs());
	}

	public function testRestoreDraftLabelOfUnlabelledDraft(): void {
		$this->mockGovernance([], []);
		$this->mockImapDraft(7, null);
		$message = new LocalMessage();
		$message->setGovernanceSourceRefs(self::SOURCE_REF);

		$this->service->restoreDraftLabel($this->createAccount('alice'), $message, 7);

		self::assertNull($message->getGovernanceLabelId());
		self::assertNull($message->getGovernanceSourceRefs());
	}

	public function testRestoreDraftLabelWithoutGovernance(): void {
		$this->labelManager->method('isAvailable')
			->willReturn(false);
		$this->mailManager->expects(self::never())
			->method('getImapMessage');

		$this->service->restoreDraftLabel($this->createAccount('alice'), new LocalMessage(), 7);
	}

	private function createAccount(string $userId): Account {
		$mailAccount = new MailAccount();
		$mailAccount->setUserId($userId);
		return new Account($mailAccount);
	}

	private function mockImapDraft(int $draftId, ?string $draftHeader): void {
		$draft = new Message();
		$draft->setMailboxId(3);
		$mailbox = new Mailbox();
		$this->mailManager->method('getMessage')
			->with('alice', $draftId)
			->willReturn($draft);
		$this->mailManager->method('getMailbox')
			->with('alice', 3)
			->willReturn($mailbox);
		$imapMessage = $this->createMock(IMAPMessage::class);
		$imapMessage->method('getGovernanceDraftHeader')
			->willReturn($draftHeader);
		$this->mailManager->method('getImapMessage')
			->with(self::isInstanceOf(Account::class), $mailbox, $draft)
			->willReturn($imapMessage);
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
