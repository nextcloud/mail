/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { createTestingPinia } from '@pinia/testing'
import { createLocalVue, mount } from '@vue/test-utils'
import { PiniaVuePlugin, setActivePinia } from 'pinia'
import NewMessageButtonHeader from '../../../components/NewMessageButtonHeader.vue'
import Nextcloud from '../../../mixins/Nextcloud.js'
import useMainStore from '../../../store/mainStore.js'

const localVue = createLocalVue()
localVue.use(PiniaVuePlugin)
localVue.mixin(Nextcloud)

const flushPromises = () => new Promise((resolve) => setTimeout(resolve))

describe('NewMessageButtonHeader', () => {
	let store

	beforeEach(() => {
		setActivePinia(createTestingPinia())
		store = useMainStore()

		store.getMailbox = vi.fn().mockReturnValue({ databaseId: 5, accountId: 1 })
	})

	const mountHeader = () => mount(NewMessageButtonHeader, {
		localVue,
		mocks: {
			$route: { name: 'mailbox', params: { mailboxId: 5 } },
		},
	})

	it.each([
		[false, 1],
		[true, 0],
	])('refreshes the folders only if the account can connect (error: %s)', async (error, calls) => {
		store.getAccount = vi.fn().mockReturnValue({ id: 1, error })
		const view = mountHeader()

		await view.find('.refresh__button').trigger('click')
		await flushPromises()

		expect(store.syncEnvelopes).toHaveBeenCalledWith({ mailboxId: 5 })
		expect(store.syncMailboxesForAccount).toHaveBeenCalledTimes(calls)
	})
})
