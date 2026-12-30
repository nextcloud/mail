<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2017 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Mail\Tests\Unit\IMAP;

use ChristophWurst\Nextcloud\Testing\TestCase;
use Horde_Imap_Client;
use Horde_Imap_Client_Base;
use Horde_Imap_Client_Data_Fetch;
use Horde_Imap_Client_Exception;
use Horde_Imap_Client_Fetch_Query;
use Horde_Imap_Client_Fetch_Results;
use Horde_Imap_Client_Ids;
use Horde_Imap_Client_Search_Query;
use Horde_Imap_Client_Socket;
use Horde_Mime_Part;
use OCA\Mail\Db\Mailbox;
use OCA\Mail\Exception\ServiceException;
use OCA\Mail\IMAP\Charset\Converter;
use OCA\Mail\IMAP\ImapMessageFetcher;
use OCA\Mail\IMAP\ImapMessageFetcherFactory;
use OCA\Mail\IMAP\MessageMapper;
use OCA\Mail\Model\IMAPMessage;
use OCA\Mail\Model\SmimeDecryptionResult;
use OCA\Mail\Service\SmimeService;
use OCA\Mail\Support\PerformanceLoggerTask;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;
use function range;

final class MessageMapperTest extends TestCase {
	private LoggerInterface&MockObject $logger;

	/** @var MessageMapper */
	private $mapper;

	private SmimeService&MockObject $sMimeService;

	private ImapMessageFetcherFactory&MockObject $imapMessageFactory;

	private Converter&MockObject $converter;

	protected function setUp(): void {
		parent::setUp();

		$this->logger = $this->createMock(LoggerInterface::class);
		$this->sMimeService = $this->createMock(SmimeService::class);
		$this->imapMessageFactory = $this->createMock(ImapMessageFetcherFactory::class);
		$this->converter = $this->createMock(Converter::class);

		$this->mapper = new MessageMapper(
			$this->logger,
			$this->sMimeService,
			$this->imapMessageFactory,
			$this->converter,
		);
	}

	public function testGetByIds(): void {
		/** @var Horde_Imap_Client_Socket|MockObject $imapClient */
		$imapClient = $this->createMock(Horde_Imap_Client_Socket::class);
		$mailbox = 'inbox';
		$ids = [1, 3];
		$userId = 'user';
		$loadBody = false;
		$runPhishingCheck = false;

		$imapMessageFetcher1 = $this->createMock(ImapMessageFetcher::class);
		$imapMessageFetcher2 = $this->createMock(ImapMessageFetcher::class);
		$message1 = $this->createStub(IMAPMessage::class);
		$message2 = $this->createStub(IMAPMessage::class);

		$fetchResults = new Horde_Imap_Client_Fetch_Results();
		$fetchResult1 = $this->createMock(Horde_Imap_Client_Data_Fetch::class);
		$fetchResult2 = $this->createMock(Horde_Imap_Client_Data_Fetch::class);
		$imapClient->expects(self::once())
			->method('fetch')
			->willReturn($fetchResults);
		$fetchResults[0] = $fetchResult1;
		$fetchResults[1] = $fetchResult2;
		$fetchResult1->expects(self::once())
			->method('exists')
			->with(Horde_Imap_Client::FETCH_ENVELOPE)
			->willReturn(true);
		$fetchResult2->expects(self::once())
			->method('exists')
			->with(Horde_Imap_Client::FETCH_ENVELOPE)
			->willReturn(true);
		$fetchResult1->method('getUid')
			->willReturn(1);
		$fetchResult2->method('getUid')
			->willReturn(3);
		$this->imapMessageFactory->expects(self::exactly(2))
			->method('build')
			->willReturnMap([
				[1, $mailbox, $imapClient, $userId, $imapMessageFetcher1],
				[3, $mailbox, $imapClient, $userId, $imapMessageFetcher2],
			]);

		$imapMessageFetcher1->expects(self::once())
			->method('withBody')
			->with($loadBody)
			->willReturnSelf();
		$imapMessageFetcher1->expects(self::once())
			->method('withPhishingCheck')
			->with($runPhishingCheck)
			->willReturnSelf();
		$imapMessageFetcher1->expects(self::once())
			->method('fetchMessage')
			->with($fetchResult1)
			->willReturn($message1);
		$imapMessageFetcher2->expects(self::once())
			->method('withBody')
			->with($loadBody)
			->willReturnSelf();
		$imapMessageFetcher2->expects(self::once())
			->method('withPhishingCheck')
			->with($runPhishingCheck)
			->willReturnSelf();
		$imapMessageFetcher2->expects(self::once())
			->method('fetchMessage')
			->with($fetchResult2)
			->willReturn($message2);

		$expected = [
			$message1,
			$message2,
		];

		$result = $this->mapper->findByIds(
			$imapClient,
			$mailbox,
			new Horde_Imap_Client_Ids($ids),
			$userId,
			$loadBody
		);

		$this->assertEquals($expected, $result);
	}

	public function testGetByIdsWithManyMessages(): void {
		/** @var Horde_Imap_Client_Socket|MockObject $imapClient */
		$imapClient = $this->createMock(Horde_Imap_Client_Socket::class);
		$mailbox = 'inbox';
		$ids = range(1, 10000, 2);
		$userId = 'user';
		$loadBody = false;
		$fetchResults = new Horde_Imap_Client_Fetch_Results();
		$fetchResult1 = $this->createMock(Horde_Imap_Client_Data_Fetch::class);
		$fetchResult2 = $this->createMock(Horde_Imap_Client_Data_Fetch::class);
		$imapClient->expects(self::exactly(3))
			->method('fetch')
			->willReturnOnConsecutiveCalls(
				$fetchResults,
				$fetchResults,
				$fetchResults
			);
		$fetchResults[0] = $fetchResult1;
		$fetchResults[1] = $fetchResult2;
		$fetchResult1->method('getUid')
			->willReturn(1);
		$fetchResult2->method('getUid')
			->willReturn(3);

		$this->mapper->findByIds(
			$imapClient,
			$mailbox,
			$ids,
			$userId,
			$loadBody
		);
	}

