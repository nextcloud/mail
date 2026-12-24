<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2022 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

script(\OCA\Mail\AppInfo\Application::APP_ID, 'oauthpopup');

?>

<div id="mail-oauth-done" data-failed="<?php p($_['failed'] ? 'true' : 'false'); ?>"></div>
