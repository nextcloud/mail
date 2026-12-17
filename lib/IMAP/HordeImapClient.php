<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2023 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\IMAP;

use Horde_Imap_Client_Exception;
use Horde_Imap_Client_Exception_NoSupportExtension;
use Horde_Imap_Client_Exception_ServerResponse;
use Horde_Imap_Client_Interaction_Server;
use Horde_Imap_Client_Socket;
use OCA\Mail\Exception\LoginRateLimitedException;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IMemcache;
use OCP\IMemcacheTTL;
use function floor;

/**
 * "Decorator" around Horde's IMAP client to add auth error rate limiting.
 *
 * This is not a real decorator because the component to decorate doesn't have
 * an interface, making it hard to base a decorator on composition.
 * For simplicity the component is decorated by inheritance.
 */
class HordeImapClient extends Horde_Imap_Client_Socket {
	private ?IMemcache $rateLimiterCache = null;
	private ?ITimeFactory $timeFactory = null;
	private ?string $hash = null;
	private bool $loginRefused = false;

	public function __construct(
		array $params,
		private IMAPClientFactory $factory,
	) {
		parent::__construct($params);
	}

	public function enableRateLimiter(
		IMemcache $cache,
		string $hash,
		ITimeFactory $timeFactory,
	): void {
		$this->rateLimiterCache = $cache;
		$this->timeFactory = $timeFactory;
		$this->hash = $hash;
	}

	public function isConnectionLost(): bool {
		return $this->_connection !== null && !$this->_connection->connected;
	}

	#[\Override]
	public function login() {
		if ($this->loginRefused) {
			// Callers that ignore a failed command would trigger another login with every further one
			throw new Horde_Imap_Client_Exception(
				'Authentication failed.',
				Horde_Imap_Client_Exception::LOGIN_AUTHENTICATIONFAILED
			);
		}

		$initiallyAutheticated = $this->_isAuthenticated;
		try {
			parent::login();
		} catch (Horde_Imap_Client_Exception $e) {
			if ($e->getCode() === Horde_Imap_Client_Exception::LOGIN_AUTHENTICATIONFAILED
				&& $e->raw_msg === 'Authentication failed.') {
				$this->loginRefused = true;
			}
			throw $e;
		}

		if ($initiallyAutheticated === false && $this->capability->query('ID')) {
			try {
				$this->sendID();
				/* ID is queued - force sending the queued command. */
				$this->_sendCmd($this->_pipeline());
			} catch (Horde_Imap_Client_Exception_NoSupportExtension) {
				// Ignore if server doesn't support ID extension.
			}
		}
	}

	public const RATE_LIMIT_WINDOW = 3 * 60 * 60;

	protected function imapLogin() {
		$result = parent::_login();
		$this->factory->recordLogin($this->_params['hostspec']);
		return $result;
	}

	#[\Override]
	protected function _login() {
		if ($this->rateLimiterCache === null) {
			return $this->imapLogin();
		}

		$now = $this->timeFactory->getTime();
		$window = floor($now / self::RATE_LIMIT_WINDOW);
		$windowKey = $this->hash . (string)$window;
		$generationKey = $windowKey . 'generation';
		$cacheKey = $windowKey . ($this->rateLimiterCache->get($generationKey) ?? '');

		$counter = $this->rateLimiterCache->get($cacheKey);
		if ($counter !== null && $counter >= 3) {
			// Enough errors. Let's fail without involving IMAP
			$refusal = $this->rateLimiterCache->get($cacheKey . 'refusal');
			throw new LoginRateLimitedException(is_string($refusal) ? $refusal : null);
		}

		try {
			$result = $this->imapLogin();
		} catch (Horde_Imap_Client_Exception $e) {
			if ($e->getCode() === Horde_Imap_Client_Exception::LOGIN_AUTHENTICATIONFAILED
				&& in_array($e->getMessage(), ['Authentication failed.', 'Mail server denied authentication.'], true)) {
				// Stored before counting, so a login that sees the limit also finds the refusal
				$this->rateLimiterCache->set($cacheKey . 'refusal', $e->getMessage(), self::RATE_LIMIT_WINDOW);
				// Best effort: parallel logins can exceed the limit, counting before the login would block valid ones
				$this->rateLimiterCache->inc($cacheKey);
				if ($this->rateLimiterCache instanceof IMemcacheTTL) {
					$this->rateLimiterCache->setTTL($cacheKey, self::RATE_LIMIT_WINDOW);
				}
			}
			throw $e;
		}

		$this->rateLimiterCache->remove($cacheKey);
		// Refusals of logins that are already running don't count, they stay in the previous generation
		$this->rateLimiterCache->set($generationKey, bin2hex(random_bytes(8)), self::RATE_LIMIT_WINDOW);
		return $result;
	}

	/**
	 * Horde reports a STORE the server answered with NO or BAD as success, so callers cache flags the server never set.
	 *
	 * @link https://github.com/nextcloud/mail/issues/14355
	 */
	#[\Override]
	protected function _store($options) {
		$pipeline = $this->_storeCmd($options);
		$pipeline->data['modified'] = $this->getIdsOb();

		try {
			$response = $this->_sendCmd($pipeline);
		} catch (Horde_Imap_Client_Exception_ServerResponse $e) {
			if (empty($pipeline->data['store_silent'])
				&& !empty($options['sequence'])
				&& $e->status === Horde_Imap_Client_Interaction_Server::NO) {
				$this->noop();
				return $pipeline->data['modified'];
			}
			throw $e;
		}

		if (!empty($response->data['expungeissued'])) {
			try {
				$this->noop();
			} catch (Horde_Imap_Client_Exception_ServerResponse) {
				// The STORE itself succeeded
			}
		}

		return $response->data['modified'];
	}
}
