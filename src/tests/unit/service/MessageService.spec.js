/**
 * SPDX-FileCopyrightText: 2025 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import * as MessageService from '../../../service/MessageService.js'

vi.mock('@nextcloud/axios')
vi.mock('@nextcloud/router')

describe('service/MessageService test suite', () => {
	afterEach(() => {
		vi.clearAllMocks()
	})

	it('should include a given cache buster as a URL parameter', async () => {
		generateUrl.mockReturnValueOnce('/generated-url')
		axios.get.mockResolvedValueOnce({ data: [] })

		await MessageService.fetchEnvelopes(
			13, // account id
			21, // mailbox id
			undefined, // query
			undefined, // cursor
			undefined, // limit
			undefined, // sort ordre
			undefined, // layout
			'abcdef123', // cache buster
		)

		expect(axios.get).toHaveBeenCalledWith('/generated-url', {
			params: {
				mailboxId: 21,
				v: 'abcdef123',
			},
		})
	})

	it('should not include a cache buster by default', async () => {
		generateUrl.mockReturnValueOnce('/generated-url')
		axios.get.mockResolvedValueOnce({ data: [] })

		await MessageService.fetchEnvelopes(
			13, // account id
			21, // mailbox id
		)

		expect(axios.get).toHaveBeenCalledWith('/generated-url', {
			params: {
				mailboxId: 21,
			},
		})
	})

	it('should send the list view with a sync request', async () => {
		generateUrl.mockReturnValueOnce('/generated-url')
		axios.post.mockResolvedValueOnce({ status: 200, data: { newMessages: [], changedMessages: [], vanishedMessages: [], stats: {} } })

		await MessageService.syncEnvelopes(13, 21, [1], undefined, undefined, false, 'newest', 'threaded')

		expect(axios.post).toHaveBeenCalledWith('/generated-url', expect.objectContaining({ view: 'threaded' }))
	})

	it('should send the sync marker and the IDs to refresh and return the sync state', async () => {
		generateUrl.mockReturnValueOnce('/generated-url')
		axios.post.mockResolvedValueOnce({ status: 200, data: { newMessages: [], changedMessages: [], vanishedMessages: [], stats: {}, syncedAt: 2000, unreadThreadIds: [1] } })

		const result = await MessageService.syncEnvelopes(13, 21, [1, 2], undefined, undefined, false, 'newest', 'threaded', 1000, [2])

		expect(axios.post).toHaveBeenCalledWith('/generated-url', expect.objectContaining({ changedSince: 1000, refreshIds: [2] }))
		expect(result).toEqual(expect.objectContaining({ syncedAt: 2000, unreadThreadIds: [1] }))
	})
})
