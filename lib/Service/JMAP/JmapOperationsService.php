<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Service\JMAP;

use DateTimeImmutable;
use Generator;
use JmapClient\Client;
use JmapClient\Enums\Mail\MailMdnType;
use JmapClient\Exceptions\MethodException;
use JmapClient\Requests\Mail\MailboxGet;
use JmapClient\Requests\Mail\MailboxQuery;
use JmapClient\Requests\Mail\MailboxSet;
use JmapClient\Requests\Mail\MailChanges;
use JmapClient\Requests\Mail\MailGet;
use JmapClient\Requests\Mail\MailIdentityGet;
use JmapClient\Requests\Mail\MailMdnSend;
use JmapClient\Requests\Mail\MailParameters as MailParametersRequest;
use JmapClient\Requests\Mail\MailQuery;
use JmapClient\Requests\Mail\MailQueryChanges;
use JmapClient\Requests\Mail\MailSet;
use JmapClient\Requests\Mail\MailSubmissionSet;
use JmapClient\Requests\Mail\MailVacationGet;
use JmapClient\Requests\Mail\MailVacationSet;
use JmapClient\Requests\Quota\QuotaGet;
use JmapClient\Requests\RequestDate;
use JmapClient\Requests\Sieve\ScriptGet;
use JmapClient\Requests\Sieve\ScriptSet;
use JmapClient\Responses\Mail\MailboxParameters as MailboxParametersResponse;
use JmapClient\Responses\Mail\MailParameters as MailParametersResponse;
use JmapClient\Responses\Mail\MailPart as MailPartResponse;
use JmapClient\Responses\Mail\MailVacationParameters as MailVacationParametersResponse;
use JmapClient\Responses\Quota\QuotaParameters as QuotaParametersResponse;
use JmapClient\Responses\ResponseBundle;
use JmapClient\Responses\ResponseException;
use JmapClient\Responses\Sieve\ScriptParameters as ScriptParametersResponse;
use JmapClient\Traversal\Traverser;
use OCA\Mail\Account;
use OCA\Mail\Attachment;
use OCA\Mail\Db\Mailbox;
use OCA\Mail\Db\Message;
use OCA\Mail\Exception\ServiceException;
use OCA\Mail\JMAP\Exception\JmapException;
use OCA\Mail\JMAP\Exception\JmapUnknownMethod;
use OCA\Mail\JMAP\JmapMailboxAdapter;
use OCA\Mail\JMAP\JmapMessageAdapter;
use OCA\Mail\Protocol\ProtocolFactory;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * @psalm-type JmapCollectionListFilter = array{
 *     attribute: 'in'|'name'|'role'|'hasRoles'|'subscribed',
 *     value: mixed,
 * }
 * @psalm-type JmapCollectionListSort = array{
 *     attribute: 'name'|'order',
 *     direction: bool,
 * }
 *
 * @psalm-type JmapEntityListFilter = array{
 *     attribute: '*'|'in'|'inOmit'|'from'|'to'|'cc'|'bcc'|'subject'|'body'|'attachmentPresent'|'tagPresent'|'tagAbsent'|'before'|'after'|'min'|'max',
 *     value: mixed,
 * }
 * @psalm-type JmapEntityListGranularity = 'basic'|'default'
 * @psalm-type JmapEntityListRange = array{
 *     anchor: 'absolute',
 *     position: int,
 *     tally: int,
 * }|array{
 *     anchor: 'relative',
 *     id: string,
 *     position: int,
 *     tally: int,
 * }
 * @psalm-type JmapEntityListSort = array{
 *     attribute: 'from'|'to'|'subject'|'received'|'sent'|'size'|'tag',
 *     direction: bool,
 *     value?: string,
 * }
 */
class JmapOperationsService {
	/** RFC 8620 section 2 suggests servers accept at least 500 objects per /set call */
	private const DEFAULT_MAX_OBJECTS_IN_SET = 500;

	/** RFC 8621 section 8, an account has exactly one vacation response */
	private const VACATION_IDENTIFIER = 'singleton';

	protected Client $dataStore;
	protected ?string $dataAccount = null;
	private bool $scriptSupported = false;
	private bool $vacationSupported = false;

	protected array $entityPropertiesBasic = [
		'id', 'blobId', 'threadId', 'mailboxIds', 'messageId', 'size',
	];

	protected array $entityPropertiesDefault = [
		'id', 'blobId', 'threadId', 'mailboxIds', 'messageId', 'size',
		'receivedAt', 'inReplyTo', 'references', 'sender', 'from', 'keywords',
		'to', 'cc', 'bcc', 'replyTo', 'subject', 'sentAt', 'hasAttachment',
		'attachments', 'preview', 'bodyStructure', 'bodyValues',
		'header:Disposition-Notification-To:asText',
		'header:DKIM-Signature:asText',
		'header:List-Unsubscribe:asURLs',
		'header:List-Unsubscribe-Post:asText',
		'header:X-AI-Generated:asText',
		'header:X-NC-Governance-Resource:asText',
		'header:X-NC-Governance-Draft:asText',
	];

	protected array $entityBodyPropertiesDefault = [
		'partId', 'blobId', 'size', 'name', 'type', 'charset',
		'disposition', 'cid', 'language', 'location',
		'header:Content-Type:asRaw',
	];

	public function __construct(
		private readonly ProtocolFactory $protocolFactory,
		private readonly JmapMailboxAdapter $jmapMailboxAdapter,
		private readonly JmapMessageAdapter $jmapMessageAdapter,
		private readonly LoggerInterface $logger,
	) {
	}

	/**
	 * Establish connection to remote storage for given account
	 *
	 * @return bool true if connection was successful, false otherwise
	 * @throws ServiceException
	 */
	public function connect(Account $account): bool {
		$this->dataStore = $this->protocolFactory->jmapClient($account);
		try {
			if (!$this->dataStore->sessionStatus()) {
				$this->dataStore->connect();
			}
		} catch (Throwable $e) {
			throw new ServiceException('Could not connect to JMAP server: ' . $e->getMessage(), 0, $e);
		}
		$sessionAccount = $this->dataStore->sessionAccountDefault('mail');
		if ($sessionAccount === null) {
			throw new ServiceException('JMAP session does not provide a default mail account', 1);
		}
		$this->dataAccount = $sessionAccount->id();
		$this->scriptSupported = $this->dataStore->sessionCapable('sieve');
		$this->vacationSupported = $this->dataStore->sessionCapable('vacationresponse');

		return true;
	}

	/**
	 * Returns the connected data account identifier or fails if not connected.
	 */
	private function account(): string {
		if ($this->dataAccount === null) {
			throw new ServiceException('JMAP data store is not connected', 1);
		}
		return $this->dataAccount;
	}

