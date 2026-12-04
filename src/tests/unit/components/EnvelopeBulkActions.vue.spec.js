/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { showError } from '@nextcloud/dialogs'
import { flushPromises } from '@vue/test-utils'
import { readFileSync } from 'node:fs'
import { createPinia, setActivePinia } from 'pinia'
import EnvelopeBulkActions from '../../../components/EnvelopeBulkActions.vue'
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
		envelopes,
		$route: { params: { mailboxId: 10, threadId: 99 } },
		$router: { push: vi.fn() },
		mainStore: { deleteThread },
		unselectAll: vi.fn(),
		$emit: vi.fn(),
	}
}

describe('EnvelopeBulkActions', () => {
	beforeEach(() => {
		vi.clearAllMocks()
	})

	it('deletes the selected threads one after another', async () => {
		const pending = []
		const deleteThread = vi.fn(() => new Promise((resolve) => pending.push(resolve)))
		const context = createContext(deleteThread)

		const done = EnvelopeBulkActions.methods.deleteAllSelected.call(context)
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
		expect(context.$emit).toHaveBeenCalledWith('removed')
	})

	it('stops at the first failed thread', async () => {
		const deleteThread = vi.fn().mockRejectedValue(new Error('denied'))
		const context = createContext(deleteThread)

		await EnvelopeBulkActions.methods.deleteAllSelected.call(context)

		expect(deleteThread).toHaveBeenCalledTimes(1)
		expect(showError).toHaveBeenCalledTimes(1)
		expect(context.unselectAll).toHaveBeenCalled()
	})

	it('tells the user when no trash folder is configured', async () => {
		const deleteThread = vi.fn().mockRejectedValue(new NoTrashMailboxConfiguredError())
		const context = createContext(deleteThread)

		await EnvelopeBulkActions.methods.deleteAllSelected.call(context)

		expect(deleteThread).toHaveBeenCalledTimes(1)
		expect(showError).toHaveBeenCalledTimes(1)
		expect(t).toHaveBeenCalledWith('mail', 'No trash folder configured')
	})
})

describe('EnvelopeBulkActions flag selection', () => {
	function createFlagContext(markEnvelopeImportantOrUnimportant) {
		return {
			selectedEnvelopes: [{ databaseId: 1 }, { databaseId: 2 }],
			mainStore: { markEnvelopeImportantOrUnimportant },
			updatingSelection: false,
			applyToSelection: EnvelopeBulkActions.methods.applyToSelection,
			unselectAll: vi.fn(),
		}
	}

	it('marks the selected messages as important one after another', async () => {
		const pending = []
		const markEnvelopeImportantOrUnimportant = vi.fn(() => new Promise((resolve) => pending.push(resolve)))
		const context = createFlagContext(markEnvelopeImportantOrUnimportant)

		const done = EnvelopeBulkActions.methods.markSelectionImportant.call(context)
		await flushPromises()
		const callsBeforeFirstResolve = markEnvelopeImportantOrUnimportant.mock.calls.length
		pending[0]()
		await flushPromises()
		pending[1]()
		await done

		expect(callsBeforeFirstResolve).toBe(1)
		expect(markEnvelopeImportantOrUnimportant).toHaveBeenNthCalledWith(1, { envelope: context.selectedEnvelopes[0], addTag: true })
		expect(markEnvelopeImportantOrUnimportant).toHaveBeenNthCalledWith(2, { envelope: context.selectedEnvelopes[1], addTag: true })
		expect(context.unselectAll).toHaveBeenCalled()
		expect(context.updatingSelection).toBe(false)
	})

	it('stops at the first message that cannot be marked', async () => {
		const markEnvelopeImportantOrUnimportant = vi.fn().mockRejectedValue(new Error('denied'))
		const context = createFlagContext(markEnvelopeImportantOrUnimportant)

		await EnvelopeBulkActions.methods.markSelectionUnimportant.call(context)

		expect(markEnvelopeImportantOrUnimportant).toHaveBeenCalledTimes(1)
		expect(context.unselectAll).toHaveBeenCalled()
		expect(context.updatingSelection).toBe(false)
	})

	it('ignores a second run while one is in progress', async () => {
		const markEnvelopeImportantOrUnimportant = vi.fn()
		const context = createFlagContext(markEnvelopeImportantOrUnimportant)
		context.updatingSelection = true

		await EnvelopeBulkActions.methods.markSelectionImportant.call(context)

		expect(markEnvelopeImportantOrUnimportant).not.toHaveBeenCalled()
		expect(context.unselectAll).not.toHaveBeenCalled()
	})
})

