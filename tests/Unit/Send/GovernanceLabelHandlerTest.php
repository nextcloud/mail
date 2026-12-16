<?php

declare(strict_types=1);

/*
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\Send;

use ChristophWurst\Nextcloud\Testing\TestCase;
use OCA\Mail\Account;
use OCA\Mail\Db\LocalMessage;
use OCA\Mail\Db\MailAccount;
use OCA\Mail\Exception\ServiceException;
use OCA\Mail\Send\GovernanceLabelHandler;
use OCA\Mail\Send\SendHandler;
use OCA\Mail\Service\GovernanceLabelService;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;

final class GovernanceLabelHandlerTest extends TestCase {
	private GovernanceLabelService&MockObject $governanceLabelService;
	private SendHandler&MockObject $sendHandler;
	private GovernanceLabelHandler $handler;
	private Account $account;

	protected function setUp(): void {
		parent::setUp();

		$this->governanceLabelService = $this->createMock(GovernanceLabelService::class);
		$this->sendHandler = $this->createMock(SendHandler::class);
		$this->handler = new GovernanceLabelHandler(
			$this->governanceLabelService,
			$this->createMock(LoggerInterface::class),
		);
		$this->handler->setNext($this->sendHandler);
		$mailAccount = new MailAccount();
		$mailAccount->setUserId('alice');
		$this->account = new Account($mailAccount);
	}

	private function createLabelledMessage(int $status): LocalMessage {
		$message = new LocalMessage();
		$message->setStatus($status);
		$message->setGovernanceLabelId('42');
		$message->setGovernanceRef('abcdefghijklmnopqrstuvwxyz012345');
		return $message;
	}

	public function testAssignsBeforeSending(): void {
		$message = $this->createLabelledMessage(LocalMessage::STATUS_RAW);
		$this->governanceLabelService->expects(self::once())
			->method('assignLabel')
			->with('alice', $message);
		$this->sendHandler->expects(self::once())
			->method('process')
			->with($this->account, $message)
			->willReturn($message);

		$result = $this->handler->process($this->account, $message);

		self::assertSame($message, $result);
	}

	public function testStopsWhenTheLabelCannotBeAssigned(): void {
		$message = $this->createLabelledMessage(LocalMessage::STATUS_RAW);
		$this->governanceLabelService->method('assignLabel')
			->willThrowException(new ServiceException('denied'));
		$this->sendHandler->expects(self::never())
			->method('process');

		$result = $this->handler->process($this->account, $message);

		self::assertSame(LocalMessage::STATUS_GOVERNANCE_LABEL_FAIL, $result->getStatus());
	}

	public function testStopsWhenTheInheritedLabelIsNoLongerValid(): void {
		$message = $this->createLabelledMessage(LocalMessage::STATUS_RAW);
		$message->setGovernanceSourceRefs('ZYXWVUTSRQPONMLKJIHGFEDCBA987654');
		$this->governanceLabelService->method('verifyInheritedLabel')
			->willThrowException(new ServiceException('changed'));
		$this->governanceLabelService->expects(self::never())
			->method('assignLabel');
		$this->sendHandler->expects(self::never())
			->method('process');

		$result = $this->handler->process($this->account, $message);

		self::assertSame(LocalMessage::STATUS_GOVERNANCE_LABEL_FAIL, $result->getStatus());
	}

	public function testSkipsMessagesWithoutLabel(): void {
		$message = new LocalMessage();
		$message->setStatus(LocalMessage::STATUS_RAW);
		$this->governanceLabelService->expects(self::never())
			->method('assignLabel');
		$this->sendHandler->expects(self::once())
			->method('process')
			->willReturn($message);

		$this->handler->process($this->account, $message);
	}

	public function testSkipsDeliveredMessages(): void {
		$message = $this->createLabelledMessage(LocalMessage::STATUS_IMAP_SENT_MAILBOX_FAIL);
		$this->governanceLabelService->expects(self::never())
			->method('assignLabel');
		$this->sendHandler->expects(self::once())
			->method('process')
			->willReturn($message);

		$this->handler->process($this->account, $message);
	}
}