	/**
	 * Maximum number of objects the server accepts in a single /set call
	 */
	private function sessionSetLimit(): int {
		$limit = $this->dataStore->sessionData()?->coreCapability()?->maxObjectsInSet();
		if ($limit === null || $limit < 1) {
			return self::DEFAULT_MAX_OBJECTS_IN_SET;
		}
		return $limit;
	}

	/**
	 * Transmits one or more JMAP commands and returns the response bundle.
	 *
	 * @throws ServiceException
	 */
	private function transceive(array $commands): ResponseBundle {
		try {
			return $this->dataStore->perform($commands);
		} catch (Throwable $e) {
			throw new ServiceException('JMAP request failed: ' . $e->getMessage(), 0, $e);
		}
	}

	private function traverser(): Traverser {
		return new Traverser($this->dataStore);
	}

	/**
	 * Iterates traversal pages, converting traversal failures as transceive() does
	 *
	 * @template T
	 * @param Generator<int, T> $pages
	 * @return Generator<int, T>
	 *
	 * @throws ServiceException
	 */
	private function traversalPages(Generator $pages): Generator {
		try {
			foreach ($pages as $page) {
				yield $page;
			}
		} catch (Throwable $e) {
			throw $this->traversalException($e);
		}
	}

	private function traversalException(Throwable $e): ServiceException {
		if ($e instanceof MethodException && $e->getType() === ResponseException::UNKNOWN_METHOD) {
			return new JmapUnknownMethod($e->getResponse()->description(), 1, $e);
		}
		return new ServiceException('JMAP request failed: ' . $e->getMessage(), 0, $e);
	}

	/**
	 * Downloads a blob from remote storage into $data.
	 *
	 * @throws ServiceException
	 */
	private function download(string $account, string $identifier, &$data, string $type = 'application/octet-stream', string $name = 'file.bin'): void {
		try {
			$this->dataStore->download($account, $identifier, $data, $type, $name);
		} catch (Throwable $e) {
			throw new ServiceException('JMAP download failed: ' . $e->getMessage(), 0, $e);
		}
	}

	/**
	 * List of collections in remote storage
	 *
	 * @param string|null $location optional location constraint (e.g. parent collection id)
	 * @param list<JmapCollectionListFilter> $filter optional filter conditions
	 * @param list<JmapCollectionListSort> $sort optional sort conditions
	 *
	 * @return Mailbox[]
	 */
	public function collectionList(?string $location = null, array $filter = [], array $sort = []): array {
		// construct request
		$r0 = new MailboxQuery($this->account());
		// define location
		if (!empty($location)) {
			$r0->filter()->in($location);
		}
		// define filter
		foreach ($filter as $condition) {
			$value = $condition['value'];
			match($condition['attribute']) {
				'in' => $r0->filter()->in($value),
				'name' => $r0->filter()->name($value),
				'role' => $r0->filter()->role($value),
				'hasRoles' => $r0->filter()->hasRoles($value),
				'subscribed' => $r0->filter()->isSubscribed($value),
				default => null
			};
		}
		// define order
		foreach ($sort as $condition) {
			$ascending = $condition['direction'];
			match($condition['attribute']) {
				'name' => $r0->sort()->name($ascending),
				'order' => $r0->sort()->order($ascending),
				default => null
			};
		}
		// construct request
		$r1 = new MailboxGet($this->account());
		$r1->targetFromRequest($r0, '/ids');
		// transceive
		$bundle = $this->transceive([$r0, $r1]);
		// extract response
		$response = $bundle->response(1);
		// check for command error
		if ($response instanceof ResponseException) {
			if ($response->type() === 'unknownMethod') {
				throw new JmapUnknownMethod($response->description(), 1);
			} else {
				throw new ServiceException($response->type() . ': ' . $response->description(), 1);
			}
		}
		// convert collection objects
		$list = [];
		foreach ($response->objects() as $so) {
			if (!$so instanceof MailboxParametersResponse) {
				continue;
			}
			$list[] = $this->jmapMailboxAdapter->convertToMailbox($so);
		}
		// return collection of collections
		return $list;
	}

	/**
	 * Check existence of collections in remote storage
	 *
	 * @param string ...$identifiers remote identifiers
	 *
	 * @return array<string, bool> map of remote identifiers to existence status
	 */
	public function collectionExtant(string ...$identifiers): array {
		$extant = [];
		// construct request
		$r0 = new MailboxGet($this->account());
		$r0->target(...$identifiers);
		$r0->property('id');
		// transceive
		$bundle = $this->transceive([$r0]);
		// extract response
		$response = $bundle->first();
		// check for command error
		if ($response instanceof ResponseException) {
			if ($response->type() === 'unknownMethod') {
				throw new JmapUnknownMethod($response->description(), 1);
			} else {
				throw new ServiceException($response->type() . ': ' . $response->description(), 1);
			}
		}
		// construct map of extant collection identifiers
		foreach ($response->objects() as $so) {
			if (!$so instanceof MailboxParametersResponse) {
				continue;
			}
			$id = $so->id();
			if ($id === null) {
				continue;
			}
			$extant[$id] = true;
		}
		return $extant;
	}

	/**
	 * Retrieve details for a specific collection in remote storage
	 *
	 * @param string $identifier remote identifier
	 *
	 * @return Mailbox|null collection object if retrieval was successful, null otherwise
	 */
	public function collectionFetch(string $identifier): ?Mailbox {
		// construct request
		$r0 = new MailboxGet($this->account());
		$r0->target($identifier);
		// transceive
		$bundle = $this->transceive([$r0]);
		// extract response
		$response = $bundle->first();
		// check for command error
		if ($response instanceof ResponseException) {
			if ($response->type() === 'unknownMethod') {
				throw new JmapUnknownMethod($response->description(), 1);
			} else {
				throw new ServiceException($response->type() . ': ' . $response->description(), 1);
			}
		}
		// convert collection objects
		$collection = $response->object(0);
		if ($collection instanceof MailboxParametersResponse) {
			return $this->jmapMailboxAdapter->convertToMailbox($collection);
		}
		return null;
	}

