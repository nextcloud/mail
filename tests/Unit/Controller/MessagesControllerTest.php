<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2016-2024 Nextcloud GmbH and Nextcloud contributors
 * SPDX-FileCopyrightText: 2015-2016 ownCloud, Inc.
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Mail\Tests\Unit\Controller;

use ChristophWurst\Nextcloud\Testing\TestCase;
use Horde_Imap_Client_Socket;
use OC\AppFramework\Http\Request;
use OC\Memcache\ArrayCache;
use OC\Security\CSP\ContentSecurityPolicyNonceManager;
use OCA\Mail\Account;
use OCA\Mail\Attachment;
use OCA\Mail\AuditLog\AuditLogger;
use OCA\Mail\Contracts\IDkimService;
use OCA\Mail\Contracts\IMailSearch;
use OCA\Mail\Contracts\ITrustedSenderService;
use OCA\Mail\Contracts\IUserPreferences;
use OCA\Mail\Controller\MessagesController;
use OCA\Mail\Db\MailAccount;
use OCA\Mail\Db\Mailbox;
use OCA\Mail\Db\Message as DbMessage;
use OCA\Mail\Db\Tag;
use OCA\Mail\Exception\ClientException;
use OCA\Mail\Exception\DelegationForbiddenException;
use OCA\Mail\Exception\ServiceException;
use OCA\Mail\Http\AttachmentDownloadResponse;
use OCA\Mail\Http\HtmlResponse;
use OCA\Mail\Model\IMAPMessage;
use OCA\Mail\Protocol\ProtocolFactory;
use OCA\Mail\Service\AccountService;
use OCA\Mail\Service\AiIntegrations\AiIntegrationsService;
use OCA\Mail\Service\DelegationService;
use OCA\Mail\Service\GovernanceLabelService;
use OCA\Mail\Service\ItineraryService;
use OCA\Mail\Service\MailManager;
use OCA\Mail\Service\SmimeService;
use OCA\Mail\Service\SnoozeService;
use OCP\App\IAppManager;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\ContentSecurityPolicy;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Http\ZipResponse;
use OCP\Files\Folder;
use OCP\Files\IFilenameValidator;
use OCP\Files\IMimeTypeDetector;
use OCP\ICache;
use OCP\ICacheFactory;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IURLGenerator;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;
use ReflectionObject;

final class MessagesControllerTest extends TestCase {
	/** @var string */
	private $appName;

	private IRequest&MockObject $request;

	private AccountService&MockObject $accountService;

	private MailManager&MockObject $mailManager;

	private IMailSearch&MockObject $mailSearch;

	private ItineraryService&MockObject $itineraryService;

	/** @var string */
	private $userId;

	private Folder&MockObject $userFolder;

	private LoggerInterface&MockObject $logger;

	private IL10N&MockObject $l10n;

	/** @var MessagesController */
	private $controller;

	private Account&MockObject $account;

	private IMAPMessage&MockObject $message;

	private Attachment&MockObject $attachment;

	private IMimeTypeDetector&MockObject $mimeTypeDetector;

	private IURLGenerator&MockObject $urlGenerator;

	private ContentSecurityPolicyNonceManager&MockObject $nonceManager;

	private ITrustedSenderService&MockObject $trustedSenderService;

	private ProtocolFactory&MockObject $protocolFactory;

	private SmimeService&MockObject $smimeService;

	private IDkimService&MockObject $dkimService;

	private IUserPreferences&MockObject $userPreferences;
	private SnoozeService&MockObject $snoozeService;

	private AiIntegrationsService&MockObject $aiIntegrationsService;

	private ICacheFactory&MockObject $cacheFactory;

	private ICache $cache;

	private DelegationService&MockObject $delegationService;
	private AuditLogger&MockObject $auditLogger;

	private IAppManager&MockObject $appManager;

	private IFilenameValidator&MockObject $filenameValidator;

	private GovernanceLabelService&MockObject $governanceLabelService;