	public function testGetByIdsWithEmpty(): void {
		/** @var Horde_Imap_Client_Socket|MockObject $imapClient */
		$imapClient = $this->createMock(Horde_Imap_Client_Socket::class);
		$mailbox = 'inbox';
		$ids = [1, 3];
		$userId = 'user';
		$loadBody = false;
		$runPhishingCheck = false;

		$imapMessageFetcher1 = $this->createMock(ImapMessageFetcher::class);
		$message1 = $this->createStub(IMAPMessage::class);

		$fetchResults = new Horde_Imap_Client_Fetch_Results();
		$fetchResult1 = $this->createMock(Horde_Imap_Client_Data_Fetch::class);
		$fetchResult2 = $this->createMock(Horde_Imap_Client_Data_Fetch::class);
		$imapClient->expects(self::once())
			->method('fetch')
			->willReturn($fetchResults);
		$fetchResults[0] = $fetchResult1;
		$fetchResults[1] = $fetchResult2;
		$fetchResult1->expects(self::once())
			->method('exists')
			->with(Horde_Imap_Client::FETCH_ENVELOPE)
			->willReturn(true);
		$fetchResult2->expects(self::once())
			->method('exists')
			->with(Horde_Imap_Client::FETCH_ENVELOPE)
			->willReturn(false);
		$fetchResult1->method('getUid')
			->willReturn(1);
		$fetchResult2->expects(self::never())
			->method('getUid');
		$this->imapMessageFactory->expects(self::once())
			->method('build')
			->willReturnMap([
				[1, $mailbox, $imapClient, $userId, $imapMessageFetcher1],
			]);

		$imapMessageFetcher1->expects(self::once())
			->method('withBody')
			->with($loadBody)
			->willReturnSelf();
		$imapMessageFetcher1->expects(self::once())
			->method('withPhishingCheck')
			->with($runPhishingCheck)
			->willReturnSelf();
		$imapMessageFetcher1->expects(self::once())
			->method('fetchMessage')
			->with($fetchResult1)
			->willReturn($message1);

		$expected = [
			$message1
		];

		$result = $this->mapper->findByIds(
			$imapClient,
			$mailbox,
			new Horde_Imap_Client_Ids($ids),
			$userId,
			$loadBody
		);

		$this->assertEquals($expected, $result);
	}

	public function testGetByIdsSkipsResultsWithoutUid(): void {
		/** @var Horde_Imap_Client_Socket|MockObject $imapClient */
		$imapClient = $this->createMock(Horde_Imap_Client_Socket::class);
		$mailbox = 'inbox';
		$ids = [1, 3];
		$userId = 'user';
		$loadBody = false;
		$runPhishingCheck = false;

		$imapMessageFetcher1 = $this->createMock(ImapMessageFetcher::class);
		$message1 = $this->createStub(IMAPMessage::class);

		$fetchResults = new Horde_Imap_Client_Fetch_Results();
		$fetchResult1 = $this->createMock(Horde_Imap_Client_Data_Fetch::class);
		$fetchResult2 = $this->createMock(Horde_Imap_Client_Data_Fetch::class);
		$imapClient->expects(self::once())
			->method('fetch')
			->willReturn($fetchResults);
		$fetchResults[0] = $fetchResult1;
		$fetchResults[1] = $fetchResult2;
		$fetchResult1->method('exists')
			->with(Horde_Imap_Client::FETCH_ENVELOPE)
			->willReturn(true);
		$fetchResult2->method('exists')
			->with(Horde_Imap_Client::FETCH_ENVELOPE)
			->willReturn(true);
		$fetchResult1->method('getUid')
			->willReturn(1);
		$fetchResult2->method('getUid')
			->willReturn(null);
		$this->imapMessageFactory->expects(self::once())
			->method('build')
			->willReturnMap([
				[1, $mailbox, $imapClient, $userId, $imapMessageFetcher1],
			]);

		$imapMessageFetcher1->expects(self::once())
			->method('withBody')
			->with($loadBody)
			->willReturnSelf();
		$imapMessageFetcher1->expects(self::once())
			->method('withPhishingCheck')
			->with($runPhishingCheck)
			->willReturnSelf();
		$imapMessageFetcher1->expects(self::once())
			->method('fetchMessage')
			->with($fetchResult1)
			->willReturn($message1);

		$expected = [
			$message1
		];

		$result = $this->mapper->findByIds(
			$imapClient,
			$mailbox,
			new Horde_Imap_Client_Ids($ids),
			$userId,
			$loadBody
		);

		$this->assertEquals($expected, $result);
	}

	public function testFindNextUidsEmptyMailbox(): void {
		/** @var Horde_Imap_Client_Socket|MockObject $client */
		$client = $this->createMock(Horde_Imap_Client_Socket::class);
		$mailbox = 'inbox';
		$client->expects($this->once())
			->method('search')
			->with(
				$mailbox,
				null,
				[
					'results' => [
						Horde_Imap_Client::SEARCH_RESULTS_MIN,
						Horde_Imap_Client::SEARCH_RESULTS_MAX,
						Horde_Imap_Client::SEARCH_RESULTS_COUNT,
					]
				]
			)
			->willReturn([
				'min' => 0,
				'max' => 0,
				'count' => 0,
			]);
		$client->expects($this->never())
			->method('fetch');

		$result = $this->mapper->findNextUids(
			$client,
			$mailbox,
			5000,
			0,
			$this->createMock(LoggerInterface::class),
			$this->createMock(PerformanceLoggerTask::class),
		);

		$this->assertSame(
			[
				'uids' => [],
				'all' => true,
				'total' => 0,
			],
			$result
		);
	}