	/**
	 * Create collection in remote storage
	 *
	 * @param Mailbox|null $location optional parent collection
	 * @param Mailbox $mailbox collection to create
	 *
	 * @return Mailbox|null created collection or null if creation failed
	 */
	public function collectionCreate(?Mailbox $location, Mailbox $mailbox): ?Mailbox {
		// convert entity
		$to = $this->jmapMailboxAdapter->convertFromMailbox($mailbox);
		// define location
		if (!empty($location)) {
			$to->in($location->getRemoteId());
		}
		$id = uniqid();
		// construct request
		$r0 = new MailboxSet($this->account());
		$r0->create($id, $to);
		// transceive
		$bundle = $this->transceive([$r0]);
		// extract response
		$response = $bundle->first();
		// check for command error
		if ($response instanceof ResponseException) {
			if ($response->type() === 'unknownMethod') {
				throw new JmapUnknownMethod($response->description(), 1);
			} else {
				throw new ServiceException($response->type() . ': ' . $response->description(), 1);
			}
		}
		// check for success
		$result = $response->createSuccess($id);
		if ($result !== null) {
			$mailbox->setRemoteId($result['id']);
			$mailbox->setNameHash(md5($result['id']));
			return $mailbox;
		}
		// check for failure
		$result = $response->createFailure($id);
		if ($result !== null) {
			$type = $result['type'] ?? 'unknownError';
			$description = $result['description'] ?? 'An unknown error occurred during collection creation.';
			throw new ServiceException("$type: $description", 1);
		}
		// return null if creation failed without failure reason
		return null;
	}

	/**
	 * Modify collection in remote storage
	 *
	 * @param string $identifier remote identifier
	 * @param Mailbox $mailbox collection with modifications to apply
	 *
	 * @return Mailbox|null modified collection or null if modification failed
	 */
	public function collectionModify(string $identifier, Mailbox $mailbox, array $patch = []): ?Mailbox {
		// convert entity, optionally limited to the patched properties
		$to = $this->jmapMailboxAdapter->convertFromMailbox($mailbox, $patch);
		// construct request
		$r0 = new MailboxSet($this->account());
		$r0->update($identifier, $to);
		// transceive
		$bundle = $this->transceive([$r0]);
		// extract response
		$response = $bundle->first();
		// check for command error
		if ($response instanceof ResponseException) {
			if ($response->type() === 'unknownMethod') {
				throw new JmapUnknownMethod($response->description(), 1);
			} else {
				throw new ServiceException($response->type() . ': ' . $response->description(), 1);
			}
		}
		// check for success
		$result = $response->updateSuccess($identifier);
		if ($result !== null) {
			return $mailbox;
		}
		// check for failure
		$result = $response->updateFailure($identifier);
		if ($result !== null) {
			$type = $result['type'] ?? 'unknownError';
			$description = $result['description'] ?? 'An unknown error occurred during collection modification.';
			throw new ServiceException("$type: $description", 1);
		}
		// return null if modification failed without failure reason
		return null;
	}

	/**
	 * Delete collection in remote storage
	 *
	 * @param string $identifier remote identifier
	 * @param bool $force whether to force deletion even if collection is not empty
	 *
	 * @return string|null deleted collection identifier or null if deletion failed
	 */
	public function collectionDestroy(string $identifier, bool $force = false): ?string {
		// construct request
		$r0 = new MailboxSet($this->account());
		$r0->delete($identifier);
		if ($force) {
			$r0->destroyContents(true);
		}
		// transceive
		$bundle = $this->transceive([$r0]);
		// extract response
		$response = $bundle->first();
		// check for command error
		if ($response instanceof ResponseException) {
			if ($response->type() === 'unknownMethod') {
				throw new JmapUnknownMethod($response->description(), 1);
			} else {
				throw new ServiceException($response->type() . ': ' . $response->description(), 1);
			}
		}
		// check for success
		$result = $response->deleteSuccess($identifier);
		if ($result !== null) {
			return (string)$result['id'];
		}
		// check for failure
		$result = $response->deleteFailure($identifier);
		if ($result !== null) {
			$type = $result['type'] ?? 'unknownError';
			$description = $result['description'] ?? 'An unknown error occurred during collection deletion.';
			throw new ServiceException("$type: $description", 1);
		}
		// return null if deletion failed without failure reason
		return null;
	}

	/**
	 * Retrieve entities from remote storage
	 *
	 * @param string|null $location optional location constraint
	 * @param list<JmapEntityListFilter> $filter optional filter conditions
	 * @param list<JmapEntityListSort> $sort optional sort conditions
	 * @param JmapEntityListRange|null $range optional range conditions
	 * @param JmapEntityListGranularity|null $granularity optional granularity level; 'basic' returns entityPropertiesBasic, 'default' returns entityPropertiesDefault with full body
	 *
	 * @return array{state:string, list:array<string, Message>}
	 */
	public function entityList(?string $location = null, array $filter = [], array $sort = [], ?array $range = null, ?string $granularity = null): array {
		// construct first request
		$r0 = $this->entityQuery($location, $filter, $sort);
		// define range
		if ($range !== null) {
			$anchor = $range['anchor'] ?? null;
			$position = $range['position'] ?? null;
			$tally = $range['tally'] ?? null;
			if ($anchor === 'absolute' && $position !== null && $tally !== null) {
				$r0->limitAbsolute((int)$position, (int)$tally);
			}
			$id = $range['id'] ?? null;
			if ($anchor === 'relative' && $id !== null && $position !== null && $tally !== null) {
				$r0->limitRelative((string)$id, (int)$tally, (int)$position);
			}
		}
		// construct second request
		$r1 = new MailGet($this->account());
		$r1->targetFromRequest($r0, '/ids');
		// select properties to return
		if ($granularity === 'basic') {
			$r1->property(...$this->entityPropertiesBasic);
		} else {
			$r1->property(...$this->entityPropertiesDefault);
			$r1->bodyProperty(...$this->entityBodyPropertiesDefault);
			$r1->bodyAll(true);
		}
		// transceive
		$bundle = $this->transceive([$r0, $r1]);
		// extract response
		$response = $bundle->response(1);
		// convert json objects to message objects
		$state = $response->state();
		$list = $response->objects();
		foreach ($list as $id => $entry) {
			if (!$entry instanceof MailParametersResponse) {
				continue;
			}
			$list[$id] = $this->jmapMessageAdapter->convertToDatabaseMessage($entry);
		}
		// return message collection
		return ['list' => $list, 'state' => $state];
	}

	/**
	 * Retrieve the identifiers of every matching entity from remote storage, across as many pages as the server requires
	 *
	 * @param string|null $location optional location constraint
	 * @param list<JmapEntityListFilter> $filter optional filter conditions
	 * @param list<JmapEntityListSort> $sort optional sort conditions
	 *
	 * @return array{state:string, list:list<string>} query state and remote identifiers
	 *
	 * @throws ServiceException
	 */
	public function entityIdentifiers(?string $location = null, array $filter = [], array $sort = []): array {
		$query = $this->entityQuery($location, $filter, $sort);
		try {
			$result = $this->traverser()->query($query);
		} catch (Throwable $e) {
			throw $this->traversalException($e);
		}
		$list = [];
		foreach ($this->traversalPages($result->pages()) as $page) {
			foreach ($page as $id) {
				$list[] = $id;
			}
		}
		return ['state' => $result->queryState(), 'list' => $list];
	}