	protected function setUp(): void {
		parent::setUp();

		$this->appName = 'mail';
		$this->request = $this->getMockBuilder(IRequest::class)->getMock();
		$this->accountService = $this->createMock(AccountService::class);
		$this->mailManager = $this->createMock(MailManager::class);
		$this->mailSearch = $this->createMock(IMailSearch::class);
		$this->itineraryService = $this->createMock(ItineraryService::class);
		$this->userId = 'john';
		$this->userFolder = $this->createMock(Folder::class);
		$this->request = $this->createMock(Request::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->l10n = $this->createMock(IL10N::class);
		$this->mimeTypeDetector = $this->createMock(IMimeTypeDetector::class);
		$this->urlGenerator = $this->createMock(IURLGenerator::class);
		$this->nonceManager = $this->createMock(ContentSecurityPolicyNonceManager::class);
		$this->trustedSenderService = $this->createMock(ITrustedSenderService::class);
		$this->protocolFactory = $this->createMock(ProtocolFactory::class);
		$this->smimeService = $this->createMock(SmimeService::class);
		$this->dkimService = $this->createMock(IDkimService::class);
		$this->userPreferences = $this->createMock(IUserPreferences::class);
		$this->snoozeService = $this->createMock(SnoozeService::class);
		$this->aiIntegrationsService = $this->createMock(AiIntegrationsService::class);
		$this->cacheFactory = $this->createMock(ICacheFactory::class);

		$this->cache = new ArrayCache();
		$this->cacheFactory->method('createDistributed')
			->willReturnCallback(fn () => $this->cache);

		$this->delegationService = $this->createMock(DelegationService::class);
		$this->auditLogger = $this->createMock(AuditLogger::class);
		$this->delegationService->method('resolveMessageUserId')->willReturn($this->userId);
		$this->delegationService->method('resolveMailboxUserId')->willReturn($this->userId);

		$this->appManager = $this->createMock(IAppManager::class);
		$this->governanceLabelService = $this->createMock(GovernanceLabelService::class);

		$this->filenameValidator = $this->createMock(IFilenameValidator::class);
		$this->filenameValidator->method('sanitizeFilename')
			->willReturn('core_master has new results');

		$this->controller = $this->createController($this->userId);

		$this->account = $this->createMock(Account::class);
		$this->message = $this->createMock(IMAPMessage::class);
		$this->attachment = $this->createMock(Attachment::class);
	}

	private function createController(?string $userId): MessagesController {
		return new MessagesController(
			$this->appName,
			$this->request,
			$this->accountService,
			$this->mailManager,
			$this->mailSearch,
			$this->itineraryService,
			$userId,
			$this->userFolder,
			$this->filenameValidator,
			$this->logger,
			$this->l10n,
			$this->mimeTypeDetector,
			$this->urlGenerator,
			$this->nonceManager,
			$this->trustedSenderService,
			$this->protocolFactory,
			$this->smimeService,
			$this->dkimService,
			$this->userPreferences,
			$this->snoozeService,
			$this->aiIntegrationsService,
			$this->cacheFactory,
			$this->delegationService,
			$this->auditLogger,
			$this->appManager,
			$this->governanceLabelService,
		);
	}

	public function testCalendarEventAttachmentDetection(): void {
		$method = new \ReflectionMethod(MessagesController::class, 'attachmentIsCalendarEvent');

		$this->assertTrue($method->invoke($this->controller, ['mime' => 'text/calendar', 'fileName' => 'event.bin']));
		$this->assertTrue($method->invoke($this->controller, ['mime' => 'application/ics', 'fileName' => 'event.bin']));
		$this->assertTrue($method->invoke($this->controller, ['mime' => 'application/octet-stream', 'fileName' => 'event.ICS']));
		$this->assertFalse($method->invoke($this->controller, ['mime' => 'application/octet-stream', 'fileName' => 'event.txt']));
		$this->assertFalse($method->invoke($this->controller, ['mime' => 'text/plain', 'fileName' => 'event.ics']));
	}

	private function assertCachedFor(Response $response, int $seconds): void {
		$headers = $response->getHeaders();

		$this->assertSame("private, max-age=$seconds, immutable", $headers['Cache-Control']);
		$this->assertGreaterThan(time(), strtotime($headers['Expires']));
	}

	public function testGetHtmlBody(): void {
		$accountId = 17;
		$mailboxId = 13;
		$folderId = 'testfolder';
		$messageId = 4321;
		$this->account
			->method('getId')
			->willReturn($accountId);
		$mailbox = new \OCA\Mail\Db\Mailbox();
		$message = new \OCA\Mail\Db\Message();
		$message->setMailboxId($mailboxId);
		$message->setUid(123);
		$mailbox->setAccountId($accountId);
		$mailbox->setName($folderId);
		$this->mailManager->expects($this->exactly(2))
			->method('getMessage')
			->with($this->userId, $messageId)
			->willReturn($message);
		$this->mailManager->expects($this->exactly(2))
			->method('getMailbox')
			->with($this->userId, $mailboxId)
			->willReturn($mailbox);
		$this->accountService->expects($this->exactly(2))
			->method('find')
			->with($this->userId, $accountId)
			->willReturn($this->account);
		$imapMessage = $this->createStub(IMAPMessage::class);
		$this->mailManager->expects($this->exactly(2))
			->method('getImapMessage')
			->with($this->account, $mailbox, $message, true)
			->willReturn($imapMessage);

		$expectedPlainResponse = HtmlResponse::plain('');

		$nonce = 'abc123';
		$relativeScriptUrl = '/script.js';
		$scriptUrl = 'next.cloud/script.js';
		$this->nonceManager->expects($this->once())
			->method('getNonce')
			->willReturn($nonce);
		$this->appManager->method('getAppVersion')
			->with('mail')
			->willReturn('5.13.0');
		$this->urlGenerator->expects($this->once())
			->method('linkTo')
			->with('mail', 'js/htmlresponse.js', ['v' => '5.13.0'])
			->willReturn($relativeScriptUrl);
		$this->urlGenerator->expects($this->once())
			->method('getAbsoluteURL')
			->with($relativeScriptUrl)
			->willReturn($scriptUrl);
		$expectedRichResponse = HtmlResponse::withResizer('', $nonce, $scriptUrl);

		$policy = new ContentSecurityPolicy();
		$policy->disallowScriptDomain('\'self\'');
		$policy->disallowConnectDomain('\'self\'');
		$policy->disallowFontDomain('\'self\'');
		$policy->disallowMediaDomain('\'self\'');

		$actualPlainResponse = $this->controller->getHtmlBody($messageId, true);
		$actualRichResponse = $this->controller->getHtmlBody($messageId, false);

		$this->assertSame($expectedPlainResponse->render(), $actualPlainResponse->render());
		$this->assertEquals($policy, $actualPlainResponse->getContentSecurityPolicy());
		$this->assertCachedFor($actualPlainResponse, 60 * 60);

		$this->assertSame($expectedRichResponse->render(), $actualRichResponse->render());
		$this->assertEquals($policy, $actualRichResponse->getContentSecurityPolicy());
		$this->assertCachedFor($actualRichResponse, 60 * 60);
	}

	public function testGetBodyIsCachedWithoutSenderTrust(): void {
		$accountId = 17;
		$mailboxId = 13;
		$messageId = 4321;
		$this->account->method('getId')->willReturn($accountId);
		$mailbox = new Mailbox();
		$mailbox->setAccountId($accountId);
		$message = new DbMessage();
		$message->setId($messageId);
		$message->setMailboxId($mailboxId);
		$this->mailManager->method('getMessage')
			->with($this->userId, $messageId)
			->willReturn($message);
		$this->mailManager->method('getMailbox')
			->with($this->userId, $mailboxId)
			->willReturn($mailbox);
		$this->accountService->method('find')
			->with($this->userId, $accountId)
			->willReturn($this->account);
		$imapMessage = $this->createStub(IMAPMessage::class);
		$imapMessage->method('getFullMessage')
			->willReturn(['attachments' => [], 'inlineAttachments' => []]);
		$this->mailManager->method('getImapMessage')
			->with($this->account, $mailbox, $message, true)
			->willReturn($imapMessage);

		$response = $this->controller->getBody($messageId);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame($messageId, $response->getData()['databaseId']);
		$this->assertArrayNotHasKey('isSenderTrusted', $response->getData());
		$this->assertCachedFor($response, 60 * 60);
	}

	public static function provideDraftLabel(): \Iterator {
		yield 'no label' => [null, null];
		yield 'picked label' => [
			['labelId' => '7', 'labelReason' => 'Customer data', 'sourceRefs' => []],
			['id' => '7', 'reason' => 'Customer data', 'locked' => false],
		];
		yield 'label inherited from a forward' => [
			['labelId' => '7', 'labelReason' => null, 'sourceRefs' => ['abc']],
			['id' => '7', 'reason' => null, 'locked' => true],
		];
	}

	/** @dataProvider provideDraftLabel */
	public function testGetBodyReturnsDraftLabel(?array $parsedHeader, ?array $expected): void {
		$accountId = 17;
		$mailboxId = 13;
		$messageId = 4321;
		$this->account->method('getId')->willReturn($accountId);
		$mailbox = new Mailbox();
		$mailbox->setAccountId($accountId);
		$message = new DbMessage();
		$message->setId($messageId);
		$message->setMailboxId($mailboxId);
		$this->mailManager->method('getMessage')->willReturn($message);
		$this->mailManager->method('getMailbox')->willReturn($mailbox);
		$this->accountService->method('find')->willReturn($this->account);
		$imapMessage = $this->createStub(IMAPMessage::class);
		$imapMessage->method('getFullMessage')
			->willReturn(['attachments' => [], 'inlineAttachments' => []]);
		$imapMessage->method('getGovernanceDraftHeader')->willReturn('label=7;reason=;sources=;by=john;sig=00');
		$this->mailManager->method('getImapMessage')->willReturn($imapMessage);
		$this->governanceLabelService->expects($this->once())
			->method('parseDraftHeader')
			->with('label=7;reason=;sources=;by=john;sig=00', $this->userId)
			->willReturn($parsedHeader);

		$response = $this->controller->getBody($messageId);

		$this->assertSame($expected, $response->getData()['governanceDraftLabel']);
	}

	private function mockImapMessageForHtmlBody(int $accountId,
		int $mailboxId,
		string $folderId,
		int $messageId,
		string $html,
		bool $hasHtmlMessage,
		int $expectedImapFetches): void {
		$this->account->method('getId')->willReturn($accountId);
		$mailbox = new Mailbox();
		$message = new DbMessage();
		$message->setMailboxId($mailboxId);
		$message->setUid(123);
		$mailbox->setAccountId($accountId);
		$mailbox->setName($folderId);
		$this->mailManager->method('getMessage')
			->with($this->userId, $messageId)
			->willReturn($message);
		$this->mailManager->method('getMailbox')
			->with($this->userId, $mailboxId)
			->willReturn($mailbox);
		$this->accountService->method('find')
			->with($this->userId, $accountId)
			->willReturn($this->account);
		$this->urlGenerator->method('linkToRoute')
			->with('mail.proxy.proxy')
			->willReturn('/apps/mail/proxy');
		$imapMessage = $this->createMock(IMAPMessage::class);
		$imapMessage->method('hasHtmlMessage')
			->willReturn($hasHtmlMessage);
		$imapMessage->method('getHtmlBody')
			->with($messageId)
			->willReturn($html);
		$this->mailManager->expects($this->exactly($expectedImapFetches))
			->method('getImapMessage')
			->with($this->account, $mailbox, $message, true)
			->willReturn($imapMessage);
	}

	private static function htmlBodyCacheKey(int $messageId): string {
		return "message_html_{$messageId}_" . hash('xxh128', '/apps/mail/proxy');
	}

	public function testGetHtmlBodyCachesSanitizedHtmlOnMiss(): void {
		$messageId = 4321;
		$html = '<p>hello</p>';
		$this->mockImapMessageForHtmlBody(17, 13, 'testfolder', $messageId, $html, true, 1);

		$firstResponse = $this->controller->getHtmlBody($messageId, true);
		$secondResponse = $this->controller->getHtmlBody($messageId, true);

		$this->assertSame($html, $this->cache->get(self::htmlBodyCacheKey($messageId)));
		$this->assertSame($html, $firstResponse->render());
		$this->assertSame($firstResponse->render(), $secondResponse->render());
	}

	public function testGetHtmlBodyCachesWithTenMinuteTtl(): void {
		$messageId = 4321;
		$html = '<p>hello</p>';
		$this->mockImapMessageForHtmlBody(17, 13, 'testfolder', $messageId, $html, true, 1);
		$cache = $this->createMock(ICache::class);
		$cache->method('get')->willReturn(null);
		$cache->expects($this->once())
			->method('set')
			->with(self::htmlBodyCacheKey($messageId), $html, 600)
			->willReturn(true);
		$this->cache = $cache;

		$this->controller->getHtmlBody($messageId, true);
	}

	public function testGetHtmlBodyDoesNotCachePlainTextMessage(): void {
		$messageId = 4321;
		$this->mockImapMessageForHtmlBody(17, 13, 'testfolder', $messageId, '', false, 2);

		$this->controller->getHtmlBody($messageId, true);
		$this->controller->getHtmlBody($messageId, true);

		$this->assertNull($this->cache->get(self::htmlBodyCacheKey($messageId)));
	}

	/**
	 * @dataProvider htmlBodyCachePaths
	 */
	public function testHtmlBodyCacheAcrossOrigins(string $prefixA, string $prefixB): void {
		$accountId = 17;
		$mailboxId = 13;
		$messageId = 4321;
		$this->account
			->method('getId')
			->willReturn($accountId);
		$mailbox = new Mailbox();
		$mailbox->setAccountId($accountId);
		$mailbox->setName('INBOX');
		$message = new DbMessage();
		$message->setId($messageId);
		$message->setMailboxId($mailboxId);
		$message->setUid(123);

		$this->mailManager->method('getMessage')
			->with($this->userId, $messageId)
			->willReturn($message);
		$this->mailManager->method('getMailbox')
			->with($this->userId, $mailboxId)
			->willReturn($mailbox);
		$this->accountService->method('find')
			->with($this->userId, $accountId)
			->willReturn($this->account);

		$htmlA = '<img src="' . $prefixA . '/apps/mail/api/messages/4321/attachment/2">';
		$htmlB = '<img src="' . $prefixB . '/apps/mail/api/messages/4321/attachment/2">';

		$imapMessageA = $this->createStub(IMAPMessage::class);
		$imapMessageA->method('hasHtmlMessage')->willReturn(true);
		$imapMessageA->method('getHtmlBody')->with($messageId)->willReturn($htmlA);
		$imapMessageA->method('getFullMessage')->with($messageId)->willReturn([
			'attachments' => [],
			'inlineAttachments' => [],
		]);

		$imapMessages = [$imapMessageA];
		if ($prefixA !== $prefixB) {
			$imapMessageB = $this->createStub(IMAPMessage::class);
			$imapMessageB->method('getHtmlBody')->with($messageId)->willReturn($htmlB);
			$imapMessages[] = $imapMessageB;
		}

		$this->mailManager->expects($this->exactly(count($imapMessages)))
			->method('getImapMessage')
			->with($this->account, $mailbox, $message, true)
			->willReturnOnConsecutiveCalls(...$imapMessages);

		$cache = new ArrayCache();
		$cacheFactory = $this->createStub(ICacheFactory::class);
		$cacheFactory->method('createDistributed')->willReturn($cache);

		$createControllerForOrigin = function (string $origin, string $prefix) use ($cacheFactory): MessagesController {
			$urlGenerator = $this->createStub(IURLGenerator::class);
			$urlGenerator->method('getBaseUrl')->willReturn($origin . $prefix);
			$urlGenerator->method('linkToRoute')->with('mail.proxy.proxy')->willReturn($prefix . '/apps/mail/proxy');
			return new MessagesController(
				$this->appName,
				$this->request,
				$this->accountService,
				$this->mailManager,
				$this->mailSearch,
				$this->itineraryService,
				$this->userId,
				$this->userFolder,
				$this->filenameValidator,
				$this->logger,
				$this->l10n,
				$this->mimeTypeDetector,
				$urlGenerator,
				$this->nonceManager,
				$this->trustedSenderService,
				$this->protocolFactory,
				$this->smimeService,
				$this->dkimService,
				$this->userPreferences,
				$this->snoozeService,
				$this->aiIntegrationsService,
				$cacheFactory,
				$this->delegationService,
				$this->auditLogger,
				$this->appManager,
				$this->governanceLabelService,
			);
		};

		$controllerA = $createControllerForOrigin('https://cloud-a.example.test', $prefixA);
		$controllerB = $createControllerForOrigin('https://cloud-b.example.test', $prefixB);

		$controllerA->getBody($messageId);
		$responseB = $controllerB->getHtmlBody($messageId, true);
		$responseA = $controllerA->getHtmlBody($messageId, true);

		$this->assertSame($htmlB, $responseB->render());
		$this->assertSame($htmlA, $responseA->render());
	}

	public static function htmlBodyCachePaths(): \Iterator {
		yield 'same prefix' => ['/nextcloud', '/nextcloud'];
		yield 'both at root' => ['', ''];
		yield 'root and subdirectory' => ['', '/nextcloud'];
		yield 'different front controller paths' => ['/nextcloud', '/nextcloud/index.php'];
	}

	private function mockAttachmentDownload(int $id, string $attachmentId, string $contents, ?string $name, string $type): void {
		$accountId = 17;
		$mailboxId = 987;
		$message = new DbMessage();
		$message->setMailboxId($mailboxId);
		$message->setUid(321);
		$mailbox = new Mailbox();
		$mailbox->setName('INBOX');
		$mailbox->setAccountId($accountId);
		$this->mailManager->expects($this->once())
			->method('getMessage')
			->with($this->userId, $id)
			->willReturn($message);
		$this->mailManager->expects($this->once())
			->method('getMailbox')
			->with($this->userId, $mailboxId)
			->willReturn($mailbox);
		$this->mailManager->expects($this->once())
			->method('getMailAttachment')
			->with($this->account, $mailbox, $message, $attachmentId)
			->willReturn($this->attachment);
		$this->accountService->expects($this->once())
			->method('find')
			->with($this->userId, $accountId)
			->willReturn($this->account);
		$this->attachment->expects($this->once())
			->method('getContent')
			->willReturn($contents);
		$this->attachment->method('getName')
			->willReturn($name);
		$this->attachment->expects($this->once())
			->method('getType')
			->willReturn($type);
	}

	public function testDownloadAttachment(): void {
		$this->mockAttachmentDownload(123, '3', 'abcdef', 'cat.jpg', 'image/jpg');
		$expected = new AttachmentDownloadResponse('abcdef', 'cat.jpg', 'image/jpg');

		$response = $this->controller->downloadAttachment(123, '3');

		$this->assertSame($expected->render(), $response->render());
		$this->assertSame($expected->getHeaders()['Content-Disposition'], $response->getHeaders()['Content-Disposition']);
		$this->assertSame($expected->getHeaders()['Content-Type'], $response->getHeaders()['Content-Type']);
		$this->assertCachedFor($response, 60 * 60);
	}

	public function testDownloadEmbeddedMessageAttachment(): void {
		$this->mockAttachmentDownload(123, '2', 'embedded rfc822 bytes', null, 'message/rfc822');

		$response = $this->controller->downloadAttachment(123, '2');

		$this->assertStringContainsString('.eml', (string)$response->getHeaders()['Content-Disposition']);
		$this->assertCachedFor($response, 60 * 60);
	}

	public function testDownloadEmptyAttachmentIsNotCached(): void {
		$this->mockAttachmentDownload(123, '3', '', 'cat.jpg', 'image/jpg');

		$response = $this->controller->downloadAttachment(123, '3');

		$this->assertSame('no-cache, no-store, must-revalidate', $response->getHeaders()['Cache-Control']);
	}

	public function testSaveSingleAttachment(): void {
		$accountId = 17;
		$mailboxId = 987;
		$id = 123;
		$uid = 321;
		$attachmentId = '2.2';
		$targetPath = 'Downloads';
		$message = new \OCA\Mail\Db\Message();
		$message->setMailboxId($mailboxId);
		$message->setUid($uid);
		$mailbox = new \OCA\Mail\Db\Mailbox();
		$mailbox->setName('INBOX');
		$mailbox->setAccountId($accountId);
		$this->mailManager->expects($this->once())
			->method('getMessage')
			->with($this->userId, $id)
			->willReturn($message);
		$this->mailManager->expects($this->once())
			->method('getMailbox')
			->with($this->userId, $mailboxId)
			->willReturn($mailbox);
		$this->accountService->expects($this->once())
			->method('find')
			->with($this->userId, $accountId)
			->willReturn($this->account);
		$this->mailManager->expects($this->once())
			->method('getMailAttachment')
			->with($this->account, $mailbox, $message, $attachmentId)
			->willReturn($this->attachment);
		$this->attachment->expects($this->once())
			->method('getName')
			->with()
			->willReturn('cat.jpg');
		$folderNode = $this->createStub(Folder::class);
		$this->userFolder->expects($this->once())
			->method('get')
			->with('Downloads')
			->willReturn($folderNode);
		$this->userFolder->expects($this->exactly(2))
			->method('nodeExists')
			->withConsecutive(['Downloads'], ['Downloads/cat.jpg'])
			->willReturnOnConsecutiveCalls(true, false);
		$file = $this->getMockBuilder('\OCP\Files\File')
			->disableOriginalConstructor()
			->getMock();
		$this->userFolder->expects($this->once())
			->method('newFile')
			->with('Downloads/cat.jpg')
			->willReturn($file);
		$file->expects($this->once())
			->method('putContent')
			->with('abcdefg');
		$fileId = 42;
		$file->expects($this->once())
			->method('getId')
			->willReturn($fileId);
		$this->attachment->expects($this->once())
			->method('getContent')
			->willReturn('abcdefg');

		$expected = new JSONResponse([[
			'fileId' => $fileId,
			'path' => $targetPath,
		]]);
		$response = $this->controller->saveAttachment(
			$id,
			$attachmentId,
			$targetPath
		);

		$this->assertEquals($expected, $response);
	}

	public function testSaveAllAttachments(): void {
		$accountId = 17;
		$mailboxId = 987;
		$id = 123;
		$uid = 321;
		$attachmentId = '0';
		$targetPath = 'Downloads';
		$message = new \OCA\Mail\Db\Message();
		$message->setMailboxId($mailboxId);
		$message->setUid($uid);
		$mailbox = new \OCA\Mail\Db\Mailbox();
		$mailbox->setName('INBOX');
		$mailbox->setAccountId($accountId);
		$client = $this->createStub(Horde_Imap_Client_Socket::class);
		$this->mailManager->expects($this->once())
			->method('getMessage')
			->with($this->userId, $id)
			->willReturn($message);
		$this->mailManager->expects($this->once())
			->method('getMailbox')
			->with($this->userId, $mailboxId)
			->willReturn($mailbox);
		$this->accountService->expects($this->once())
			->method('find')
			->with($this->userId, $accountId)
			->willReturn($this->account);

		$this->mailManager->expects($this->once())
			->method('getMailAttachments')
			->with($this->account, $mailbox, $message)
			->willReturn([$this->attachment]);
		$this->attachment->expects($this->once())
			->method('getName')
			->with()
			->willReturn('cat.jpg');
		$folderNode = $this->createStub(Folder::class);
		$this->userFolder->expects($this->once())
			->method('get')
			->with('Downloads')
			->willReturn($folderNode);
		$this->userFolder->expects($this->exactly(2))
			->method('nodeExists')
			->withConsecutive(['Downloads'], ['Downloads/cat.jpg'])
			->willReturnOnConsecutiveCalls(true, false);
		$file = $this->getMockBuilder('\OCP\Files\File')
			->disableOriginalConstructor()
			->getMock();
		$this->userFolder->expects($this->once())
			->method('newFile')
			->with('Downloads/cat.jpg')
			->willReturn($file);
		$file->expects($this->once())
			->method('putContent')
			->with('abcdefg');
		$fileId = 42;
		$file->expects($this->once())
			->method('getId')
			->willReturn($fileId);
		$this->attachment->expects($this->once())
			->method('getContent')
			->willReturn('abcdefg');

		$expected = new JSONResponse([[
			'fileId' => $fileId,
			'path' => $targetPath,
		]]);
		$response = $this->controller->saveAttachment(
			$id,
			$attachmentId,
			$targetPath
		);

		$this->assertEquals($expected, $response);
	}

	public function testSaveAttachmentTargetPathNotFound(): void {
		$this->userFolder->expects($this->once())
			->method('nodeExists')
			->with('NoSuchFolder')
			->willReturn(false);

		$response = $this->controller->saveAttachment(123, '1', 'NoSuchFolder');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
	}

	public function testSaveAttachmentTargetPathIsFile(): void {
		$fileNode = $this->getMockBuilder('\OCP\Files\File')
			->disableOriginalConstructor()
			->getMock();
		$this->userFolder->expects($this->once())
			->method('nodeExists')
			->with('some/file.txt')
			->willReturn(true);
		$this->userFolder->expects($this->once())
			->method('get')
			->with('some/file.txt')
			->willReturn($fileNode);

		$response = $this->controller->saveAttachment(123, '1', 'some/file.txt');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
	}

	public function testDownloadAttachments(): void {
		$accountId = 17;
		$mailboxId = 987;
		$id = 123;
		$uid = 321;
		$message = new \OCA\Mail\Db\Message();
		$message->setMailboxId($mailboxId);
		$message->setUid($uid);
		$mailbox = new \OCA\Mail\Db\Mailbox();
		$mailbox->setName('INBOX');
		$mailbox->setAccountId($accountId);
		$attachments = [
			new Attachment(
				null,
				'cat.png',
				'image/png',
				'abcdefg',
				7,
				null,
				null,
			),
		];

		$this->mailManager->expects($this->once())
			->method('getMessage')
			->with($this->userId, $id)
			->willReturn($message);
		$this->mailManager->expects($this->once())
			->method('getMailbox')
			->with($this->userId, $mailboxId)
			->willReturn($mailbox);
		$this->accountService->expects($this->once())
			->method('find')
			->with($this->userId, $accountId)
			->willReturn($this->account);

		//
		$this->mailManager->expects($this->once())
			->method('getMailAttachments')
			->with($this->account, $mailbox, $message)
			->willReturn($attachments);
		// build our zip
		$response = $this->controller->downloadAttachments(
			$id
		);

		$this->assertInstanceOf(ZipResponse::class, $response);

		$zip = new ZipResponse($this->request, 'attachments');
		foreach ($attachments as $attachment) {
			$fileName = $attachment->getName();
			$fh = fopen('php://temp', 'r+');
			fputs($fh, $attachment->getContent());
			$size = $attachment->getSize();
			rewind($fh);
			$zip->addResource($fh, $fileName, $size);
		}

		// Reflection is needed to get private properties
		$refZip = new ReflectionObject($zip);
		$prop = $refZip->getProperty('resources');
		$zipValues = $prop->getValue($zip);
		$refResponse = new ReflectionObject($response);
		$prop = $refResponse->getProperty('resources');
		$responseValues = $prop->getValue($zip);

		$this->assertTrue(is_resource($zipValues[0]['resource']));
		$this->assertTrue(is_resource($responseValues[0]['resource']));

		// ZipResponse will write fopen id into the array
		// so assert equals needs to have these values unset before comparison
		unset($zipValues[0]['resource']);
		unset($responseValues[0]['resource']);

		$this->assertEquals($zipValues, $responseValues);
	}

	public function testDownloadAttachmentsNoAccountError(): void {
		$accountId = 17;
		$mailboxId = 987;
		$id = 123;
		$uid = 321;
		$message = new \OCA\Mail\Db\Message();
		$message->setMailboxId($mailboxId);
		$message->setUid($uid);
		$mailbox = new \OCA\Mail\Db\Mailbox();
		$mailbox->setName('INBOX');
		$mailbox->setAccountId($accountId);
		$this->mailManager->expects($this->once())
			->method('getMessage')
			->with($this->userId, $id)
			->willReturn($message);
		$this->mailManager->expects($this->once())
			->method('getMailbox')
			->with($this->userId, $mailboxId)
			->willReturn($mailbox);
		$this->accountService->expects($this->once())
			->method('find')
			->willThrowException(new ClientException());

		// test our json error response
		$this->expectException(ClientException::class);
		$response = $this->controller->downloadAttachments(
			$id
		);

		$this->assertInstanceOf(JSONResponse::class, $response);
	}

	public function testDownloadAttachmentsNoMailboxError(): void {
		$accountId = 17;
		$mailboxId = 987;
		$id = 123;
		$uid = 321;
		$message = new \OCA\Mail\Db\Message();
		$message->setMailboxId($mailboxId);
		$message->setUid($uid);
		$mailbox = new \OCA\Mail\Db\Mailbox();
		$mailbox->setName('INBOX');
		$mailbox->setAccountId($accountId);

		$this->mailManager->expects($this->once())
			->method('getMessage')
			->with($this->userId, $id)
			->willReturn($message);
		$this->mailManager->expects($this->once())
			->method('getMailbox')
			->willThrowException(new ClientException());

		// test our json error response
		$this->expectException(ClientException::class);
		$response = $this->controller->downloadAttachments(
			$id
		);

		$this->assertInstanceOf(JSONResponse::class, $response);
	}

	public function testDownloadAttachmentsNoMessageError(): void {
		$accountId = 17;
		$mailboxId = 987;
		$id = 123;
		$uid = 321;
		$message = new \OCA\Mail\Db\Message();
		$message->setMailboxId($mailboxId);
		$message->setUid($uid);
		$mailbox = new \OCA\Mail\Db\Mailbox();
		$mailbox->setName('INBOX');
		$mailbox->setAccountId($accountId);

		$this->mailManager->expects($this->once())
			->method('getMessage')
			->willThrowException(new ServiceException());
		// test our json error response
		$this->expectException(ServiceException::class);
		$response = $this->controller->downloadAttachments(
			$id
		);

		$this->assertInstanceOf(JSONResponse::class, $response);
	}

	public function testSetFlagsUnseen(): void {
		$accountId = 17;
		$mailboxId = 987;
		$id = 123;
		$flags = [
			'seen' => false
		];
		$message = new \OCA\Mail\Db\Message();
		$message->setUid(444);
		$message->setMailboxId($mailboxId);
		$mailbox = new \OCA\Mail\Db\Mailbox();
		$mailbox->setName('INBOX');
		$mailbox->setAccountId($accountId);
		$this->mailManager->expects($this->once())
			->method('getMessage')
			->with($this->userId, $id)
			->willReturn($message);
		$this->mailManager->expects($this->once())
			->method('getMailbox')
			->with($this->userId, $mailboxId)
			->willReturn($mailbox);
		$this->accountService->expects($this->once())
			->method('find')
			->with($this->userId, $accountId)
			->willReturn($this->account);
		$this->mailManager->expects($this->once())
			->method('flagMessages')
			->with($this->account, $mailbox, 'seen', false, $message);
		$this->auditLogger->expects($this->once())
			->method('delegatedMessageFlagsUpdated')
			->with($this->userId, $this->userId, $id, ['seen' => false]);

		$expected = new JSONResponse();
		$response = $this->controller->setFlags(
			$id,
			$flags
		);

		$this->assertEquals($expected, $response);
	}

	public function testSetTagFailing(): void {
		$accountId = 17;
		$mailboxId = 987;
		$id = 1;
		$message = new \OCA\Mail\Db\Message();
		$message->setUid(444);
		$message->setMailboxId($mailboxId);
		$message->setMessageId('<jhfjkhdsjkfhdsjkhfjkdsh@test.com>');
		$mailbox = new \OCA\Mail\Db\Mailbox();
		$mailbox->setName('INBOX');
		$mailbox->setAccountId($accountId);
		$this->mailManager->expects($this->once())
			->method('getMessage')
			->with($this->userId, $id)
			->willReturn($message);
		$this->mailManager->expects($this->once())
			->method('getMailbox')
			->with($this->userId, $mailboxId)
			->willReturn($mailbox);
		$this->accountService->expects($this->once())
			->method('find')
			->with($this->userId, $accountId)
			->willThrowException(new DoesNotExistException(''));
		$this->mailManager->expects($this->never())
			->method('getTagByLabel');
		$this->mailManager->expects($this->never())
			->method('tagMessages');

		$this->controller->setTag($id, Tag::LABEL_IMPORTANT);
	}

	public function testSetTagNotFound(): void {
		$accountId = 17;
		$mailboxId = 987;
		$id = 1;
		$imapLabel = '$label6';
		$message = new \OCA\Mail\Db\Message();
		$message->setUid(444);
		$message->setMailboxId($mailboxId);
		$message->setMessageId('<jhfjkhdsjkfhdsjkhfjkdsh@test.com>');
		$mailbox = new \OCA\Mail\Db\Mailbox();
		$mailbox->setName('INBOX');
		$mailbox->setAccountId($accountId);
		$this->mailManager->expects($this->once())
			->method('getMessage')
			->with($this->userId, $id)
			->willReturn($message);
		$this->mailManager->expects($this->once())
			->method('getMailbox')
			->with($this->userId, $mailboxId)
			->willReturn($mailbox);
		$this->accountService->expects($this->once())
			->method('find')
			->with($this->userId, $accountId)
			->willReturn($this->account);
		$this->mailManager->expects($this->once())
			->method('getTagByLabel')
			->with($imapLabel, $this->userId)
			->willThrowException(new ClientException('Computer says no'));
		$this->mailManager->expects($this->never())
			->method('tagMessages');

		$this->controller->setTag($id, $imapLabel);
	}

	public function testSetTag(): void {
		$accountId = 17;
		$mailboxId = 987;
		$id = 1;
		$tag = new Tag();
		$tag->setImapLabel(Tag::LABEL_IMPORTANT);
		$message = new \OCA\Mail\Db\Message();
		$message->setUid(444);
		$message->setMailboxId($mailboxId);
		$message->setMessageId('<jhfjkhdsjkfhdsjkhfjkdsh@test.com>');
		$mailbox = new \OCA\Mail\Db\Mailbox();
		$mailbox->setName('INBOX');
		$mailbox->setAccountId($accountId);
		$this->mailManager->expects($this->once())
			->method('getMessage')
			->with($this->userId, $id)
			->willReturn($message);
		$this->mailManager->expects($this->once())
			->method('getMailbox')
			->with($this->userId, $mailboxId)
			->willReturn($mailbox);
		$this->accountService->expects($this->once())
			->method('find')
			->with($this->userId, $accountId)
			->willReturn($this->account);
		$this->mailManager->expects($this->once())
			->method('getTagByLabel')
			->with($tag->getImapLabel(), $this->userId)
			->willReturn($tag);
		$this->mailManager->expects($this->once())
			->method('tagMessages')
			->with($this->account, $mailbox, $tag, true, $message);
		$this->auditLogger->expects($this->once())
			->method('delegatedMessageTagAssigned')
			->with($this->userId, $this->userId, $id, $tag->getImapLabel());

		$this->controller->setTag($id, $tag->getImapLabel());
	}

	public function testRemoveTagFailing(): void {
		$accountId = 17;
		$mailboxId = 987;
		$id = 1;
		$message = new \OCA\Mail\Db\Message();
		$message->setUid(444);
		$message->setMailboxId($mailboxId);
		$message->setMessageId('<jhfjkhdsjkfhdsjkhfjkdsh@test.com>');
		$mailbox = new \OCA\Mail\Db\Mailbox();
		$mailbox->setName('INBOX');
		$mailbox->setAccountId($accountId);
		$this->mailManager->expects($this->once())
			->method('getMessage')
			->with($this->userId, $id)
			->willReturn($message);
		$this->mailManager->expects($this->once())
			->method('getMailbox')
			->with($this->userId, $mailboxId)
			->willReturn($mailbox);
		$this->accountService->expects($this->once())
			->method('find')
			->with($this->userId, $accountId)
			->willThrowException(new DoesNotExistException(''));
		$this->mailManager->expects($this->never())
			->method('getTagByLabel');
		$this->mailManager->expects($this->never())
			->method('tagMessages');

		$this->controller->removeTag($id, Tag::LABEL_IMPORTANT);
	}

	public function testRemoveTagNotFound(): void {
		$accountId = 17;
		$mailboxId = 987;
		$id = 1;
		$imapLabel = '$label6';
		$message = new \OCA\Mail\Db\Message();
		$message->setUid(444);
		$message->setMailboxId($mailboxId);
		$message->setMessageId('<jhfjkhdsjkfhdsjkhfjkdsh@test.com>');
		$mailbox = new \OCA\Mail\Db\Mailbox();
		$mailbox->setName('INBOX');
		$mailbox->setAccountId($accountId);
		$this->mailManager->expects($this->once())
			->method('getMessage')
			->with($this->userId, $id)
			->willReturn($message);
		$this->mailManager->expects($this->once())
			->method('getMailbox')
			->with($this->userId, $mailboxId)
			->willReturn($mailbox);
		$this->accountService->expects($this->once())
			->method('find')
			->with($this->userId, $accountId)
			->willReturn($this->account);
		$this->mailManager->expects($this->once())
			->method('getTagByLabel')
			->with($imapLabel, $this->userId)
			->willThrowException(new ClientException('Computer says no'));
		$this->mailManager->expects($this->never())
			->method('tagMessages');

		$this->controller->removeTag($id, $imapLabel);
	}

	public function testRemoveTag(): void {
		$accountId = 17;
		$mailboxId = 987;
		$id = 1;
		$tag = new Tag();
		$tag->setImapLabel(Tag::LABEL_IMPORTANT);
		$message = new \OCA\Mail\Db\Message();
		$message->setUid(444);
		$message->setMailboxId($mailboxId);
		$message->setMessageId('<jhfjkhdsjkfhdsjkhfjkdsh@test.com>');
		$mailbox = new \OCA\Mail\Db\Mailbox();
		$mailbox->setName('INBOX');
		$mailbox->setAccountId($accountId);
		$this->mailManager->expects($this->once())
			->method('getMessage')
			->with($this->userId, $id)
			->willReturn($message);
		$this->mailManager->expects($this->once())
			->method('getMailbox')
			->with($this->userId, $mailboxId)
			->willReturn($mailbox);
		$this->accountService->expects($this->once())
			->method('find')
			->with($this->userId, $accountId)
			->willReturn($this->account);
		$this->mailManager->expects($this->once())
			->method('getTagByLabel')
			->with($tag->getImapLabel(), $this->userId)
			->willReturn($tag);
		$this->mailManager->expects($this->once())
			->method('tagMessages')
			->with($this->account, $mailbox, $tag, false, $message);
		$this->auditLogger->expects($this->once())
			->method('delegatedMessageTagUnassigned')
			->with($this->userId, $this->userId, $id, $tag->getImapLabel());

		$this->controller->removeTag($id, $tag->getImapLabel());
	}

	public function testSetFlagsFlagged(): void {
		$accountId = 17;
		$mailboxId = 987;
		$id = 123;
		$flags = [
			'flagged' => true
		];
		$message = new \OCA\Mail\Db\Message();
		$message->setUid(444);
		$message->setMailboxId($mailboxId);
		$mailbox = new \OCA\Mail\Db\Mailbox();
		$mailbox->setName('INBOX');
		$mailbox->setAccountId($accountId);
		$this->mailManager->expects($this->once())
			->method('getMessage')
			->with($this->userId, $id)
			->willReturn($message);
		$this->mailManager->expects($this->once())
			->method('getMailbox')
			->with($this->userId, $mailboxId)
			->willReturn($mailbox);
		$this->accountService->expects($this->once())
			->method('find')
			->with($this->userId, $accountId)
			->willReturn($this->account);
		$this->mailManager->expects($this->once())
			->method('flagMessages')
			->with($this->account, $mailbox, 'flagged', true, $message);
		$this->auditLogger->expects($this->once())
			->method('delegatedMessageFlagsUpdated')
			->with($this->userId, $this->userId, $id, ['flagged' => true]);

		$expected = new JSONResponse();
		$response = $this->controller->setFlags(
			$id,
			$flags
		);

		$this->assertEquals($expected, $response);
	}

	public function testDestroy(): void {
		$accountId = 17;
		$mailboxId = 987;
		$id = 123;
		$message = new \OCA\Mail\Db\Message();
		$message->setUid(444);
		$message->setMailboxId($mailboxId);
		$mailbox = new \OCA\Mail\Db\Mailbox();
		$mailbox->setName('INBOX');
		$mailbox->setAccountId($accountId);
		$this->mailManager->expects($this->once())
			->method('getMessage')
			->with($this->userId, $id)
			->willReturn($message);
		$this->mailManager->expects($this->once())
			->method('getMailbox')
			->with($this->userId, $mailboxId)
			->willReturn($mailbox);
		$this->accountService->expects($this->once())
			->method('find')
			->with($this->userId, $accountId)
			->willReturn($this->account);
		$this->mailManager->expects($this->once())
			->method('deleteMessage')
			->with($this->account, $mailbox, $message);
		$this->auditLogger->expects($this->once())
			->method('delegatedMessageDeleted')
			->with($this->userId, $this->userId, $id);

		$expected = new JSONResponse();
		$result = $this->controller->destroy($id);

		$this->assertEquals($expected, $result);
	}

	public function testDestroyWithAccountNotFound(): void {
		$accountId = 17;
		$mailboxId = 987;
		$id = 123;
		$message = new \OCA\Mail\Db\Message();
		$message->setUid(444);
		$message->setMailboxId($mailboxId);
		$mailbox = new \OCA\Mail\Db\Mailbox();
		$mailbox->setName('INBOX');
		$mailbox->setAccountId($accountId);
		$this->mailManager->expects($this->once())
			->method('getMessage')
			->with($this->userId, $id)
			->willReturn($message);
		$this->mailManager->expects($this->once())
			->method('getMailbox')
			->with($this->userId, $mailboxId)
			->willReturn($mailbox);
		$this->accountService->expects($this->once())
			->method('find')
			->with($this->userId, $accountId)
			->willThrowException(new DoesNotExistException(''));

		$expected = new JSONResponse([], Http::STATUS_FORBIDDEN);

		$this->assertEquals($expected, $this->controller->destroy($id));
	}

	public function testDestroyWithFolderOrMessageNotFound(): void {
		$accountId = 17;
		$mailboxId = 987;
		$id = 123;
		$message = new \OCA\Mail\Db\Message();
		$message->setUid(444);
		$message->setMailboxId($mailboxId);
		$mailbox = new \OCA\Mail\Db\Mailbox();
		$mailbox->setName('INBOX');
		$mailbox->setAccountId($accountId);
		$this->mailManager->expects($this->once())
			->method('getMessage')
			->with($this->userId, $id)
			->willReturn($message);
		$this->mailManager->expects($this->once())
			->method('getMailbox')
			->with($this->userId, $mailboxId)
			->willReturn($mailbox);
		$this->accountService->expects($this->once())
			->method('find')
			->with($this->userId, $accountId)
			->willReturn($this->account);
		$this->mailManager->expects($this->once())
			->method('deleteMessage')
			->with($this->account, $mailbox, $message)
			->willThrowException(new ServiceException());
		$this->expectException(ServiceException::class);

		$this->controller->destroy($id);
	}

	public function testGetThread(): void {
		$accountId = 17;
		$mailboxId = 987;
		$id = 123;
		$message = new \OCA\Mail\Db\Message();
		$message->setUid(444);
		$message->setMailboxId($mailboxId);
		$message->setThreadRootId('<marlon@slimehunter.com>');
		$mailbox = new \OCA\Mail\Db\Mailbox();
		$mailbox->setName('INBOX');
		$mailbox->setAccountId($accountId);

		$this->mailManager->expects($this->once())
			->method('getMessage')
			->with($this->userId, $id)
			->willReturn($message);
		$this->mailManager->expects($this->once())
			->method('getMailbox')
			->with($this->userId, $mailboxId)
			->willReturn($mailbox);
		$this->accountService->expects($this->once())
			->method('find')
			->with($this->userId, $accountId)
			->willReturn($this->account);
		$this->mailManager->expects($this->once())
			->method('getThread')
			->with($this->account, $message->getThreadRootId());

		$this->controller->getThread($id);
	}

	public function testGetThreadNoThreadRootId(): void {
		$accountId = 17;
		$mailboxId = 987;
		$id = 123;
		$message = new \OCA\Mail\Db\Message();
		$message->setUid(444);
		$message->setMailboxId($mailboxId);
		$mailbox = new \OCA\Mail\Db\Mailbox();
		$mailbox->setName('INBOX');
		$mailbox->setAccountId($accountId);

		$this->mailManager->expects($this->once())
			->method('getMessage')
			->with($this->userId, $id)
			->willReturn($message);
		$this->mailManager->expects($this->once())
			->method('getMailbox')
			->with($this->userId, $mailboxId)
			->willReturn($mailbox);
		$this->accountService->expects($this->once())
			->method('find')
			->with($this->userId, $accountId)
			->willReturn($this->account);
		$this->mailManager->expects($this->never())
			->method('getThread');

		$this->controller->getThread($id);
	}

	public function testGetThreadThreadRootIdEmptyString(): void {
		$accountId = 17;
		$mailboxId = 987;
		$id = 123;
		$message = new \OCA\Mail\Db\Message();
		$message->setUid(444);
		$message->setMailboxId($mailboxId);
		$message->setMessageId('<123@cde.com>');
		$message->setThreadRootId('');
		$mailbox = new \OCA\Mail\Db\Mailbox();
		$mailbox->setName('INBOX');
		$mailbox->setAccountId($accountId);

		$this->mailManager->expects($this->once())
			->method('getMessage')
			->with($this->userId, $id)
			->willReturn($message);
		$this->mailManager->expects($this->once())
			->method('getMailbox')
			->with($this->userId, $mailboxId)
			->willReturn($mailbox);
		$this->accountService->expects($this->once())
			->method('find')
			->with($this->userId, $accountId)
			->willReturn($this->account);
		$this->mailManager->expects($this->once())
			->method('getThread');

		$this->controller->getThread($id);
	}

	public function testExport(): void {
		$accountId = 17;
		$mailboxId = 13;
		$folderId = 'testfolder';
		$messageId = 4321;
		$this->account
			->method('getId')
			->willReturn($accountId);
		$mailbox = new \OCA\Mail\Db\Mailbox();
		$message = new \OCA\Mail\Db\Message();
		$message->setMailboxId($mailboxId);
		$message->setUid(123);
		$message->setSubject('core/master has new results');
		$mailbox->setAccountId($accountId);
		$mailbox->setName($folderId);
		$this->mailManager->expects($this->exactly(1))
			->method('getMessage')
			->with($this->userId, $messageId)
			->willReturn($message);
		$this->mailManager->expects($this->exactly(1))
			->method('getMailbox')
			->with($this->userId, $mailboxId)
			->willReturn($mailbox);
		$this->accountService->expects($this->exactly(1))
			->method('find')
			->with($this->userId, $accountId)
			->willReturn($this->account);
		$source = file_get_contents(__DIR__ . '/../../data/mail-message-123.txt');
		$this->mailManager->expects($this->exactly(1))
			->method('getSource')
			->with($this->account, $mailbox, $message)
			->willReturn($source);

		$expectedResponse = new AttachmentDownloadResponse(
			$source,
			'core/master has new results.eml',
			'message/rfc822'
		);
		$actualResponse = $this->controller->export($messageId);

		$this->assertEquals($expectedResponse, $actualResponse);
	}

	public function testSaveFile(): void {
		$accountId = 17;
		$mailboxId = 13;
		$folderId = 'testfolder';
		$messageId = 4321;
		$targetPath = 'Downloads';
		$this->account
			->method('getId')
			->willReturn($accountId);
		$mailbox = new \OCA\Mail\Db\Mailbox();
		$message = new \OCA\Mail\Db\Message();
		$message->setMailboxId($mailboxId);
		$message->setUid(123);
		$message->setSubject('core/master has new results');
		$mailbox->setAccountId($accountId);
		$mailbox->setName($folderId);
		$this->mailManager->expects($this->exactly(1))
			->method('getMessage')
			->with($this->userId, $messageId)
			->willReturn($message);
		$this->mailManager->expects($this->exactly(1))
			->method('getMailbox')
			->with($this->userId, $mailboxId)
			->willReturn($mailbox);
		$this->accountService->expects($this->exactly(1))
			->method('find')
			->with($this->userId, $accountId)
			->willReturn($this->account);
		$source = file_get_contents(__DIR__ . '/../../data/mail-message-123.txt');
		$this->mailManager->expects($this->exactly(1))
			->method('getSource')
			->with($this->account, $mailbox, $message)
			->willReturn($source);
		$folderNode = $this->createStub(Folder::class);
		$this->userFolder->expects($this->once())
			->method('get')
			->with('Downloads')
			->willReturn($folderNode);
		$this->userFolder->expects($this->exactly(2))
			->method('nodeExists')
			->withConsecutive(['Downloads'], ['Downloads/core_master has new results.eml'])
			->willReturnOnConsecutiveCalls(true, false);
		$file = $this->getMockBuilder('\OCP\Files\File')
			->disableOriginalConstructor()
			->getMock();
		$this->userFolder->expects($this->once())
			->method('newFile')
			->with('Downloads/core_master has new results.eml')
			->willReturn($file);

		$expectedResponse = new JSONResponse();
		$actualResponse = $this->controller->saveFile($messageId, $targetPath);

		$this->assertEquals($expectedResponse, $actualResponse);
	}

	public function testGetDkim(): void {
		$mailAccount = new MailAccount();
		$mailAccount->setId(100);
		$mailAccount->setUserId($this->userId);
		$account = new Account($mailAccount);

		$mailbox = new \OCA\Mail\Db\Mailbox();
		$mailbox->setId(4);
		$mailbox->setAccountId($account->getId());
		$mailbox->setName('FooBar');

		$message = new \OCA\Mail\Db\Message();
		$message->setId(4448);
		$message->setMailboxId($mailbox->getId());
		$message->setUid(123);
		$message->setSubject('core/master has new results');

		$this->mailManager->expects($this->exactly(1))
			->method('getMessage')
			->with($this->userId, $message->getId())
			->willReturn($message);
		$this->mailManager->expects($this->exactly(1))
			->method('getMailbox')
			->with($this->userId, $mailbox->getId())
			->willReturn($mailbox);
		$this->accountService->expects($this->exactly(1))
			->method('find')
			->with($this->userId, $account->getId())
			->willReturn($account);
		$this->dkimService->expects($this->exactly(1))
			->method('validate')
			->with($account, $mailbox, $message)
			->willReturn(true);

		$actualResponse = $this->controller->getDkim($message->getId());

		$this->assertInstanceOf(JSONResponse::class, $actualResponse);
		$this->assertEquals(['valid' => true], $actualResponse->getData());
	}

	public static function provideSenderTrust(): \Iterator {
		yield 'trusted' => [true];
		yield 'not trusted' => [false];
	}

	/** @dataProvider provideSenderTrust */
	public function testGetSenderTrust(bool $trusted): void {
		$message = new DbMessage();
		$this->mailManager->expects($this->once())
			->method('getMessage')
			->with($this->userId, 4321)
			->willReturn($message);
		$this->trustedSenderService->expects($this->once())
			->method('isSenderTrusted')
			->with($this->userId, $message)
			->willReturn($trusted);

		$response = $this->controller->getSenderTrust(4321);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['trusted' => $trusted], $response->getData());
		$this->assertStringContainsString('no-store', (string)$response->getHeaders()['Cache-Control']);
	}

