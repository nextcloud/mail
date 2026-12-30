/*!
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { flushPromises, shallowMount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import ErrorMessage from '../../../components/Error.vue'
import Mailbox from '../../../components/Mailbox.vue'
import MailboxLockedError from '../../../errors/MailboxLockedError.js'
import MailboxNotCachedError from '../../../errors/MailboxNotCachedError.js'
import Nextcloud from '../../../mixins/Nextcloud.js'
import { UNIFIED_ACCOUNT_ID, UNIFIED_INBOX_ID } from '../../../store/constants.js'
import useMainStore from '../../../store/mainStore.js'

vi.mock('../../../directives/drag-and-drop/util/dragEventBus.js', () => ({
	default: { on: vi.fn(), off: vi.fn(), emit: vi.fn() },
}))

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
		store.fetchEnvelopes = vi.fn()
			.mockRejectedValueOnce(new MailboxNotCachedError('22 is not cached'))
			.mockResolvedValue([])
		store.syncEnvelopes = vi.fn()
		store.mailboxes[22] = { databaseId: 22, accountId: 4 }
		store.mailboxes[23] = { databaseId: 23, accountId: 4 }
		store.updateSyncTimestamp = vi.fn()
		store.fetchNextEnvelopes = vi.fn()
	})

	afterEach(() => {
		vi.useRealTimers()
		vi.restoreAllMocks()
	})

	function mountMailbox({ threadId, envelopeList, bus, errorHandler, ...props } = {}) {
		if (envelopeList) {
			store.getEnvelopes = vi.fn().mockReturnValue(envelopeList)
		}

		return shallowMount(Mailbox, {
			props: {
				account: { id: 4 },
				mailbox: { databaseId: 22, accountId: 4 },
				bus: bus ?? { on: vi.fn(), off: vi.fn() },
				searchQuery: 'is:pi-other',
				...props,
			},
			global: {
				config: { errorHandler },
				mixins: [Nextcloud],
				mocks: {
					// Route params are strings in the real app
					$route: { params: { mailboxId: 22, threadId } },
					$router: { push: vi.fn() },
				},
			},
		})
	}

	/**
	 * Answers like the server for folder 22: not cached until its initialization finished, locked while it runs.
	 * An initial sync joins the one that is running, like the store does.
	 *
	 * @param {object} options server answers
	 * @param {Promise} options.initialization when the initialization finishes
	 * @param {Promise} options.messages the answer to a load once the folder is cached
	 */
	function serveUncachedFolder({ initialization = Promise.resolve(), messages = Promise.resolve([]) } = {}) {
		let state = 'uncached'
		store.fetchEnvelopes = vi.fn().mockImplementation(() => {
			if (state === 'uncached') {
				return Promise.reject(new MailboxNotCachedError('22 is not cached'))
			}
			if (state === 'initializing') {
				return Promise.reject(new MailboxLockedError('22 is locked'))
			}
			return messages
		})
		const initialize = async () => {
			await initialization
			state = 'cached'
			return []
		}
		store.syncEnvelopes = vi.fn().mockImplementation(({ mailboxId, init }) => {
			if (!init) {
				return Promise.resolve([])
			}
			if (!store.runningInitialSyncs.has(mailboxId)) {
				state = 'initializing'
				store.runningInitialSyncs.set(mailboxId, initialize().finally(() => store.runningInitialSyncs.delete(mailboxId)))
			}
			return store.runningInitialSyncs.get(mailboxId)
		})
	}

	it('prefetches no envelopes of a non-selectable mailbox', async () => {
		store.hasFetchedInitialEnvelopes = false
		store.getRecursiveMailboxIterator = vi.fn().mockReturnValue([
			{ databaseId: 23, isSubscribed: true, attributes: [] },
			{ databaseId: 24, isSubscribed: true, attributes: ['\\noselect'] },
		])

		mountMailbox()
		await flushPromises()

		expect(store.fetchEnvelopes).toHaveBeenCalledWith(expect.objectContaining({ mailboxId: 23 }))
		expect(store.fetchEnvelopes).not.toHaveBeenCalledWith(expect.objectContaining({ mailboxId: 24 }))
	})

	it('removes its bus handlers when unmounted', () => {
		const view = mountMailbox()
		const bus = view.props('bus')

		view.unmount()

		expect(bus.off.mock.calls).toEqual(bus.on.mock.calls)
	})

	it.each([
		[undefined, 1],
		[true, 0],
	])('prefetches the other folders only if the account can connect (error: %s)', async (error, calls) => {
		const account = { id: 4, error, mailboxes: [22] }
		store.hasFetchedInitialEnvelopes = false
		store.fetchEnvelopes = vi.fn().mockResolvedValue([])
		store.syncEnvelopes.mockResolvedValue([])
		const view = mountMailbox({ account })
		await flushPromises()

		expect(store.getRecursiveMailboxIterator).toHaveBeenCalledTimes(calls)
		expect(store.setHasFetchedInitialEnvelopesMutation).toHaveBeenCalledWith(true)
		view.unmount()
	})

	it.each([
		[undefined, 1],
		[true, 0],
	])('prefetches the other folders of the unified account only if every account can connect (error: %s)', async (error, calls) => {
		store.hasFetchedInitialEnvelopes = false
		store.fetchEnvelopes = vi.fn().mockResolvedValue([])
		store.syncEnvelopes.mockResolvedValue([])
		store.accountsUnmapped = {
			1: { id: 1, error, mailboxes: [5] },
			4: { id: 4, mailboxes: [6] },
			7: { id: 7, error: true, mailboxes: [] },
		}
		store.accountList = [1, 4, 7]
		const view = mountMailbox({ account: { id: 'unified', isUnified: true } })
		await flushPromises()

		expect(store.getRecursiveMailboxIterator).toHaveBeenCalledTimes(calls)
		view.unmount()
	})

	it('initializes an uncached folder and then loads its messages', async () => {
		store.syncEnvelopes.mockResolvedValue([])
		const view = mountMailbox()

		await view.vm.loadEnvelopes()

		expect(store.syncEnvelopes).toHaveBeenCalledWith({ mailboxId: 22, query: 'is:pi-other', init: true })
		expect(store.fetchEnvelopes).toHaveBeenCalledTimes(2)
		expect(view.vm.syncedMailboxes.has('22is:pi-other')).toBe(true)
		expect(view.vm.loadingCacheInitialization).toBe(false)
		expect(view.vm.error).toBe(false)
	})

	it('loads the messages when another section is already initializing the folder', async () => {
		store.syncEnvelopes.mockRejectedValue(new MailboxLockedError('22 is already being synced'))
		const view = mountMailbox()

		await view.vm.loadEnvelopes()

		expect(store.syncEnvelopes).toHaveBeenCalledTimes(1)
		expect(store.fetchEnvelopes).toHaveBeenCalledTimes(2)
		expect(view.vm.loadingCacheInitialization).toBe(false)
		expect(view.vm.error).toBe(false)
	})

	it('loads a unified list right after the running initialization of one of its folders', async () => {
		const initialization = Promise.withResolvers()
		const account = { id: 4 }
		store.addAccountMutation(account)
		store.addMailboxMutation({ account, mailbox: { name: 'INBOX', databaseId: 24, specialRole: 'inbox' } })
		store.runningInitialSyncs.set(24, initialization.promise)
		store.fetchEnvelopes = vi.fn()
			.mockRejectedValueOnce(new MailboxLockedError('24 is locked'))
			.mockResolvedValue([])
		const view = mountMailbox({ account: store.getAccount(UNIFIED_ACCOUNT_ID), mailbox: store.getMailbox(UNIFIED_INBOX_ID) })

		view.vm.loadEnvelopes()
		await flushPromises()
		const loadingDuringInitialization = view.vm.loadingCacheInitialization
		initialization.resolve([])
		await flushPromises()

		expect(loadingDuringInitialization).toBe(true)
		expect(store.fetchEnvelopes).toHaveBeenCalledTimes(2)
		expect(store.syncEnvelopes).not.toHaveBeenCalled()
		expect(view.vm.loadingCacheInitialization).toBe(false)
	})

	it('shows the error of a running initialization it waited for without initializing the folder again', async () => {
		const error = new Error('server error')
		const initialization = Promise.withResolvers()
		store.runningInitialSyncs.set(22, initialization.promise)
		store.fetchEnvelopes = vi.fn().mockRejectedValue(new MailboxLockedError('22 is locked'))
		const view = mountMailbox()

		view.vm.loadEnvelopes()
		await flushPromises()
		initialization.reject(error)
		await flushPromises()

		expect(view.vm.error).toBe(error)
		expect(store.fetchEnvelopes).toHaveBeenCalledTimes(1)
		expect(store.syncEnvelopes).not.toHaveBeenCalled()
		expect(view.vm.loadingCacheInitialization).toBe(false)
	})

	it('shows an error when the initialization fails otherwise', async () => {
		const error = new Error('server error')
		store.syncEnvelopes.mockRejectedValue(error)
		const view = mountMailbox()

		await view.vm.loadEnvelopes()

		expect(store.fetchEnvelopes).toHaveBeenCalledTimes(1)
		expect(view.vm.error).toBe(error)
		expect(view.vm.loadingCacheInitialization).toBe(false)
	})

	it('shows an error without retrying when the folder cannot be loaded', async () => {
		vi.useFakeTimers({ toFake: ['setTimeout', 'setInterval'] })
		const error = new Error('server error')
		store.fetchEnvelopes = vi.fn().mockRejectedValue(error)
		const view = mountMailbox()

		await view.vm.loadEnvelopes()
		await vi.advanceTimersByTimeAsync(15000)

		expect(store.fetchEnvelopes).toHaveBeenCalledTimes(1)
		expect(view.vm.error).toBe(error)
		expect(view.vm.loadingEnvelopes).toBe(false)
	})

	it('shows no skeleton while it loads a folder it has just initialized', async () => {
		serveUncachedFolder({ messages: new Promise(() => {}) })
		const view = mountMailbox()

		view.vm.loadEnvelopes()
		await flushPromises()

		expect(store.fetchEnvelopes).toHaveBeenCalledTimes(2)
		expect(view.vm.loadingEnvelopes).toBe(false)
	})

	it('does not sync a folder whose list was unmounted while it was loading', async () => {
		const load = Promise.withResolvers()
		store.fetchEnvelopes = vi.fn().mockImplementation(({ mailboxId }) => (mailboxId === 23 ? load.promise : Promise.resolve([])))
		const view = mountMailbox()

		await view.setProps({ mailbox: { databaseId: 23, accountId: 4 } })
		view.unmount()
		load.resolve([])
		await flushPromises()

		expect(store.syncEnvelopes).not.toHaveBeenCalled()
	})

	it('loads a folder right after its initialization when it was opened again during it', async () => {
		vi.useFakeTimers({ toFake: ['setTimeout', 'setInterval'] })
		const initialization = Promise.withResolvers()
		serveUncachedFolder({ initialization: initialization.promise })
		const view = mountMailbox()

		view.vm.loadEnvelopes()
		await flushPromises()
		view.vm.loadEnvelopes()
		await flushPromises()
		initialization.resolve()
		await flushPromises()

		expect(store.fetchEnvelopes).toHaveBeenCalledTimes(3)
		expect(view.vm.loadingEnvelopes).toBe(false)
		expect(view.vm.loadingCacheInitialization).toBe(false)
	})

	it('syncs the new search of a folder while the sync of the previous search is still running', async () => {
		store.fetchEnvelopes = vi.fn().mockResolvedValue([])
		store.syncEnvelopes.mockImplementation(({ query }) => (query === 'is:pi-other' ? new Promise(() => {}) : Promise.resolve([])))
		const view = mountMailbox()

		view.vm.sync()
		await view.setProps({ searchQuery: 'is:pi-important' })
		view.vm.sync()
		await flushPromises()

		expect(store.syncEnvelopes).toHaveBeenCalledWith({ mailboxId: 22, query: 'is:pi-important', init: false })
	})

	it.each(['finishes', 'fails'])('leaves the next folder alone when the initialization of the previous folder %s late', async (outcome) => {
		const init = Promise.withResolvers()
		store.fetchEnvelopes = vi.fn().mockImplementation(({ mailboxId }) => (mailboxId === 22
			? Promise.reject(new MailboxNotCachedError('22 is not cached'))
			: Promise.resolve([])))
		store.syncEnvelopes.mockImplementation(({ mailboxId }) => (mailboxId === 22 ? init.promise : Promise.resolve([])))
		const view = mountMailbox()

		view.vm.loadEnvelopes()
		await flushPromises()
		await view.setProps({ mailbox: { databaseId: 23, accountId: 4 } })
		await flushPromises()
		if (outcome === 'finishes') {
			init.resolve([])
		} else {
			init.reject(new Error('server error'))
		}
		await flushPromises()

		expect(store.fetchEnvelopes.mock.calls.filter(([args]) => args.mailboxId === 23)).toHaveLength(1)
		expect(view.vm.loadingCacheInitialization).toBe(false)
		expect(view.vm.error).toBe(false)
		expect(view.findComponent(ErrorMessage).exists()).toBe(false)
	})

	it('syncs only the folder it shows when the load of the previous folder finishes late', async () => {
		const init = Promise.withResolvers()
		store.fetchEnvelopes = vi.fn().mockImplementation(({ mailboxId }) => (mailboxId === 23
			? Promise.reject(new MailboxNotCachedError('23 is not cached'))
			: Promise.resolve([])))
		store.syncEnvelopes.mockImplementation(({ mailboxId }) => (mailboxId === 23 ? init.promise : Promise.resolve([])))
		const view = mountMailbox()

		await view.setProps({ mailbox: { databaseId: 23, accountId: 4 } })
		await flushPromises()
		await view.setProps({ mailbox: { databaseId: 24, accountId: 4 } })
		await flushPromises()
		init.resolve([])
		await flushPromises()

		expect(store.syncEnvelopes.mock.calls.filter(([args]) => args.mailboxId === 24)).toHaveLength(1)
	})

	it('retries only the folder it shows after switching between locked folders', async () => {
		vi.useFakeTimers({ toFake: ['setTimeout', 'setInterval'] })
		store.fetchEnvelopes = vi.fn().mockRejectedValue(new MailboxLockedError('locked'))
		const view = mountMailbox()

		view.vm.loadEnvelopes()
		await flushPromises()
		await view.setProps({ mailbox: { databaseId: 23, accountId: 4 } })
		await flushPromises()
		await vi.advanceTimersByTimeAsync(15000)

		expect(store.fetchEnvelopes.mock.calls.filter(([args]) => args.mailboxId === 22)).toHaveLength(1)
		expect(store.fetchEnvelopes.mock.calls.filter(([args]) => args.mailboxId === 23)).toHaveLength(2)
	})

	it('does not load a folder whose list was unmounted during its initialization', async () => {
		const init = Promise.withResolvers()
		store.syncEnvelopes.mockReturnValue(init.promise)
		const view = mountMailbox()

		view.vm.loadEnvelopes()
		await flushPromises()
		view.unmount()
		init.resolve([])
		await flushPromises()

		expect(store.fetchEnvelopes).toHaveBeenCalledTimes(1)
	})

	describe('mount', () => {
		beforeEach(() => {
			store.fetchEnvelopes = vi.fn().mockResolvedValue([])
			store.syncEnvelopes = vi.fn().mockResolvedValue([])
		})

		it('loads a section that mounts after the first folder without syncing it', async () => {
			store.hasFetchedInitialEnvelopes = true
			store.getEnvelopes = vi.fn().mockReturnValue([])

			mountMailbox()
			await flushPromises()

			expect(store.fetchEnvelopes).toHaveBeenCalledWith({ mailboxId: 22, query: 'is:pi-other', limit: 20 })
			expect(store.syncEnvelopes).not.toHaveBeenCalled()
			expect(store.getRecursiveMailboxIterator).not.toHaveBeenCalled()
			expect(store.setHasFetchedInitialEnvelopesMutation).not.toHaveBeenCalled()
		})

		it('does not reload a section whose list is already in the store', async () => {
			store.hasFetchedInitialEnvelopes = true

			mountMailbox()
			await flushPromises()

			expect(store.fetchEnvelopes).not.toHaveBeenCalled()
			expect(store.syncEnvelopes).not.toHaveBeenCalled()
		})

		it('checks the list of its own search when deciding to load', async () => {
			store.hasFetchedInitialEnvelopes = true
			store.getEnvelopes = vi.fn().mockImplementation((mailboxId, query) => (query === undefined ? [{ databaseId: 1 }] : []))

			mountMailbox()
			await flushPromises()

			expect(store.fetchEnvelopes).toHaveBeenCalledWith({ mailboxId: 22, query: 'is:pi-other', limit: 20 })
		})

		it('syncs the search it has after its first load when the search changes during the first mount', async () => {
			let resolveLoad
			store.hasFetchedInitialEnvelopes = false
			store.getEnvelopes = vi.fn().mockReturnValue([])
			store.fetchEnvelopes = vi.fn()
				.mockReturnValueOnce(new Promise((resolve) => {
					resolveLoad = resolve
				}))
				.mockResolvedValue([])

			const view = mountMailbox({ searchQuery: undefined })
			await view.setProps({ searchQuery: 'not:starred' })
			resolveLoad([])
			await flushPromises()

			expect(store.syncEnvelopes).toHaveBeenCalledWith({ mailboxId: 22, query: 'not:starred', init: false })
			expect(store.setHasFetchedInitialEnvelopesMutation).toHaveBeenCalledWith(true)
		})

		it.each(['succeeds', 'fails'])('waits for the load of the new search before the first sync and prefetch when the load of the old search %s', async (outcome) => {
			const oldLoad = Promise.withResolvers()
			const newLoad = Promise.withResolvers()
			store.hasFetchedInitialEnvelopes = false
			store.getEnvelopes = vi.fn().mockReturnValue([])
			store.fetchEnvelopes = vi.fn().mockImplementation(({ query }) => (query === undefined ? oldLoad.promise : newLoad.promise))

			const view = mountMailbox({ searchQuery: undefined })
			await view.setProps({ searchQuery: 'not:starred' })
			if (outcome === 'succeeds') {
				oldLoad.resolve([])
			} else {
				oldLoad.reject(new Error('old search failed'))
			}
			await flushPromises()
			const syncedBeforeNewLoad = store.syncEnvelopes.mock.calls.length
			const prefetchedBeforeNewLoad = store.getRecursiveMailboxIterator.mock.calls.length
			newLoad.resolve([])
			await flushPromises()

			expect(syncedBeforeNewLoad).toBe(0)
			expect(prefetchedBeforeNewLoad).toBe(0)
			expect(store.syncEnvelopes).toHaveBeenCalledTimes(1)
			expect(store.syncEnvelopes).toHaveBeenCalledWith({ mailboxId: 22, query: 'not:starred', init: false })
			expect(store.getRecursiveMailboxIterator).toHaveBeenCalledTimes(1)
			expect(store.getRecursiveMailboxIterator.mock.invocationCallOrder[0]).toBeGreaterThan(store.syncEnvelopes.mock.invocationCallOrder[0])
			expect(store.setHasFetchedInitialEnvelopesMutation).toHaveBeenCalledWith(true)
		})

		it('prefetches once when the search changes during the first sync', async () => {
			const firstSync = Promise.withResolvers()
			store.hasFetchedInitialEnvelopes = false
			store.syncEnvelopes.mockReturnValueOnce(firstSync.promise)

			const view = mountMailbox()
			await flushPromises()
			await view.setProps({ searchQuery: 'is:pi-important' })
			await flushPromises()
			firstSync.resolve([])
			await flushPromises()

			expect(store.getRecursiveMailboxIterator).toHaveBeenCalledTimes(1)
			expect(store.setHasFetchedInitialEnvelopesMutation).toHaveBeenCalledWith(true)
		})

		it('does not prefetch again when the folder changes during the first prefetch', async () => {
			store.hasFetchedInitialEnvelopes = false
			store.getRecursiveMailboxIterator = vi.fn().mockReturnValue([{ databaseId: 30, isSubscribed: true, attributes: [] }])
			store.fetchEnvelopes = vi.fn().mockImplementation(({ mailboxId }) => (mailboxId === 30 ? new Promise(() => {}) : Promise.resolve([])))

			const view = mountMailbox()
			await flushPromises()
			await view.setProps({ mailbox: { databaseId: 23, accountId: 4 } })
			await flushPromises()

			expect(store.syncEnvelopes).toHaveBeenCalledWith({ mailboxId: 23, query: 'is:pi-other', init: false })
			expect(store.getRecursiveMailboxIterator).toHaveBeenCalledTimes(1)
		})

		it('neither retries, syncs nor prefetches when the list unmounts while its first folder is locked', async () => {
			vi.useFakeTimers({ toFake: ['setTimeout', 'setInterval'] })
			store.hasFetchedInitialEnvelopes = false
			store.fetchEnvelopes = vi.fn().mockRejectedValue(new MailboxLockedError('22 is locked'))

			const view = mountMailbox()
			await flushPromises()
			view.unmount()
			await vi.advanceTimersByTimeAsync(50000)

			expect(store.fetchEnvelopes).toHaveBeenCalledTimes(1)
			expect(store.syncEnvelopes).not.toHaveBeenCalled()
			expect(store.getRecursiveMailboxIterator).not.toHaveBeenCalled()
			expect(store.setHasFetchedInitialEnvelopesMutation).not.toHaveBeenCalled()
		})

		it('prefetches the other folders on the initial mount only', async () => {
			store.hasFetchedInitialEnvelopes = false

			mountMailbox()
			await flushPromises()

			expect(store.fetchEnvelopes).toHaveBeenCalledWith({ mailboxId: 22, query: 'is:pi-other', limit: 20 })
			expect(store.syncEnvelopes).toHaveBeenCalledWith({ mailboxId: 22, query: 'is:pi-other', init: false })
			expect(store.getRecursiveMailboxIterator).toHaveBeenCalledWith(4)
			expect(store.setHasFetchedInitialEnvelopesMutation).toHaveBeenCalledWith(true)
		})

		it('initializes an uncached folder that mounts later and then loads its messages', async () => {
			store.hasFetchedInitialEnvelopes = true
			store.getEnvelopes = vi.fn().mockReturnValue([])
			serveUncachedFolder()

			const view = mountMailbox()
			await flushPromises()

			expect(store.syncEnvelopes).toHaveBeenCalledWith({ mailboxId: 22, query: 'is:pi-other', init: true })
			expect(store.fetchEnvelopes).toHaveBeenCalledTimes(2)
			expect(view.vm.error).toBe(false)
			expect(view.vm.loadingEnvelopes).toBe(false)
			expect(view.vm.loadingCacheInitialization).toBe(false)
		})

		it('waits for a running initialization of a folder that mounts later and then loads its messages', async () => {
			const initialization = Promise.withResolvers()
			store.hasFetchedInitialEnvelopes = true
			store.getEnvelopes = vi.fn().mockReturnValue([])
			serveUncachedFolder({ initialization: initialization.promise })
			store.syncEnvelopes({ mailboxId: 22, init: true })

			const view = mountMailbox()
			await flushPromises()
			const loadingDuringInitialization = view.vm.loadingCacheInitialization
			initialization.resolve()
			await flushPromises()

			expect(loadingDuringInitialization).toBe(true)
			expect(store.fetchEnvelopes).toHaveBeenCalledTimes(2)
			expect(store.syncEnvelopes).toHaveBeenCalledTimes(1)
			expect(view.vm.error).toBe(false)
			expect(view.vm.loadingEnvelopes).toBe(false)
			expect(view.vm.loadingCacheInitialization).toBe(false)
		})

		it('initializes the next uncached folder once while an uncached folder that mounted later is still initializing', async () => {
			let initialized = false
			let notCachedCount = 0
			store.hasFetchedInitialEnvelopes = true
			store.getEnvelopes = vi.fn().mockReturnValue([])
			store.fetchEnvelopes = vi.fn().mockImplementation(({ mailboxId }) => {
				if (mailboxId === 22) {
					return Promise.reject(new MailboxNotCachedError('22 is not cached'))
				}
				if (mailboxId === 23 && !initialized && notCachedCount < 10) {
					notCachedCount++
					return Promise.reject(new MailboxNotCachedError('23 is not cached'))
				}
				return Promise.resolve([])
			})
			store.syncEnvelopes = vi.fn().mockImplementation(({ mailboxId, init }) => {
				if (mailboxId === 22) {
					return new Promise(() => {})
				}
				if (mailboxId === 23 && init) {
					initialized = true
				}
				return Promise.resolve([])
			})

			const view = mountMailbox()
			await flushPromises()
			await view.setProps({ mailbox: { databaseId: 23, accountId: 4 } })
			await flushPromises()

			expect(store.syncEnvelopes).toHaveBeenCalledWith({ mailboxId: 22, query: 'is:pi-other', init: true })
			expect(store.fetchEnvelopes.mock.calls.filter(([args]) => args.mailboxId === 23)).toHaveLength(2)
			expect(store.syncEnvelopes).toHaveBeenCalledWith({ mailboxId: 23, query: 'is:pi-other', init: true })
		})

		it('syncs a cached folder opened while an uncached later-mounted folder is shown', async () => {
			store.hasFetchedInitialEnvelopes = true
			store.getEnvelopes = vi.fn().mockReturnValue([])
			store.fetchEnvelopes = vi.fn().mockImplementation(({ mailboxId }) => (mailboxId === 22
				? Promise.reject(new MailboxNotCachedError('22 is not cached'))
				: Promise.resolve([])))
			store.syncEnvelopes = vi.fn().mockImplementation(({ mailboxId }) => (mailboxId === 22
				? new Promise(() => {})
				: Promise.resolve([])))

			const view = mountMailbox()
			await flushPromises()
			await view.setProps({ mailbox: { databaseId: 23, accountId: 4 } })
			await flushPromises()

			expect(store.syncEnvelopes).toHaveBeenCalledWith({ mailboxId: 23, query: 'is:pi-other', init: false })
		})

		it('shows an error when the initialization of an uncached folder that mounts later fails', async () => {
			const error = new Error('server error')
			store.hasFetchedInitialEnvelopes = true
			store.getEnvelopes = vi.fn().mockReturnValue([])
			store.fetchEnvelopes = vi.fn().mockRejectedValue(new MailboxNotCachedError('22 is not cached'))
			store.syncEnvelopes = vi.fn().mockRejectedValue(error)

			const view = mountMailbox()
			await flushPromises()

			expect(store.fetchEnvelopes).toHaveBeenCalledTimes(1)
			expect(view.vm.error).toBe(error)
			expect(view.vm.loadingEnvelopes).toBe(false)
			expect(view.vm.loadingCacheInitialization).toBe(false)
		})

		it('does not request a locked folder again after a later mount', async () => {
			vi.useFakeTimers({ toFake: ['setTimeout', 'setInterval'] })
			store.hasFetchedInitialEnvelopes = true
			store.getEnvelopes = vi.fn().mockReturnValue([])
			store.fetchEnvelopes = vi.fn().mockRejectedValue(new MailboxLockedError('22 is locked'))

			const view = mountMailbox()
			await flushPromises()
			view.unmount()
			await vi.advanceTimersByTimeAsync(50000)

			expect(store.fetchEnvelopes.mock.calls.length).toBeLessThanOrEqual(1)
		})

		it('shows the list of a loaded folder right away when the load of the previous folder is cancelled', async () => {
			store.getEnvelopes = vi.fn().mockReturnValue([])
			const view = mountMailbox()
			await flushPromises()
			store.fetchEnvelopes.mockReturnValue(new Promise(() => {}))

			await view.setProps({ mailbox: { databaseId: 23, accountId: 4 } })
			await view.setProps({ mailbox: { databaseId: 22, accountId: 4 } })
			await flushPromises()

			expect(view.vm.loadingEnvelopes).toBe(false)
		})

		it('keeps the skeleton of the next folder when a later-mounted load finishes first', async () => {
			let resolveFirst
			store.hasFetchedInitialEnvelopes = true
			store.getEnvelopes = vi.fn().mockReturnValue([])
			store.fetchEnvelopes = vi.fn().mockImplementation(({ mailboxId }) => (mailboxId === 22
				? new Promise((resolve) => {
						resolveFirst = resolve
					})
				: new Promise(() => {})))

			const view = mountMailbox()
			await view.setProps({ mailbox: { databaseId: 23, accountId: 4 } })
			resolveFirst?.([])
			await flushPromises()

			expect(view.vm.loadingEnvelopes).toBe(true)
		})

		it('waits for a successful load before the first sync when the search changes while the folder is locked', async () => {
			vi.useFakeTimers({ toFake: ['setTimeout', 'setInterval'] })
			let locked = true
			let loadedSearch = false
			const pendingLocks = []
			const syncs = []
			store.hasFetchedInitialEnvelopes = false
			store.getEnvelopes = vi.fn().mockReturnValue([])
			store.fetchEnvelopes = vi.fn().mockImplementation(({ query }) => {
				if (locked) {
					return new Promise((resolve, reject) => {
						pendingLocks.push(() => reject(new MailboxLockedError('22 is locked')))
					})
				}
				if (query === 'not:starred') {
					loadedSearch = true
				}
				return Promise.resolve([])
			})
			store.syncEnvelopes = vi.fn().mockImplementation(({ query }) => {
				syncs.push({ query, loadedSearch })
				return Promise.resolve([])
			})

			const view = mountMailbox({ searchQuery: undefined })
			await view.setProps({ searchQuery: 'not:starred' })
			pendingLocks.forEach((reject) => reject())
			await flushPromises()

			expect(syncs).toHaveLength(0)

			locked = false
			await vi.advanceTimersByTimeAsync(15000)
			await flushPromises()

			const searchSyncs = syncs.filter(({ query }) => query === 'not:starred')
			expect(searchSyncs.length).toBeGreaterThan(0)
			expect(searchSyncs.every(({ loadedSearch: loaded }) => loaded)).toBe(true)
		})

		it('shows no error when the load of a later-mounted section fails', async () => {
			store.hasFetchedInitialEnvelopes = true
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
			store.hasFetchedInitialEnvelopes = true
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

		it('shows no error when the load of the previous folder fails late', async () => {
			let rejectLoad
			store.hasFetchedInitialEnvelopes = true
			store.getEnvelopes = vi.fn().mockReturnValue([])
			store.fetchEnvelopes = vi.fn()
				.mockReturnValueOnce(new Promise((resolve, reject) => {
					rejectLoad = reject
				}))
				.mockResolvedValue([])

			const view = mountMailbox()
			await view.setProps({ mailbox: { databaseId: 23, accountId: 4 } })
			rejectLoad(new Error('server error'))
			await flushPromises()

			expect(view.vm.error).toBe(false)
			expect(view.vm.loadingEnvelopes).toBe(false)
		})

		it('does not initialize the next folder when the previous folder that mounted later turns out to be uncached', async () => {
			const load = Promise.withResolvers()
			store.hasFetchedInitialEnvelopes = true
			store.getEnvelopes = vi.fn().mockReturnValue([])
			store.fetchEnvelopes = vi.fn().mockImplementation(({ mailboxId }) => (mailboxId === 22 ? load.promise : Promise.resolve([])))

			const view = mountMailbox()
			await view.setProps({ mailbox: { databaseId: 23, accountId: 4 } })
			await flushPromises()
			load.reject(new MailboxNotCachedError('22 is not cached'))
			await flushPromises()

			expect(store.syncEnvelopes).not.toHaveBeenCalledWith(expect.objectContaining({ init: true }))
		})

		it('ignores the load of a section that was unmounted while it was loading', async () => {
			store.hasFetchedInitialEnvelopes = true
			store.getEnvelopes = vi.fn().mockReturnValue([])
			let rejectLoad
			store.fetchEnvelopes = vi.fn().mockReturnValueOnce(new Promise((resolve, reject) => {
				rejectLoad = reject
			}))

			const view = mountMailbox()
			view.unmount()
			rejectLoad(new MailboxNotCachedError('22 is not cached'))
			await flushPromises()

			expect(store.syncEnvelopes).not.toHaveBeenCalled()
		})

		it('does not sync the previous folder when the folder changes during the load', async () => {
			let resolveLoad
			store.hasFetchedInitialEnvelopes = true
			store.getEnvelopes = vi.fn().mockReturnValue([])
			store.fetchEnvelopes = vi.fn()
				.mockReturnValueOnce(new Promise((resolve) => {
					resolveLoad = resolve
				}))
				.mockResolvedValue([])

			const view = mountMailbox()
			await view.setProps({ mailbox: { databaseId: 23, accountId: 4 } })
			resolveLoad([])
			await flushPromises()

			expect(store.syncEnvelopes).not.toHaveBeenCalledWith({ mailboxId: 22, query: 'is:pi-other', init: false })
			expect(store.syncEnvelopes).toHaveBeenCalledTimes(1)
			expect(store.syncEnvelopes).toHaveBeenCalledWith({ mailboxId: 23, query: 'is:pi-other', init: false })
		})

		it('does not sync the previous search when the search changes during the load', async () => {
			let resolveLoad
			store.hasFetchedInitialEnvelopes = true
			store.getEnvelopes = vi.fn().mockReturnValue([])
			store.fetchEnvelopes = vi.fn()
				.mockReturnValueOnce(new Promise((resolve) => {
					resolveLoad = resolve
				}))
				.mockResolvedValue([])

			const view = mountMailbox()
			await view.setProps({ searchQuery: 'is:pi-important' })
			resolveLoad([])
			await flushPromises()

			expect(store.fetchEnvelopes).toHaveBeenCalledWith({ mailboxId: 22, query: 'is:pi-important', limit: 20 })
			expect(store.syncEnvelopes).not.toHaveBeenCalled()
		})

		it('reports a failed sync after a folder switch to the error handler of the app', async () => {
			const error = new Error('sync failed')
			const errorHandler = vi.fn()
			store.hasFetchedInitialEnvelopes = true
			store.syncEnvelopes = vi.fn().mockRejectedValue(error)

			const view = mountMailbox({ errorHandler })
			await view.setProps({ mailbox: { databaseId: 23, accountId: 4 } })
			await flushPromises()

			expect(errorHandler).toHaveBeenCalledWith(error, expect.anything(), expect.anything())
		})

		it('syncs a folder once after switching to it and not again after a later search', async () => {
			store.hasFetchedInitialEnvelopes = true

			const view = mountMailbox()
			await view.setProps({ mailbox: { databaseId: 23, accountId: 4 } })
			await flushPromises()
			await view.setProps({ searchQuery: 'is:pi-important' })
			await flushPromises()

			expect(store.fetchEnvelopes).toHaveBeenCalledWith({ mailboxId: 23, query: 'is:pi-important', limit: 20 })
			expect(store.syncEnvelopes).toHaveBeenCalledTimes(1)
			expect(store.syncEnvelopes).toHaveBeenCalledWith({ mailboxId: 23, query: 'is:pi-other', init: false })
		})
	})

	describe('next and previous shortcuts', () => {
		const mountWithRows = async (threadId, rowIds = [1, 2, 3, 4, 5]) => {
			const view = mountMailbox({ threadId, envelopeList: envelopes })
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
			const view = mountMailbox({ envelopeList: [{ databaseId: 1 }] })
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

	describe('unseen shortcut', () => {
		const handleUnseen = async (envelope) => {
			store.preferences['layout-message-view'] = 'threaded'
			store.setThreadSeen = vi.fn()
			const context = {
				envelopes: [envelope],
				$route: { params: { threadId: String(envelope.databaseId) } },
				hasSeenAcl: () => true,
				mainStore: store,
			}

			await Mailbox.methods.handleShortcut.call(context, { srcKey: 'unseen' })
		}

		it('marks a thread read that shows an unread dot', async () => {
			const envelope = { databaseId: 5, threadRootId: 'a', flags: { seen: true }, threadHasUnread: true }

			await handleUnseen(envelope)

			expect(store.setThreadSeen).toHaveBeenCalledWith({ envelope })
		})

		it('marks a read thread unread', async () => {
			const envelope = { databaseId: 5, threadRootId: 'a', flags: { seen: true }, threadHasUnread: false }

			await handleUnseen(envelope)

			expect(store.setThreadSeen).toHaveBeenCalledWith({ envelope })
		})
	})

	describe('navigateToAdjacentEnvelope', () => {
		it('navigates to the envelope above when in the middle', () => {
			// Viewing envelope 3 in a list of [1, 2, 3, 4, 5] and it is moved away,
			// so the more recent envelope above (2) is opened
			const view = mountMailbox({ threadId: '3', envelopeList: envelopes })
			view.vm.navigateToAdjacentEnvelope(3, [3])
			expect(view.vm.$router.push).toHaveBeenCalledWith(expect.objectContaining({
				params: expect.objectContaining({ threadId: 2 }),
			}))
		})

		it('navigates to the envelope below when at the top', () => {
			const view = mountMailbox({ threadId: '1', envelopeList: envelopes })
			view.vm.navigateToAdjacentEnvelope(1, [1])
			expect(view.vm.$router.push).toHaveBeenCalledWith(expect.objectContaining({
				params: expect.objectContaining({ threadId: 2 }),
			}))
		})

		it('navigates to the envelope above when at the bottom', () => {
			const view = mountMailbox({ threadId: '5', envelopeList: envelopes })
			view.vm.navigateToAdjacentEnvelope(5, [5])
			expect(view.vm.$router.push).toHaveBeenCalledWith(expect.objectContaining({
				params: expect.objectContaining({ threadId: 4 }),
			}))
		})

		it('does not navigate when it is the only envelope', () => {
			const view = mountMailbox({ threadId: '1', envelopeList: [{ databaseId: 1, mailboxId: 22 }] })
			view.vm.navigateToAdjacentEnvelope(1, [1])
			expect(view.vm.$router.push).not.toHaveBeenCalled()
		})

		it('does not navigate when the envelope is not in the list', () => {
			const view = mountMailbox({ threadId: '99', envelopeList: envelopes })
			view.vm.navigateToAdjacentEnvelope(99, [99])
			expect(view.vm.$router.push).not.toHaveBeenCalled()
		})

		it('does not navigate when a different message is open', () => {
			const view = mountMailbox({ threadId: '4', envelopeList: envelopes })
			view.vm.navigateToAdjacentEnvelope(3, [3])
			expect(view.vm.$router.push).not.toHaveBeenCalled()
		})

		it('skips excluded envelopes when bulk moving', () => {
			const view = mountMailbox({ threadId: '3', envelopeList: envelopes })
			view.vm.navigateToAdjacentEnvelope(3, [2, 3, 4])
			expect(view.vm.$router.push).toHaveBeenCalledWith(expect.objectContaining({
				params: expect.objectContaining({ threadId: 1 }),
			}))
		})

		it('skips excluded envelopes at the top of the list', () => {
			const view = mountMailbox({ threadId: '1', envelopeList: envelopes })
			view.vm.navigateToAdjacentEnvelope(1, [1, 2])
			expect(view.vm.$router.push).toHaveBeenCalledWith(expect.objectContaining({
				params: expect.objectContaining({ threadId: 3 }),
			}))
		})
	})

	describe('onDelete', () => {
		it('fetches next envelopes and navigates to the one below', () => {
			const view = mountMailbox({ threadId: '3', envelopeList: envelopes })
			view.vm.onDelete(3)
			expect(store.fetchNextEnvelopes).toHaveBeenCalledWith(expect.objectContaining({
				mailboxId: 22,
				quantity: 1,
			}))
			expect(view.vm.$router.push).toHaveBeenCalledWith(expect.objectContaining({
				params: expect.objectContaining({ threadId: 4 }),
			}))
		})
	})

	describe('onMove', () => {
		it('navigates when moving a single envelope', () => {
			const view = mountMailbox({ threadId: '3', envelopeList: envelopes })
			view.vm.onMove([3])
			expect(view.vm.$router.push).toHaveBeenCalledWith(expect.objectContaining({
				params: expect.objectContaining({ threadId: 2 }),
			}))
		})

		it('navigates when bulk moving envelopes', () => {
			const view = mountMailbox({ threadId: '3', envelopeList: envelopes })
			view.vm.onMove([2, 3, 4])
			expect(view.vm.$router.push).toHaveBeenCalledWith(expect.objectContaining({
				params: expect.objectContaining({ threadId: 1 }),
			}))
		})

		it('does not navigate when the current thread is not among the moved ids', () => {
			const view = mountMailbox({ threadId: '3', envelopeList: envelopes })
			view.vm.onMove([1, 2])
			expect(view.vm.$router.push).not.toHaveBeenCalled()
		})

		it('does not navigate when no message is open', () => {
			const view = mountMailbox({ threadId: undefined, envelopeList: envelopes })
			view.vm.onMove([3])
			expect(view.vm.$router.push).not.toHaveBeenCalled()
		})
	})

	describe('onEnvelopesDropped', () => {
		it('navigates when the dropped envelope is the current thread', () => {
			const view = mountMailbox({ threadId: '3', envelopeList: envelopes })
			view.vm.onEnvelopesDropped({ envelopes: [{ databaseId: 3 }] })
			expect(view.vm.$router.push).toHaveBeenCalledWith(expect.objectContaining({
				params: expect.objectContaining({ threadId: 2 }),
			}))
		})

		it('does not navigate when the dropped envelope is not the current thread', () => {
			const view = mountMailbox({ threadId: '3', envelopeList: envelopes })
			view.vm.onEnvelopesDropped({ envelopes: [{ databaseId: 1 }] })
			expect(view.vm.$router.push).not.toHaveBeenCalled()
		})

		it('does not navigate when no message is open', () => {
			const view = mountMailbox({ threadId: undefined, envelopeList: envelopes })
			view.vm.onEnvelopesDropped({ envelopes: [{ databaseId: 1 }] })
			expect(view.vm.$router.push).not.toHaveBeenCalled()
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

	it.each([
		{ running: 'regular', next: 'regular', requests: 1 },
		{ running: 'initial', next: 'regular', requests: 1 },
		{ running: 'regular', next: 'initial', requests: 2 },
		{ running: 'initial', next: 'initial', requests: 2 },
	])('sends $requests sync request(s) for a $next sync while an $running sync of the folder is running', async ({ running, next, requests }) => {
		store.syncEnvelopes.mockReturnValue(new Promise(() => {}))
		const view = mountMailbox()

		view.vm.sync(running === 'initial')
		view.vm.sync(next === 'initial')
		await flushPromises()

		expect(store.syncEnvelopes).toHaveBeenCalledTimes(requests)
	})

	it('does not sync a folder regularly while it is being initialized after a regular sync of it finished', async () => {
		const regularSync = Promise.withResolvers()
		store.syncEnvelopes.mockImplementation(({ init }) => (init ? new Promise(() => {}) : regularSync.promise))
		const view = mountMailbox()

		view.vm.sync(false)
		view.vm.sync(true)
		regularSync.resolve([])
		await flushPromises()
		view.vm.sync(false)
		await flushPromises()

		expect(store.syncEnvelopes).toHaveBeenCalledTimes(2)
	})

	it('keeps the end of the next folder when the sync of the previous folder adds messages late', async () => {
		const sync = Promise.withResolvers()
		store.syncEnvelopes.mockImplementation(({ mailboxId }) => (mailboxId === 22 ? sync.promise : Promise.resolve([])))
		const view = mountMailbox()

		view.vm.sync()
		await view.setProps({ mailbox: { databaseId: 23, accountId: 4 } })
		await flushPromises()
		view.vm.endReached = true
		sync.resolve([{ databaseId: 1 }])
		await flushPromises()

		expect(view.vm.endReached).toBe(true)
	})

	it('syncs a folder again after its previous sync finished', async () => {
		store.syncEnvelopes.mockResolvedValue([])
		const view = mountMailbox()

		await view.vm.sync()
		await view.vm.sync()

		expect(store.syncEnvelopes).toHaveBeenCalledTimes(2)
	})
})
