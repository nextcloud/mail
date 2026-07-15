/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { shallowMount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import Mailbox from '../../../components/Mailbox.vue'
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

describe('Mailbox', () => {
	let store

	beforeEach(() => {
		setActivePinia(createPinia())

		store = useMainStore()
		store.hasFetchedInitialEnvelopes = true
		store.getEnvelopes = vi.fn().mockReturnValue([])
		store.fetchEnvelopes = vi.fn()
			.mockRejectedValueOnce(new MailboxNotCachedError('22 is not cached'))
			.mockResolvedValue([])
		store.syncEnvelopes = vi.fn()
		store.updateSyncTimestamp = vi.fn()
		store.fetchNextEnvelopes = vi.fn()
	})

	afterEach(() => {
		vi.restoreAllMocks()
	})

	function mountMailbox({ threadId, envelopeList, bus } = {}) {
		store.getEnvelopes = vi.fn().mockReturnValue(envelopeList || [])

		return shallowMount(Mailbox, {
			props: {
				account: { id: 4 },
				mailbox: { databaseId: 22, accountId: 4 },
				bus: bus ?? { on: vi.fn(), off: vi.fn() },
				searchQuery: 'is:pi-other',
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

	it('removes its bus handlers when unmounted', () => {
		const view = mountMailbox()
		const bus = view.props('bus')

		view.unmount()

		expect(bus.off.mock.calls).toEqual(bus.on.mock.calls)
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
})

describe('Mailbox handleShortcut', () => {
	const createContext = (envelopes, threadId) => ({
		envelopes,
		$route: { params: { mailboxId: 3, threadId: String(threadId) } },
		$router: { push: vi.fn() },
		hasDeleteAcl: vi.fn().mockReturnValue(true),
		hasSeenAcl: vi.fn().mockReturnValue(true),
		onDelete: vi.fn(),
		mainStore: {
			deleteThread: vi.fn().mockResolvedValue(),
			setThreadSeen: vi.fn().mockResolvedValue(),
		},
	})

	const handleShortcut = (context, srcKey) => Mailbox.methods.handleShortcut.call(context, { srcKey })

	it('deletes the current thread on backspace', async () => {
		const env = { databaseId: 1, flags: {} }
		const context = createContext([env], 1)

		await handleShortcut(context, 'backspace')

		expect(context.onDelete).toHaveBeenCalledWith(1)
		expect(context.mainStore.deleteThread).toHaveBeenCalledWith({ envelope: env })
	})

	it('does not delete on backspace without the delete right', async () => {
		const context = createContext([{ databaseId: 1, flags: {} }], 1)
		context.hasDeleteAcl.mockReturnValue(false)

		await handleShortcut(context, 'backspace')

		expect(context.onDelete).not.toHaveBeenCalled()
		expect(context.mainStore.deleteThread).not.toHaveBeenCalled()
	})

	it('navigates to the next envelope', async () => {
		const context = createContext([{ databaseId: 1 }, { databaseId: 2 }], 1)

		await handleShortcut(context, 'next')

		expect(context.$router.push).toHaveBeenCalledWith(expect.objectContaining({
			params: expect.objectContaining({ threadId: 2 }),
		}))
	})

	it('does not navigate when the neighbour is the current envelope', async () => {
		const context = createContext([{ databaseId: 1 }, { databaseId: 1 }], 1)

		await handleShortcut(context, 'next')

		expect(context.$router.push).not.toHaveBeenCalled()
	})

	it('does not toggle seen for an envelope without flags', async () => {
		const context = createContext([{ databaseId: 1 }], 1)

		await handleShortcut(context, 'unseen')

		expect(context.hasSeenAcl).not.toHaveBeenCalled()
		expect(context.mainStore.setThreadSeen).not.toHaveBeenCalled()
	})

	it('toggles seen for an envelope with flags', async () => {
		const env = { databaseId: 1, flags: { seen: false } }
		const context = createContext([env], 1)

		await handleShortcut(context, 'unseen')

		expect(context.mainStore.setThreadSeen).toHaveBeenCalledWith({ envelope: env })
	})
})