	public function testGetSenderTrustOfDelegatedMessage(): void {
		$this->delegationService = $this->createMock(DelegationService::class);
		$this->delegationService->method('resolveMessageUserId')
			->with(4321, $this->userId)
			->willReturn('owner');
		$message = new DbMessage();
		$this->mailManager->expects($this->once())
			->method('getMessage')
			->with('owner', 4321)
			->willReturn($message);
		$this->trustedSenderService->expects($this->once())
			->method('isSenderTrusted')
			->with($this->userId, $message)
			->willReturn(true);

		$response = $this->createController($this->userId)->getSenderTrust(4321);

		$this->assertSame(['trusted' => true], $response->getData());
	}

	public function testGetSenderTrustOfUnknownMessage(): void {
		$this->mailManager->expects($this->once())
			->method('getMessage')
			->with($this->userId, 4321)
			->willThrowException(new DoesNotExistException(''));
		$this->trustedSenderService->expects($this->never())
			->method('isSenderTrusted');

		$response = $this->controller->getSenderTrust(4321);

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
	}

	public function testGetSenderTrustNoUser(): void {
		$this->mailManager->expects($this->never())
			->method('getMessage');

		$response = $this->createController(null)->getSenderTrust(4321);

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
	}

	public static function provideCacheBusterData(): \Iterator {
		yield [null, false];
		yield ['', false];
		yield ['abcdef123', true];
	}

