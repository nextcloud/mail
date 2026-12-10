/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { flushPromises, mount, shallowMount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import Envelope from '../../../components/Envelope.vue'
import EnvelopeBulkActions from '../../../components/EnvelopeBulkActions.vue'
import ErrorMessage from '../../../components/Error.vue'
import Mailbox from '../../../components/Mailbox.vue'
import dragEventBus from '../../../directives/drag-and-drop/util/dragEventBus.js'
import MailboxLockedError from '../../../errors/MailboxLockedError.js'
import MailboxNotCachedError from '../../../errors/MailboxNotCachedError.js'
import Nextcloud from '../../../mixins/Nextcloud.js'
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

const envelope = (databaseId, dateInt) => ({ databaseId, dateInt, flags: {} })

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
		store.updateSyncTimestamp = vi.fn()
		store.fetchNextEnvelopes = vi.fn()
	})

	afterEach(() => {
		vi.useRealTimers()
		vi.restoreAllMocks()
	})

	function mountMailbox({ threadId, envelopeList, bus, ...props } = {}) {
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
				mixins: [Nextcloud],
				mocks: {
					// Route params are strings in the real app
					$route: { params: { mailboxId: 22, threadId } },
					$router: { push: vi.fn() },
				},
			},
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

	it('shows an error when the initialization fails otherwise', async () => {
		const error = new Error('server error')
		store.syncEnvelopes.mockRejectedValue(error)
		const view = mountMailbox()

		await view.vm.loadEnvelopes()

		expect(store.fetchEnvelopes).toHaveBeenCalledTimes(1)
		expect(view.vm.error).toBe(error)
		expect(view.vm.loadingCacheInitialization).toBe(false)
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

		it('prefetches the other folders on the initial mount only', async () => {
			store.hasFetchedInitialEnvelopes = false

			mountMailbox()
			await flushPromises()

			expect(store.fetchEnvelopes).toHaveBeenCalledWith({ mailboxId: 22, query: 'is:pi-other', limit: 20 })
			expect(store.syncEnvelopes).toHaveBeenCalledWith({ mailboxId: 22, query: 'is:pi-other', init: false })
			expect(store.getRecursiveMailboxIterator).toHaveBeenCalledWith(4)
			expect(store.setHasFetchedInitialEnvelopesMutation).toHaveBeenCalledWith(true)
		})

		it('does not initialize an uncached folder that mounts later, and initializes the next uncached folder once', async () => {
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

			expect(store.syncEnvelopes).not.toHaveBeenCalledWith(expect.objectContaining({ mailboxId: 22 }))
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

		it('does not initialize an uncached folder that mounts later and shows no error', async () => {
			store.hasFetchedInitialEnvelopes = true
			store.getEnvelopes = vi.fn().mockReturnValue([])
			store.fetchEnvelopes = vi.fn().mockRejectedValue(new MailboxNotCachedError('22 is not cached'))
			store.syncEnvelopes = vi.fn().mockReturnValue(new Promise(() => {}))

			const view = mountMailbox()
			await flushPromises()

			expect(store.syncEnvelopes).not.toHaveBeenCalled()
			expect(view.vm.error).toBe(false)
			expect(view.findComponent(ErrorMessage).exists()).toBe(false)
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
})

describe('Mailbox selection', () => {
	let store
	let view

	beforeEach(() => {
		setActivePinia(createPinia())

		store = useMainStore()
		store.hasFetchedInitialEnvelopes = true
	})

	afterEach(() => {
		view.unmount()
		vi.restoreAllMocks()
	})

	function mountMailbox({ envelopes = [], groupEnvelopes = [], threadId } = {}) {
		store.getEnvelopes = vi.fn().mockReturnValue(envelopes)
		view = shallowMount(Mailbox, {
			props: {
				account: { id: 4 },
				mailbox: { databaseId: 22, accountId: 4 },
				bus: { on: vi.fn(), off: vi.fn() },
				groupEnvelopes,
			},
			global: {
				mixins: [Nextcloud],
				mocks: {
					$route: { params: { threadId } },
				},
			},
		})
		return view.vm
	}

	it('selects all visible envelopes', () => {
		const vm = mountMailbox({ envelopes: [envelope(1, 3), envelope(2, 2), envelope(3, 1)] })

		vm.selectAll()

		expect(vm.selection).toEqual([1, 2, 3])
	})

	it('keeps the selection in display order', () => {
		const vm = mountMailbox({ envelopes: [envelope(1, 3), envelope(2, 2), envelope(3, 1)] })

		vm.onSelect(3, true)
		vm.onSelect(1, true)

		expect(vm.selection).toEqual([1, 3])
	})

	it('removes a single envelope from the selection', () => {
		const vm = mountMailbox({ envelopes: [envelope(1, 3), envelope(2, 2), envelope(3, 1)] })
		vm.selectAll()

		vm.onSelect(2, false)

		expect(vm.selection).toEqual([1, 3])
	})

	it('selects a range across date groups', () => {
		const vm = mountMailbox({
			groupEnvelopes: [
				['today', [envelope(1, 4), envelope(2, 3)]],
				['yesterday', [envelope(3, 2), envelope(4, 1)]],
			],
		})

		vm.onSelect(2, true)
		vm.onSelectRange(3, false)

		expect(vm.groupFlatIndices).toEqual([0, 2])
		expect(vm.selection).toEqual([2, 3, 4])
	})

	it('selects a range across date groups in oldest first order', () => {
		store.savePreferenceMutation({ key: 'sort-order', value: 'oldest' })
		const vm = mountMailbox({
			groupEnvelopes: [
				['yesterday', [envelope(3, 2), envelope(4, 1)]],
				['today', [envelope(1, 4), envelope(2, 3)]],
			],
		})

		vm.onSelect(3, true)
		vm.onSelectRange(2, false)

		expect(vm.flatEnvelopeList.map((env) => env.databaseId)).toEqual([4, 3, 2, 1])
		expect(vm.selection).toEqual([3, 2])
	})

	it('ignores a range without anchor', () => {
		const vm = mountMailbox({ envelopes: [envelope(1, 3), envelope(2, 2), envelope(3, 1)] })

		vm.onSelectRange(2, false)

		expect(vm.selection).toEqual([])
	})

	it('deselects a range', () => {
		const vm = mountMailbox({ envelopes: [envelope(1, 3), envelope(2, 2), envelope(3, 1)] })
		vm.selectAll()

		vm.onSelect(1, true)
		vm.onSelectRange(1, true)

		expect(vm.selection).toEqual([3])
	})

	it('uses the opened thread as range anchor', () => {
		const vm = mountMailbox({
			envelopes: [envelope(1, 3), envelope(2, 2), envelope(3, 1)],
			threadId: '3',
		})

		vm.onSelectRange(1, false)

		expect(vm.selection).toEqual([2, 3])
	})

	it('falls back to the opened thread when the anchor is gone', () => {
		const vm = mountMailbox({
			envelopes: [envelope(1, 3), envelope(2, 2), envelope(3, 1)],
			threadId: '1',
		})
		vm.selectionAnchor = 42

		vm.onSelectRange(2, false)

		expect(vm.selection).toEqual([1, 2, 3])
	})

	it('ignores envelopes that are not shown', () => {
		const vm = mountMailbox({ envelopes: [envelope(1, 2), envelope(2, 1)] })

		vm.setSelection([2, 42])

		expect(vm.selection).toEqual([2])
	})

	it('clears the selection', () => {
		const vm = mountMailbox({ envelopes: [envelope(1, 2), envelope(2, 1)] })
		vm.selectAll()

		vm.unselectAll()

		expect(vm.selection).toEqual([])
		expect(vm.selectionAnchor).toBeUndefined()
	})
})

describe('Mailbox selection with date groups', () => {
	let store
	let view
	let envelopes
	let route
	let router

	beforeEach(() => {
		const pinia = createPinia()
		setActivePinia(pinia)

		store = useMainStore()
		store.hasFetchedInitialEnvelopes = true
		store.setThreadSeen = vi.fn().mockResolvedValue()
		store.deleteThread = vi.fn().mockResolvedValue()
		store.fetchNextEnvelopes = vi.fn().mockResolvedValue()
		for (const env of [envelope(1, 4), envelope(2, 3), envelope(3, 2), envelope(4, 1)]) {
			store.envelopes[env.databaseId] = env
		}
		envelopes = [1, 2, 3, 4].map((id) => store.getEnvelope(id))
		store.getEnvelopes = vi.fn().mockReturnValue(envelopes)
		route = { params: { mailboxId: 22 } }
		router = { push: vi.fn().mockResolvedValue() }
		dragEventBus.on.mockClear()

		view = mount(Mailbox, {
			props: {
				account: { id: 4 },
				mailbox: { databaseId: 22, accountId: 4 },
				bus: { on: vi.fn(), off: vi.fn() },
				groupEnvelopes: [
					['today', [envelopes[0], envelopes[1]]],
					['yesterday', [envelopes[2], envelopes[3]]],
				],
			},
			global: {
				plugins: [pinia],
				mixins: [Nextcloud],
				mocks: {
					$route: route,
					$router: router,
				},
				stubs: {
					Envelope: true,
					NcActions: true,
					SectionTitle: true,
				},
			},
		})
	})

	afterEach(() => {
		view.unmount()
		vi.restoreAllMocks()
	})

	const envelopeRows = () => view.findAllComponents(Envelope)

	it('selects a range across groups and shows one bulk action header', async () => {
		envelopeRows()[1].vm.$emit('update:selected', true)
		await view.vm.$nextTick()

		envelopeRows()[3].vm.$emit('selectMultiple')
		await view.vm.$nextTick()

		expect(view.vm.selection).toEqual([2, 3, 4])
		expect(view.find('.mailbox__select-all').exists()).toBe(false)
		expect(view.findAll('.multiselect-header')).toHaveLength(1)
		expect(envelopeRows()[0].props('selected')).toBe(false)
		expect(envelopeRows()[2].props('selected')).toBe(true)
	})

	it('applies bulk actions to the selection of all groups', async () => {
		view.vm.setSelection([2, 3])
		await view.vm.$nextTick()

		await view.findComponent(EnvelopeBulkActions).vm.markSelectedSeen(true)
		await view.vm.$nextTick()

		expect(store.setThreadSeen.mock.calls.map(([{ envelope, seen }]) => [envelope.databaseId, seen])).toEqual([[2, true], [3, true]])
		expect(view.vm.selection).toEqual([])
	})

	it('passes the full selection to every group for dragging', async () => {
		view.vm.setSelection([2, 3])
		await view.vm.$nextTick()

		const selectedIds = envelopeRows()
			.map((row) => row.props('selectedEnvelopes').map((env) => env.databaseId))

		expect(selectedIds).toEqual([[2, 3], [2, 3], [2, 3], [2, 3]])
	})

	it('selects all through the checkbox', async () => {
		await view.findComponent(NcCheckboxRadioSwitch).find('input').setValue(true)

		expect(view.vm.selection).toEqual([1, 2, 3, 4])
	})

	it('opens the neighbour after deleting the opened thread of a later group', async () => {
		route.params.threadId = '3'
		view.vm.setSelection([3])
		await view.vm.$nextTick()

		await view.findComponent(EnvelopeBulkActions).vm.deleteAllSelected()

		expect(store.deleteThread.mock.calls.map(([{ envelope }]) => envelope.databaseId)).toEqual([3])
		expect(router.push).toHaveBeenCalledWith({ name: 'message', params: { mailboxId: 22, threadId: 2 } })
	})

	it('keeps the opened thread when deleting a selection of another group', async () => {
		route.params.threadId = '1'
		view.vm.setSelection([3, 4])
		await view.vm.$nextTick()

		await view.findComponent(EnvelopeBulkActions).vm.deleteAllSelected()

		expect(store.deleteThread.mock.calls.map(([{ envelope }]) => envelope.databaseId)).toEqual([3, 4])
		expect(router.push).not.toHaveBeenCalled()
	})

	it('leaves the thread view after deleting every shown thread', async () => {
		route.params.threadId = '1'
		view.vm.selectAll()
		await view.vm.$nextTick()

		await view.findComponent(EnvelopeBulkActions).vm.deleteAllSelected()

		expect(router.push).toHaveBeenCalledWith({ name: 'mailbox', params: { mailboxId: 22 } })
	})

	it('clears the selection when it is dropped on a folder', async () => {
		view.vm.setSelection([2, 3])

		dragEventBus.on.mock.calls
			.filter(([event]) => event === 'envelopes-dropped')
			.forEach(([, handler]) => handler({ envelopes: [envelopes[1], envelopes[2]] }))
		await view.vm.$nextTick()

		expect(view.vm.selection).toEqual([])
	})

	it('does not reload the list while messages are left', async () => {
		store.fetchEnvelopes = vi.fn().mockResolvedValue([])

		view.findComponent(EnvelopeBulkActions).vm.$emit('removed')
		await flushPromises()

		expect(store.fetchEnvelopes).not.toHaveBeenCalled()
	})

	it('drops envelopes that are no longer shown', async () => {
		view.vm.selectAll()

		await view.setProps({ groupEnvelopes: [['today', [envelopes[0]]], ['yesterday', [envelopes[3]]]] })

		expect(view.vm.selection).toEqual([1, 4])
	})
})

describe('Mailbox after a bulk action emptied the list', () => {
	let store
	let view

	beforeEach(async () => {
		const pinia = createPinia()
		setActivePinia(pinia)

		store = useMainStore()
		store.hasFetchedInitialEnvelopes = true
		store.getEnvelopes = vi.fn().mockReturnValue([])
		store.fetchEnvelopes = vi.fn().mockResolvedValue([])

		view = mount(Mailbox, {
			props: {
				account: { id: 4 },
				mailbox: { databaseId: 22, accountId: 4 },
				bus: { on: vi.fn(), off: vi.fn() },
				groupEnvelopes: [['today', [envelope(1, 1)]]],
			},
			global: {
				plugins: [pinia],
				mixins: [Nextcloud],
				mocks: {
					$route: { params: {} },
				},
				stubs: {
					Envelope: true,
					NcActions: true,
					SectionTitle: true,
				},
			},
		})
		await view.setProps({ groupEnvelopes: [] })
	})

	afterEach(() => {
		view.unmount()
		vi.restoreAllMocks()
	})

	it('keeps the bulk actions mounted', () => {
		expect(view.vm.hasMessages).toBe(false)
		expect(view.findComponent(EnvelopeBulkActions).exists()).toBe(true)
	})

	it('loads the first page again', async () => {
		view.findComponent(EnvelopeBulkActions).vm.$emit('removed')
		await flushPromises()

		expect(store.fetchEnvelopes).toHaveBeenCalledWith({ mailboxId: 22, query: undefined, limit: 20 })
	})
})

describe('Mailbox selection without date groups', () => {
	let store
	let view

	beforeEach(() => {
		const pinia = createPinia()
		setActivePinia(pinia)

		store = useMainStore()
		store.hasFetchedInitialEnvelopes = true
		for (const env of [envelope(1, 3), envelope(2, 2), envelope(3, 1)]) {
			store.envelopes[env.databaseId] = env
		}
		store.getEnvelopes = vi.fn().mockReturnValue([1, 2, 3].map((id) => store.getEnvelope(id)))

		view = mount(Mailbox, {
			props: {
				account: { id: 4 },
				mailbox: { databaseId: 22, accountId: 4 },
				bus: { on: vi.fn(), off: vi.fn() },
			},
			global: {
				plugins: [pinia],
				mixins: [Nextcloud],
				mocks: {
					$route: { params: {} },
				},
				stubs: {
					Envelope: true,
					NcActions: true,
				},
			},
		})
	})

	afterEach(() => {
		view.unmount()
		vi.restoreAllMocks()
	})

	it('selects a range and clears it through the bulk actions', async () => {
		const rows = view.findAllComponents(Envelope)
		rows[0].vm.$emit('update:selected', true)
		await view.vm.$nextTick()
		rows[2].vm.$emit('selectMultiple')
		await view.vm.$nextTick()

		expect(view.vm.selection).toEqual([1, 2, 3])

		view.findComponent(EnvelopeBulkActions).vm.unselectAll()
		await view.vm.$nextTick()

		expect(view.vm.selection).toEqual([])
	})
})
