<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2017 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Mail\Tests\Unit\Service\Attachment;

use ChristophWurst\Nextcloud\Testing\TestCase;
use OC\Files\Node\File;
use OC\Memcache\ArrayCache;
use OCA\Mail\Account;
use OCA\Mail\Attachment;
use OCA\Mail\Db\LocalAttachment;
use OCA\Mail\Db\LocalAttachmentMapper;
use OCA\Mail\Db\LocalMessage;
use OCA\Mail\Db\Mailbox;
use OCA\Mail\Db\Message;
use OCA\Mail\Exception\ServiceException;
use OCA\Mail\Exception\SmimeDecryptException;
use OCA\Mail\Exception\UploadException;
use OCA\Mail\Model\IMAPMessage;
use OCA\Mail\Service\AccountService;
use OCA\Mail\Service\Attachment\AttachmentService;
use OCA\Mail\Service\Attachment\AttachmentStorage;
use OCA\Mail\Service\Attachment\UploadedFile;
use OCA\Mail\Service\MailManager;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\Folder;
use OCP\Files\IMimeTypeDetector;
use OCP\Files\NotPermittedException;
use OCP\Files\Storage\ISharedStorage;
use OCP\ICache;
use OCP\ICacheFactory;
use OCP\IURLGenerator;
use OCP\Share\IAttributes;
use OCP\Share\IShare;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;

final class AttachmentServiceTest extends TestCase {
	private LocalAttachmentMapper&MockObject $mapper;
	private AttachmentStorage&MockObject $storage;
	private MailManager&MockObject $mailManager;
	private Folder&MockObject $userFolder;
	private ICache&MockObject $cache;
	private ICacheFactory&MockObject $cacheFactory;
	private IURLGenerator&MockObject $urlGenerator;
	private IMimeTypeDetector&MockObject $mimeTypeDetector;
	private LoggerInterface&MockObject $logger;
	private ITimeFactory&MockObject $timeFactory;
	private AccountService&MockObject $accountService;
	private AttachmentService $service;