	/** @dataProvider provideCacheBusterData */
	public function testIndexCacheBuster(?string $cacheBuster, bool $expectCaching): void {
		$mailbox = new Mailbox();
		$mailbox->setAccountId(100);
		$this->mailManager->expects(self::once())
			->method('getMailbox')
			->with($this->userId, 100)
			->willReturn($mailbox);
		$mailAccount = new MailAccount();
		$account = new Account($mailAccount);
		$this->accountService->expects(self::once())
			->method('find')
			->with($this->userId, 100)
			->willReturn($account);

		$this->userPreferences->expects(self::once())
			->method('getPreference')
			->with($this->userId, 'sort-order', 'newest')
			->willReturnArgument(2);

		$messages = [
			new DbMessage(),
			new DbMessage(),
		];
		$this->mailSearch->expects(self::once())
			->method('findMessages')
			->with(
				$account,
				$mailbox,
				'DESC',
				null,
				null,
				20,
				$this->userId,
				'threaded',
			)->willReturn($messages);

		$actualResponse = $this->controller->index(100, null, null, 20, null, $cacheBuster);

		$cacheForHeader = $actualResponse->getHeaders()['Cache-Control'] ?? null;
		$this->assertNotNull($cacheForHeader);
		if ($expectCaching) {
			$this->assertEquals('private, max-age=604800, immutable', $cacheForHeader);
		} else {
			$this->assertEquals('no-cache, no-store, must-revalidate', $cacheForHeader);
		}
	}