	public function testFindNextUidsNoKnownUid(): void {
		/** @var Horde_Imap_Client_Socket|MockObject $client */
		$client = $this->createMock(Horde_Imap_Client_Socket::class);
		$mailbox = 'inbox';
		$rangeSearchQuery = new Horde_Imap_Client_Search_Query();
		$rangeSearchQuery->ids(new Horde_Imap_Client_Ids('123:321'));
		$client->expects(self::exactly(2))
			->method('search')
			->withConsecutive(
				[
					$mailbox,
					null,
					[
						'results' => [
							Horde_Imap_Client::SEARCH_RESULTS_MIN,
							Horde_Imap_Client::SEARCH_RESULTS_MAX,
							Horde_Imap_Client::SEARCH_RESULTS_COUNT,
						]
					]
				],
				[
					$mailbox,
					($rangeSearchQuery),
					[
						'results' => [
							Horde_Imap_Client::SEARCH_RESULTS_COUNT,
						]
					],
				],
			)
			->willReturnOnConsecutiveCalls(
				[
					'min' => 123,
					'max' => 321,
					'count' => 50,
				],
				[
					'count' => 50,
				],
			);
		$query = new Horde_Imap_Client_Fetch_Query();
		$query->uid();
		$client->expects(self::once())
			->method('fetch')
			->with(
				$mailbox,
				$query,
				[
					'ids' => new Horde_Imap_Client_Ids('123:321'),
				]
			)
			->willReturn($this->createUidResults(...range(123, 321)));

		$result = $this->mapper->findNextUids(
			$client,
			$mailbox,
			5000,
			0,
			$this->createMock(LoggerInterface::class),
			$this->createMock(PerformanceLoggerTask::class),
		);

		self::assertTrue($result['all']);
		self::assertSame(range(123, 321), $result['uids']);
	}

	public function testFindNextUidsWithKnownUid(): void {
		/** @var Horde_Imap_Client_Socket|MockObject $client */
		$client = $this->createMock(Horde_Imap_Client_Socket::class);
		$mailbox = 'inbox';
		$rangeSearchQuery = new Horde_Imap_Client_Search_Query();
		$rangeSearchQuery->ids(new Horde_Imap_Client_Ids('301:321'));
		$client->expects(self::exactly(2))
			->method('search')
			->withConsecutive(
				[
					$mailbox,
					null,
					[
						'results' => [
							Horde_Imap_Client::SEARCH_RESULTS_MIN,
							Horde_Imap_Client::SEARCH_RESULTS_MAX,
							Horde_Imap_Client::SEARCH_RESULTS_COUNT,
						],
					],
				],
				[
					$mailbox,
					$rangeSearchQuery,
					[
						'results' => [
							Horde_Imap_Client::SEARCH_RESULTS_COUNT,
						],
					],
				],
			)
			->willReturnOnConsecutiveCalls(
				[
					'min' => 123,
					'max' => 321,
					'count' => 50,
				],
				[
					'count' => 50,
				],
			);
		$query = new Horde_Imap_Client_Fetch_Query();
		$query->uid();
		$client->expects(self::once())
			->method('fetch')
			->with(
				$mailbox,
				$query,
				[
					'ids' => new Horde_Imap_Client_Ids('301:321'),
				]
			)
			->willReturn($this->createUidResults(...range(123, 321)));

		$result = $this->mapper->findNextUids(
			$client,
			$mailbox,
			5000,
			300,
			$this->createMock(LoggerInterface::class),
			$this->createMock(PerformanceLoggerTask::class),
		);

		self::assertTrue($result['all']);
		self::assertSame(range(301, 321), $result['uids']);
	}

	/**
	 * Assume we have a large mailbox with many messages spread across a wide
	 * range of UIDs. This inbox is fetched in chunks and the chunks might be
	 * fragmented in many way. One edge case is that the last estimated chunk
	 * already reached the upper UID but there are too many messages to fetch,
	 * so the process will stop before that.
	 */
	public function testFindNextUidsPackedLastChunk(): void {
		/** @var Horde_Imap_Client_Socket|MockObject $client */
		$client = $this->createMock(Horde_Imap_Client_Socket::class);
		$mailbox = 'inbox';
		$rangeSearchQuery = new Horde_Imap_Client_Search_Query();
		$rangeSearchQuery->ids(new Horde_Imap_Client_Ids('92001:99999'));
		$client->expects(self::exactly(2))
			->method('search')
			->withConsecutive(
				[
					$mailbox,
					null,
					[
						'results' => [
							Horde_Imap_Client::SEARCH_RESULTS_MIN,
							Horde_Imap_Client::SEARCH_RESULTS_MAX,
							Horde_Imap_Client::SEARCH_RESULTS_COUNT,
						],
					],
				],
				[
					$mailbox,
					$rangeSearchQuery,
					[
						'results' => [
							Horde_Imap_Client::SEARCH_RESULTS_COUNT,
						],
					],
				],
			)
			->willReturnOnConsecutiveCalls(
				[
					'min' => 10000,
					'max' => 99999,
					'count' => 50000,
				],
				[
					'count' => 50,
				],
			);
		$query = new Horde_Imap_Client_Fetch_Query();
		$query->uid();
		$client->expects(self::once())
			->method('fetch')
			->with(
				$mailbox,
				$query,
				[
					'ids' => new Horde_Imap_Client_Ids('92001:99999'),
				]
			)
			->willReturn($this->createUidResults(...range(92000, 98000)));

		$result = $this->mapper->findNextUids(
			$client,
			$mailbox,
			5000,
			92000,
			$this->createMock(LoggerInterface::class),
			$this->createMock(PerformanceLoggerTask::class),
		);

		// This chunk returns 8k messages, when we only expected 5k. So the process
		// isn't done and the client has to fetch again.
		self::assertFalse($result['all']);
		self::assertSame(range(92001, 97000), $result['uids']);
	}