describe('EnvelopeBulkActions junk selection', () => {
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
			$emit: vi.fn(),
		}
	})

	it('offers not spam for an unflagged message in the junk mailbox', () => {
		const envelope = { accountId: 42, mailboxId: 5, flags: {} }
		ctx.selectedEnvelopes = [envelope]

		expect(EnvelopeBulkActions.computed.isAtLeastOneSelectedJunk.call(ctx)).toBe(true)
		expect(EnvelopeBulkActions.computed.isAtLeastOneSelectedNotJunk.call(ctx)).toBe(false)
	})

	it('marks unflagged messages in the junk mailbox as not junk', async () => {
		const envelope = { accountId: 42, mailboxId: 5, flags: {} }
		ctx.selectedEnvelopes = [envelope]

		await EnvelopeBulkActions.methods.markSelectionNotJunk.call(ctx)

		expect(store.toggleEnvelopeJunk).toHaveBeenCalledTimes(1)
		expect(store.toggleEnvelopeJunk).toHaveBeenCalledWith({ envelope, removeEnvelope: true })
	})

	it('does not mark an unflagged inbox message as not junk', async () => {
		const envelope = { accountId: 42, mailboxId: 1, flags: {} }
		ctx.selectedEnvelopes = [envelope]

		await EnvelopeBulkActions.methods.markSelectionNotJunk.call(ctx)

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
			return { selectedEnvelopes: selected, mainStore: store, unselectAll: vi.fn(), markSelectedSeen: EnvelopeBulkActions.methods.markSelectedSeen }
		}

		it('offers to mark a thread with an unread message read, not unread', () => {
			const context = contextFor(unreadThread)

			expect(EnvelopeBulkActions.computed.isAtLeastOneSelectedUnread.call(context)).toBe(true)
			expect(EnvelopeBulkActions.computed.isAtLeastOneSelectedRead.call(context)).toBe(false)
		})

		it('offers both actions for a mixed selection', () => {
			const context = contextFor(unreadThread, readMessage)

			expect(EnvelopeBulkActions.computed.isAtLeastOneSelectedUnread.call(context)).toBe(true)
			expect(EnvelopeBulkActions.computed.isAtLeastOneSelectedRead.call(context)).toBe(true)
		})

		it('marks the selected threads read through the store', async () => {
			const context = contextFor(unreadThread, readMessage)

			await EnvelopeBulkActions.methods.markSelectedSeen.call(context, true)

			expect(context.mainStore.setThreadSeen).toHaveBeenCalledWith({ envelope: unreadThread, seen: true })
			expect(context.mainStore.setThreadSeen).toHaveBeenCalledWith({ envelope: readMessage, seen: true })
			expect(context.unselectAll).toHaveBeenCalled()
		})

		it('marks the selected threads unread through the store', async () => {
			const context = contextFor(readMessage)

			await EnvelopeBulkActions.methods.markSelectedSeen.call(context, false)

			expect(context.mainStore.setThreadSeen).toHaveBeenCalledWith({ envelope: readMessage, seen: false })
		})
		it('starts marking all selected threads at once', async () => {
			const context = contextFor(unreadThread, readMessage)
			context.mainStore.setThreadSeen = vi.fn(() => new Promise(() => {}))

			EnvelopeBulkActions.methods.markSelectedSeen.call(context, true)
			await flushPromises()

			expect(context.mainStore.setThreadSeen).toHaveBeenCalledTimes(2)
		})

		it('continues with the remaining threads and reports the failures once', async () => {
			const context = contextFor(unreadThread, readMessage)
			context.mainStore.setThreadSeen = vi.fn().mockRejectedValue(new Error('offline'))

			await EnvelopeBulkActions.methods.markSelectedSeen.call(context, true)

			expect(context.mainStore.setThreadSeen).toHaveBeenCalledTimes(2)
			expect(showError).toHaveBeenCalledTimes(1)
		})

		it('marks all selected threads although the selection is cleared meanwhile', async () => {
			const context = contextFor(unreadThread, readMessage)
			context.unselectAll = vi.fn(() => {
				context.selectedEnvelopes.length = 0
			})

			await EnvelopeBulkActions.methods.markSelectedSeen.call(context, true)

			expect(context.mainStore.setThreadSeen).toHaveBeenCalledTimes(2)
		})

		it('uses the right button for each action', () => {
			const source = readFileSync(`${process.cwd()}/src/components/EnvelopeBulkActions.vue`, 'utf8')

			expect(source).toMatch(/v-if="isAtLeastOneSelectedUnread"[^>]*?:title="n\('mail', 'Mark \{number\} read'[^>]*?@click\.prevent="markSelectedSeen\(true\)"/s)
			expect(source).toMatch(/v-if="isAtLeastOneSelectedRead"[^>]*?:title="n\('mail', 'Mark \{number\} unread'[^>]*?@click\.prevent="markSelectedSeen\(false\)"/s)
		})
	})
})
