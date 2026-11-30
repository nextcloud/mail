/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { createLocalVue, shallowMount } from '@vue/test-utils'
import { createPinia, PiniaVuePlugin, setActivePinia } from 'pinia'
import ErrorMessage from '../../../components/Error.vue'
import Mailbox from '../../../components/Mailbox.vue'
import MailboxLockedError from '../../../errors/MailboxLockedError.js'
import MailboxNotCachedError from '../../../errors/MailboxNotCachedError.js'
import Nextcloud from '../../../mixins/Nextcloud.js'
import useMainStore from '../../../store/mainStore.js'

const localVue = createLocalVue()
localVue.use(PiniaVuePlugin)
localVue.mixin(Nextcloud)

async function flushPromises() {
	for (let i = 0; i < 20; i++) {
		await Promise.resolve()
	}
}

describe('Mailbox', () => {
	let store

	beforeEach(() => {
		setActivePinia(createPinia())

		store = useMainStore()
		store.hasFetchedInitialEnvelopes = true
		store.getEnvelopes = vi.fn().mockReturnValue([{ databaseId: 1 }])
		store.getRecursiveMailboxIterator = vi.fn().mockReturnValue([])
		store.setHasFetchedInitialEnvelopesMutation = vi.fn()
		store.fetchEnvelopes = vi.fn().mockResolvedValue([])
		store.syncEnvelopes = vi.fn().mockResolvedValue([])
		store.updateSyncTimestamp = vi.fn()
		store.fetchNextEnvelopePage = vi.fn()
	})

	afterEach(() => {
		vi.useRealTimers()
		vi.restoreAllMocks()
	})

	function mountMailbox(propsData = {}) {
		return shallowMount(Mailbox, {
			propsData: {
				account: { id: 4 },
				mailbox: { databaseId: 22, accountId: 4 },
				bus: { on: vi.fn(), off: vi.fn() },
				searchQuery: 'is:pi-other',
				...propsData,
			},
			localVue,
			mocks: {
				$route: { params: { mailboxId: 22 } },
				$router: { push: vi.fn() },
			},
		})
	}

	it.each([
		[undefined, 1],
		[true, 0],
	])('prefetches the other folders only if the account can connect (error: %s)', async (error, calls) => {
		const account = { id: 4, error, mailboxes: [22] }
		store.hasFetchedInitialEnvelopes = false
		const view = mountMailbox({ account })
		await flushPromises()

		expect(store.getRecursiveMailboxIterator).toHaveBeenCalledTimes(calls)
		expect(store.setHasFetchedInitialEnvelopesMutation).toHaveBeenCalledWith(true)
		view.destroy()
	})

	it.each([
		[undefined, 1],
		[true, 0],
	])('prefetches the other folders of the unified account only if every account can connect (error: %s)', async (error, calls) => {
		store.hasFetchedInitialEnvelopes = false
		store.accountsUnmapped = {
			1: { id: 1, error, mailboxes: [5] },
			4: { id: 4, mailboxes: [6] },
			7: { id: 7, error: true, mailboxes: [] },
		}
		store.accountList = [1, 4, 7]
		const view = mountMailbox({ account: { id: 'unified', isUnified: true } })
		await flushPromises()

		expect(store.getRecursiveMailboxIterator).toHaveBeenCalledTimes(calls)
		view.destroy()
	})

	describe('mount', () => {
		it('loads a section that mounts after the first folder without syncing it', async () => {
			store.getEnvelopes = vi.fn().mockReturnValue([])

			mountMailbox()
			await flushPromises()

			expect(store.fetchEnvelopes).toHaveBeenCalledWith({ mailboxId: 22, query: 'is:pi-other', limit: 20 })
			expect(store.syncEnvelopes).not.toHaveBeenCalled()
			expect(store.getRecursiveMailboxIterator).not.toHaveBeenCalled()
			expect(store.setHasFetchedInitialEnvelopesMutation).not.toHaveBeenCalled()
		})

		it('does not reload a section whose list is already in the store', async () => {
			mountMailbox()
			await flushPromises()

			expect(store.fetchEnvelopes).not.toHaveBeenCalled()
			expect(store.syncEnvelopes).not.toHaveBeenCalled()
		})

		it('checks the list of its own search when deciding to load', async () => {
			store.getEnvelopes = vi.fn().mockImplementation((mailboxId, query) => (query === undefined ? [{ databaseId: 1 }] : []))

			mountMailbox()
			await flushPromises()

			expect(store.fetchEnvelopes).toHaveBeenCalledWith({ mailboxId: 22, query: 'is:pi-other', limit: 20 })
		})

		it('prefetches the other folders on the initial mount only', async () => {
			store.hasFetchedInitialEnvelopes = false
			store.getEnvelopes = vi.fn().mockReturnValue([])

			mountMailbox()
			await flushPromises()

			expect(store.fetchEnvelopes).toHaveBeenCalledWith({ mailboxId: 22, query: 'is:pi-other', limit: 20 })
			expect(store.syncEnvelopes).toHaveBeenCalledWith({ mailboxId: 22, query: 'is:pi-other', init: false })
			expect(store.getRecursiveMailboxIterator).toHaveBeenCalledWith(4)
			expect(store.setHasFetchedInitialEnvelopesMutation).toHaveBeenCalledWith(true)
		})

		it('does not initialize an uncached folder that mounts later and shows no error', async () => {
			store.getEnvelopes = vi.fn().mockReturnValue([])
			store.fetchEnvelopes = vi.fn().mockRejectedValue(new MailboxNotCachedError('22 is not cached'))
			store.syncEnvelopes = vi.fn().mockReturnValue(new Promise(() => {}))

			const view = mountMailbox()
			await flushPromises()

			expect(store.fetchEnvelopes).toHaveBeenCalledTimes(1)
			expect(store.syncEnvelopes).not.toHaveBeenCalled()
			expect(view.vm.error).toBe(false)
			expect(view.vm.loadingCacheInitialization).toBe(false)
			expect(view.findComponent(ErrorMessage).exists()).toBe(false)
		})

		it('does not request a locked folder again after a later mount', async () => {
			vi.useFakeTimers({ toFake: ['setTimeout', 'setInterval'] })
			store.getEnvelopes = vi.fn().mockReturnValue([])
			store.fetchEnvelopes = vi.fn().mockRejectedValue(new MailboxLockedError('22 is locked'))

			const view = mountMailbox()
			await flushPromises()
			view.destroy()
			await vi.advanceTimersByTimeAsync(50000)

			expect(store.fetchEnvelopes).toHaveBeenCalledTimes(1)
		})

		it('shows no error when the load of a later-mounted section fails', async () => {
			store.getEnvelopes = vi.fn().mockReturnValue([])
			store.fetchEnvelopes = vi.fn().mockRejectedValue(new Error('network'))

			const view = mountMailbox()
			await flushPromises()

			expect(view.vm.error).toBe(false)
			expect(view.vm.loadingEnvelopes).toBe(false)
			expect(store.syncEnvelopes).not.toHaveBeenCalled()
			expect(view.findComponent(ErrorMessage).exists()).toBe(false)
		})

		it('shows the skeleton while the cached messages of a later-mounted section load', async () => {
			let resolveFetch
			store.getEnvelopes = vi.fn().mockReturnValue([])
			store.fetchEnvelopes = vi.fn().mockReturnValue(new Promise((resolve) => {
				resolveFetch = resolve
			}))

			const view = mountMailbox()
			await flushPromises()
			expect(view.vm.loadingEnvelopes).toBe(true)

			resolveFetch([])
			await flushPromises()

			expect(view.vm.loadingEnvelopes).toBe(false)
		})

		it('keeps the skeleton of the next folder when a later-mounted load finishes first', async () => {
			let resolveFirst
			store.getEnvelopes = vi.fn().mockReturnValue([])
			store.fetchEnvelopes = vi.fn().mockImplementation(({ mailboxId }) => (mailboxId === 22
				? new Promise((resolve) => {
						resolveFirst = resolve
					})
				: new Promise(() => {})))

			const view = mountMailbox()
			await view.setProps({ mailbox: { databaseId: 23, accountId: 4 } })
			resolveFirst([])
			await flushPromises()

			expect(view.vm.loadingEnvelopes).toBe(true)
		})
	})
})