	public function testFindNextUidsIgnoresChangedMessagesOutsideOfTheRange(): void {
		$client = $this->createMock(Horde_Imap_Client_Socket::class);
		$client->method('search')
			->willReturnCallback(static fn (string $mailbox, $query) => $query === null
				? ['min' => 1, 'max' => 90000, 'count' => 90000]
				: ['count' => 3]);
		$client->method('fetch')
			->willReturn($this->createUidResults(1, 2, 3, 90000));

		$result = $this->mapper->findNextUids(
			$client,
			'inbox',
			5000,
			0,
			$this->createMock(LoggerInterface::class),
			$this->createMock(PerformanceLoggerTask::class),
		);

		self::assertSame(['uids' => [1, 2, 3], 'all' => false, 'total' => 90000], $result);
	}

	public function testFindNextUidsListsFullPagesUpToTheLimit(): void {
		$client = $this->createMock(Horde_Imap_Client_Socket::class);
		$client->method('search')
			->willReturnCallback(static fn (string $mailbox, $query) => $query === null
				? ['min' => 1, 'max' => 90000, 'count' => 90000]
				: ['count' => 0]);
		$ranges = [];
		$client->method('fetch')
			->willReturnCallback(function (string $mailbox, Horde_Imap_Client_Fetch_Query $query, array $options) use (&$ranges): Horde_Imap_Client_Fetch_Results {
				$ranges[] = $options['ids']->tostring;
				return count($ranges) === 1 ? new Horde_Imap_Client_Fetch_Results() : $this->createUidResults(5500);
			});

		$result = $this->mapper->findNextUids(
			$client,
			'inbox',
			5000,
			0,
			$this->createMock(LoggerInterface::class),
			$this->createMock(PerformanceLoggerTask::class),
			6000,
		);

		self::assertSame(['1:5002', '5003:5999'], $ranges);
		self::assertSame(['uids' => [5500], 'all' => true, 'total' => 90000], $result);
	}

	public function testCountByIdsWithManyMessages(): void {
		$client = $this->createMock(Horde_Imap_Client_Socket::class);
		$client->expects(self::exactly(3))
			->method('search')
			->willReturnOnConsecutiveCalls(['count' => 2000], ['count' => 0], ['count' => 7]);

		$count = $this->mapper->countByIds($client, 'inbox', range(1, 10000, 2));

		self::assertSame(2007, $count);
	}

	public function testFindNextUidsIsCompleteWhenTheLastUidIsGone(): void {
		$client = $this->createMock(Horde_Imap_Client_Socket::class);
		$client->method('search')
			->willReturn(['min' => 11, 'max' => null, 'count' => 1]);
		$client->method('status')
			->willReturn(['uidnext' => 13]);
		$client->method('fetch')
			->willReturn($this->createUidResults(11));

		$result = $this->mapper->findNextUids(
			$client,
			'inbox',
			5000,
			0,
			$this->createMock(LoggerInterface::class),
			$this->createMock(PerformanceLoggerTask::class),
		);

		self::assertSame(['uids' => [11], 'all' => true, 'total' => 1], $result);
	}

	public function testFindNextUidsFailsWhenTheServerDoesNotReturnTheUids(): void {
		$client = $this->createMock(Horde_Imap_Client_Socket::class);
		$client->method('search')
			->willReturn(['min' => 1, 'max' => 2, 'count' => 2]);
		$client->method('fetch')
			->willReturn(new Horde_Imap_Client_Fetch_Results());

		$this->expectException(ServiceException::class);

		$this->mapper->findNextUids(
			$client,
			'inbox',
			5000,
			0,
			$this->createMock(LoggerInterface::class),
			$this->createMock(PerformanceLoggerTask::class),
		);
	}

	public function testFindNextUidsFailsWhenTheServerOnlyReturnsAnotherMessage(): void {
		$client = $this->createMock(Horde_Imap_Client_Socket::class);
		$client->method('search')
			->willReturnCallback(static fn (string $mailbox, $query) => $query === null
				? ['min' => 1, 'max' => 90000, 'count' => 90000]
				: ['count' => 3]);
		$client->method('fetch')
			->willReturn($this->createUidResults(90000));

		$this->expectException(ServiceException::class);

		$this->mapper->findNextUids(
			$client,
			'inbox',
			5000,
			0,
			$this->createMock(LoggerInterface::class),
			$this->createMock(PerformanceLoggerTask::class),
		);
	}

	public function testFindNextUidsGoesOnWhenTheMessagesWereDeletedMeanwhile(): void {
		$client = $this->createMock(Horde_Imap_Client_Socket::class);
		$deleted = false;
		$client->method('search')
			->willReturnCallback(static function () use (&$deleted): array {
				return $deleted ? ['min' => null, 'max' => null, 'count' => 0] : ['min' => 1, 'max' => 1, 'count' => 1];
			});
		$client->method('fetch')
			->willReturnCallback(static function () use (&$deleted): Horde_Imap_Client_Fetch_Results {
				$deleted = true;
				return new Horde_Imap_Client_Fetch_Results();
			});

		$result = $this->mapper->findNextUids(
			$client,
			'inbox',
			5000,
			0,
			$this->createMock(LoggerInterface::class),
			$this->createMock(PerformanceLoggerTask::class),
		);

		self::assertSame(['uids' => [], 'all' => true, 'total' => 0], $result);
	}