	public static function provideLimitData(): \Iterator {
		yield '20' => [20, 20];
		yield '500' => [500, 100];
		yield 'null' => [null, 1];
	}

	/** @dataProvider provideLimitData */
	public function testRestrictLimit(?int $limit, int $expectedLimit): void {
		$mailbox = new Mailbox();
		$mailbox->setAccountId(100);
		$this->mailManager->expects(self::once())
			->method('getMailbox')
			->with($this->userId, 100)
			->willReturn($mailbox);
		$mailAccount = new MailAccount();
		$account = new Account($mailAccount);
		$this->accountService->expects(self::once())
			->method('find')
			->with($this->userId, 100)
			->willReturn($account);
		$this->userPreferences->expects(self::once())
			->method('getPreference')
			->with($this->userId, 'sort-order', 'newest')
			->willReturnArgument(2);
		$this->mailSearch->expects(self::once())
			->method('findMessages')
			->with(
				$account,
				$mailbox,
				'DESC',
				null,
				null,
				$expectedLimit,
				$this->userId,
				'threaded',
			)->willReturn([]);

		$this->controller->index(100, null, null, $limit);
	}

	public function testSmartReplyNoUser(): void {
		$controller = $this->createController(null);

		$actualResponse = $controller->smartReply(100);
		$expectedResponse = new JSONResponse([], Http::STATUS_UNAUTHORIZED);
		$this->assertEquals($expectedResponse, $actualResponse);
	}

