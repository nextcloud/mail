<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\Service\Classification;

use ChristophWurst\Nextcloud\Testing\TestCase;
use OCA\Mail\Account;
use OCA\Mail\Db\MailAccount;
use OCA\Mail\Db\Mailbox;
use OCA\Mail\Db\Message;
use OCA\Mail\Db\Tag;
use OCA\Mail\Db\TagMapper;
use OCA\Mail\Service\Classification\ImportanceClassifier;
use OCA\Mail\Service\Classification\NewMessagesClassifier;
use OCA\Mail\Service\MailManager;
use Psr\Log\NullLogger;

final class NewMessagesClassifierTest extends TestCase {
	public function testSkipsFlaggedOrTaggedMessages(): void {
		$mailAccount = new MailAccount();
		$mailAccount->setUserId('alice');
		$account = new Account($mailAccount);
		$new = new Message();
		$flagged = new Message();
		$flagged->setFlagImportant(true);
		$tagged = new Message();
		$tagged->setMessageId('<important@example.org>');
		$both = clone $tagged;
		$both->setFlagImportant(true);

		$tags = $this->createStub(TagMapper::class);
		$tags->method('getTaggedMessageIdsForMessages')->willReturn([$tagged->getMessageId()]);
		$classifier = $this->createMock(ImportanceClassifier::class);
		$classifier->expects(self::once())->method('classifyImportance')
			->with($account, [$new], self::anything())->willReturn([]);

		$service = new NewMessagesClassifier($classifier, $tags, new NullLogger(), $this->createStub(MailManager::class));
		$service->classifyNewMessages([$new, $flagged, $tagged, $both], new Mailbox(), $account, new Tag());
	}

	public function testSkipsClassifierWhenAllMessagesAreFilteredOut(): void {
		$mailAccount = new MailAccount();
		$mailAccount->setUserId('alice');
		$account = new Account($mailAccount);
		$flagged = new Message();
		$flagged->setFlagImportant(true);

		$tags = $this->createStub(TagMapper::class);
		$tags->method('getTaggedMessageIdsForMessages')->willReturn([]);
		$classifier = $this->createMock(ImportanceClassifier::class);
		$classifier->expects(self::never())->method('classifyImportance');
		$service = new NewMessagesClassifier($classifier, $tags, new NullLogger(), $this->createStub(MailManager::class));

		$result = $service->classifyNewMessages([$flagged], new Mailbox(), $account, new Tag());

		self::assertTrue($result);
	}
}