	public function testFindNextUidsNoUidCandidates(): void {
		/** @var Horde_Imap_Client_Socket|MockObject $client */
		$client = $this->createMock(Horde_Imap_Client_Socket::class);
		$mailbox = 'inbox';
		$client->expects(self::once())
			->method('search')
			->with(
				$mailbox,
				null,
				[
					'results' => [
						Horde_Imap_Client::SEARCH_RESULTS_MIN,
						Horde_Imap_Client::SEARCH_RESULTS_MAX,
						Horde_Imap_Client::SEARCH_RESULTS_COUNT,
					]
				]
			)
			->willReturn([
				'min' => 1,
				'max' => 35791,
				'count' => 32122,
			]);
		$query = new Horde_Imap_Client_Fetch_Query();
		$query->uid();
		$client->expects(self::never())
			->method('fetch');

		$result = $this->mapper->findNextUids(
			$client,
			$mailbox,
			5000,
			99999,
			$this->createMock(LoggerInterface::class),
			$this->createMock(PerformanceLoggerTask::class),
		);

		self::assertTrue($result['all']);
		self::assertEmpty($result['uids']);
	}

	public function testGetFlagged(): void {
		/** @var Horde_Imap_Client_Socket|MockObject $imapClient */
		$imapClient = $this->createMock(Horde_Imap_Client_Socket::class);
		$mailbox = new Mailbox();
		$mailbox->setName('inbox');
		$flag = '$label1';
		$idsObject = new Horde_Imap_Client_Ids(1);

		$searchResult = [
			'count' => 1,
			'match' => $idsObject,
			'max' => 1,
			'min' => 1,
			'relevancy' => []
		];

		$imapClient->expects($this->once())
			->method('search')
			->willReturn($searchResult);

		$result = $this->mapper->getFlagged($imapClient, $mailbox, $flag);
		$this->assertEquals([1], $result);
	}

	public function testGetFlaggedNoMatches(): void {
		/** @var Horde_Imap_Client_Socket|MockObject $imapClient */
		$imapClient = $this->createMock(Horde_Imap_Client_Socket::class);
		$mailbox = new Mailbox();
		$mailbox->setName('inbox');
		$flag = '$label1';

		$searchResult = [
			'count' => 0,
			'match' => [],
			'max' => 0,
			'min' => 0,
			'relevancy' => []
		];

		$imapClient->expects($this->once())
			->method('search')
			->willReturn($searchResult);

		$result = $this->mapper->getFlagged($imapClient, $mailbox, $flag);
		$this->assertEquals([], $result);
	}

	public function testGetFlaggedSearchResultUnexpectedStructure(): void {
		/** @var Horde_Imap_Client_Socket|MockObject $imapClient */
		$imapClient = $this->createMock(Horde_Imap_Client_Socket::class);
		$mailbox = new Mailbox();
		$mailbox->setName('inbox');
		$flag = '$label1';

		$searchResult = [[]];

		$imapClient->expects($this->once())
			->method('search')
			->willReturn($searchResult);

		$result = $this->mapper->getFlagged($imapClient, $mailbox, $flag);
		$this->assertEquals([], $result);
	}

	/**
	 * This test ensures that we correctly identify iMIP messages from various
	 * sources as valid iMIP messages. The test cases are based on original
	 * iMIP messages from different vendors. The focus is on the MIME message
	 * structure and verifying that we traverse the MIME tree properly.
	 *
	 * @dataProvider isImipMessageProvider
	 */
	public function testGetBodyStructureIsImipMessage(string $filename, bool $expected): void {
		$text = file_get_contents(__DIR__ . '/../../data/imip/' . $filename . '.txt');
		$part = \Horde_Mime_Part::parseMessage($text);

		$fetchData = new Horde_Imap_Client_Data_Fetch();
		$fetchData->setStructure($part);
		$fetchData->setUid(100);

		$fetchResult = new Horde_Imap_Client_Fetch_Results();
		$fetchResult[100] = $fetchData;

		$imapClient = $this->createMock(Horde_Imap_Client_Socket::class);
		$imapClient->method('fetch')
			->willReturn($fetchResult);

		$data = $this->mapper->getBodyStructureData(
			$imapClient,
			'INBOX',
			[100],
			'alice@example.org'
		);

		$this->assertCount(1, $data);
		$this->assertEquals($expected, $data[100]->isImipMessage());
	}

	/**
	 * Some MDAs like Exchange or Stalwart follow the RFC for requesting
	 * MIME headers pretty strictly. They only return headers that are
	 * inside the MIME part. This test checks if we use the message
	 * headers correctly as fallback mechanism in this case when
	 * determine the Content-Type and Content-Transfer-Encoding
	 * as described in RFC 2045 Section 6.4.
	 *
	 * @throws Horde_Imap_Client_Exception
	 */
	public function testGetBodyStructureUsesMessageHeaderFallback(): void {
		$messageId = 100;
		$headerText = 'Content-Type: text/plain; charset="utf-8"
			Content-Transfer-Encoding: base64
			MIME-Version: 1.0';
		$bodyText = 'Lorem ipsum dolor sit';
		$bodyTextAsBase64 = base64_encode($bodyText);

		// This definition of the content-type is necessary so
		// the Horde IMAP lib don't reject our body content when
		// accessing the internal data structure. It's not being
		// returned when using getHeader() inside the $convertBody
		// function of the MessageMapper (I've tested that) and
		// therefore being set to the default values specified in
		// RFC 2045 Section 5.2.
		$part = new Horde_Mime_Part();
		$header = $part->addMimeHeaders();
		$header->addHeader('content-type', 'text/plain; charset=us-ascii');

		$fetchData = new Horde_Imap_Client_Data_Fetch();
		$fetchData->setStructure($part);
		$fetchData->setHeaderText('0', $headerText);
		$fetchData->setBodyPart('1', $bodyTextAsBase64);
		$fetchData->setUid($messageId);

		$fetchResult = new Horde_Imap_Client_Fetch_Results();
		$fetchResult[$messageId] = $fetchData;

		$imapClient = $this->createMock(Horde_Imap_Client_Socket::class);
		$imapClient->method('fetch')
			->willReturn($fetchResult);

		$this->converter
			->expects(self::once())
			->method('convert')
			->willReturn(base64_decode($fetchData->getBodyPart('1')));

		$data = $this->mapper->getBodyStructureData(
			$imapClient,
			'INBOX',
			[$messageId],
			'alice@example.org'
		);

		$this->assertCount(1, $data);
		$this->assertEquals($bodyText, $data[$messageId]->getPreviewText());
	}