	public function testSmartReplyNoMessage(): void {
		$this->mailManager->expects($this->once())
			->method('getMessage')
			->with($this->userId, 100)
			->willThrowException(new DoesNotExistException(''));

		$actualResponse = $this->controller->smartReply(100);
		$expectedResponse = new JSONResponse([], Http::STATUS_FORBIDDEN);
		$this->assertEquals($expectedResponse, $actualResponse);
	}

	public function testSmartReplyNoMailbox(): void {
		$message = new \OCA\Mail\Db\Message();
		$message->setId(100);
		$message->setMailboxId(1);

		$this->mailManager->expects($this->once())
			->method('getMessage')
			->with($this->userId, 100)
			->willReturn($message);

		$this->mailManager->expects($this->once())
			->method('getMailbox')
			->with($this->userId, $message->getMailboxId())
			->willThrowException(new DoesNotExistException(''));

		$actualResponse = $this->controller->smartReply(100);
		$expectedResponse = new JSONResponse([], Http::STATUS_FORBIDDEN);
		$this->assertEquals($expectedResponse, $actualResponse);
	}

	public function testSmartReplyNoAccount(): void {
		$message = new \OCA\Mail\Db\Message();
		$message->setId(100);
		$message->setMailboxId(1);
		$mailbox = new Mailbox();
		$mailbox->setId(1);
		$mailbox->setAccountId(1);

		$this->mailManager->expects($this->once())
			->method('getMessage')
			->with($this->userId, 100)
			->willReturn($message);

		$this->mailManager->expects($this->once())
			->method('getMailbox')
			->with($this->userId, $message->getMailboxId())
			->willReturn($mailbox);

		$this->accountService->expects($this->once())
			->method('find')
			->with($this->userId, $mailbox->getAccountId())
			->willThrowException(new DoesNotExistException(''));

		$actualResponse = $this->controller->smartReply(100);
		$expectedResponse = new JSONResponse([], Http::STATUS_FORBIDDEN);
		$this->assertEquals($expectedResponse, $actualResponse);
	}