	/**
	 * @param list<JmapEntityListFilter> $filter
	 * @param list<JmapEntityListSort> $sort
	 */
	private function entityQuery(?string $location, array $filter, array $sort): MailQuery {
		$query = new MailQuery($this->account());
		// define location
		if (!empty($location)) {
			$query->filter()->in($location);
		}
		// define filter
		foreach ($filter as $condition) {
			$value = $condition['value'];
			match($condition['attribute']) {
				'*' => $query->filter()->text($value),
				'in' => $query->filter()->in($value),
				'inOmit' => $query->filter()->inOmit($value),
				'from' => $query->filter()->from($value),
				'to' => $query->filter()->to($value),
				'cc' => $query->filter()->cc($value),
				'bcc' => $query->filter()->bcc($value),
				'subject' => $query->filter()->subject($value),
				'body' => $query->filter()->body($value),
				'attachmentPresent' => $query->filter()->hasAttachment($value),
				'tagPresent' => $query->filter()->keywordPresent($value),
				'tagAbsent' => $query->filter()->keywordAbsent($value),
				'before' => $query->filter()->receivedBefore($value),
				'after' => $query->filter()->receivedAfter($value),
				'min' => $query->filter()->sizeMin((int)$value),
				'max' => $query->filter()->sizeMax((int)$value),
				default => null
			};
		}
		// define order
		foreach ($sort as $condition) {
			$direction = $condition['direction'];
			match($condition['attribute']) {
				'from' => $query->sort()->from($direction),
				'to' => $query->sort()->to($direction),
				'subject' => $query->sort()->subject($direction),
				'received' => $query->sort()->received($direction),
				'sent' => $query->sort()->sent($direction),
				'size' => $query->sort()->size($direction),
				'tag' => isset($condition['value']) ? $query->sort()->keyword($condition['value'], $direction) : null,
				default => null
			};
		}
		return $query;
	}

	/**
	 * Check existence of entities in remote storage
	 *
	 * @param string ...$identifiers remote identifiers
	 *
	 * @return array<string, bool> array of remote identifiers and their existence status
	 */
	public function entityExtant(string ...$identifiers): array {
		$extant = [];
		// construct request
		$r0 = new MailGet($this->account());
		$r0->target(...$identifiers);
		$r0->property('id');
		// transmit request and receive response
		$bundle = $this->transceive([$r0]);
		// extract response
		$response = $bundle->first();
		// construct map of extant collection identifiers
		foreach ($response->objects() as $so) {
			if (!$so instanceof MailParametersResponse) {
				continue;
			}
			$id = $so->id();
			if ($id === null) {
				continue;
			}
			$extant[$id] = true;
		}
		return $extant;
	}

	/**
	 * Delta for entities in remote storage
	 *
	 * @param string|null $location optional remote location constraint (e.g. remote collection identifier)
	 * @param string $state state identifier to compare against
	 *
	 * @return array{state:string, additions:array<int, string>, modifications:array<int, string>, deletions:array<int, string>}
	 */
	public function entityDelta(?string $location, string $state): array {
		// if no state is given, return all entities as additions
		if (empty($state)) {
			$results = $this->entityIdentifiers($location);
			return [
				'state' => $results['state'],
				'additions' => $results['list'],
				'modifications' => [],
				'deletions' => [],
			];
		}
		// if location is given, perform delta for specific collection, otherwise perform delta for all collections
		if (empty($location)) {
			return $this->entityDeltaDefault($state);
		} else {
			return $this->entityDeltaSpecific($location, $state);
		}
	}

	/**
	 * Delta of changes for specific collection in remote storage
	 *
	 * @param string|null $location optional remote location constraint (e.g. remote collection identifier)
	 * @param string $state state identifier to compare against
	 *
	 * @return array{state:string, additions:array<int, string>, modifications:array<int, string>, deletions:array<int, string>}
	 */
	public function entityDeltaSpecific(?string $location, string $state): array {
		// construct set request
		$r0 = new MailQueryChanges($this->account());
		// set location constraint
		if (!empty($location)) {
			$r0->filter()->in($location);
		}
		// set state constraint
		if (!empty($state)) {
			$r0->state($state);
		} else {
			$r0->state('0');
		}
		// transceive
		$bundle = $this->transceive([$r0]);
		// extract response
		$response = $bundle->first();
		// check for command error
		if ($response instanceof ResponseException) {
			if ($response->type() === 'unknownMethod') {
				throw new JmapUnknownMethod($response->description(), 1);
			} else {
				throw new ServiceException($response->type() . ': ' . $response->description(), 1);
			}
		}
		return $this->constructDeltaResult(
			$response->stateNew(),
			$response->added(),
			$response->removed(),
		);
	}

	/**
	 * Delta of changes for all collections in remote storage
	 *
	 * @param string $state state identifier to compare against
	 *
	 * @return array{state:string, additions:array<int, string>, modifications:array<int, string>, deletions:array<int, string>}
	 */
	public function entityDeltaDefault(string $state): array {
		// construct set request
		$r0 = new MailChanges($this->account());
		if (!empty($state)) {
			$r0->state($state);
		} else {
			$r0->state('');
		}
		// transceive
		$bundle = $this->transceive([$r0]);
		// extract response
		$response = $bundle->first();
		// check for command error
		if ($response instanceof ResponseException) {
			if ($response->type() === 'unknownMethod') {
				throw new JmapUnknownMethod($response->description(), 1);
			} else {
				throw new ServiceException($response->type() . ': ' . $response->description(), 1);
			}
		}

		return $this->constructDeltaResult(
			$response->stateNew(),
			$response->added(),
			$response->removed(),
		);
	}

	/**
	 * Construct delta result from added and removed entries
	 *
	 * @param string $state state identifier to return in result
	 * @param array<int, mixed> $added entries that were added
	 * @param array<int, mixed> $removed entries that were removed
	 *
	 * @return array{state:string, additions:array<int, string>, modifications:array<int, string>, deletions:array<int, string>}
	 */
	private function constructDeltaResult(string $state, array $added, array $removed): array {
		// extract/flatten ids from added and removed entries
		$extractIds = static function (array $entries): array {
			$ids = [];
			foreach ($entries as $entry) {
				if (is_string($entry) && $entry !== '') {
					$ids[] = $entry;
					continue;
				}

				$id = is_array($entry) ? ($entry['id'] ?? null) : null;
				if (is_string($id) && $id !== '') {
					$ids[] = $id;
				}
			}

			return array_values(array_unique($ids));
		};
		$addedIds = $extractIds($added);
		$removedIds = $extractIds($removed);
		// entries that are both in added and removed are considered modified
		$modifiedIds = array_values(array_intersect($addedIds, $removedIds));
		$modifiedIdMap = array_fill_keys($modifiedIds, true);
		// entries that are only in added are considered additions, entries that are only in removed are considered deletions
		$additionIds = array_values(array_filter(
			$addedIds,
			static fn (string $id): bool => !isset($modifiedIdMap[$id]),
		));
		$deletionIds = array_values(array_filter(
			$removedIds,
			static fn (string $id): bool => !isset($modifiedIdMap[$id]),
		));

		return [
			'state' => $state,
			'additions' => $additionIds,
			'modifications' => $modifiedIds,
			'deletions' => $deletionIds,
		];
	}

