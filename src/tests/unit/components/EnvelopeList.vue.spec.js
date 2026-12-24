/*!
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { showError } from '@nextcloud/dialogs'
import { flushPromises } from '@vue/test-utils'
import { readFileSync } from 'node:fs'
import { createPinia, setActivePinia } from 'pinia'
import EnvelopeList from '../../../components/EnvelopeList.vue'
import NoTrashMailboxConfiguredError from '../../../errors/NoTrashMailboxConfiguredError.js'
import useMainStore from '../../../store/mainStore.js'

vi.mock('@nextcloud/dialogs', async (importOriginal) => ({
	...await importOriginal(),
	showError: vi.fn(),
}))

function createContext(deleteThread) {
	const envelopes = [
		{ databaseId: 1, threadRootId: 'a' },
		{ databaseId: 2, threadRootId: 'b' },
		{ databaseId: 3, threadRootId: 'c' },
	]
	return {
		selectedEnvelopes: envelopes.slice(0, 2),
		sortedEnvelops: envelopes,
		$route: { params: { mailboxId: 10, threadId: 99 } },
		$router: { push: vi.fn() },
		mainStore: { deleteThread },
		unselectAll: vi.fn(),
	}
}

describe('EnvelopeList', () => {
	beforeEach(() => {
		vi.clearAllMocks()
	})

	it('deletes the selected threads one after another', async () => {
		const pending = []
		const deleteThread = vi.fn(() => new Promise((resolve) => pending.push(resolve)))
		const context = createContext(deleteThread)

		const done = EnvelopeList.methods.deleteAllSelected.call(context)
		await flushPromises()
		const callsBeforeFirstResolve = deleteThread.mock.calls.length
		pending[0]()
		await flushPromises()
		pending[1]()
		await done

		expect(callsBeforeFirstResolve).toBe(1)
		expect(deleteThread).toHaveBeenCalledTimes(2)
		expect(deleteThread).toHaveBeenNthCalledWith(2, { envelope: context.selectedEnvelopes[1] })
		expect(context.unselectAll).toHaveBeenCalled()
	})

	it('stops at the first failed thread', async () => {
		const deleteThread = vi.fn().mockRejectedValue(new Error('denied'))
		const context = createContext(deleteThread)

		await EnvelopeList.methods.deleteAllSelected.call(context)

		expect(deleteThread).toHaveBeenCalledTimes(1)
		expect(showError).toHaveBeenCalledTimes(1)
		expect(context.unselectAll).toHaveBeenCalled()
	})

	it('tells the user when no trash folder is configured', async () => {
		const deleteThread = vi.fn().mockRejectedValue(new NoTrashMailboxConfiguredError())
		const context = createContext(deleteThread)

		await EnvelopeList.methods.deleteAllSelected.call(context)

		expect(deleteThread).toHaveBeenCalledTimes(1)
		expect(showError).toHaveBeenCalledTimes(1)
		expect(t).toHaveBeenCalledWith('mail', 'No trash folder configured')
	})
})

describe('EnvelopeList junk selection', () => {
	let store
	let ctx

	beforeEach(() => {
		setActivePinia(createPinia())
		store = useMainStore()
		store.accountsUnmapped[42] = { junkMailboxId: 10 }
		store.mailboxes[1] = { databaseId: 1, specialRole: 'inbox' }
		store.mailboxes[5] = { databaseId: 5, specialRole: 'junk' }
		store.toggleEnvelopeJunk = vi.fn()
		store.moveEnvelopeToJunk = vi.fn().mockResolvedValue(true)
		ctx = {
			mainStore: store,
			selectedEnvelopes: [],
			unselectAll: vi.fn(),
		}
	})

	it('offers not spam for an unflagged message in the junk mailbox', () => {
		const envelope = { accountId: 42, mailboxId: 5, flags: {} }
		ctx.selectedEnvelopes = [envelope]

		expect(EnvelopeList.computed.isAtLeastOneSelectedJunk.call(ctx)).toBe(true)
		expect(EnvelopeList.computed.isAtLeastOneSelectedNotJunk.call(ctx)).toBe(false)
	})

	it('marks unflagged messages in the junk mailbox as not junk', async () => {
		const envelope = { accountId: 42, mailboxId: 5, flags: {} }
		ctx.selectedEnvelopes = [envelope]

		await EnvelopeList.methods.markSelectionNotJunk.call(ctx)

		expect(store.toggleEnvelopeJunk).toHaveBeenCalledTimes(1)
		expect(store.toggleEnvelopeJunk).toHaveBeenCalledWith({ envelope, removeEnvelope: true })
	})

	it('does not mark an unflagged inbox message as not junk', async () => {
		const envelope = { accountId: 42, mailboxId: 1, flags: {} }
		ctx.selectedEnvelopes = [envelope]

		await EnvelopeList.methods.markSelectionNotJunk.call(ctx)

		expect(store.toggleEnvelopeJunk).not.toHaveBeenCalled()
	})

	describe('read and unread actions of the selection', () => {
		const unreadThread = { databaseId: 1, threadRootId: 'a', flags: { seen: true }, threadHasUnread: true }
		const readMessage = { databaseId: 2, threadRootId: 'b', flags: { seen: true }, threadHasUnread: false }

		const contextFor = (...selected) => {
			setActivePinia(createPinia())
			const store = useMainStore()
			store.preferences['layout-message-view'] = 'threaded'
			store.setThreadSeen = vi.fn()
			return { selectedEnvelopes: selected, mainStore: store, unselectAll: vi.fn(), markSelectedSeen: EnvelopeList.methods.markSelectedSeen }
		}

		it('offers to mark a thread with an unread message read, not unread', () => {
			const context = contextFor(unreadThread)

			expect(EnvelopeList.computed.isAtLeastOneSelectedUnread.call(context)).toBe(true)
			expect(EnvelopeList.computed.isAtLeastOneSelectedRead.call(context)).toBe(false)
		})

		it('offers both actions for a mixed selection', () => {
			const context = contextFor(unreadThread, readMessage)

			expect(EnvelopeList.computed.isAtLeastOneSelectedUnread.call(context)).toBe(true)
			expect(EnvelopeList.computed.isAtLeastOneSelectedRead.call(context)).toBe(true)
		})

		it('marks the selected threads read through the store', async () => {
			const context = contextFor(unreadThread, readMessage)

			await EnvelopeList.methods.markSelectedSeen.call(context, true)

			expect(context.mainStore.setThreadSeen).toHaveBeenCalledWith({ envelope: unreadThread, seen: true })
			expect(context.mainStore.setThreadSeen).toHaveBeenCalledWith({ envelope: readMessage, seen: true })
			expect(context.unselectAll).toHaveBeenCalled()
		})

		it('marks the selected threads unread through the store', async () => {
			const context = contextFor(readMessage)

			await EnvelopeList.methods.markSelectedSeen.call(context, false)

			expect(context.mainStore.setThreadSeen).toHaveBeenCalledWith({ envelope: readMessage, seen: false })
		})
		it('starts marking all selected threads at once', async () => {
			const context = contextFor(unreadThread, readMessage)
			context.mainStore.setThreadSeen = vi.fn(() => new Promise(() => {}))

			EnvelopeList.methods.markSelectedSeen.call(context, true)
			await flushPromises()

			expect(context.mainStore.setThreadSeen).toHaveBeenCalledTimes(2)
		})

		it('continues with the remaining threads and reports the failures once', async () => {
			const context = contextFor(unreadThread, readMessage)
			context.mainStore.setThreadSeen = vi.fn().mockRejectedValue(new Error('offline'))

			await EnvelopeList.methods.markSelectedSeen.call(context, true)

			expect(context.mainStore.setThreadSeen).toHaveBeenCalledTimes(2)
			expect(showError).toHaveBeenCalledTimes(1)
		})

		it('marks all selected threads although the selection is cleared meanwhile', async () => {
			const context = contextFor(unreadThread, readMessage)
			context.unselectAll = vi.fn(() => {
				context.selectedEnvelopes.length = 0
			})

			await EnvelopeList.methods.markSelectedSeen.call(context, true)

			expect(context.mainStore.setThreadSeen).toHaveBeenCalledTimes(2)
		})

		it('uses the right button for each action', () => {
			const source = readFileSync(`${process.cwd()}/src/components/EnvelopeList.vue`, 'utf8')

			expect(source).toMatch(/v-if="isAtLeastOneSelectedUnread"[^>]*?:title="n\('mail', 'Mark \{number\} read'[^>]*?@click\.prevent="markSelectedSeen\(true\)"/s)
			expect(source).toMatch(/v-if="isAtLeastOneSelectedRead"[^>]*?:title="n\('mail', 'Mark \{number\} unread'[^>]*?@click\.prevent="markSelectedSeen\(false\)"/s)
		})
	})
})

describe('EnvelopeList date groups', () => {
	const now = new Date('2025-10-07T12:00:00Z').getTime()
	const envelopes = [
		{ databaseId: 1, dateInt: Math.floor(new Date('2024-12-25T12:00:00Z').getTime() / 1000) },
		{ databaseId: 2, dateInt: Math.floor(new Date('2025-10-07T11:30:00Z').getTime() / 1000) },
		{ databaseId: 3, dateInt: Math.floor(new Date('2025-10-07T11:45:00Z').getTime() / 1000) },
	]
	const contextFor = (groupByDate, sortOrder = 'newest') => {
		const context = { groupByDate, envelopes, sortOrder, mainStore: { syncTimestamp: now } }
		context.dateGroups = EnvelopeList.computed.dateGroups.call(context)
		return context
	}

	it('lists the envelopes group after group', () => {
		const ids = EnvelopeList.computed.sortedEnvelops.call(contextFor(true)).map((env) => env.databaseId)

		expect(ids).toEqual([3, 2, 1])
	})

	const summarize = (sections) => sections.map(({ title, envelopes }) => [title, envelopes.map((env) => env.databaseId)])

	it('splits the envelopes in titled sections', () => {
		const sections = EnvelopeList.computed.sections.call(contextFor(true))

		expect(summarize(sections)).toEqual([['Last hour', [3, 2]], ['2024', [1]]])
	})

	it('follows the sort order across groups', () => {
		const context = contextFor(true, 'oldest')

		expect(EnvelopeList.computed.sortedEnvelops.call(context).map((env) => env.databaseId)).toEqual([1, 2, 3])
		expect(summarize(EnvelopeList.computed.sections.call(context))).toEqual([['2024', [1]], ['Last hour', [2, 3]]])
	})

	it('keeps a flat list without date grouping', () => {
		const context = contextFor(false)

		expect(EnvelopeList.computed.sortedEnvelops.call(context).map((env) => env.databaseId)).toEqual([1, 2, 3])
		expect(EnvelopeList.computed.sections.call(context)).toEqual([])
	})
})

describe('EnvelopeList shift-click selection', () => {
	const envelope = (databaseId) => ({ databaseId, flags: {} })

	const contextFor = (envelopes, threadId) => {
		const context = {
			sortedEnvelops: envelopes,
			selection: [],
			lastToggledId: undefined,
			$route: { params: { threadId } },
		}
		for (const name of ['setEnvelopeSelected', 'onEnvelopeSelectToggle', 'onEnvelopeSelectMultiple', 'findSelectionIndex']) {
			context[name] = EnvelopeList.methods[name].bind(context)
		}
		return context
	}

	it('selects the range from the last toggled envelope', () => {
		const envelopes = [envelope(1), envelope(2), envelope(3), envelope(4)]
		const context = contextFor(envelopes)

		context.onEnvelopeSelectToggle(envelopes[1], true)
		context.onEnvelopeSelectMultiple(envelopes[3])

		expect(context.selection).toEqual([2, 3, 4])
	})

	it('keeps the anchor on the same envelope when new mail arrives above it', () => {
		const envelopes = [envelope(1), envelope(2), envelope(3), envelope(4)]
		const context = contextFor(envelopes)

		context.onEnvelopeSelectToggle(envelopes[1], true)
		context.sortedEnvelops = [envelope(5), ...envelopes]
		context.onEnvelopeSelectMultiple(envelopes[3])

		expect(context.selection).toEqual([2, 3, 4])
	})

	it('selects across date groups in the order they are shown', () => {
		const at = (iso) => Math.floor(new Date(iso).getTime() / 1000)
		const envelopes = [
			{ ...envelope(1), dateInt: at('2024-12-25T12:00:00Z') },
			{ ...envelope(2), dateInt: at('2025-10-07T11:30:00Z') },
			{ ...envelope(3), dateInt: at('2025-10-07T11:45:00Z') },
			{ ...envelope(4), dateInt: at('2025-09-10T12:00:00Z') },
			{ ...envelope(5), dateInt: at('2025-09-20T12:00:00Z') },
		]
		const grouped = { groupByDate: true, envelopes, sortOrder: 'newest', mainStore: { syncTimestamp: new Date('2025-10-07T12:00:00Z').getTime() } }
		grouped.dateGroups = EnvelopeList.computed.dateGroups.call(grouped)
		const sections = EnvelopeList.computed.sections.call(grouped)
		const context = contextFor(EnvelopeList.computed.sortedEnvelops.call(grouped))

		context.onEnvelopeSelectToggle(envelopes[1], true)
		context.onEnvelopeSelectMultiple(envelopes[0])

		expect(sections.map(({ title }) => title)).toEqual(['Last hour', 'Last month', '2024'])
		expect(context.selection).toEqual([2, 5, 4, 1])
	})

	it('starts the range from the open thread when nothing was toggled', () => {
		const envelopes = [envelope(1), envelope(2), envelope(3)]
		const context = contextFor(envelopes, '1')

		context.onEnvelopeSelectMultiple(envelopes[2])

		expect(context.selection).toEqual([1, 2, 3])
	})
})
