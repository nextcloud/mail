/*!
 * SPDX-FileCopyrightText: 2020 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { convertAxiosError } from '../../../errors/convert.js'
import CouldNotConnectError from '../../../errors/CouldNotConnectError.js'
import MailboxNotCachedError from '../../../errors/MailboxNotCachedError.js'

describe('convert error', () => {
	it('ignores errors without a response', () => {
		const error = {} // no response

		const result = convertAxiosError(error)

		expect(result instanceof Error).toEqual(false)
		expect(result).toEqual(error)
	})

	it('ignores errors it does not know', () => {
		const error = {
			response: {
				headers: {},
				status: 400,
				data: {},
			},
		}

		const result = convertAxiosError(error)

		expect(result instanceof Error).toEqual(false)
		expect(result).toEqual(error)
	})

	it('converts known exceptions to errors', () => {
		const error = {
			response: {
				headers: {
					'x-mail-response': '1',
				},
				status: 400,
				data: {
					status: 'fail',
					data: {
						type: 'OCA\\Mail\\Exception\\MailboxLockedException',
					},
				},
			},
		}

		const result = convertAxiosError(error)

		expect(result instanceof Error).toEqual(true)
	})

	it('converts a mailbox that is not cached', () => {
		const error = {
			response: {
				headers: {
					'x-mail-response': '1',
				},
				status: 428,
				data: {
					status: 'fail',
					data: {
						message: '13 is not cached',
						type: 'OCA\\Mail\\Exception\\MailboxNotCachedException',
					},
				},
			},
		}

		const result = convertAxiosError(error)

		expect(result instanceof MailboxNotCachedError).toEqual(true)
	})

	it('keeps the reason why an account could not connect', () => {
		const error = {
			response: {
				headers: {
					'x-mail-response': '1',
				},
				status: 503,
				data: {
					status: 'fail',
					data: {
						message: 'Connection to IMAP at imap.mail.test:993 failed.',
						type: 'OCA\\Mail\\Exception\\CouldNotConnectException',
						reason: 'CONNECTION_ERROR',
					},
				},
			},
		}

		const result = convertAxiosError(error)

		expect(result).toBeInstanceOf(CouldNotConnectError)
		expect(result.message).toBe('Connection to IMAP at imap.mail.test:993 failed.')
		expect(result.reason).toBe('CONNECTION_ERROR')
	})
})
