/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import { translateMessage } from '../../../service/AiIntergrationsService.js'

vi.mock('@nextcloud/axios')
vi.mock('@nextcloud/router')

describe('translateMessage', () => {
	beforeEach(() => {
		vi.clearAllMocks()
		generateUrl.mockReturnValue('/translation-url')
	})

	it('returns translated text', async () => {
		axios.post.mockResolvedValueOnce({ data: { data: 'Hello world' } })

		const translation = await translateMessage(42, 'de', 'en')

		expect(translation).toBe('Hello world')
		expect(axios.post).toHaveBeenCalledWith('/translation-url', { fromLanguage: 'de', toLanguage: 'en' })
	})

	it.each([422, 503])('preserves the HTTP %s rejection and backend message', async (status) => {
		const error = new Error('Request failed')
		error.response = {
			status,
			data: { message: 'Translation is unavailable' },
			headers: {},
		}
		axios.post.mockRejectedValueOnce(error)

		await expect(translateMessage(42, 'de', 'en')).rejects.toBe(error)
	})

	it('preserves network failures', async () => {
		const error = new Error('Network error')
		axios.post.mockRejectedValueOnce(error)

		await expect(translateMessage(42, 'de', 'en')).rejects.toBe(error)
	})
})
