/*!
 * SPDX-FileCopyrightText: 2022 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { t } from '@nextcloud/l10n'
import logger from '../logger.js'

export const CONSENT_BLOCKED = 'OAUTH_CONSENT_BLOCKED'
export const CONSENT_ABORTED = 'OAUTH_CONSENT_ABORTED'
export const CONSENT_FAILED = 'OAUTH_CONSENT_FAILED'

export const POPUP_MESSAGE_DONE = 'DONE'
export const POPUP_MESSAGE_FAILED = 'FAILED'

export function openConsentWindow(url = '') {
	const ssoWindow = window.open(
		url,
		t('mail', 'Connect OAUTH2 account'),
		'toolbar=no, menubar=no, width=600, height=700',
	)
	if (!ssoWindow) {
		throw new Error(CONSENT_BLOCKED)
	}
	return ssoWindow
}

export async function getUserConsent(redirectUrl, openedWindow = null) {
	let ssoWindow = openedWindow
	if (!ssoWindow) {
		ssoWindow = openConsentWindow(redirectUrl)
	} else if (ssoWindow.closed) {
		throw new Error(CONSENT_ABORTED)
	} else {
		ssoWindow.location.href = redirectUrl
	}
	ssoWindow.focus()
	await new Promise((resolve, reject) => {
		window.addEventListener('message', (event) => {
			const { data } = event
			logger.debug('Child window message received', { event })

			if (data === POPUP_MESSAGE_DONE) {
				logger.info('OAUTH2 user consent given')
				ssoWindow.close()
				resolve()
			} else if (data === POPUP_MESSAGE_FAILED) {
				logger.warn('OAUTH2 authorization failed')
				ssoWindow.close()
				reject(new Error(CONSENT_FAILED))
			}
		})
		const windowClosedTimer = setInterval(() => {
			if (ssoWindow.closed) {
				clearInterval(windowClosedTimer)
				reject(new Error(CONSENT_ABORTED))
			}
		}, 200)
	})
}