	/**
	 * Retrieve entities from remote storage, one page at a time within the server limits
	 *
	 * @param string ...$identifiers remote identifiers
	 *
	 * @return Generator<int, array<string, Message>> pages of messages keyed by remote identifier
	 *
	 * @throws ServiceException
	 */
	public function entityFetchMessagePages(string ...$identifiers): Generator {
		foreach ($this->entityFetchNativePages(...$identifiers) as $page) {
			$list = [];
			foreach ($page as $id => $entry) {
				$list[$id] = $this->jmapMessageAdapter->convertToDatabaseMessage($entry);
			}
			yield $list;
		}
	}

	/**
	 * Retrieve entities from remote storage
	 *
	 * @param string ...$identifiers remote identifiers
	 *
	 * @return MailParametersResponse[]
	 *
	 * @throws ServiceException
	 */
	public function entityFetchNative(string ...$identifiers): array {
		$list = [];
		foreach ($this->entityFetchNativePages(...$identifiers) as $page) {
			foreach ($page as $id => $entry) {
				$list[$id] = $entry;
			}
		}
		return $list;
	}

	/**
	 * @return Generator<int, array<string, MailParametersResponse>>
	 *
	 * @throws ServiceException
	 */
	private function entityFetchNativePages(string ...$identifiers): Generator {
		// construct request
		$r0 = new MailGet($this->account());
		// select properties to return
		$r0->property(...$this->entityPropertiesDefault);
		$r0->bodyProperty(...$this->entityBodyPropertiesDefault);
		$r0->bodyAll(true);
		// convert json objects to message objects
		foreach ($this->traversalPages($this->traverser()->fetch(array_values($identifiers), $r0)) as $objects) {
			$list = [];
			foreach ($objects as $so) {
				if (!$so instanceof MailParametersResponse) {
					continue;
				}
				$id = $so->id();
				if ($id === null) {
					continue;
				}
				$list[$id] = $so;
			}
			yield $list;
		}
	}

	/**
	 * Retrieve raw message source from remote storage
	 *
	 * @param string $identifier remote identifier
	 *
	 * @return string|null raw message source if retrieval was successful, null otherwise
	 */
	public function entityFetchRaw(string $identifier): ?string {
		$entities = $this->entityFetchNative($identifier);
		$entity = $entities[$identifier] ?? null;
		if (!$entity instanceof MailParametersResponse) {
			return null;
		}

		$blobId = $entity->blob();
		if ($blobId === null || $blobId === '') {
			return null;
		}

		$rawMessage = null;
		$this->download($this->account(), $blobId, $rawMessage, 'message/rfc822', 'message.eml');

		return is_string($rawMessage) ? $rawMessage : null;
	}

	/**
	 * Create entity in remote storage
	 */
	public function entityCreate(string $location, array $so): ?array {
		// convert entity
		$to = new MailParametersRequest();
		$to->parametersRaw($so);
		$to->in($location);
		$id = uniqid();
		// construct request
		$r0 = new MailSet($this->account());
		$r0->create($id, $to);
		// transceive
		$bundle = $this->transceive([$r0]);
		// extract response
		$response = $bundle->first();
		// check for command error
		if ($response instanceof ResponseException) {
			if ($response->type() === 'unknownMethod') {
				throw new JmapUnknownMethod($response->description(), 1);
			} else {
				throw new ServiceException($response->type() . ': ' . $response->description(), 1);
			}
		}
		// check for success
		$result = $response->createSuccess($id);
		if ($result !== null) {
			return array_merge($so, $result);
		}
		// check for failure
		$result = $response->createFailure($id);
		if ($result !== null) {
			$type = $result['type'] ?? 'unknownError';
			$description = $result['description'] ?? 'An unknown error occurred during collection creation.';
			throw new ServiceException("$type: $description", 1);
		}
		// return null if creation failed without failure reason
		return null;
	}

	/**
	 * Update entity in remote storage
	 */
	public function entityModify(array $so): ?array {
		// extract entity id
		$id = $so['id'];
		// convert entity
		$to = new MailParametersRequest();
		$to->parametersRaw($so);
		// construct request
		$r0 = new MailSet($this->account());
		$r0->update($id, $to);
		// transceive
		$bundle = $this->transceive([$r0]);
		// extract response
		$response = $bundle->first();
		// check for command error
		if ($response instanceof ResponseException) {
			if ($response->type() === 'unknownMethod') {
				throw new JmapUnknownMethod($response->description(), 1);
			} else {
				throw new ServiceException($response->type() . ': ' . $response->description(), 1);
			}
		}
		$results = [];
		// check for success
		foreach ($response->updateSuccesses() as $id) {
			$results[$id] = true;
		}
		// check for failure
		foreach ($response->updateFailures() as $id => $data) {
			$results[$id] = $data['type'] ?? 'unknownError';
		}

		return $results;
	}

	/**
	 * Partially update entity in remote storage
	 */
	public function entityModifyPatch(MailParametersRequest $patch, string ...$identifiers): ?array {
		$results = [];
		foreach (array_chunk($identifiers, $this->sessionSetLimit()) as $chunk) {
			// construct request
			$r0 = new MailSet($this->account());
			foreach ($chunk as $id) {
				$r0->patch($id, $patch);
			}
			// transceive
			$bundle = $this->transceive([$r0]);
			// extract response
			$response = $bundle->first();
			// check for command error
			if ($response instanceof ResponseException) {
				if ($response->type() === 'unknownMethod') {
					throw new JmapUnknownMethod($response->description(), 1);
				} else {
					throw new ServiceException($response->type() . ': ' . $response->description(), 1);
				}
			}
			// check for success
			foreach (array_keys($response->updateSuccesses()) as $id) {
				$results[$id] = true;
			}
			// check for failure
			foreach ($response->updateFailures() as $id => $data) {
				$results[$id] = $data['type'] ?? 'unknownError';
			}
		}

		return $results;
	}

	/**
	 * Modify entity flags in remote storage
	 *
	 * @param array $flags list of flags to set on entity (e.g. ['seen' => true, 'flagged' => false])
	 * @param string ...$identifiers remote identifiers to apply flag modifications to
	 *
	 * @return array<string, bool|string> map of remote identifiers to modification result (true for success, error type for failure)
	 */
	public function entityModifyFlags(array $flags, string ...$identifiers): ?array {
		// construct patch request with flag modifications
		$patch = new MailParametersRequest();
		foreach ($flags as $flag => $value) {
			$patch->keyword($flag, $value);
		}
		// execute command
		$result = $this->entityModifyPatch($patch, ...$identifiers);
		return $result;
	}

