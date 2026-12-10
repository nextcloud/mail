/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import {
	CONSENT_ABORTED,
	CONSENT_FAILED,
	getUserConsent,
	POPUP_MESSAGE_DONE,
	POPUP_MESSAGE_FAILED,
} from '../../../integration/oauth.js'

describe('getUserConsent', () => {
	let popup

	beforeEach(() => {
		popup = {
			closed: false,
			focus: vi.fn(),
			close: vi.fn(() => {
				popup.closed = true
			}),
		}
		vi.spyOn(window, 'open').mockReturnValue(popup)
	})

	afterEach(() => {
		vi.restoreAllMocks()
		vi.useRealTimers()
	})

	it('resolves when the popup reports success', async () => {
		const consent = getUserConsent('https://login.example.com/authorize')

		window.dispatchEvent(new MessageEvent('message', { data: POPUP_MESSAGE_DONE }))

		await expect(consent).resolves.toBeUndefined()
		expect(popup.close).toHaveBeenCalled()
	})

	it('rejects when the popup reports a failed authorization', async () => {
		const consent = getUserConsent('https://login.example.com/authorize')

		window.dispatchEvent(new MessageEvent('message', { data: POPUP_MESSAGE_FAILED }))

		await expect(consent).rejects.toThrow(CONSENT_FAILED)
		expect(popup.close).toHaveBeenCalled()
	})

	it('rejects when the user closes the popup', async () => {
		vi.useFakeTimers()
		const consent = getUserConsent('https://login.example.com/authorize')

		popup.closed = true
		vi.advanceTimersByTime(200)

		await expect(consent).rejects.toThrow(CONSENT_ABORTED)
	})
})
