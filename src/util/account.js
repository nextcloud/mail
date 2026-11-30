/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { t } from '@nextcloud/l10n'

/**
 * Whether the server settings of the account can be changed in Mail.
 * Provisioned and delegated accounts are configured elsewhere.
 *
 * @param {object} account the account to check
 * @return {boolean}
 */
export function hasServerSettings(account) {
	return !account.provisioningId && !account.isDelegated
}

/**
 * Why Mail couldn't connect to a mail server, worded for the user
 *
 * @param {string|undefined} reason the reason the server reported, e.g. CONNECTION_ERROR
 * @param {'IMAP'|'SMTP'|'JMAP'} service the mail server that failed
 * @return {string}
 */
export function connectionErrorMessage(reason, service) {
	const byService = (imap, smtp, jmap) => ({ IMAP: imap, SMTP: smtp, JMAP: jmap })[service]
	switch (reason) {
		case 'CONNECTION_ERROR':
			return byService(t('mail', 'IMAP server is not reachable'), t('mail', 'SMTP server is not reachable'), t('mail', 'JMAP server is not reachable'))
		case 'AUTHENTICATION_WRONG_PASSWORD':
			return byService(t('mail', 'IMAP username or password is wrong'), t('mail', 'SMTP username or password is wrong'), t('mail', 'JMAP username or password is wrong'))
		case 'AUTHENTICATION_DENIED':
		case 'AUTHORIZATION':
			return byService(t('mail', 'IMAP server denied authentication'), t('mail', 'SMTP server denied authentication'), t('mail', 'JMAP server denied authentication'))
		case 'AUTHENTICATION':
			// JMAP doesn't report this reason, so it gets the generic message
			return byService(t('mail', 'IMAP authentication error'), t('mail', 'SMTP authentication error'), t('mail', 'JMAP connection failed'))
		default:
			return byService(t('mail', 'IMAP connection failed'), t('mail', 'SMTP connection failed'), t('mail', 'JMAP connection failed'))
	}
}