	/**
	 * Delete entity in remote storage
	 *
	 * @param string ...$identifiers remote identifiers to delete
	 *
	 * @return array<string, bool|string> map of remote identifiers to deletion result (true for success, error type for failure)
	 */
	public function entityDelete(string ...$identifiers): array {
		$results = [];
		foreach (array_chunk($identifiers, $this->sessionSetLimit()) as $chunk) {
			// construct set request
			$r0 = new MailSet($this->account());
			foreach ($chunk as $id) {
				$r0->delete($id);
			}
			// transceive
			$bundle = $this->transceive([$r0]);
			// extract response
			$response = $bundle->first();
			// check for command error
			if ($response instanceof ResponseException) {
				if ($response->type() === 'unknownMethod') {
					throw new JmapUnknownMethod($response->description(), 1);
				} else {
					throw new ServiceException($response->type() . ': ' . $response->description(), 1);
				}
			}
			// map successful and failed deletions to their identifiers
			foreach ($response->deleteSuccesses() as $id) {
				$results[$id] = true;
			}
			foreach ($response->deleteFailures() as $id => $data) {
				$results[$id] = $data['type'] ?? 'unknownError';
			}
		}

		return $results;
	}

	/**
	 * Move entity to another collection in remote storage
	 *
	 * @param string $target remote identifier of target collection to move entities to
	 * @param string ...$identifiers remote identifiers of entities to move
	 *
	 * @return array<string, bool|string> map of remote identifiers to move result (true for success, error type for failure)
	 */
	public function entityMove(string $target, string ...$identifiers): array {
		$results = [];
		foreach (array_chunk($identifiers, $this->sessionSetLimit()) as $chunk) {
			// construct set request
			$r0 = new MailSet($this->account());
			foreach ($chunk as $id) {
				$r0->update($id)->in($target);
			}
			// transceive
			$bundle = $this->transceive([$r0]);
			// extract response
			$response = $bundle->first();
			// check for command error
			if ($response instanceof ResponseException) {
				if ($response->type() === 'unknownMethod') {
					throw new JmapUnknownMethod($response->description(), 1);
				} else {
					throw new ServiceException($response->type() . ': ' . $response->description(), 1);
				}
			}
			// map successful and failed moves to their identifiers
			foreach (array_keys($response->updateSuccesses()) as $id) {
				$results[$id] = true;
			}
			foreach ($response->updateFailures() as $id => $data) {
				$results[$id] = $data['type'] ?? 'unknownError';
			}
		}

		return $results;
	}

	/**
	 * Send an email via JMAP, atomically staging it in Drafts and filing the sent copy in the Sent mailbox.
	 *
	 * Batches an Email/set create with an EmailSubmission/set create in a single HTTP request.
	 * On successful delivery, the server updates the staged email's mailboxIds to point to
	 * the Sent mailbox and removes the $draft keyword (RFC 8621 §7.5 onSuccessUpdateEmail).
	 *
	 * @param string $identity JMAP identity to send from
	 * @param MailParametersRequest $message Pre-built email parameters
	 * @param string $preSendLocation JMAP remote ID of the staging mailbox
	 * @param string $postSentLocation JMAP remote ID of the sent mailbox
	 * @param string $from Envelope From address (bare email)
	 * @param string[] $rcptTo Envelope recipient addresses
	 *
	 * @throws JmapException when the email could not be staged or submitted
	 * @throws ServiceException when an attachment could not be uploaded
	 */
	public function entitySend(string $identity, MailParametersRequest $message, string $preSendLocation, string $postSentLocation, string $from, array $rcptTo, array $attachments = []): void {
		if ($preSendLocation === '') {
			throw new JmapException('Pre-Send Location is missing', ResponseException::INVALID_ARGUMENTS);
		}
		if ($postSentLocation === '') {
			throw new JmapException('Post-Sent Location is missing', ResponseException::INVALID_ARGUMENTS);
		}
		if ($from === '') {
			throw new JmapException('Envelope From address is missing', ResponseException::INVALID_ARGUMENTS);
		}
		if ($rcptTo === []) {
			throw new JmapException('At least one envelope recipient is required', ResponseException::INVALID_ARGUMENTS);
		}
		if ($attachments !== []) {
			$this->attachAttachments($message, $attachments);
		}
		$r0 = new MailSet($this->dataAccount);
		$r0->create('1', $message)
			->in($preSendLocation);
		$r1 = new MailSubmissionSet($this->dataAccount);
		$r1->create('2')
			->identity($identity)
			->message('#1')
			->from($from)
			->to($rcptTo);
		$r1->completionUpdate('#2', [
			'mailboxIds/' . $postSentLocation => true,
			'mailboxIds/' . $preSendLocation => null,
			'keywords/$draft' => null,
		]);
		try {
			$bundle = $this->dataStore->perform([$r0, $r1]);
		} catch (Throwable $e) {
			// The server may have processed the submission even though no response arrived
			throw new JmapException('Email sending request failed: ' . $e->getMessage(), 'requestFailed', true, $e);
		}
		$saveResponse = $bundle->response(0);
		if ($saveResponse instanceof ResponseException) {
			throw new JmapException('Email saving failed: ' . $saveResponse->type() . ': ' . $saveResponse->description(), $saveResponse->type());
		}
		$failure = $saveResponse->createFailure('1');
		if ($failure !== null) {
			$type = $failure['type'] ?? 'unknownError';
			throw new JmapException('Email saving failed: ' . $type, $type);
		}
		$response = $bundle->response(1);
		if ($response instanceof ResponseException) {
			$this->discardStagedEmail($saveResponse->createSuccess('1')['id'] ?? null);
			throw new JmapException('Email sending failed: ' . $response->type() . ': ' . $response->description(), $response->type());
		}
		$failure = $response->createFailure('2');
		if ($failure !== null) {
			$this->discardStagedEmail($saveResponse->createSuccess('1')['id'] ?? null);
			$type = $failure['type'] ?? 'unknownError';
			throw new JmapException('Email sending failed: ' . $type, $type);
		}
	}

