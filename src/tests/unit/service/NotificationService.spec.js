/*!
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { getCapabilities } from '@nextcloud/capabilities'
import { serverNotifiesNewMessages } from '../../../service/NotificationService.js'

vi.mock('@nextcloud/capabilities', () => ({
	getCapabilities: vi.fn(),
}))

describe('service/NotificationService', () => {
	afterEach(() => {
		vi.clearAllMocks()
	})

	describe('serverNotifiesNewMessages', () => {
		it('is true when enabled and the notifications app is available', () => {
			getCapabilities.mockReturnValue({ notifications: { 'ocs-endpoints': [] } })

			expect(serverNotifiesNewMessages('true')).toBe(true)
		})

		it('treats a missing preference as enabled', () => {
			getCapabilities.mockReturnValue({ notifications: { 'ocs-endpoints': [] } })

			expect(serverNotifiesNewMessages(undefined)).toBe(true)
		})

		it('is false when the user turned notifications off', () => {
			getCapabilities.mockReturnValue({ notifications: { 'ocs-endpoints': [] } })

			expect(serverNotifiesNewMessages('false')).toBe(false)
		})

		it('is false without the notifications app', () => {
			getCapabilities.mockReturnValue({})

			expect(serverNotifiesNewMessages('true')).toBe(false)
		})
	})
})
