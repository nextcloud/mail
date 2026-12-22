<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2019 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Http\Middleware;

use OCA\Mail\Service\Provisioning\Manager as ProvisioningManager;
use OCP\AppFramework\Middleware;
use OCP\Authentication\Exceptions\CredentialsUnavailableException;
use OCP\Authentication\Exceptions\PasswordUnavailableException;
use OCP\Authentication\LoginCredentials\IStore as ICredentialStore;
use OCP\IUserSession;

class ProvisioningMiddleware extends Middleware {
	/** @var IUserSession */
	private $userSession;

	/** @var ICredentialStore */
	private $credentialStore;

	public function __construct(
		IUserSession $userSession,
		ICredentialStore $credentialStore,
		private ProvisioningManager $provisioningManager,
	) {
		$this->userSession = $userSession;
		$this->credentialStore = $credentialStore;
	}

	#[\Override]
	public function beforeController($controller, $methodName) {
		$user = $this->userSession->getUser();
		if ($user === null) {
			// Nothing to update
			return;
		}
		$configs = $this->provisioningManager->getConfigs();
		if ($configs === []) {
			return;
		}
		$this->provisioningManager->provisionSingleUser($configs, $user);
		try {
			$password = $this->credentialStore->getLoginCredentials()->getPassword();
		} catch (CredentialsUnavailableException|PasswordUnavailableException $e) {
			$password = null;
		}
		$this->provisioningManager->updatePassword($user, $password, $configs);
	}
}