	/**
	 * Send a read receipt for a message the user has read, the server marks the message with $mdnsent.
	 *
	 * @param string $identity JMAP identity to send from
	 * @param string $identifier JMAP remote ID of the message to send the receipt for
	 *
	 * @throws JmapException when the receipt could not be sent
	 * @throws ServiceException when the server does not support read receipts
	 */
	public function entitySendMdn(string $identity, string $identifier): void {
		if (!$this->dataStore->sessionCapable('mdn')) {
			throw new ServiceException('JMAP server does not support sending read receipts');
		}
		$r0 = new MailMdnSend($this->account());
		$r0->identity($identity);
		$r0->send('1', $identifier)->disposition(MailMdnType::Displayed);
		try {
			$bundle = $this->dataStore->perform([$r0]);
		} catch (Throwable $e) {
			// The server may have sent the receipt even though no response arrived
			throw new JmapException('Read receipt request failed: ' . $e->getMessage(), 'requestFailed', true, $e);
		}
		$response = $bundle->first();
		if ($response instanceof ResponseException) {
			throw new JmapException('Read receipt sending failed: ' . $response->type() . ': ' . $response->description(), $response->type());
		}
		$failure = $response->sendFailure('1');
		if ($failure !== null) {
			$type = $failure['type'] ?? 'unknownError';
			throw new JmapException('Read receipt sending failed: ' . $type, $type);
		}
		if ($response->sendSuccess('1') === null) {
			throw new JmapException('Read receipt was not confirmed by the server', 'unknownError', true);
		}
	}

	/**
	 * Removes an email that was staged for a submission the server rejected,
	 * because onSuccessUpdateEmail only moves it out of the staging mailbox on success.
	 */
	private function discardStagedEmail(?string $identifier): void {
		if ($identifier === null) {
			return;
		}
		try {
			$result = $this->entityDelete($identifier);
		} catch (ServiceException $e) {
			$this->logger->warning('Could not discard staged email after failed submission', ['exception' => $e]);
			return;
		}
		if (($result[$identifier] ?? false) !== true) {
			$this->logger->warning('Could not discard staged email after failed submission', ['error' => $result[$identifier] ?? 'unknownError']);
		}
	}

	/**
	 * Save/stage an email in a mailbox (e.g., save as draft).
	 *
	 * @param MailParametersRequest $email Pre-built email parameters including mailboxIds and keywords.
	 * @param array<array{content: string, type: string, name: string, disposition: ?string, contentId: ?string}> $attachments
	 * @return string Remote ID of the created email.
	 * @throws ServiceException on server error.
	 */
	public function entitySave(MailParametersRequest $email, array $attachments = []): string {
		if ($attachments !== []) {
			$this->attachAttachments($email, $attachments);
		}
		$id = uniqid();
		$r0 = new MailSet($this->dataAccount);
		$r0->create($id, $email);
		$bundle = $this->dataStore->perform([$r0]);
		$response = $bundle->first();
		if ($response instanceof ResponseException) {
			throw new ServiceException($response->type() . ': ' . $response->description(), 1);
		}
		$result = $response->createSuccess($id);
		if ($result !== null) {
			return (string)($result['id'] ?? '');
		}
		$failure = $response->createFailure($id);
		if ($failure !== null) {
			$type = $failure['type'] ?? 'unknownError';
			$description = $failure['description'] ?? 'An unknown error occurred.';
			throw new ServiceException("$type: $description", 1);
		}
		throw new ServiceException('Email/set create returned no result', 1);
	}

	public function attachmentFetch(string $entityId, string ...$blobId): array {
		$entities = $this->entityFetchNative($entityId);
		$entity = $entities[$entityId] ?? null;
		if (!$entity instanceof MailParametersResponse) {
			return [];
		}

		$attachments = [];
		foreach ($entity->attachments() as $attachment) {
			if ($blobId === [] || in_array($attachment->blob(), $blobId, true)) {
				$content = '';
				$this->download($this->account(), $attachment->blob(), $content);

				$attachments[] = new Attachment(
					$attachment->blob(),
					$attachment->name() ?? 'unknown.file',
					$attachment->type() ?? 'application/octet-stream',
					$content,
					$attachment->size() ?? 0,
					$attachment->cid(),
					$attachment->disposition(),
					$this->extractTypeParameters($attachment),
				);
			}
		}

		return $attachments;
	}

	/**
	 * JMAP body part types carry no parameters (RFC 8621 section 4.1.4),
	 * so they are read from the raw Content-Type header
	 *
	 * @return array<string, string>
	 */
	private function extractTypeParameters(MailPartResponse $part): array {
		$contentType = $part->header('Content-Type');
		if (!is_string($contentType)) {
			return [];
		}
		$parameters = [];
		foreach (array_slice(explode(';', $contentType), 1) as $parameter) {
			[$key, $value] = array_pad(explode('=', $parameter, 2), 2, '');
			$key = trim($key);
			if ($key !== '') {
				$parameters[$key] = trim($value, " \t\r\n\"");
			}
		}
		return $parameters;
	}

	/**
	 * Upload a blob (e.g. attachment content) to the remote storage and return its blob id.
	 *
	 * @throws JmapException if the content is larger than the server accepts
	 * @throws ServiceException if the upload fails or does not return a blob id
	 */
	public function blobUpload(string $mimeType, string $content): string {
		$limit = $this->dataStore->sessionData()?->coreCapability()?->maxSizeUpload();
		if ($limit !== null && strlen($content) > $limit) {
			throw new JmapException("Upload exceeds the server limit of $limit bytes", 'tooLarge');
		}
		try {
			$response = json_decode($this->dataStore->upload($this->account(), $mimeType, $content), true, 512, JSON_THROW_ON_ERROR);
		} catch (Throwable $e) {
			throw new ServiceException('JMAP upload failed: ' . $e->getMessage(), 0, $e);
		}
		if (!isset($response['blobId']) || !is_string($response['blobId'])) {
			throw new ServiceException('Blob upload did not return a blob id', 1);
		}
		return $response['blobId'];
	}

	/**
	 * retrieve identity from remote storage
	 */
	public function identityFetch(?string $account = null): array {
		$account ??= $this->account();
		// construct set request
		$r0 = new MailIdentityGet($account);
		// transmit request and receive response
		$bundle = $this->transceive([$r0]);
		// extract response
		$response = $bundle->first();
		// convert json object to message object and return
		return $response->objects();
	}

	/**
	 * Upload attachments individually via the plain upload endpoint and wire each
	 * one into the email's `bodyStructure` as a sibling MIME part referencing the
	 * real blob id.
	 *
	 * @param array<array{content: string, type: string, name: string, disposition: ?string, contentId: ?string}> $attachments
	 */
	private function attachAttachments(MailParametersRequest $message, array $attachments): void {
		foreach ($attachments as $attachment) {
			$blobId = $this->blobUpload($attachment['type'], $attachment['content']);
			$this->addAttachmentPart($message, $attachment, $blobId);
		}
	}

