<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2017 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Mail\Controller;

use OCA\Mail\Contracts\IAvatarService;
use OCA\Mail\Http\AvatarDownloadResponse;
use OCA\Mail\Http\TrapError;
use OCA\Mail\Service\Avatar\Avatar;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\OpenAPI;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\RedirectResponse;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;
use OCP\IURLGenerator;

#[OpenAPI(scope: OpenAPI::SCOPE_IGNORE)]
class AvatarsController extends Controller {
	public function __construct(
		string $appName,
		IRequest $request,
		private IAvatarService $avatarService,
		private IURLGenerator $urlGenerator,
		private string $userId,
	) {
		parent::__construct($appName, $request);
	}

	/**
	 * @param string $email
	 * @return JSONResponse
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[TrapError]
	public function url(string $email): JSONResponse {
		$validate = $this->validateEmail($email);
		if ($validate) {
			return $validate;
		}

		$avatar = $this->avatarService->getAvatar($email, $this->userId);
		if (is_null($avatar)) {
			// No avatar found
			$response = new JSONResponse([], Http::STATUS_NO_CONTENT);

			// Debounce this a bit
			// (cache for one day)
			$response->cacheFor(24 * 60 * 60, false, true);

			return $response;
		}

		$response = new JSONResponse($avatar);

		// Let the browser cache this for a week
		$response->cacheFor(7 * 24 * 60 * 60, false, true);

		return $response;
	}

	/**
	 * @param string $email
	 * @return Response
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[TrapError]
	public function image(string $email): Response {
		$validate = $this->validateEmail($email);
		if ($validate) {
			return $validate;
		}

		$imageData = $this->avatarService->getAvatarImage($email, $this->userId);

		if ($imageData === null) {
			return $this->noAvatarFoundResponse();
		}
		[$avatar, $image] = $imageData;

		if (!$avatar->isExternal()) {
			// This could happen if the cache invalidated meanwhile
			return $this->noAvatarFoundResponse();
		}

		return $this->imageResponse($avatar, $image);
	}

	/**
	 * Catch-all endpoint to serve the avatar for the given address, falling
	 * back to the guest avatar generated from the name
	 *
	 * @param string $email
	 * @param string $name
	 * @return Response
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[TrapError]
	public function avatar(string $email = '', string $name = ''): Response {
		$validate = $this->validateEmail($email);
		if ($validate) {
			return $this->guestAvatarResponse($name, $email);
		}

		$avatar = $this->avatarService->getAvatar($email, $this->userId);
		if ($avatar === null) {
			$response = $this->guestAvatarResponse($name, $email);
			return $this->deliverResponse($response, 1);
		}

		if (!$avatar->isExternal()) {
			$response = new RedirectResponse($avatar->getUrl());
			return $this->deliverResponse($response);
		}

		$imageData = $this->avatarService->getAvatarImage($email, $this->userId);
		if ($imageData === null) {
			return $this->guestAvatarResponse($name, $email);
		}

		[$avatar, $image] = $imageData;
		return $this->imageResponse($avatar, $image);
	}

	private function validateEmail(string $email): ?JSONResponse {
		if (empty($email)) {
			return new JSONResponse([], Http::STATUS_BAD_REQUEST);
		}

		if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
			return new JSONResponse([], Http::STATUS_BAD_REQUEST);
		}

		return null;
	}

	private function deliverResponse(Response $response, int $days = 7): Response {
		$response->cacheFor($days * 24 * 60 * 60, false, true);
		return $response;
	}

	private function imageResponse(Avatar $avatar, string $image): Response {
		$resp = new AvatarDownloadResponse($image);

		$mime = $avatar->getMime();
		if ($mime) {
			$resp->addHeader('Content-Type', $mime);
		}

		return $this->deliverResponse($resp);
	}

	private function guestAvatarResponse(string $name, string $email): Response {
		$guestName = str_replace('/', '-', $name !== '' ? $name : $email);

		if ($guestName === '') {
			return $this->noAvatarFoundResponse();
		}

		return new RedirectResponse($this->urlGenerator->linkToRouteAbsolute('core.GuestAvatar.getAvatar', [
			'guestName' => $guestName,
			'size' => 44,
		]));
	}

	private function noAvatarFoundResponse(): Response {
		$response = new Response();
		$response->setStatus(Http::STATUS_NOT_FOUND);
		$response->cacheFor(60 * 60, false, true);
		return $response;
	}
}