	public static function attachmentStructureProvider(): \Iterator {
		$multipart = static fn (string $type, string ...$parts): string => "MIME-Version: 1.0\r\nContent-Type: $type; boundary=\"b\"\r\n\r\n"
			. implode('', array_map(static fn (string $part): string => "--b\r\n$part\r\n", $parts))
			. "--b--\r\n";
		$text = "Content-Type: text/plain\r\n\r\nHello";
		yield 'plain text' => ["Content-Type: text/plain\r\n\r\nHello\r\n", false];
		yield 'regular attachment' => [$multipart('multipart/mixed', $text, "Content-Type: application/pdf; name=\"a.pdf\"\r\nContent-Disposition: attachment; filename=\"a.pdf\"\r\n\r\nPDF"), true];
		yield 'forwarded message' => [$multipart('multipart/mixed', $text, "Content-Type: message/rfc822\r\n\r\nSubject: Forwarded\r\n\r\nBody"), true];
		yield 'named invite without disposition' => [$multipart('multipart/mixed', $text, "Content-Type: text/calendar; method=REQUEST; name=\"invite.ics\"\r\n\r\nBEGIN:VCALENDAR\r\nEND:VCALENDAR"), true];
		yield 'detached signature' => [$multipart('multipart/signed; protocol="application/pkcs7-signature"', $text, "Content-Type: application/pkcs7-signature; name=\"smime.p7s\"\r\nContent-Disposition: attachment; filename=\"smime.p7s\"\r\n\r\nSIG"), false];
	}

	/**
	 * @dataProvider attachmentStructureProvider
	 */
	public function testGetBodyStructureFlagsAttachmentsLikeTheAttachmentList(string $mimeText, bool $expected): void {
		$fetchData = new Horde_Imap_Client_Data_Fetch();
		$fetchData->setStructure(\Horde_Mime_Part::parseMessage($mimeText));
		$fetchData->setUid(100);
		$fetchResult = new Horde_Imap_Client_Fetch_Results();
		$fetchResult[100] = $fetchData;
		$imapClient = $this->createMock(Horde_Imap_Client_Socket::class);
		$imapClient->method('fetch')
			->willReturn($fetchResult);

		$data = $this->mapper->getBodyStructureData($imapClient, 'INBOX', [100], 'alice@example.org');

		$this->assertSame($expected, $data[100]->hasAttachments());
	}

	public function isImipMessageProvider(): \Iterator {
		yield 'google request' => ['request_google', true];
		yield 'outlook.com request' => ['request_outlook_com', true];
		// Proton Mail Bridge strips the `method=` parameter from the
		// text/calendar Content-Type header during E2E re-assembly. The
		// message is still an iMIP REQUEST — the method lives in the ICS
		// body. Must still be flagged as iMIP so downstream processing
		// picks it up.
		yield 'proton bridge request (method= stripped)' => ['request_proton_bridge', true];
	}

	public function testGetAttachmentFilenameFromContentDisposition(): void {
		$messageUid = 1;
		$attachmentId = '2';
		$bodyContent = 'attachment body content';
		$headerText = "Content-Disposition: attachment; filename=\"test.pdf\"\r\n"
			. "Content-Type: application/pdf\r\n"
			. "Content-Transfer-Encoding: 7bit\r\n";
		$fetchData = new Horde_Imap_Client_Data_Fetch();
		$fetchData->setMimeHeader($attachmentId, $headerText);
		$fetchData->setBodyPart($attachmentId, $bodyContent);
		$fetchData->setUid($messageUid);
		$fetchResult = new Horde_Imap_Client_Fetch_Results();
		$fetchResult[$messageUid] = $fetchData;
		$imapClient = $this->createMock(Horde_Imap_Client_Base::class);
		$imapClient->method('fetch')->willReturn($fetchResult);
		$this->sMimeService->method('isEncrypted')->willReturn(false);

		$attachment = $this->mapper->getAttachment(
			$imapClient,
			'INBOX',
			$messageUid,
			$attachmentId,
			'alice',
		);

		$this->assertEquals('test.pdf', $attachment->getName());
		$this->assertEquals('application/pdf', $attachment->getType());
		$this->assertEquals($bodyContent, $attachment->getContent());
	}

	public function testGetAttachmentKeepsItsId(): void {
		$messageUid = 1;
		$attachmentId = '1.2';
		$fetchData = new Horde_Imap_Client_Data_Fetch();
		$fetchData->setMimeHeader($attachmentId, "Content-Type: image/png\r\nContent-ID: <logo@example.com>\r\nContent-Disposition: inline\r\n");
		$fetchData->setBodyPart($attachmentId, 'image');
		$fetchData->setUid($messageUid);
		$fetchResult = new Horde_Imap_Client_Fetch_Results();
		$fetchResult[$messageUid] = $fetchData;
		$imapClient = $this->createMock(Horde_Imap_Client_Base::class);
		$imapClient->method('fetch')->willReturn($fetchResult);
		$this->sMimeService->method('isEncrypted')->willReturn(false);

		$attachment = $this->mapper->getAttachment(
			$imapClient,
			'INBOX',
			$messageUid,
			$attachmentId,
			'alice',
		);

		$this->assertSame($attachmentId, $attachment->getId());
	}