	/**
	 * @param array{content: string, type: string, name: string, disposition: ?string, contentId: ?string} $attachment
	 */
	private function addAttachmentPart(MailParametersRequest $message, array $attachment, string $blobId): void {
		$part = $message->bodyPartStructure()->addPart();
		$part->blob($blobId);
		// JMAP has no property for content type parameters (e.g. the iTIP method)
		if (str_contains($attachment['type'], ';')) {
			$part->header('Content-Type', ' ' . $attachment['type']);
		} else {
			$part->type($attachment['type']);
		}
		// a name implies a disposition, so both are left out for parts without one (e.g. iMIP)
		if ($attachment['disposition'] !== null) {
			$part->name($attachment['name'])
				->disposition($attachment['disposition']);
		}
		if ($attachment['contentId'] !== null) {
			$part->cid($attachment['contentId']);
		}
	}

	/**
	 * Retrieve quotas from remote storage
	 *
	 * @return list<QuotaParametersResponse> quotas, or an empty list if the server does not support quotas
	 * @throws ServiceException
	 */
	public function quotaFetch(): array {
		if (!$this->dataStore->sessionCapable('quota')) {
			return [];
		}
		// construct request
		$r0 = new QuotaGet($this->account());
		// transceive
		$bundle = $this->transceive([$r0]);
		// extract response
		$response = $bundle->first();
		// check for command error
		if ($response instanceof ResponseException) {
			if ($response->type() === 'unknownMethod') {
				throw new JmapUnknownMethod($response->description(), 1);
			} else {
				throw new ServiceException($response->type() . ': ' . $response->description(), 1);
			}
		}
		$quotas = [];
		foreach ($response->objects() as $quota) {
			if ($quota instanceof QuotaParametersResponse) {
				$quotas[] = $quota;
			}
		}
		return $quotas;
	}

	/**
	 * Whether the remote storage supports sieve scripts
	 */
	public function scriptSupported(): bool {
		return $this->scriptSupported;
	}

	/**
	 * Retrieve the sieve scripts, without their content, from remote storage
	 *
	 * @return list<ScriptParametersResponse>
	 * @throws ServiceException
	 */
	public function scriptList(): array {
		$bundle = $this->transceive([new ScriptGet($this->account())]);
		$response = $bundle->first();
		if ($response instanceof ResponseException) {
			throw new ServiceException($response->type() . ': ' . $response->description(), 1);
		}
		$scripts = [];
		foreach ($response->objects() as $script) {
			if ($script instanceof ScriptParametersResponse) {
				$scripts[] = $script;
			}
		}
		return $scripts;
	}

	/**
	 * Retrieve the content of a sieve script from remote storage
	 *
	 * @throws ServiceException
	 */
	public function scriptFetch(string $blobId): string {
		$content = '';
		try {
			$this->dataStore->download($this->account(), $blobId, $content, 'application/sieve', 'script.sieve');
		} catch (Throwable $e) {
			throw new ServiceException('JMAP download failed: ' . $e->getMessage(), 0, $e);
		}
		return $content;
	}

	/**
	 * Whether the content of a sieve script can be changed
	 *
	 * Scripts have no property for this, a server only refuses changes to its own
	 * script (RFC 9661 section 4). Asked by setting the content the script already has.
	 *
	 * @throws ServiceException
	 */
	public function scriptWritable(string $identifier, string $blobId): bool {
		$r0 = new ScriptSet($this->account());
		$r0->update($identifier)->blob($blobId);
		$response = $this->transceive([$r0])->first();
		if ($response instanceof ResponseException) {
			throw new ServiceException($response->type() . ': ' . $response->description(), 1);
		}
		return ($response->updateFailure($identifier)['type'] ?? null) !== 'forbidden';
	}

	/**
	 * Create a sieve script in remote storage and make it the active one
	 *
	 * @throws JmapException if the server refuses the script
	 * @throws ServiceException
	 */
	public function scriptCreate(string $name, string $content): void {
		$blobId = $this->blobUpload('application/sieve', $content);
		$r0 = new ScriptSet($this->account());
		$r0->create('1')->label($name)->blob($blobId);
		$r0->activate('#1');
		$response = $this->transceive([$r0])->first();
		if ($response instanceof ResponseException) {
			throw new ServiceException($response->type() . ': ' . $response->description(), 1);
		}
		if ($response->createSuccess('1') === null) {
			throw $this->setFailure($response->createFailure('1'));
		}
	}

	/**
	 * Replace the content of a sieve script in remote storage and make it the active one
	 *
	 * @throws JmapException if the server refuses the script
	 * @throws ServiceException
	 */
	public function scriptModify(string $identifier, string $content): void {
		$blobId = $this->blobUpload('application/sieve', $content);
		$r0 = new ScriptSet($this->account());
		$r0->update($identifier)->blob($blobId);
		$r0->activate($identifier);
		$response = $this->transceive([$r0])->first();
		if ($response instanceof ResponseException) {
			throw new ServiceException($response->type() . ': ' . $response->description(), 1);
		}
		if ($response->updateSuccess($identifier) === null) {
			throw $this->setFailure($response->updateFailure($identifier));
		}
	}

	public function vacationSupported(): bool {
		return $this->vacationSupported;
	}

	/**
	 * Retrieve the vacation response from remote storage
	 *
	 * @throws ServiceException
	 */
	public function vacationFetch(): ?MailVacationParametersResponse {
		$response = $this->transceive([new MailVacationGet($this->account())])->first();
		if ($response instanceof ResponseException) {
			throw new ServiceException($response->type() . ': ' . $response->description(), 1);
		}
		$vacation = $response->objects()[0] ?? null;
		return $vacation instanceof MailVacationParametersResponse ? $vacation : null;
	}

	/**
	 * Replace the vacation response in remote storage
	 *
	 * @throws JmapException if the server refuses the vacation response
	 * @throws ServiceException
	 */
	public function vacationModify(
		bool $enabled,
		?DateTimeImmutable $start,
		?DateTimeImmutable $end,
		?string $subject,
		?string $message,
	): void {
		$r0 = new MailVacationSet($this->account());
		$r0->patch(self::VACATION_IDENTIFIER)
			->path('isEnabled', $enabled)
			->path('fromDate', $start === null ? null : RequestDate::utc($start))
			->path('toDate', $end === null ? null : RequestDate::utc($end))
			->path('subject', $subject)
			->path('textBody', $message)
			->path('htmlBody', null);
		$response = $this->transceive([$r0])->first();
		if ($response instanceof ResponseException) {
			throw new ServiceException($response->type() . ': ' . $response->description(), 1);
		}
		if ($response->updateSuccess(self::VACATION_IDENTIFIER) === null) {
			throw $this->setFailure($response->updateFailure(self::VACATION_IDENTIFIER));
		}
	}

	private function setFailure(?array $failure): JmapException {
		$type = $failure['type'] ?? 'unknownError';
		return new JmapException($failure['description'] ?? $type, $type);
	}
}
