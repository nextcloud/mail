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

const envelopes = [
	{ databaseId: 1, mailboxId: 22 },
	{ databaseId: 2, mailboxId: 22 },
	{ databaseId: 3, mailboxId: 22 },
	{ databaseId: 4, mailboxId: 22 },
	{ databaseId: 5, mailboxId: 22 },
]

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

	function mountMailbox(propsData = {}, { threadId, envelopeList } = {}) {
		if (envelopeList) {
			store.getEnvelopes = vi.fn().mockReturnValue(envelopeList)
		}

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
				// Route params are strings in the real app
				$route: { params: { mailboxId: 22, threadId } },
				$router: { push: vi.fn() },
			},
		})
	}

	it('prefetches no envelopes of a non-selectable mailbox', async () => {
		store.hasFetchedInitialEnvelopes = false
		store.getRecursiveMailboxIterator = vi.fn().mockReturnValue([
			{ databaseId: 23, isSubscribed: true, attributes: [] },
			{ databaseId: 24, isSubscribed: true, attributes: ['\\noselect'] },
		])

		const view = mountMailbox()
		await flushPromises()

		expect(store.fetchEnvelopes).toHaveBeenCalledWith(expect.objectContaining({ mailboxId: 23 }))
		expect(store.fetchEnvelopes).not.toHaveBeenCalledWith(expect.objectContaining({ mailboxId: 24 }))
		view.destroy()
	})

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

	it('initializes an uncached folder and then loads its messages', async () => {
		store.fetchEnvelopes = vi.fn()
			.mockRejectedValueOnce(new MailboxNotCachedError('22 is not cached'))
			.mockResolvedValue([])
		const view = mountMailbox()

		await view.vm.loadEnvelopes()

		expect(store.syncEnvelopes).toHaveBeenCalledWith({ mailboxId: 22, query: 'is:pi-other', init: true })
		expect(store.fetchEnvelopes).toHaveBeenCalledTimes(2)
		expect(view.vm.syncedMailboxes.has('22is:pi-other')).toBe(true)
		expect(view.vm.loadingCacheInitialization).toBe(false)
		expect(view.vm.error).toBe(false)
	})

	it('loads the messages when another section is already initializing the folder', async () => {
		store.fetchEnvelopes = vi.fn()
			.mockRejectedValueOnce(new MailboxNotCachedError('22 is not cached'))
			.mockResolvedValue([])
		store.syncEnvelopes.mockRejectedValue(new MailboxLockedError('22 is already being synced'))
		const view = mountMailbox()

		await view.vm.loadEnvelopes()

		expect(store.syncEnvelopes).toHaveBeenCalledTimes(1)
		expect(store.fetchEnvelopes).toHaveBeenCalledTimes(2)
		expect(view.vm.loadingCacheInitialization).toBe(false)
		expect(view.vm.error).toBe(false)
	})

	it('shows an error when the initialization fails otherwise', async () => {
		store.fetchEnvelopes = vi.fn()
			.mockRejectedValueOnce(new MailboxNotCachedError('22 is not cached'))
			.mockResolvedValue([])
		const error = new Error('server error')
		store.syncEnvelopes.mockRejectedValue(error)
		const view = mountMailbox()

		await view.vm.loadEnvelopes()

		expect(store.fetchEnvelopes).toHaveBeenCalledTimes(1)
		expect(view.vm.error).toBe(error)
		expect(view.vm.loadingCacheInitialization).toBe(false)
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

	describe('next and previous shortcuts', () => {
		const mountWithRows = async (threadId, rowIds = [1, 2, 3, 4, 5]) => {
			const view = mountMailbox({}, { threadId, envelopeList: envelopes })
			await flushPromises()
			const rows = {}
			for (const id of rowIds) {
				const row = document.createElement('li')
				row.setAttribute('data-envelope-id', String(id))
				row.scrollIntoView = vi.fn()
				view.element.appendChild(row)
				rows[id] = row
			}

			return { view, rows }
		}
		const scrolled = (rows) => Object.keys(rows).filter((id) => rows[id].scrollIntoView.mock.calls.length > 0)

		it('opens the next envelope and scrolls its row into view', async () => {
			const { view, rows } = await mountWithRows('2')

			await view.vm.handleShortcut({ srcKey: 'next' })

			expect(view.vm.$router.push).toHaveBeenCalledWith(expect.objectContaining({
				params: expect.objectContaining({ threadId: 3 }),
			}))
			expect(rows[3].scrollIntoView).toHaveBeenCalledTimes(1)
			expect(rows[3].scrollIntoView).toHaveBeenCalledWith({ block: 'nearest', container: 'nearest' })
			expect(scrolled(rows)).toEqual(['3'])
		})

		it('opens the previous envelope and scrolls its row into view', async () => {
			const { view, rows } = await mountWithRows('2')

			await view.vm.handleShortcut({ srcKey: 'prev' })

			expect(view.vm.$router.push).toHaveBeenCalledWith(expect.objectContaining({
				params: expect.objectContaining({ threadId: 1 }),
			}))
			expect(scrolled(rows)).toEqual(['1'])
		})

		it('does nothing at the tail of the list', async () => {
			const { view, rows } = await mountWithRows('5')

			await view.vm.handleShortcut({ srcKey: 'next' })

			expect(view.vm.$router.push).not.toHaveBeenCalled()
			expect(scrolled(rows)).toEqual([])
		})

		it('does nothing at the head of the list', async () => {
			const { view, rows } = await mountWithRows('1')

			await view.vm.handleShortcut({ srcKey: 'prev' })

			expect(view.vm.$router.push).not.toHaveBeenCalled()
			expect(scrolled(rows)).toEqual([])
		})

		it('still opens the envelope when its row is not rendered', async () => {
			const { view, rows } = await mountWithRows('2', [1, 2, 4, 5])

			await view.vm.handleShortcut({ srcKey: 'next' })

			expect(view.vm.$router.push).toHaveBeenCalledTimes(1)
			expect(scrolled(rows)).toEqual([])
		})

		it('ignores the shortcut when the current envelope is not in this list', async () => {
			const { view, rows } = await mountWithRows('99')

			await view.vm.handleShortcut({ srcKey: 'next' })

			expect(view.vm.$router.push).not.toHaveBeenCalled()
			expect(scrolled(rows)).toEqual([])
		})
	})

	describe('loadMore', () => {
		const mountForLoadMore = async () => {
			const view = mountMailbox({}, { envelopeList: [{ databaseId: 1 }] })
			await flushPromises()

			return view
		}

		it('disables the list transition while the next page loads and restores it afterwards', async () => {
			let resolveFetch
			store.fetchNextEnvelopePage = vi.fn().mockReturnValue(new Promise((resolve) => {
				resolveFetch = resolve
			}))
			const view = await mountForLoadMore()

			const loading = view.vm.loadMore()

			expect(store.fetchNextEnvelopePage).toHaveBeenCalledTimes(1)
			expect(view.vm.skipListTransition).toBe(true)

			resolveFetch([{ databaseId: 2 }])
			await loading
			await view.vm.$nextTick()

			expect(view.vm.skipListTransition).toBe(false)
			expect(view.vm.loadingMore).toBe(false)
		})

		it('restores the list transition when fetching the next page fails', async () => {
			store.fetchNextEnvelopePage = vi.fn().mockRejectedValue(new Error('offline'))
			const view = await mountForLoadMore()

			await view.vm.loadMore()
			await view.vm.$nextTick()

			expect(view.vm.skipListTransition).toBe(false)
			expect(view.vm.loadingMore).toBe(false)
		})
	})

	it('loads further pages again after a sync added messages', async () => {
		store.syncEnvelopes.mockResolvedValue([{ databaseId: 1 }])
		const view = mountMailbox()
		view.vm.endReached = true

		await view.vm.sync()

		expect(view.vm.endReached).toBe(false)
	})

	it('keeps the end of the list after a sync without new messages', async () => {
		store.syncEnvelopes.mockResolvedValue([])
		const view = mountMailbox()
		view.vm.endReached = true

		await view.vm.sync()

		expect(view.vm.endReached).toBe(true)
	})
})