	public function testGetAttachmentFilenameFromContentTypeName(): void {
		$messageUid = 1;
		$attachmentId = '2';
		$bodyContent = 'attachment body content';
		$headerText = "Content-Type: application/pdf; name=\"fallback.pdf\"\r\n"
			. "Content-Transfer-Encoding: 7bit\r\n";
		$fetchData = new Horde_Imap_Client_Data_Fetch();
		$fetchData->setMimeHeader($attachmentId, $headerText);
		$fetchData->setBodyPart($attachmentId, $bodyContent);
		$fetchData->setUid($messageUid);
		$fetchResult = new Horde_Imap_Client_Fetch_Results();
		$fetchResult[$messageUid] = $fetchData;
		$imapClient = $this->createMock(Horde_Imap_Client_Base::class);
		$imapClient->method('fetch')->willReturn($fetchResult);
		$this->sMimeService->method('isEncrypted')->willReturn(false);

		$attachment = $this->mapper->getAttachment(
			$imapClient,
			'INBOX',
			$messageUid,
			$attachmentId,
			'alice',
		);

		$this->assertEquals('fallback.pdf', $attachment->getName());
		$this->assertEquals('application/pdf', $attachment->getType());
	}

	public function testGetAttachmentTextCalendarContentType(): void {
		$messageUid = 1;
		$attachmentId = '2';
		$bodyContent = 'BEGIN:VCALENDAR';
		$headerText = "Content-Type: text/calendar; charset=utf-8\r\n"
			. "Content-Transfer-Encoding: 7bit\r\n";
		$fetchData = new Horde_Imap_Client_Data_Fetch();
		$fetchData->setMimeHeader($attachmentId, $headerText);
		$fetchData->setBodyPart($attachmentId, $bodyContent);
		$fetchData->setUid($messageUid);
		$fetchResult = new Horde_Imap_Client_Fetch_Results();
		$fetchResult[$messageUid] = $fetchData;
		$imapClient = $this->createMock(Horde_Imap_Client_Base::class);
		$imapClient->method('fetch')->willReturn($fetchResult);
		$this->sMimeService->method('isEncrypted')->willReturn(false);

		$attachment = $this->mapper->getAttachment(
			$imapClient,
			'INBOX',
			$messageUid,
			$attachmentId,
			'alice',
		);

		$this->assertEquals('text/calendar', $attachment->getType());
		$this->assertEquals('event.ics', $attachment->getName());
		$this->assertEquals('attachment', $attachment->disposition);
	}

	public function testGetAttachmentTextCalendarReportsTypeParameters(): void {
		$messageUid = 1;
		$attachmentId = '2';
		$headerText = "Content-Type: text/calendar; method=request; charset=\"utf-8\"; name=\"event.ics\"\r\n"
			. "Content-Transfer-Encoding: 7bit\r\n";
		$fetchData = new Horde_Imap_Client_Data_Fetch();
		$fetchData->setMimeHeader($attachmentId, $headerText);
		$fetchData->setBodyPart($attachmentId, 'BEGIN:VCALENDAR');
		$fetchData->setUid($messageUid);
		$fetchResult = new Horde_Imap_Client_Fetch_Results();
		$fetchResult[$messageUid] = $fetchData;
		$imapClient = $this->createMock(Horde_Imap_Client_Base::class);
		$imapClient->method('fetch')->willReturn($fetchResult);
		$this->sMimeService->method('isEncrypted')->willReturn(false);

		$attachment = $this->mapper->getAttachment(
			$imapClient,
			'INBOX',
			$messageUid,
			$attachmentId,
			'alice',
		);

		$this->assertEquals('text/calendar', $attachment->getType());
		$this->assertEquals(['method' => 'request', 'charset' => 'utf-8', 'name' => 'event.ics'], $attachment->getTypeParameters());
		$this->assertEquals('event.ics', $attachment->getName());
	}

	public function testGetAttachmentAppliesContentTransferEncoding(): void {
		$messageUid = 1;
		$attachmentId = '2';
		$originalContent = 'hello world';
		$bodyContent = base64_encode($originalContent);
		$headerText = "Content-Type: application/octet-stream\r\n"
			. "Content-Transfer-Encoding: base64\r\n";
		$fetchData = new Horde_Imap_Client_Data_Fetch();
		$fetchData->setMimeHeader($attachmentId, $headerText);
		$fetchData->setBodyPart($attachmentId, $bodyContent);
		$fetchData->setUid($messageUid);
		$fetchResult = new Horde_Imap_Client_Fetch_Results();
		$fetchResult[$messageUid] = $fetchData;
		$imapClient = $this->createMock(Horde_Imap_Client_Base::class);
		$imapClient->method('fetch')->willReturn($fetchResult);
		$this->sMimeService->method('isEncrypted')->willReturn(false);

		$attachment = $this->mapper->getAttachment(
			$imapClient,
			'INBOX',
			$messageUid,
			$attachmentId,
			'alice',
		);

		$this->assertEquals($originalContent, $attachment->getContent());
	}

	private function mockEncryptedFetch(int $messageUid, string $decryptedMime): Horde_Imap_Client_Base {
		$fetchData = new Horde_Imap_Client_Data_Fetch();
		$fetchData->setUid($messageUid);
		$fetchResult = new Horde_Imap_Client_Fetch_Results();
		$fetchResult[$messageUid] = $fetchData;

		$fullTextFetchData = new Horde_Imap_Client_Data_Fetch();
		$fullTextFetchData->setUid($messageUid);
		$fullTextFetchResult = new Horde_Imap_Client_Fetch_Results();
		$fullTextFetchResult[$messageUid] = $fullTextFetchData;

		$imapClient = $this->createMock(Horde_Imap_Client_Base::class);
		$imapClient->method('fetch')
			->willReturnOnConsecutiveCalls($fetchResult, $fullTextFetchResult);

		$this->sMimeService->method('isEncrypted')->willReturn(true);
		$this->sMimeService->method('addDecryptQueries')->willReturnCallback(
			static function (Horde_Imap_Client_Fetch_Query $query): void {
			}
		);
		$this->sMimeService->method('decryptDataFetch')
			->with($fullTextFetchData, 'alice')
			->willReturn(new SmimeDecryptionResult($decryptedMime, true, false, false));

		return $imapClient;
	}

