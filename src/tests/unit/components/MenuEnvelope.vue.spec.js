/*!
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { createPinia, setActivePinia } from 'pinia'
import MenuEnvelope from '../../../components/MenuEnvelope.vue'
import useMainStore from '../../../store/mainStore.js'

vi.mock('@nextcloud/dialogs')

describe('MenuEnvelope', () => {
	let store

	beforeEach(() => {
		setActivePinia(createPinia())
		store = useMainStore()
		store.accountsUnmapped[42] = { junkMailboxId: 10 }
		store.mailboxes[1] = { databaseId: 1, specialRole: 'inbox' }
		store.mailboxes[5] = { databaseId: 5, specialRole: 'junk' }
	})

	const isJunk = (envelope) => MenuEnvelope.computed.isJunk.call({ mainStore: store, envelope })

	it('requests navigation when snoozing a message', async () => {
		const context = {
			mainStore: { snoozeMessage: vi.fn() },
			account: { snoozeMailboxId: 5 },
			envelope: { databaseId: 3 },
			$emit: vi.fn(),
		}

		await MenuEnvelope.methods.onSnooze.call(context, 1692200926180)

		expect(context.$emit).toHaveBeenCalledWith('delete', 3)
	})

	it('treats an unflagged message in the junk mailbox as junk', () => {
		const envelope = { accountId: 42, mailboxId: 5, flags: { $junk: false } }

		expect(isJunk(envelope)).toBe(true)
	})

	it('does not treat an unflagged message in the inbox as junk', () => {
		const envelope = { accountId: 42, mailboxId: 1, flags: { $junk: false } }

		expect(isJunk(envelope)).toBe(false)
	})

	it('treats a flagged message in the inbox as junk', () => {
		const envelope = { accountId: 42, mailboxId: 1, flags: { $junk: true } }

		expect(isJunk(envelope)).toBe(true)
	})

	describe('isSieveEnabled', () => {
		it('is false for an account without Sieve', () => {
			expect(MenuEnvelope.computed.isSieveEnabled.call({ account: { sieveEnabled: false } })).toBe(false)
		})

		it('is true for an account with Sieve', () => {
			expect(MenuEnvelope.computed.isSieveEnabled.call({ account: { sieveEnabled: true } })).toBe(true)
		})
	})
})
