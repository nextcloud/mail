<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2016-2024 Nextcloud GmbH and Nextcloud contributors
 * SPDX-FileCopyrightText: 2014-2016 ownCloud, Inc.
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Mail\Controller;

use OCA\Mail\Exception\ClientException;
use OCA\Mail\Exception\ServiceException;
use OCA\Mail\Html\ProxyHmacGenerator;
use OCA\Mail\Http\ProxyDownloadResponse;
use OCA\Mail\Service\DelegationService;
use OCA\Mail\Service\MailManager;
use OCA\Mail\Service\SvgSanitizer;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\OpenAPI;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\EmptyContentSecurityPolicy;
use OCP\AppFramework\Http\Response;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\LocalServerException;
use OCP\IRequest;
use OCP\ISession;
use OCP\IURLGenerator;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Log\LoggerInterface;
use function file_get_contents;
use function hash_equals;
use function is_string;

#[OpenAPI(scope: OpenAPI::SCOPE_IGNORE)]
class ProxyController extends Controller {
	private IURLGenerator $urlGenerator;
	private ISession $session;
	private IClientService $clientService;

	public function __construct(
		string $appName,
		IRequest $request,
		IURLGenerator $urlGenerator,
		ISession $session,
		IClientService $clientService,
		private ProxyHmacGenerator $hmacGenerator,
		private LoggerInterface $logger,
		private MailManager $mailManager,
		private DelegationService $delegationService,
		private SvgSanitizer $svgSanitizer,
		private ?string $userId,
	) {
		parent::__construct($appName, $request);
		$this->request = $request;
		$this->urlGenerator = $urlGenerator;
		$this->session = $session;
		$this->clientService = $clientService;
	}

	/**
	 * @param string $src
	 *
	 * TODO: Cache the proxied content to prevent unnecessary requests from the oC server
	 *       The caching should also already happen in a cronjob so that the sender of the
	 *       mail does not know whether the mail has been opened.
	 *
	 * @return Response|ProxyDownloadResponse
	 * @throws ServiceException
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[UserRateLimit(limit: 50, period: 60)]
	public function proxy(string $src, ?int $id, ?string $hmac): Response {
		// close the session to allow parallel downloads
		$this->session->close();

		// If strict cookies are set it means we come from the same domain so no open redirect
		if (!$this->request->passesStrictCookieCheck()) {
			$content = $this->getBlockedImage();
			return new ProxyDownloadResponse($content, $src, 'application/octet-stream');
		}

		// HMAC check
		if ($this->userId === null || $id === null || $hmac === null) {
			return new Response(Http::STATUS_BAD_REQUEST);
		}
		try {
			$effectiveUserId = $this->delegationService->resolveMessageUserId($id, $this->userId);
			$this->mailManager->getMessage($effectiveUserId, $id);
		} catch (DoesNotExistException|ClientException $e) {
			return new Response(Http::STATUS_BAD_REQUEST);
		}
		if (!hash_equals($this->hmacGenerator->generate($id, $src), $hmac)) {
			$this->logger->info('Proxied email content blocked due to invalid HMAC');
			return new Response(Http::STATUS_UNAUTHORIZED);
		}

		$client = $this->clientService->newClient();
		try {
			$response = $client->get($src);
			$content = $response->getBody();
			// Not a stream request, so the body is a string, never a resource.
			assert(is_string($content));
		} catch (ClientExceptionInterface $e) {
			$this->logger->notice('Unable to proxy image', ['exception' => $e]);
			$content = $this->getBlockedImage();
		} catch (LocalServerException $e) {
			$this->logger->warning('Prevented image proxy access to forbidden URL', [
				'blockedUrl' => $src,
				'exception' => $e,
			]);
			$content = $this->getBlockedImage();
		}

		// Browsers sniff raster formats but only render SVG served as image/svg+xml
		if ($this->svgSanitizer->looksLikeSvg($content)) {
			$sanitized = $this->svgSanitizer->sanitize($content);
			if ($sanitized === '') {
				$content = $this->getBlockedImage();
				return new ProxyDownloadResponse($content, $src, 'application/octet-stream');
			}
			$response = new ProxyDownloadResponse($sanitized, $src, 'image/svg+xml');
			$policy = new EmptyContentSecurityPolicy();
			$policy->allowInlineStyle();
			$policy->addAllowedImageDomain('data:');
			$response->setContentSecurityPolicy($policy);
			return $response;
		}

		return new ProxyDownloadResponse($content, $src, 'application/octet-stream');
	}

	/**
	 * @throws ServiceException
	 */
	private function getBlockedImage(): string {
		$content = file_get_contents(__DIR__ . '/../../img/blocked-image.png');
		if ($content === false) {
			throw new ServiceException('Could not read blocked image');
		}

		return $content;
	}
}
