/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import { createPinia, setActivePinia } from 'pinia'
import { fetchSenderTrust, SENDER_TRUST_TIMEOUT } from '../../../service/TrustedSenderService.js'
import useMainStore from '../../../store/mainStore.js'

vi.mock('@nextcloud/axios')
vi.mock('@nextcloud/router')

describe('service/TrustedSenderService test suite', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		generateUrl.mockReturnValueOnce('/generated-url')
	})

	afterEach(() => {
		vi.clearAllMocks()
	})

	it.each([true, false])('tells whether the sender of a message is trusted: %s', async (trusted) => {
		axios.get.mockResolvedValueOnce({ data: { trusted } })

		expect(await fetchSenderTrust(1)).toBe(trusted)
		expect(generateUrl).toHaveBeenCalledWith('/apps/mail/api/messages/{id}/sender-trust', { id: 1 })
		expect(axios.get).toHaveBeenCalledWith('/generated-url', { timeout: SENDER_TRUST_TIMEOUT })
	})

	it('does not take any other response for a trusted sender', async () => {
		axios.get.mockResolvedValueOnce({ data: '<html></html>' })

		expect(await fetchSenderTrust(1)).toBe(false)
	})

	it('notices an expired session', async () => {
		const error = { response: { status: 401, data: { message: 'Current user is not logged in' } } }
		axios.get.mockRejectedValueOnce(error)

		await expect(fetchSenderTrust(1)).rejects.toBe(error)
		expect(useMainStore().isExpiredSession).toBe(true)
	})
})
