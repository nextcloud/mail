<?php

declare(strict_types=1);

/*
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Tests\Unit\IMAP;

use ChristophWurst\Nextcloud\Testing\TestCase;
use Horde_Imap_Client_Base;
use Horde_Imap_Client_Data_Envelope;
use Horde_Imap_Client_Data_Fetch;
use OCA\Mail\IMAP\Charset\Converter;
use OCA\Mail\IMAP\ImapMessageFetcher;
use OCA\Mail\Model\IMAPMessage;
use OCA\Mail\Service\GovernanceLabelService;
use OCA\Mail\Service\Html;
use OCA\Mail\Service\PhishingDetection\PhishingDetectionService;
use OCA\Mail\Service\SmimeService;

final class ImapMessageFetcherTest extends TestCase {
	private function fetchMessageWithHeaders(string $headerText): IMAPMessage {
		$fetcher = new ImapMessageFetcher(
			7,
			'INBOX',
			$this->createStub(Horde_Imap_Client_Base::class),
			'alice',
			$this->createStub(Html::class),
			$this->createStub(SmimeService::class),
			$this->createStub(Converter::class),
			$this->createStub(PhishingDetectionService::class),
		);
		$fetch = new Horde_Imap_Client_Data_Fetch();
		$fetch->setUid(7);
		$fetch->setEnvelope(new Horde_Imap_Client_Data_Envelope());
		$fetch->setHeaderText('0', $headerText);

		return $fetcher->fetchMessage($fetch);
	}

	public function testReadsGovernanceHeader(): void {
		$message = $this->fetchMessageWithHeaders(GovernanceLabelService::HEADER . ": ref=abc; by=bob; sig=00\r\nSubject: Labelled\r\n\r\n");

		$governanceHeader = $message->getGovernanceHeader();

		$this->assertSame('ref=abc; by=bob; sig=00', $governanceHeader);
	}

	public function testGovernanceHeaderOfUnlabelledMessage(): void {
		$message = $this->fetchMessageWithHeaders("Subject: Unlabelled\r\n\r\n");

		$governanceHeader = $message->getGovernanceHeader();

		$this->assertNull($governanceHeader);
	}
}