	protected function setUp(): void {
		parent::setUp();

		$this->mapper = $this->createMock(LocalAttachmentMapper::class);
		$this->storage = $this->createMock(AttachmentStorage::class);
		$this->mailManager = $this->createMock(MailManager::class);
		$this->userFolder = $this->createMock(Folder::class);
		$this->cache = $this->createMock(ICache::class);
		$this->cacheFactory = $this->createMock(ICacheFactory::class);
		$this->cacheFactory->method('createDistributed')->willReturn($this->cache);
		$this->urlGenerator = $this->createMock(IURLGenerator::class);
		$this->mimeTypeDetector = $this->createMock(IMimeTypeDetector::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->timeFactory = $this->createMock(ITimeFactory::class);
		$this->timeFactory->method('getTime')->willReturn(123456);
		$this->accountService = $this->createMock(AccountService::class);

		$this->service = new AttachmentService(
			$this->userFolder,
			$this->mapper,
			$this->storage,
			$this->mailManager,
			$this->cacheFactory,
			$this->urlGenerator,
			$this->mimeTypeDetector,
			$this->logger,
			$this->timeFactory,
			$this->accountService,
		);
	}

	public function testAddFileWithUploadException(): void {
		$userId = 'jan';
		$uploadedFile = $this->createMock(UploadedFile::class);
		$uploadedFile->expects($this->once())
			->method('getFileName')
			->willReturn('cat.jpg');
		$attachment = LocalAttachment::fromParams([
			'userId' => $userId,
			'fileName' => 'cat.jpg',
			'createdAt' => 123456,
			'disposition' => LocalAttachment::DISPOSITION_ATTACHMENT,
		]);
		$persistedAttachment = LocalAttachment::fromParams([
			'id' => 123,
			'userId' => $userId,
			'fileName' => 'cat.jpg',
		]);

		$this->mapper->expects($this->once())
			->method('insert')
			->with($attachment)
			->willReturn($persistedAttachment);
		$this->storage->expects($this->once())
			->method('save')
			->with($userId, 123, $uploadedFile)
			->willThrowException(new UploadException());
		$this->mapper->expects($this->once())
			->method('delete')
			->with($persistedAttachment);
		$this->expectException(UploadException::class);

		$this->service->addFile($userId, $uploadedFile);
	}

	public function testAddFile(): void {
		$userId = 'jan';
		$uploadedFile = $this->createMock(UploadedFile::class);
		$uploadedFile->expects($this->once())
			->method('getFileName')
			->willReturn('cat.jpg');
		$attachment = LocalAttachment::fromParams([
			'userId' => $userId,
			'fileName' => 'cat.jpg',
			'createdAt' => 123456,
			'disposition' => LocalAttachment::DISPOSITION_ATTACHMENT,
		]);
		$persistedAttachment = LocalAttachment::fromParams([
			'id' => 123,
			'userId' => $userId,
			'fileName' => 'cat.jpg',
			'disposition' => LocalAttachment::DISPOSITION_ATTACHMENT,
		]);

		$this->mapper->expects($this->once())
			->method('insert')
			->with($attachment)
			->willReturn($persistedAttachment);
		$this->storage->expects($this->once())
			->method('save')
			->with($userId, 123, $uploadedFile);

		$this->service->addFile($userId, $uploadedFile);
	}

	public function testAddFileFromStringWithUploadException(): void {
		$userId = 'jan';
		$attachment = LocalAttachment::fromParams([
			'userId' => $userId,
			'fileName' => 'cat.jpg',
			'mimeType' => 'image/jpg',
			'contentId' => null,
			'disposition' => null,
			'createdAt' => 123456,
		]);
		$persistedAttachment = LocalAttachment::fromParams([
			'id' => 123,
			'userId' => $userId,
			'mimeType' => 'image/jpg',
			'fileName' => 'cat.jpg',
		]);

		$this->mapper->expects($this->once())
			->method('insert')
			->with($attachment)
			->willReturn($persistedAttachment);
		$this->storage->expects($this->once())
			->method('saveContent')
			->with($userId, 123, 'Lorem ipsum dolor sit amet')
			->willThrowException(new NotPermittedException());
		$this->mapper->expects($this->once())
			->method('delete')
			->with($persistedAttachment);
		$this->expectException(UploadException::class);

		$this->service->addFileFromString($userId, 'cat.jpg', 'image/jpg', 'Lorem ipsum dolor sit amet', null, null);
	}

	public function testAddFileFromString(): void {
		$userId = 'jan';
		$attachment = LocalAttachment::fromParams([
			'userId' => $userId,
			'fileName' => 'cat.jpg',
			'mimeType' => 'image/jpg',
			'createdAt' => 123456,
		]);
		$persistedAttachment = LocalAttachment::fromParams([
			'id' => 123,
			'userId' => $userId,
			'fileName' => 'cat.jpg',
			'mimeType' => 'image/jpg',
		]);

		$this->mapper->expects($this->once())
			->method('insert')
			->with($attachment)
			->willReturn($persistedAttachment);
		$this->storage->expects($this->once())
			->method('saveContent')
			->with($userId, 123, 'Lorem ipsum dolor sit amet');

		$this->service->addFileFromString(
			$userId,
			'cat.jpg',
			'image/jpg',
			'Lorem ipsum dolor sit amet',
			null,
			null,
		);
	}

	public function testDeleteAttachment(): void {
		$userId = 'linus';

		$this->mapper->expects(self::once())
			->method('find')
			->with($userId, '1')
			->willReturn(new LocalAttachment());
		$this->storage->expects(self::once())
			->method('delete')
			->with($userId, 1);

		$this->service->deleteAttachment($userId, 1);
	}

	public function testDeleteAttachmentNotFound(): void {
		$userId = 'linus';

		$this->mapper->expects(self::once())
			->method('find')
			->with($userId, '1')
			->willThrowException(new DoesNotExistException(''));
		$this->storage->expects(self::once())
			->method('delete')
			->with($userId, 1);

		$this->service->deleteAttachment($userId, 1);
	}

	public function testDeleteLocalMessageAttachment() : void {
		$userId = 'linus';
		$attachment = new LocalAttachment();
		$attachment->setId(22);
		$attachments = [$attachment];

		$this->mapper->expects(self::once())
			->method('findByLocalMessageId')
			->with($userId, '10')
			->willReturn($attachments);
		$this->mapper->expects(self::once())
			->method('deleteForLocalMessage')
			->with($userId, '10');
		$this->storage->expects(self::once())
			->method('delete')
			->with($userId, $attachment->getId());

		$this->service->deleteLocalMessageAttachments($userId, 10);
	}

	public function testSaveLocalMessageAttachment(): void {
		$userId = 'linus';
		$attachmentIds = [1,2,3];
		$messageId = 100;

		$this->mapper->expects(self::once())
			->method('saveLocalMessageAttachments')
			->with($userId, $messageId, $attachmentIds);
		$this->mapper->expects(self::once())
			->method('findByLocalMessageId')
			->with($userId, $messageId)
			->willReturn([$this->createMock(LocalAttachment::class)]);

		$this->service->saveLocalMessageAttachments($userId, $messageId, $attachmentIds);
	}

	public function testSaveLocalMessageAttachmentNoAttachmentIds(): void {
		$userId = 'linus';
		$attachmentIds = [];
		$messageId = 100;

		$this->mapper->expects(self::never())
			->method('saveLocalMessageAttachments');
		$this->mapper->expects(self::never())
			->method('findByLocalMessageId');

		$this->service->saveLocalMessageAttachments($userId, $messageId, $attachmentIds);
	}

	public function testhandleLocalMessageAttachment(): void {
		$account = $this->createStub(Account::class);
		$attachments = [
			[
				'type' => 'local',
				'id' => 1
			]
		];
		$result = $this->service->handleAttachments($account, $attachments);
		$this->assertEquals([1], $result);
	}

	public function testHandleAttachmentsForwardedMessageAttachment(): void {
		$userId = 'linus';
		$attachment = LocalAttachment::fromParams([
			'userId' => $userId,
			'fileName' => 'cat.jpg',
			'mimeType' => 'text/plain',
			'createdAt' => 123456,
			'disposition' => 'attachment'
		]);
		$persistedAttachment = LocalAttachment::fromParams([
			'id' => 123,
			'userId' => $userId,
			'fileName' => 'cat.jpg',
			'mimeType' => 'text/plain',
		]);
		$account = $this->createConfiguredMock(Account::class, [
			'getUserId' => $userId
		]);
		$message = new Message();
		$message->setUid(123);
		$message->setMailboxId(1);
		$mailbox = new Mailbox();
		$mailbox->setName('INBOX');
		$mailbox->setAccountId(2);
		$sourceAccount = $this->createConfiguredMock(Account::class, [
			'getUserId' => $userId,
		]);
		$attachments = [
			'type' => 'message',
			'id' => 123,
			'fileName' => 'cat.jpg',
			'mimeType' => 'text/plain',
		];

		$this->mailManager->expects(self::once())
			->method('getMessage')
			->with($account->getUserId(), 123)
			->willReturn($message);
		$this->mailManager->expects(self::once())
			->method('getMailbox')
			->with($account->getUserId())
			->willReturn($mailbox);
		$this->accountService->expects(self::once())
			->method('find')
			->with($userId, 2)
			->willReturn($sourceAccount);
		$this->mailManager->expects(self::once())
			->method('getSource')
			->with(self::identicalTo($sourceAccount), $mailbox, $message, true)
			->willReturn('Lorem ipsum dolor sit amet');
		$this->mapper->expects($this->once())
			->method('insert')
			->with($attachment)
			->willReturn($persistedAttachment);
		$this->storage->expects($this->once())
			->method('saveContent')
			->with($userId, 123, 'Lorem ipsum dolor sit amet');
		$this->service->handleAttachments($account, [$attachments]);
	}

	public function testHandleAttachmentsForwardedAttachment(): void {
		$userId = 'linus';
		$attachment = LocalAttachment::fromParams([
			'userId' => $userId,
			'fileName' => 'cat.jpg',
			'mimeType' => 'text/plain',
			'contentId' => null,
			'disposition' => 'attachment',
			'createdAt' => 123456,
		]);
		$persistedAttachment = LocalAttachment::fromParams([
			'id' => 123,
			'userId' => $userId,
			'fileName' => 'cat.jpg',
			'mimeType' => 'text/plain',
		]);
		$account = $this->createConfiguredMock(Account::class, [
			'getUserId' => $userId
		]);

		$mailbox = new Mailbox();
		$mailbox->setId(9);
		$mailbox->setName('INBOX');
		$mailbox->setAccountId(2);
		$sourceAccount = $this->createConfiguredMock(Account::class, [
			'getUserId' => $userId,
		]);
		$attachments = [
			'type' => 'message-attachment',
			'mailboxId' => $mailbox->getId(),
			'uid' => 999,
			'id' => '2',
			'fileName' => 'cat.jpg',
			'mimeType' => 'text/plain',
		];
		$imapAttachment = new \OCA\Mail\Attachment(
			'2',
			'cat.jpg',
			'text/plain',
			'Lorem ipsum dolor sit amet',
			strlen('Lorem ipsum dolor sit amet'),
			null,
			'attachment',
		);
		$message = new Message();
		$message->setUid(999);

		$this->mailManager->expects(self::once())
			->method('getMailbox')
			->with($account->getUserId(), $mailbox->getId())
			->willReturn($mailbox);
		$this->mailManager->expects(self::once())
			->method('getMessageIdForUid')
			->with($mailbox, 999)
			->willReturn(50);
		$this->mailManager->expects(self::once())
			->method('getMessage')
			->with($userId, 50)
			->willReturn($message);
		$this->accountService->expects(self::once())
			->method('find')
			->with($userId, 2)
			->willReturn($sourceAccount);
		$this->mailManager->expects(self::once())
			->method('getMailAttachment')
			->with(self::identicalTo($sourceAccount), $mailbox, $message, '2')
			->willReturn($imapAttachment);
		$this->mapper->expects($this->once())
			->method('insert')
			->with($attachment)
			->willReturn($persistedAttachment);
		$this->storage->expects($this->once())
			->method('saveContent')
			->with($userId, 123, 'Lorem ipsum dolor sit amet');

		$this->service->handleAttachments($account, [$attachments]);
	}

	public function forwardedAttachmentTypeProvider(): \Iterator {
		yield 'calendar with method' => ['text/calendar', ['method' => 'request', 'charset' => 'utf-8'], 'text/calendar; method=REQUEST'];
		yield 'unknown method' => ['text/calendar', ['method' => 'FOO'], 'text/calendar'];
		yield 'injected method' => ['text/calendar', ['method' => "REQUEST\r\nBcc: x@example.com"], 'text/calendar'];
		yield 'calendar without method' => ['text/calendar', [], 'text/calendar'];
		yield 'other type with method' => ['application/pdf', ['method' => 'REQUEST'], 'application/pdf'];
	}

	/**
	 * @dataProvider forwardedAttachmentTypeProvider
	 */
	public function testHandleAttachmentsForwardedAttachmentType(string $type, array $typeParameters, string $expectedType): void {
		$account = $this->createConfiguredMock(Account::class, ['getUserId' => 'linus']);
		$mailbox = new Mailbox();
		$mailbox->setId(9);
		$mailbox->setAccountId(2);
		$message = new Message();
		$message->setUid(999);
		$this->mailManager->method('getMailbox')->willReturn($mailbox);
		$this->mailManager->method('getMessageIdForUid')->willReturn(50);
		$this->mailManager->method('getMessage')->willReturn($message);
		$this->mailManager->method('getMailAttachment')
			->willReturn(new Attachment('2', 'invite.ics', $type, 'BEGIN:VCALENDAR', 15, null, null, $typeParameters));
		$this->mapper->expects(self::once())
			->method('insert')
			->with(self::callback(static fn (LocalAttachment $attachment): bool => $attachment->getMimeType() === $expectedType))
			->willReturn(LocalAttachment::fromParams(['id' => 123, 'userId' => 'linus']));

		$this->service->handleAttachments($account, [[
			'type' => 'message-attachment',
			'mailboxId' => 9,
			'uid' => 999,
			'id' => '2',
		]]);
	}

	public function testHandleAttachmentsForwardedInlineAttachmentPreservesContentId(): void {
		$userId = 'linus';
		$attachment = LocalAttachment::fromParams([
			'userId' => $userId,
			'fileName' => 'logo.png',
			'mimeType' => 'image/png',
			'contentId' => 'img001@example.com',
			'disposition' => 'inline',
			'createdAt' => 123456,
		]);
		$persistedAttachment = LocalAttachment::fromParams([
			'id' => 456,
			'userId' => $userId,
			'fileName' => 'logo.png',
			'mimeType' => 'image/png',
		]);
		$account = $this->createConfiguredMock(Account::class, [
			'getUserId' => $userId
		]);

		$mailbox = new Mailbox();
		$mailbox->setId(9);
		$mailbox->setName('INBOX');
		$mailbox->setAccountId(2);
		$sourceAccount = $this->createConfiguredMock(Account::class, [
			'getUserId' => $userId,
		]);
		$attachments = [
			'type' => 'message-attachment-inline',
			'mailboxId' => $mailbox->getId(),
			'uid' => 999,
			'id' => '3',
			'fileName' => 'logo.png',
			'mimeType' => 'image/png',
		];
		$imapAttachment = new \OCA\Mail\Attachment(
			'3',
			'logo.png',
			'image/png',
			'fake png content',
			strlen('fake png content'),
			'img001@example.com',
			'inline',
		);
		$message = new Message();
		$message->setUid(999);

		$this->mailManager->expects(self::once())
			->method('getMailbox')
			->with($account->getUserId(), $mailbox->getId())
			->willReturn($mailbox);
		$this->mailManager->expects(self::once())
			->method('getMessageIdForUid')
			->with($mailbox, 999)
			->willReturn(51);
		$this->mailManager->expects(self::once())
			->method('getMessage')
			->with($userId, 51)
			->willReturn($message);
		$this->accountService->expects(self::once())
			->method('find')
			->with($userId, 2)
			->willReturn($sourceAccount);
		$this->mailManager->expects(self::once())
			->method('getMailAttachment')
			->with(self::identicalTo($sourceAccount), $mailbox, $message, '3')
			->willReturn($imapAttachment);
		$this->mapper->expects($this->once())
			->method('insert')
			->with($attachment)
			->willReturn($persistedAttachment);
		$this->storage->expects($this->once())
			->method('saveContent')
			->with($userId, 456, 'fake png content');

		$this->service->handleAttachments($account, [$attachments]);
	}

	public function testHandleAttachmentsForwardedMessageReusesSameAccount(): void {
		$account = $this->createConfiguredMock(Account::class, [
			'getId' => 1,
			'getUserId' => 'linus',
		]);
		$mailbox = new Mailbox();
		$mailbox->setAccountId(1);
		$message = new Message();
		$message->setMailboxId(9);
		$this->mailManager->method('getMessage')->willReturn($message);
		$this->mailManager->method('getMailbox')->willReturn($mailbox);
		$this->mapper->method('insert')
			->willReturn(LocalAttachment::fromParams(['id' => 123, 'userId' => 'linus']));
		$this->accountService->expects(self::never())
			->method('find');
		$this->mailManager->expects(self::once())
			->method('getSource')
			->with(self::identicalTo($account), $mailbox, $message, true)
			->willReturn('Lorem ipsum dolor sit amet');

		$this->service->handleAttachments($account, [[
			'type' => 'message',
			'id' => 50,
			'fileName' => 'cat.eml',
		]]);
	}

	public function testHandleAttachmentsForwardedAttachmentReusesSameAccount(): void {
		$account = $this->createConfiguredMock(Account::class, [
			'getId' => 1,
			'getUserId' => 'linus',
		]);
		$mailbox = new Mailbox();
		$mailbox->setId(9);
		$mailbox->setAccountId(1);
		$message = new Message();
		$this->mailManager->method('getMailbox')->willReturn($mailbox);
		$this->mailManager->method('getMessageIdForUid')->willReturn(50);
		$this->mailManager->method('getMessage')->willReturn($message);
		$this->mapper->method('insert')
			->willReturn(LocalAttachment::fromParams(['id' => 123, 'userId' => 'linus']));
		$this->accountService->expects(self::never())
			->method('find');
		$this->mailManager->expects(self::once())
			->method('getMailAttachment')
			->with(self::identicalTo($account), $mailbox, $message, '2')
			->willReturn(new Attachment('2', 'cat.jpg', 'image/jpeg', 'content', 7, null, 'attachment'));

		$this->service->handleAttachments($account, [[
			'type' => 'message-attachment',
			'mailboxId' => 9,
			'uid' => 999,
			'id' => '2',
		]]);
	}

	public function testHandleAttachmentsCloudAttachmentNoDownloadPermission(): void {
		$userId = 'linus';
		$storage = $this->createMock(ISharedStorage::class);
		$storage->expects(self::once())
			->method('instanceOfStorage')
			->with(ISharedStorage::class)
			->willReturn(true);
		$share = $this->createMock(IShare::class);
		$attributes = $this->createMock(IAttributes::class);
		$attributes->expects(self::once())
			->method('getAttribute')
			->with('permissions', 'download')
			->willReturn(false);
		$share->expects(self::once())
			->method('getAttributes')
			->willReturn($attributes);
		$storage->expects(self::once())
			->method('getShare')
			->willReturn($share);

		$file = $this->createConfiguredMock(File::class, [
			'getName' => 'cat.jpg',
			'getMimeType' => 'text/plain',
			'getContent' => 'Lorem ipsum dolor sit amet',
			'getStorage' => $storage
		]);
		$account = $this->createConfiguredMock(Account::class, [
			'getUserId' => $userId
		]);
		$attachments = [
			'type' => 'cloud',
			'messageId' => 999,
			'fileName' => 'cat.jpg',
			'mimeType' => 'text/plain',
		];
		$this->userFolder->expects(self::once())
			->method('nodeExists')
			->with('cat.jpg')
			->willReturn(true);
		$this->userFolder->expects(self::once())
			->method('get')
			->with('cat.jpg')
			->willReturn($file);

		$result = $this->service->handleAttachments($account, [$attachments]);
		$this->assertEquals([], $result);

	}

	public function testHandleAttachmentsCloudAttachment(): void {
		$userId = 'linus';
		$file = $this->createConfiguredMock(File::class, [
			'getName' => 'cat.jpg',
			'getMimeType' => 'text/plain',
			'getContent' => 'Lorem ipsum dolor sit amet',
			'getStorage' => $this->createMock(ISharedStorage::class)
		]);
		$account = $this->createConfiguredMock(Account::class, [
			'getUserId' => $userId
		]);
		$attachment = LocalAttachment::fromParams([
			'userId' => $userId,
			'fileName' => 'cat.jpg',
			'mimeType' => 'text/plain',
			'createdAt' => 123456,
			'disposition' => 'attachment'
		]);
		$persistedAttachment = LocalAttachment::fromParams([
			'id' => 123,
			'userId' => $userId,
			'fileName' => 'cat.jpg',
			'mimeType' => 'text/plain',
		]);
		$attachments = [
			'type' => 'cloud',
			'messageId' => 999,
			'fileName' => 'cat.jpg',
			'mimeType' => 'text/plain',
		];

		$this->userFolder->expects(self::once())
			->method('nodeExists')
			->with('cat.jpg')
			->willReturn(true);
		$this->userFolder->expects(self::once())
			->method('get')
			->with('cat.jpg')
			->willReturn($file);
		$this->mapper->expects($this->once())
			->method('insert')
			->with($attachment)
			->willReturn($persistedAttachment);
		$this->storage->expects($this->once())
			->method('saveContent')
			->with($userId, 123, 'Lorem ipsum dolor sit amet');

		$this->service->handleAttachments($account, [$attachments]);
	}

	public function testUpdateLocalMessageAttachments(): void {
		$userId = 'linus';
		$message = new LocalMessage();
		$message->setId(100);
		$a1 = new LocalAttachment();
		$a1->setId(4);
		$a2 = new LocalAttachment();
		$a2->setId(5);
		$attachmentIds = [4,5];
		$this->mapper->expects(self::once())
			->method('saveLocalMessageAttachments')
			->with($userId, $message->getId(), $attachmentIds);
		$this->mapper->expects(self::once())
			->method('findByLocalMessageId')
			->with($userId, $message->getId())
			->willReturn([$a1, $a2]);
		$this->service->updateLocalMessageAttachments($userId, $message, $attachmentIds);
	}

	public function testUpdateLocalMessageAttachmentsNoAttachments(): void {
		$userId = 'linus';
		$message = new LocalMessage();
		$message->setId(100);
		$attachmentIds = [];
		$attachment = LocalAttachment::fromParams([
			'id' => 5678,
			'userId' => $userId,
			'fileName' => 'cat.jpg',
			'mimeType' => 'text/plain',
		]);
		$this->mapper->expects(self::once())
			->method('findByLocalMessageId')
			->with($userId, $message->getId())
			->willReturn([$attachment]);
		$this->mapper->expects(self::once())
			->method('deleteForLocalMessage')
			->with($userId, $message->getId());
		$this->storage->expects(self::once())
			->method('delete')
			->with($userId, 5678);
		$this->service->updateLocalMessageAttachments($userId, $message, $attachmentIds);
	}

	public function testGetAttachmentNamesCacheHit(): void {
		// Arrange
		$account = $this->createConfiguredMock(Account::class, ['getUserId' => 'user1', 'getId' => 1]);
		$mailbox = new Mailbox();
		$mailbox->setId(2);
		$message = new Message();
		$message->setUid(3);
		$cached = [['id' => '1.2', 'fileName' => 'file.pdf', 'mime' => 'application/pdf', 'downloadUrl' => 'http://example.test/dl', 'mimeUrl' => 'http://example.test/mime']];
		$this->cache->expects(self::once())->method('get')->willReturn($cached);
		$this->mailManager->expects(self::never())->method('getImapMessage');

		// Act
		$result = $this->service->getAttachmentNames($account, $mailbox, $message);

		// Assert
		$this->assertSame($cached, $result);
	}

	public function testGetAttachmentNamesEarlyExitNoAttachments(): void {
		// Arrange
		$account = $this->createConfiguredMock(Account::class, ['getUserId' => 'user1', 'getId' => 1]);
		$mailbox = new Mailbox();
		$mailbox->setId(2);
		$message = new Message();
		$message->setUid(3);
		$message->setStructureAnalyzed(true);
		$message->setFlagAttachments(false);
		$this->cache->expects(self::never())->method('get');
		$this->mailManager->expects(self::never())->method('getImapMessage');

		// Act
		$result = $this->service->getAttachmentNames($account, $mailbox, $message);

		// Assert
		$this->assertSame([], $result);
	}

	public function testGetAttachmentNamesCacheHitEmptyArray(): void {
		// Arrange
		$account = $this->createConfiguredMock(Account::class, ['getUserId' => 'user1', 'getId' => 1]);
		$mailbox = new Mailbox();
		$mailbox->setId(2);
		$message = new Message();
		$message->setUid(3);
		$this->cache->expects(self::once())->method('get')->willReturn([]);
		$this->mailManager->expects(self::never())->method('getImapMessage');

		// Act
		$result = $this->service->getAttachmentNames($account, $mailbox, $message);

		// Assert
		$this->assertSame([], $result);
	}

	public function testGetAttachmentNamesCacheMissWithAttachments(): void {
		// Arrange
		$account = $this->createConfiguredMock(Account::class, ['getUserId' => 'user1', 'getId' => 1]);
		$mailbox = new Mailbox();
		$mailbox->setId(2);
		$message = new Message();
		$message->setUid(3);
		$message->setId(99);
		$imapMessage = $this->createMock(IMAPMessage::class);
		$this->cache->expects(self::once())->method('get')->willReturn(null);
		$this->mailManager->expects(self::once())
			->method('getImapMessage')
			->with($account, $mailbox, $message, true)
			->willReturn($imapMessage);
		$imapMessage->expects(self::once())
			->method('getAttachments')
			->willReturn([['id' => '1.2', 'fileName' => 'file.pdf', 'mime' => 'application/pdf']]);
		$this->urlGenerator->method('linkToRouteAbsolute')->willReturn('http://example.test/dl');
		$this->mimeTypeDetector->method('mimeTypeIcon')->willReturn('http://example.test/mime');
		$this->cache->expects(self::once())->method('set');

		// Act
		$result = $this->service->getAttachmentNames($account, $mailbox, $message);

		// Assert
		$this->assertCount(1, $result);
		$this->assertSame('1.2', $result[0]['id']);
		$this->assertSame('file.pdf', $result[0]['fileName']);
	}

	public function testGetAttachmentNamesCacheMissNoAttachments(): void {
		// Arrange
		$account = $this->createConfiguredMock(Account::class, ['getUserId' => 'user1', 'getId' => 1]);
		$mailbox = new Mailbox();
		$mailbox->setId(2);
		$message = new Message();
		$message->setUid(3);
		$imapMessage = $this->createMock(IMAPMessage::class);
		$this->cache->expects(self::once())->method('get')->willReturn(null);
		$this->mailManager->expects(self::once())->method('getImapMessage')->willReturn($imapMessage);
		$imapMessage->expects(self::once())->method('getAttachments')->willReturn([]);
		$this->cache->expects(self::once())->method('set')->with(self::anything(), []);

		// Act
		$result = $this->service->getAttachmentNames($account, $mailbox, $message);

		// Assert
		$this->assertSame([], $result);
	}

	public function testGetAttachmentNamesSmimeDecryptException(): void {
		// Arrange
		$account = $this->createConfiguredMock(Account::class, ['getUserId' => 'user1', 'getId' => 1]);
		$mailbox = new Mailbox();
		$mailbox->setId(2);
		$message = new Message();
		$message->setUid(3);
		$this->cache->expects(self::once())->method('get')->willReturn(null);
		$this->mailManager->expects(self::once())
			->method('getImapMessage')
			->willThrowException(new SmimeDecryptException());
		$this->logger->expects(self::once())->method('debug');
		$this->cache->expects(self::once())->method('set')->with(self::anything(), []);

		// Act
		$result = $this->service->getAttachmentNames($account, $mailbox, $message);

		// Assert
		$this->assertSame([], $result);
	}

	public function testGetAttachmentNamesServiceException(): void {
		// Arrange
		$account = $this->createConfiguredMock(Account::class, ['getUserId' => 'user1', 'getId' => 1]);
		$mailbox = new Mailbox();
		$mailbox->setId(2);
		$message = new Message();
		$message->setUid(3);
		$this->cache->expects(self::once())->method('get')->willReturn(null);
		$this->mailManager->expects(self::once())
			->method('getImapMessage')
			->willThrowException(new ServiceException());
		$this->logger->expects(self::once())->method('warning');
		$this->cache->expects(self::once())->method('set')->with(self::anything(), []);

		// Act
		$result = $this->service->getAttachmentNames($account, $mailbox, $message);

		// Assert
		$this->assertSame([], $result);
	}

	public function testGetAttachmentNamesCacheIsScopedByOrigin(): void {
		$account = $this->createConfiguredMock(Account::class, ['getUserId' => 'user1', 'getId' => 1]);
		$mailbox = new Mailbox();
		$mailbox->setId(2);
		$message = new Message();
		$message->setUid(3);
		$message->setId(99);

		$imapMessage = $this->createStub(IMAPMessage::class);
		$imapMessage->method('getAttachments')
			->willReturn([['id' => '1.2', 'fileName' => 'file.pdf', 'mime' => 'application/pdf']]);

		// Origin A populates the cache; origin B must miss and build URLs for origin B;
		// a subsequent call for origin A must hit the cache.
		$this->mailManager->expects(self::exactly(2))
			->method('getImapMessage')
			->with($account, $mailbox, $message, true)
			->willReturn($imapMessage);

		$cache = new ArrayCache();
		$cacheFactory = $this->createStub(ICacheFactory::class);
		$cacheFactory->method('createDistributed')->willReturn($cache);
		$this->mimeTypeDetector->method('mimeTypeIcon')->willReturn('/core/img/filetypes/application-pdf.svg');

		$createServiceForOrigin = function (string $origin) use ($cacheFactory): AttachmentService {
			$urlGenerator = $this->createStub(IURLGenerator::class);
			$urlGenerator->method('getAbsoluteURL')
				->with('/')
				->willReturn($origin . '/');
			$urlGenerator->method('linkToRouteAbsolute')
				->willReturn($origin . '/apps/mail/api/messages/99/attachment/1.2');
			return new AttachmentService(
				$this->userFolder,
				$this->mapper,
				$this->storage,
				$this->mailManager,
				$cacheFactory,
				$urlGenerator,
				$this->mimeTypeDetector,
				$this->logger,
				$this->timeFactory,
			);
		};

		$serviceA = $createServiceForOrigin('https://cloud-a.example.test');
		$serviceB = $createServiceForOrigin('https://cloud-b.example.test');

		$firstA = $serviceA->getAttachmentNames($account, $mailbox, $message);
		$firstB = $serviceB->getAttachmentNames($account, $mailbox, $message);
		$secondA = $serviceA->getAttachmentNames($account, $mailbox, $message);

		$this->assertSame('https://cloud-a.example.test/apps/mail/api/messages/99/attachment/1.2', $firstA[0]['downloadUrl']);
		$this->assertSame('https://cloud-b.example.test/apps/mail/api/messages/99/attachment/1.2', $firstB[0]['downloadUrl']);
		$this->assertSame($firstA, $secondA);
	}

	public function testUpdateLocalMessageAttachmentsDiffAttachments(): void {
		$userId = 'linus';
		$message = new LocalMessage();
		$message->setId(100);
		$newAttachmentIds = [3, 4];
		$a1 = LocalAttachment::fromParams([
			'id' => 2,
			'userId' => $userId,
			'fileName' => 'cat.jpg',
			'mimeType' => 'text/plain',
		]);
		$a2 = LocalAttachment::fromParams([
			'id' => 3,
			'userId' => $userId,
			'fileName' => 'dog.jpg',
			'mimeType' => 'text/plain',
		]);
		$message->setAttachments([$a1, $a2]);

		$this->mapper->expects(self::once())
			->method('saveLocalMessageAttachments')
			->with($userId, $message->getId(), [ 1 => 4]);
		$this->mapper->expects(self::once())
			->method('findByIds')
			->with($userId, [2])
			->willReturn([$a1]);
		$this->mapper->expects(self::once())
			->method('delete')
			->with($a1);
		$this->storage->expects(self::once())
			->method('delete')
			->with($userId, 2);
		$this->service->updateLocalMessageAttachments($userId, $message, $newAttachmentIds);
	}
}
