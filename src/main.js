/**
 * SPDX-FileCopyrightText: 2018 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { getRequestToken } from '@nextcloud/auth'
import { registerDavProperty } from '@nextcloud/files/dav'
import { n, t } from '@nextcloud/l10n'
import { generateFilePath } from '@nextcloud/router'
import { createPinia } from 'pinia'
import { createApp } from 'vue'
import VueShortKey from 'vue3-shortkey'
import App from './App.vue'
import router from './router.js'

import './directives/drag-and-drop/styles/drag-and-drop.scss'

__webpack_nonce__ = btoa(getRequestToken())

__webpack_public_path__ = generateFilePath('mail', '', 'js/')

const pinia = createPinia()

registerDavProperty('nc:share-attributes', { nc: 'http://nextcloud.org/ns' })

const app = createApp(App)
app.use(router)
app.use(pinia)

// .message-editor is the wrapper of CKEditor, in the email body composer.
// Any keypress from there should not be considered a global shortcut
app.use(VueShortKey, { prevent: ['input', 'textarea', '.message-editor *'] })

app.config.globalProperties.t = t
app.config.globalProperties.n = n
app.mount('#content')