	public function testGetAttachmentEncryptedWithRegularAttachment(): void {
		$messageUid = 1;
		$attachmentId = '1.2';
		$decryptedMime = file_get_contents(__DIR__ . '/../../data/decrypted-message-body-with-attachment.txt');
		$imapClient = $this->mockEncryptedFetch($messageUid, $decryptedMime);

		$attachment = $this->mapper->getAttachment(
			$imapClient,
			'INBOX',
			$messageUid,
			$attachmentId,
			'alice',
		);

		$this->assertEquals('report.pdf', $attachment->getName());
		$this->assertEquals('application/pdf', $attachment->getType());
		$this->assertEquals('attachment', $attachment->disposition);
	}

	public function testGetAttachmentEncryptedWithInlineImage(): void {
		$messageUid = 1;
		$attachmentId = '1.1.2.2';
		$decryptedMime = file_get_contents(__DIR__ . '/../../data/decrypted-message-body-with-attachment.txt');
		$imapClient = $this->mockEncryptedFetch($messageUid, $decryptedMime);

		$attachment = $this->mapper->getAttachment(
			$imapClient,
			'INBOX',
			$messageUid,
			$attachmentId,
			'alice',
		);

		$this->assertEquals('nextcloud.png', $attachment->getName());
		$this->assertEquals('image/png', $attachment->getType());
		$this->assertEquals('inline', $attachment->disposition);
		$this->assertSame($attachmentId, $attachment->getId());
	}

	public function testMoveReturnsNewUidsOfAllMessages(): void {
		$client = $this->createMock(Horde_Imap_Client_Socket::class);
		$client->expects(self::once())
			->method('copy')
			->with('INBOX', 'Trash', self::callback(static fn (array $options): bool => $options['ids']->ids === [1, 2]
				&& $options['move'] === true
				&& $options['force_map'] === true))
			->willReturn([1 => 101, 2 => 102]);

		$newUids = $this->mapper->move($client, 'INBOX', [1, 2], 'Trash');

		self::assertSame([1 => 101, 2 => 102], $newUids);
	}

	public function testMoveSendsUidsInAscendingOrder(): void {
		$client = $this->createMock(Horde_Imap_Client_Socket::class);
		$client->expects(self::once())
			->method('copy')
			->with('INBOX', 'Trash', self::callback(static fn (array $options): bool => $options['ids']->ids === [1, 2, 7, 8]))
			->willReturn([1 => 101, 2 => 102, 7 => 103, 8 => 104]);

		$newUids = $this->mapper->move($client, 'INBOX', [7, 8, 1, 2], 'Trash');

		self::assertSame([1 => 101, 2 => 102, 7 => 103, 8 => 104], $newUids);
	}

	public function testMoveWithoutMappingReturnsNoUids(): void {
		$client = $this->createMock(Horde_Imap_Client_Socket::class);
		$client->method('copy')
			->willReturn(true);

		$newUids = $this->mapper->move($client, 'INBOX', [1, 2], 'Trash');

		self::assertSame([], $newUids);
	}

	public function testMoveThrowsServiceException(): void {
		$client = $this->createMock(Horde_Imap_Client_Socket::class);
		$client->method('copy')
			->willThrowException(new Horde_Imap_Client_Exception('NO'));

		$this->expectException(ServiceException::class);

		$this->mapper->move($client, 'INBOX', [1, 2], 'Trash');
	}

	public function testExpungeDeletesAllMessagesInOneCommand(): void {
		$client = $this->createMock(Horde_Imap_Client_Socket::class);
		$client->expects(self::once())
			->method('expunge')
			->with('Trash', self::callback(static fn (array $options): bool => $options['ids']->ids === [1, 2]
				&& $options['delete'] === true));

		$this->mapper->expunge($client, 'Trash', [1, 2]);
	}

	public function testExpungeSendsUidsInAscendingOrder(): void {
		$client = $this->createMock(Horde_Imap_Client_Socket::class);
		$client->expects(self::once())
			->method('expunge')
			->with('Trash', self::callback(static fn (array $options): bool => $options['ids']->ids === [1, 2, 7, 8]));

		$this->mapper->expunge($client, 'Trash', [7, 8, 1, 2]);
	}

	public function testExpungeLogsTheExpungedUids(): void {
		$client = $this->createMock(Horde_Imap_Client_Socket::class);
		$this->logger->expects(self::once())
			->method('info')
			->with('Messages expunged from mailbox Trash', ['uids' => [1, 2, 7]]);

		$this->mapper->expunge($client, 'Trash', [7, 1, 2]);
	}

	public function testExpungeThrowsServiceException(): void {
		$client = $this->createMock(Horde_Imap_Client_Socket::class);
		$client->method('expunge')
			->willThrowException(new Horde_Imap_Client_Exception('NO'));

		$this->expectException(ServiceException::class);

		$this->mapper->expunge($client, 'Trash', [1, 2]);
	}

	private function createUidResults(int ...$uids): Horde_Imap_Client_Fetch_Results {
		$results = new Horde_Imap_Client_Fetch_Results();
		foreach ($uids as $uid) {
			$results[$uid] = new Horde_Imap_Client_Data_Fetch();
			$results[$uid]->setUid($uid);
		}
		return $results;
	}
}