	public function testSmartReplyServiceException(): void {
		$message = new \OCA\Mail\Db\Message();
		$message->setId(100);
		$message->setMailboxId(1);
		$mailbox = new Mailbox();
		$mailbox->setId(1);
		$mailbox->setAccountId(1);

		$this->mailManager->expects($this->once())
			->method('getMessage')
			->with($this->userId, 100)
			->willReturn($message);

		$this->mailManager->expects($this->once())
			->method('getMailbox')
			->with($this->userId, $message->getMailboxId())
			->willReturn($mailbox);

		$this->accountService->expects($this->once())
			->method('find')
			->with($this->userId, $mailbox->getAccountId())
			->willReturn(new Account(new MailAccount()));

		$this->aiIntegrationsService->expects($this->once())
			->method('getSmartReply')
			->with($this->anything(), $this->anything(), $this->anything(), $this->userId)
			->willThrowException(new ServiceException('AI service error'));

		$this->logger->expects($this->once())
			->method('error');

		$actualResponse = $this->controller->smartReply(100);
		$expectedResponse = new JSONResponse([], Http::STATUS_NO_CONTENT);
		$this->assertEquals($expectedResponse, $actualResponse);
	}

	public function testSmartReplySuccessful(): void {
		$message = new \OCA\Mail\Db\Message();
		$message->setId(100);
		$message->setMailboxId(1);
		$mailbox = new Mailbox();
		$mailbox->setId(1);
		$mailbox->setAccountId(1);

		$this->mailManager->expects($this->once())
			->method('getMessage')
			->with($this->userId, 100)
			->willReturn($message);

		$this->mailManager->expects($this->once())
			->method('getMailbox')
			->with($this->userId, $message->getMailboxId())
			->willReturn($mailbox);

		$this->accountService->expects($this->once())
			->method('find')
			->with($this->userId, $mailbox->getAccountId())
			->willReturn(new Account(new MailAccount()));

		$replies = ['reply1' => 'OK thanks', 'reply2' => 'Sounds good'];
		$this->aiIntegrationsService->expects($this->once())
			->method('getSmartReply')
			->with($this->anything(), $this->anything(), $this->anything(), $this->userId)
			->willReturn($replies);

		$actualResponse = $this->controller->smartReply(100);
		$expectedResponse = new JSONResponse(array_values($replies));
		$this->assertEquals($expectedResponse, $actualResponse);
	}

