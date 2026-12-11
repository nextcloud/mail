/*!
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { connectionErrorMessage, hasServerSettings } from '../../../util/account.js'

describe('hasServerSettings', () => {
	it.each([
		['an IMAP account', { protocol: 'imap' }, true],
		['a provisioned account', { protocol: 'imap', provisioningId: 3 }, false],
		['a delegated account', { protocol: 'imap', isDelegated: true }, false],
		['a JMAP account', { protocol: 'jmap' }, true],
	])('is %s for %s', (_, account, expected) => {
		expect(hasServerSettings(account)).toBe(expected)
	})
})

describe('connectionErrorMessage', () => {
	it.each([
		['CONNECTION_ERROR', 'IMAP', 'IMAP server is not reachable'],
		['CONNECTION_ERROR', 'SMTP', 'SMTP server is not reachable'],
		['AUTHENTICATION_WRONG_PASSWORD', 'IMAP', 'IMAP username or password is wrong'],
		['AUTHENTICATION_WRONG_PASSWORD', 'SMTP', 'SMTP username or password is wrong'],
		['AUTHENTICATION_DENIED', 'IMAP', 'IMAP server denied authentication'],
		['AUTHENTICATION_DENIED', 'SMTP', 'SMTP server denied authentication'],
		['AUTHORIZATION', 'IMAP', 'IMAP server denied authentication'],
		['AUTHENTICATION', 'IMAP', 'IMAP authentication error'],
		['AUTHENTICATION', 'SMTP', 'SMTP authentication error'],
		['OTHER', 'IMAP', 'IMAP connection failed'],
		['OTHER', 'SMTP', 'SMTP connection failed'],
		[undefined, 'IMAP', 'IMAP connection failed'],
		['CONNECTION_ERROR', 'JMAP', 'JMAP server is not reachable'],
		['AUTHENTICATION_WRONG_PASSWORD', 'JMAP', 'JMAP username or password is wrong'],
		['AUTHENTICATION_DENIED', 'JMAP', 'JMAP server denied authentication'],
		['AUTHENTICATION', 'JMAP', 'JMAP connection failed'],
		['OTHER', 'JMAP', 'JMAP connection failed'],
	])('words %s of the %s server', (reason, service, expected) => {
		expect(connectionErrorMessage(reason, service)).toBe(expected)
	})
})
