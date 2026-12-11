/**
 * SPDX-FileCopyrightText: 2022 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { getRequestToken } from '@nextcloud/auth'
import { n, t } from '@nextcloud/l10n'
import { generateFilePath } from '@nextcloud/router'
import { createApp } from 'vue'
import OauthDone from './views/OauthDone.vue'
import { POPUP_MESSAGE_DONE, POPUP_MESSAGE_FAILED } from './integration/oauth.js'

__webpack_nonce__ = btoa(getRequestToken())

__webpack_public_path__ = generateFilePath('mail', '', 'js/')

const container = document.getElementById('mail-oauth-done')
const failed = container.dataset.failed === 'true'

const app = createApp(OauthDone, { failed })
app.config.globalProperties.t = t
app.config.globalProperties.n = n
app.mount(container)

if (window.opener) {
	window.opener.postMessage(failed ? POPUP_MESSAGE_FAILED : POPUP_MESSAGE_DONE)
}