	public function testSmartReplyEmptyReplies(): void {
		$message = new \OCA\Mail\Db\Message();
		$message->setId(100);
		$message->setMailboxId(1);
		$mailbox = new Mailbox();
		$mailbox->setId(1);
		$mailbox->setAccountId(1);

		$this->mailManager->expects($this->once())
			->method('getMessage')
			->with($this->userId, 100)
			->willReturn($message);

		$this->mailManager->expects($this->once())
			->method('getMailbox')
			->with($this->userId, $message->getMailboxId())
			->willReturn($mailbox);

		$this->accountService->expects($this->once())
			->method('find')
			->with($this->userId, $mailbox->getAccountId())
			->willReturn(new Account(new MailAccount()));

		$this->aiIntegrationsService->expects($this->once())
			->method('getSmartReply')
			->with($this->anything(), $this->anything(), $this->anything(), $this->userId)
			->willReturn([]);

		$actualResponse = $this->controller->smartReply(100);
		$expectedResponse = new JSONResponse([]);
		$this->assertEquals($expectedResponse, $actualResponse);
	}

	public function testSmartReplyWithCachedInvalidJson(): void {
		// This test verifies that when getSmartReply() encounters corrupted cache
		// (which would cause json_decode to fail), it throws ServiceException
		// and the controller properly handles it by returning NO_CONTENT.
		// This prevents the TypeError: array_values(): Argument #1 ($array) must be of type array, null given

		$message = new \OCA\Mail\Db\Message();
		$message->setId(100);
		$message->setMailboxId(1);
		$mailbox = new Mailbox();
		$mailbox->setId(1);
		$mailbox->setAccountId(1);

		$this->mailManager->expects($this->once())
			->method('getMessage')
			->with($this->userId, 100)
			->willReturn($message);

		$this->mailManager->expects($this->once())
			->method('getMailbox')
			->with($this->userId, $message->getMailboxId())
			->willReturn($mailbox);

		$this->accountService->expects($this->once())
			->method('find')
			->with($this->userId, $mailbox->getAccountId())
			->willReturn(new Account(new MailAccount()));

		// Simulate the AI service throwing ServiceException due to corrupted cache
		$this->aiIntegrationsService->expects($this->once())
			->method('getSmartReply')
			->with($this->anything(), $this->anything(), $this->anything(), $this->userId)
			->willThrowException(new ServiceException('Failed to decode smart replies JSON output'));

		$this->logger->expects($this->once())
			->method('error');

		$actualResponse = $this->controller->smartReply(100);
		$expectedResponse = new JSONResponse([], Http::STATUS_NO_CONTENT);
		$this->assertEquals($expectedResponse, $actualResponse);
	}

	public function testMove(): void {
		$this->mockMoveDestination();
		$this->mailManager->expects($this->once())
			->method('moveMessage');
		$this->auditLogger->expects($this->once())
			->method('delegatedMessageMoved')
			->with($this->userId, $this->userId, 300, 40);

		$response = $this->controller->move(300, 40);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
	}

	public function testSnooze(): void {
		$this->mockMoveDestination();
		$this->snoozeService->expects($this->once())
			->method('snoozeMessage');
		$this->auditLogger->expects($this->once())
			->method('delegatedMessageSnoozed')
			->with($this->userId, $this->userId, 300, 1234567890);

		$response = $this->controller->snooze(300, 1234567890, 40);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
	}

	public function testUnSnooze(): void {
		$this->mockMoveDestination();
		$this->snoozeService->expects($this->once())
			->method('unSnoozeMessage');
		$this->auditLogger->expects($this->once())
			->method('delegatedMessageUnsnoozed')
			->with($this->userId, $this->userId, 300);

		$response = $this->controller->unSnooze(300);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
	}

	public function testMoveDestinationMailboxNotDelegated(): void {
		$this->mockMoveDestination();
		$this->delegationService->expects($this->once())
			->method('assertMailboxAccess')
			->with(40, $this->userId)
			->willThrowException(new DelegationForbiddenException('no access'));
		$this->mailManager->expects($this->never())
			->method('moveMessage');

		$this->expectException(DelegationForbiddenException::class);

		$this->controller->move(300, 40);
	}

	public function testSnoozeDestinationMailboxNotDelegated(): void {
		$this->mockMoveDestination();
		$this->delegationService->expects($this->once())
			->method('assertMailboxAccess')
			->with(40, $this->userId)
			->willThrowException(new DelegationForbiddenException('no access'));
		$this->snoozeService->expects($this->never())
			->method('snoozeMessage');

		$this->expectException(DelegationForbiddenException::class);

		$this->controller->snooze(300, 1234567890, 40);
	}

	private function mockMoveDestination(): void {
		$mailAccount = new MailAccount();
		$mailAccount->setId(1);
		$this->accountService->method('find')
			->willReturn(new Account($mailAccount));
		$srcMailbox = new Mailbox();
		$srcMailbox->setId(20);
		$srcMailbox->setAccountId(1);
		$dstMailbox = new Mailbox();
		$dstMailbox->setId(40);
		$dstMailbox->setAccountId(2);
		$this->mailManager->method('getMailbox')
			->willReturnMap([
				[$this->userId, 20, $srcMailbox],
				[$this->userId, 40, $dstMailbox],
			]);
		$message = new DbMessage();
		$message->setId(300);
		$message->setMailboxId(20);
		$this->mailManager->method('getMessage')
			->willReturn($message);
	}
}
