/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { createPinia, setActivePinia } from 'pinia'
import * as MessageService from '../../../service/MessageService.js'
import { UNIFIED_INBOX_ID } from '../../../store/constants.js'
import useMainStore from '../../../store/mainStore.js'

vi.mock('../../../service/MessageService.js')
vi.mock('../../../util/normalization.js', () => ({
	__esModule: true,
	normalizedEnvelopeListId: vi.fn(() => ''),
}))

describe('sync account authentication filtering', () => {
	let store

	const addAccountWithInbox = (account, mailboxId) => {
		store.addAccountMutation(account)
		store.addMailboxMutation({
			account,
			mailbox: {
				name: 'INBOX',
				databaseId: mailboxId,
				specialRole: 'inbox',
			},
		})
	}

	beforeEach(() => {
		setActivePinia(createPinia())
		store = useMainStore()

		addAccountWithInbox({
			id: 13,
			canAuthenticateImap: false,
		}, 11)
		addAccountWithInbox({
			id: 26,
			canAuthenticateImap: true,
		}, 21)
	})

	afterEach(() => {
		vi.clearAllMocks()
	})

	it('skips accounts that cannot authenticate IMAP during unified sync', async () => {
		MessageService.syncEnvelopes.mockResolvedValue({
			newMessages: [],
			changedMessages: [],
			vanishedMessages: [],
			stats: { unread: 0 },
		})

		await store.syncEnvelopes({ mailboxId: UNIFIED_INBOX_ID })

		expect(MessageService.syncEnvelopes).toHaveBeenCalledTimes(1)
		expect(MessageService.syncEnvelopes.mock.calls[0][0]).toBe(26)
		expect(MessageService.syncEnvelopes.mock.calls[0][1]).toBe(21)
	})

	it('skips accounts that cannot authenticate IMAP during inbox sync', async () => {
		store.fetchEnvelopes = vi.fn(async () => {})
		store.syncEnvelopes = vi.fn(async () => {})

		await store.syncInboxes()

		expect(store.fetchEnvelopes).toHaveBeenCalledTimes(1)
		expect(store.fetchEnvelopes).toHaveBeenCalledWith({
			mailboxId: 21,
		})
		expect(store.syncEnvelopes).toHaveBeenCalledTimes(1)
		expect(store.syncEnvelopes).toHaveBeenCalledWith({
			mailboxId: 21,
		})
	})
})
