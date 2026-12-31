/*!
 * SPDX-FileCopyrightText: 2020-2024 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { showConfirmation, showError, TOAST_DEFAULT_TIMEOUT } from '@nextcloud/dialogs'
import { flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { curry, range, reverse } from 'ramda'
import CouldNotConnectError from '../../../errors/CouldNotConnectError.js'
import * as AccountService from '../../../service/AccountService.js'
import * as DraftService from '../../../service/DraftService.js'
import * as InternalAddressService from '../../../service/InternalAddressService.js'
import * as MailboxService from '../../../service/MailboxService.js'
import * as MessageService from '../../../service/MessageService.js'
import * as NotificationService from '../../../service/NotificationService.js'
import * as OutboxService from '../../../service/OutboxService.js'
import * as PreferenceService from '../../../service/PreferenceService.js'
import { PAGE_SIZE, PRIORITY_INBOX_ID, UNIFIED_ACCOUNT_ID, UNIFIED_INBOX_ID } from '../../../store/constants.js'
import useMainStore from '../../../store/mainStore.js'
import useOutboxStore from '../../../store/outboxStore.js'
import { normalizedEnvelopeListId } from '../../../util/normalization.js'

vi.mock('@nextcloud/dialogs', async (importOriginal) => ({
	...await importOriginal(),
	showError: vi.fn(),
	showConfirmation: vi.fn((params) => new Promise((resolve) => {
		resolve(true)
	})),
}))
vi.mock('../../../service/AccountService.js')
vi.mock('../../../service/DraftService.js')
vi.mock('../../../service/InternalAddressService.js')
vi.mock('../../../service/MailboxService.js')
vi.mock('../../../service/MessageService.js')
vi.mock('../../../service/NotificationService.js')
vi.mock('../../../service/OutboxService.js')
vi.mock('../../../service/PreferenceService.js')
vi.mock('../../../util/normalization.js', () => ({
	__esModule: true,
	// Supply a default list id ('') to prevent annoying errors
	normalizedEnvelopeListId: vi.fn(() => ''),
}))

const mockEnvelope = curry((mailboxId, uid) => ({
	databaseId: mailboxId * 1000 + uid,
	mailboxId,
	uid,
	dateInt: uid * 10000,
	threadRootId: Math.random().toString(),
}))

describe('Vuex store actions', () => {
	let store

	beforeEach(() => {
		setActivePinia(createPinia())

		store = useMainStore()
	})

	afterEach(() => {
		vi.clearAllMocks()
	})

	it('creates a mailbox', async () => {
		const account = {
			id: 13,
			personalNamespace: '',
			mailboxes: [],
		}
		const name = 'Important'
		const mailbox = {
			name: 'Important',
		}

		store.addAccountMutation(account)

		MailboxService.create.mockResolvedValue(mailbox)

		const result = await store.createMailbox({ account, name })

		expect(result).toEqual(mailbox)
		expect(MailboxService.create).toHaveBeenCalledWith(13, 'Important')
	})

	it('unfolds a folded account when a mailbox is created in it', async () => {
		const account = {
			id: 13,
			personalNamespace: '',
			mailboxes: [],
			folded: true,
		}
		MailboxService.create.mockResolvedValue({ name: 'Important' })
		PreferenceService.savePreference.mockResolvedValue(undefined)
		store.addAccountMutation(account)

		await store.createMailbox({ account: store.accountsUnmapped[13], name: 'Important' })

		expect(store.accountsUnmapped[13].folded).toBe(false)
		expect(PreferenceService.savePreference).toHaveBeenCalledWith(
			'account-settings',
			JSON.stringify([{ accountId: 13, collapsed: false, folded: false }]),
		)
	})

	it('still creates the mailbox when saving the unfolded state fails', async () => {
		const account = {
			id: 13,
			personalNamespace: '',
			mailboxes: [],
			folded: true,
		}
		const mailbox = { name: 'Important' }
		MailboxService.create.mockResolvedValue(mailbox)
		PreferenceService.savePreference.mockRejectedValue(new Error('network down'))
		store.addAccountMutation(account)

		const result = await store.createMailbox({ account: store.accountsUnmapped[13], name: 'Important' })

		expect(result).toEqual(mailbox)
		expect(store.accountsUnmapped[13].folded).toBe(false)
	})

	it('does not save the folded state when a mailbox is created in an unfolded account', async () => {
		const account = {
			id: 13,
			personalNamespace: '',
			mailboxes: [],
		}
		MailboxService.create.mockResolvedValue({ name: 'Important' })
		store.addAccountMutation(account)

		await store.createMailbox({ account: store.accountsUnmapped[13], name: 'Important' })

		expect(PreferenceService.savePreference).not.toHaveBeenCalled()
	})

	it('saves account settings in order so an older save cannot overwrite a newer one', async () => {
		store.addAccountMutation({ id: 13, personalNamespace: '', mailboxes: [] })
		store.addAccountMutation({ id: 14, personalNamespace: '', mailboxes: [] })
		let finishFirstSave
		PreferenceService.savePreference
			.mockImplementationOnce(() => new Promise((resolve) => {
				finishFirstSave = resolve
			}))
			.mockResolvedValue(undefined)

		const first = store.toggleAccountFolded(13)
		const second = store.toggleAccountFolded(14)
		await vi.waitFor(() => expect(finishFirstSave).toBeDefined())

		expect(PreferenceService.savePreference).toHaveBeenCalledTimes(1)

		finishFirstSave()
		await Promise.all([first, second])

		expect(PreferenceService.savePreference).toHaveBeenCalledTimes(2)
		expect(PreferenceService.savePreference).toHaveBeenLastCalledWith(
			'account-settings',
			JSON.stringify([{ accountId: 13, folded: true }, { accountId: 14, folded: true }]),
		)
	})

	it('keeps saving account settings after a failed save', async () => {
		store.addAccountMutation({ id: 13, personalNamespace: '', mailboxes: [] })
		store.addAccountMutation({ id: 14, personalNamespace: '', mailboxes: [] })
		PreferenceService.savePreference
			.mockRejectedValueOnce(new Error('network down'))
			.mockResolvedValue(undefined)

		await expect(store.toggleAccountFolded(13)).rejects.toThrow('network down')
		await store.toggleAccountFolded(14)

		expect(store.accountsUnmapped[14].folded).toBe(true)
		expect(PreferenceService.savePreference).toHaveBeenLastCalledWith(
			'account-settings',
			JSON.stringify([{ accountId: 13, folded: false }, { accountId: 14, folded: true }]),
		)
	})

	it('does not undo a newer change when an older folded save fails', async () => {
		store.addAccountMutation({ id: 13, personalNamespace: '', mailboxes: [] })
		MailboxService.create.mockResolvedValue({ name: 'Important' })
		let failSave
		PreferenceService.savePreference
			.mockImplementationOnce(() => new Promise((resolve, reject) => {
				failSave = reject
			}))
			.mockResolvedValue(undefined)

		const toggle = store.toggleAccountFolded(13)
		await vi.waitFor(() => expect(failSave).toBeDefined())
		const unfold = store.createMailbox({ account: store.accountsUnmapped[13], name: 'Important' })
		await vi.waitFor(() => expect(store.accountsUnmapped[13].folded).toBe(false))
		failSave(new Error('network down'))

		await expect(toggle).rejects.toThrow('network down')
		await unfold
		expect(store.accountsUnmapped[13].folded).toBe(false)
	})

	it('does not undo a newer change that ends in the same folded state when an older save fails', async () => {
		store.addAccountMutation({ id: 13, personalNamespace: '', mailboxes: [] })
		MailboxService.create.mockResolvedValue({ name: 'Important' })
		let failSave
		PreferenceService.savePreference
			.mockImplementationOnce(() => new Promise((resolve, reject) => {
				failSave = reject
			}))
			.mockResolvedValue(undefined)

		const firstToggle = store.toggleAccountFolded(13)
		await vi.waitFor(() => expect(failSave).toBeDefined())
		const unfold = store.createMailbox({ account: store.accountsUnmapped[13], name: 'Important' })
		await vi.waitFor(() => expect(store.accountsUnmapped[13].folded).toBe(false))
		const secondToggle = store.toggleAccountFolded(13)
		failSave(new Error('network down'))

		await expect(firstToggle).rejects.toThrow('network down')
		await Promise.all([unfold, secondToggle])
		expect(store.accountsUnmapped[13].folded).toBe(true)
	})

	it('saves the composer size and keeps it in the store', async () => {
		PreferenceService.savePreference.mockResolvedValue(undefined)

		await store.saveModalSize('large')

		expect(store.getPreference('modal-size')).toBe('large')
		expect(PreferenceService.savePreference).toHaveBeenCalledWith('modal-size', 'large')
	})

	it('restores the composer size when saving it fails', async () => {
		store.savePreferenceMutation({ key: 'modal-size', value: 'normal' })
		PreferenceService.savePreference.mockRejectedValue(new Error('network down'))

		await expect(store.saveModalSize('large')).rejects.toThrow('network down')

		expect(store.getPreference('modal-size')).toBe('normal')
	})

	it('restores the folded state when saving it fails', async () => {
		store.addAccountMutation({
			id: 13,
			personalNamespace: '',
			mailboxes: [],
		})
		const error = new Error('network down')
		PreferenceService.savePreference.mockRejectedValue(error)

		await expect(store.toggleAccountFolded(13)).rejects.toThrow(error)

		expect(store.accountsUnmapped[13].folded).toBe(false)
		expect(store.allAccountSettings).toContainEqual({ accountId: 13, folded: false })
	})

	it('toggles and persists the folded state of an account', async () => {
		store.addAccountMutation({
			id: 13,
			personalNamespace: '',
			mailboxes: [],
		})
		PreferenceService.savePreference.mockResolvedValue(undefined)

		await store.toggleAccountFolded(13)

		expect(store.accountsUnmapped[13].folded).toBe(true)
		expect(PreferenceService.savePreference).toHaveBeenCalledWith(
			'account-settings',
			JSON.stringify([{ accountId: 13, folded: true }]),
		)

		await store.toggleAccountFolded(13)

		expect(store.accountsUnmapped[13].folded).toBe(false)
		expect(PreferenceService.savePreference).toHaveBeenLastCalledWith(
			'account-settings',
			JSON.stringify([{ accountId: 13, folded: false }]),
		)
	})

	it('creates a sub-mailbox', async () => {
		const account = {
			id: 13,
			personalNamespace: '',
			mailboxes: [],
		}
		const name = 'Archive.2020'
		const mailbox = {
			name: 'Archive.2020',
		}

		store.addAccountMutation(account)

		MailboxService.create.mockResolvedValue(mailbox)

		const result = await store.createMailbox({ account, name })

		expect(result).toEqual(mailbox)
		expect(MailboxService.create).toHaveBeenCalledWith(13, 'Archive.2020')
	})

	it('adds a prefix to new mailboxes if the account has a personal namespace', async () => {
		const account = {
			id: 13,
			personalNamespace: 'INBOX.',
			mailboxes: [],
		}
		const name = 'Important'
		const mailbox = {
			name: 'INBOX.Important',
		}

		store.addAccountMutation(account)

		MailboxService.create.mockResolvedValue(mailbox)

		const result = await store.createMailbox({ account, name })

		expect(result).toEqual(mailbox)
		expect(MailboxService.create).toHaveBeenCalledWith(13, 'INBOX.Important')
	})

	it('adds no prefix to new sub-mailboxes if the account has a personal namespace', async () => {
		const account = {
			id: 13,
			personalNamespace: 'INBOX.',
			mailboxes: [],
		}
		const name = 'INBOX.Archive.2020'
		const mailbox = {
			name: 'INBOX.Archive.2020',
		}

		store.addAccountMutation(account)

		MailboxService.create.mockResolvedValue(mailbox)

		const result = await store.createMailbox({ account, name })

		expect(result).toEqual(mailbox)
		expect(MailboxService.create).toHaveBeenCalledWith(13, 'INBOX.Archive.2020')
	})

	it('combines unified inbox even if no inboxes are present', async () => {
		const envelopes = await store.fetchEnvelopes({
			mailboxId: UNIFIED_INBOX_ID,
		})

		expect(envelopes).toEqual([])
	})

	it('creates a unified page from one mailbox', async () => {
		const account = {
			id: 13,
			personalNamespace: 'INBOX.',
			mailboxes: [],
		}

		store.addAccountMutation(account)
		store.addMailboxMutation({
			account,
			mailbox: {
				id: 'INBOX',
				name: 'INBOX',
				databaseId: 21,
				accountId: 13,
				specialRole: 'inbox',
			},
		})
		store.addMailboxMutation({
			account,
			mailbox: {
				id: 'Drafts',
				name: 'Drafts',
				databaseId: 22,
				accountId: 13,
				specialRole: 'draft',
			},
		})

		store.addEnvelopesMutation = vi.fn()

		MessageService.fetchEnvelopes.mockReturnValueOnce(Promise.resolve([{
			databaseId: 123,
			mailboxId: 21,
			uid: 321,
			subject: 'msg1',
		}]))

		const envelopes = await store.fetchEnvelopes({
			mailboxId: UNIFIED_INBOX_ID,
		})

		expect(envelopes).toEqual([
			{
				databaseId: 123,
				mailboxId: 21,
				uid: 321,
				subject: 'msg1',
			},
		])
		expect(store.addEnvelopesMutation).toBeCalledWith({
			envelopes: [{
				databaseId: 123,
				mailboxId: 21,
				uid: 321,
				subject: 'msg1',
			}],
			query: undefined,
		})
	})

	it('fetches the next individual page', async () => {
		const msgs1 = reverse(range(30, 40))
		const page1 = reverse(range(10, 30))

		const account13 = {
			id: 13,
		}

		store.preferences['sort-order'] = 'newest'
		store.preferences['layout-message-view'] = 'threaded'

		store.addAccountMutation(account13)
		store.addMailboxMutation({
			account: account13,
			mailbox: {
				name: 'INBOX',
				databaseId: 11,
				specialRole: 'inbox',
			},
		})
		store.addMailboxMutation({
			account: account13,
			mailbox: {
				name: 'Drafts',
				databaseId: 12,
				specialRole: 'draft',
			},
		})

		// Add initial envelopes
		store.addEnvelopesMutation({
			envelopes: msgs1.map(mockEnvelope(11)),
			addToUnifiedMailboxes: true,
		})

		// Mock fetching next pages
		MessageService.fetchEnvelopes.mockImplementation(async (accountId, mailboxId) => {
			if (accountId !== 13 || mailboxId !== 11) {
				return []
			}

			return page1.map(mockEnvelope(11))
		})

		await store.fetchNextEnvelopePage({
			mailboxId: UNIFIED_INBOX_ID,
			quantity: PAGE_SIZE,
		})

		expect(MessageService.fetchEnvelopes).toHaveBeenCalledTimes(1)
		expect(MessageService.fetchEnvelopes)
			.toHaveBeenNthCalledWith(1, 13, 11, undefined, 300000, PAGE_SIZE, 'newest', 'threaded')
		expect(store.mailboxes[UNIFIED_INBOX_ID].envelopeLists[''].toSorted()).toEqual([
			// Initial envelopes
			...msgs1.map(mockEnvelope(11)),

			// Fetched page for mailbox 11
			...page1.map(mockEnvelope(11)),
		].map((e) => e.databaseId).sort())
		expect(store.mailboxes[11].envelopeLists[''].toSorted()).toEqual([
			// Initial envelopes
			...msgs1.map(mockEnvelope(11)),

			// Fetched page for mailbox 11
			...page1.map(mockEnvelope(11)),
		].map((e) => e.databaseId).sort())
	})

	it('builds the next unified page with local data', async () => {
		const msgs1 = reverse(range(20, 70))
		const page1 = reverse(range(50, 60))

		const account13 = {
			id: 13,
		}

		store.preferences['sort-order'] = 'newest'

		store.addAccountMutation(account13)
		store.addMailboxMutation({
			account: account13,
			mailbox: {
				name: 'INBOX',
				databaseId: 11,
				specialRole: 'inbox',
			},
		})
		store.addMailboxMutation({
			account: account13,
			mailbox: {
				name: 'Drafts',
				databaseId: 12,
				specialRole: 'draft',
			},
		})

		// Add initial envelopes
		store.addEnvelopesMutation({
			envelopes: msgs1.map(mockEnvelope(11)),
			addToUnifiedMailboxes: false,
		})

		// Also add some envelopes to the unified mailbox
		store.addEnvelopesMutation({
			envelopes: page1.map(mockEnvelope(11)),
			addToUnifiedMailboxes: true,
		})

		// Mock fetching next pages (not called but makes failures easier to understand)
		MessageService.fetchEnvelopes.mockImplementation(async () => {
			throw new Error('Tried to fetch messages')
		})

		await store.fetchNextEnvelopePage({
			mailboxId: UNIFIED_INBOX_ID,
			quantity: PAGE_SIZE,
		})

		expect(MessageService.fetchEnvelopes).not.toHaveBeenCalled()
		expect(store.mailboxes[UNIFIED_INBOX_ID].envelopeLists[''].toSorted()).toEqual([
			// Initial envelopes
			...page1.map(mockEnvelope(11)),

			// Envelopes loaded from local state
			...range(30, 50).map(mockEnvelope(11)),
		].map((e) => e.databaseId).sort())
	})

	it('builds the next unified page with partial fetch', async () => {
		const page1 = reverse(range(30, 35))
		const page2 = reverse(range(25, 30))
		const msgs2 = reverse(range(60, 70))

		const account13 = {
			id: 13,
		}
		const account26 = {
			id: 26,
		}

		store.preferences['sort-order'] = 'newest'
		store.preferences['layout-message-view'] = 'threaded'

		store.addAccountMutation(account13)
		store.addAccountMutation(account26)
		store.addMailboxMutation({
			account: account13,
			mailbox: {
				name: 'INBOX',
				databaseId: 11,
				specialRole: 'inbox',
			},
		})
		store.addMailboxMutation({
			account: account13,
			mailbox: {
				name: 'Drafts',
				databaseId: 12,
				specialRole: 'draft',
			},
		})
		store.addMailboxMutation({
			account: account26,
			mailbox: {
				name: 'INBOX',
				databaseId: 21,
				specialRole: 'inbox',
			},
		})
		store.addMailboxMutation({
			account: account26,
			mailbox: {
				name: 'Drafts',
				databaseId: 22,
				specialRole: 'draft',
			},
		})

		// Add initial pages
		store.addEnvelopesMutation({
			envelopes: page1.map(mockEnvelope(11)),
		})
		store.addEnvelopesMutation({
			envelopes: msgs2.map(mockEnvelope(21)),
		})

		// Mock fetching next pages
		MessageService.fetchEnvelopes.mockImplementation(async (
			accountId,
			mailboxId,
			query,
			cursor,
			limit,
			sortOrder,
		) => {
			if (accountId !== 13 || mailboxId !== 11) {
				return []
			}

			expect(sortOrder).toBe('newest')
			return page2.map(mockEnvelope(11)).filter((e) => e.dateInt < cursor).slice(0, limit)
		})

		await store.fetchNextEnvelopePage({
			mailboxId: UNIFIED_INBOX_ID,
			quantity: PAGE_SIZE,
		})

		expect(MessageService.fetchEnvelopes).toHaveBeenCalledTimes(2)
		expect(MessageService.fetchEnvelopes)
			.toHaveBeenNthCalledWith(1, 13, 11, undefined, 300000, PAGE_SIZE, 'newest', 'threaded')
		expect(MessageService.fetchEnvelopes)
			.toHaveBeenNthCalledWith(2, 26, 21, undefined, 600000, PAGE_SIZE, 'newest', 'threaded')
		expect(store.mailboxes[UNIFIED_INBOX_ID].envelopeLists[''].toSorted()).toEqual([
			// Initial envelopes
			...page1.map(mockEnvelope(11)),
			...msgs2.map(mockEnvelope(21)),

			// Fetched page for mailbox 11
			...page2.map(mockEnvelope(11)),
		].map((e) => e.databaseId).sort())
		expect(store.mailboxes[11].envelopeLists[''].toSorted()).toEqual([
			// Initial envelopes
			...page1.map(mockEnvelope(11)),

			// Fetched page for mailbox 11
			...page2.map(mockEnvelope(11)),
		].map((e) => e.databaseId).sort())
		expect(store.mailboxes[21].envelopeLists[''].toSorted())
			.toEqual(msgs2.map(mockEnvelope(21)).map((e) => e.databaseId).toSorted())
	})

	describe('thread unread state', () => {
		const envelope = (databaseId, seen, extra = {}) => ({
			databaseId,
			accountId: 13,
			mailboxId: 27,
			threadRootId: 'root',
			flags: { seen },
			...extra,
		})
		const controlledWrites = () => {
			const writes = {}
			MessageService.setEnvelopeFlags.mockImplementation((id) => new Promise((resolve, reject) => {
				writes[id] = { resolve, reject }
			}))
			return writes
		}

		beforeEach(() => {
			store.addAccountMutation({ id: 13 })
			store.mailboxes[27] = { databaseId: 27, accountId: 13, unread: 0, envelopeLists: {}, syncMarkers: {} }
			store.preferences['layout-message-view'] = 'threaded'
		})

		describe('isEnvelopeUnread', () => {
			it('is unread when the message is unread or the server reports an unread thread', () => {
				expect(store.isEnvelopeUnread(envelope(3, false))).toBe(true)
				expect(store.isEnvelopeUnread(envelope(3, true, { threadHasUnread: true }))).toBe(true)
				expect(store.isEnvelopeUnread(envelope(3, true, { threadHasUnread: false }))).toBe(false)
				expect(store.isEnvelopeUnread(envelope(3, true))).toBe(false)
			})

			it('ignores the thread state in the singleton layout', () => {
				store.preferences['layout-message-view'] = 'singleton'

				expect(store.isEnvelopeUnread(envelope(3, true, { threadHasUnread: true }))).toBe(false)
			})

			it('follows the server after a sync for a loaded thread', () => {
				const row = envelope(3, true, { threadHasUnread: false, thread: [1, 3], tags: [] })
				store.envelopes = { 1: envelope(1, true), 3: row }

				store.updateEnvelopeMutation({ envelope: { ...row, threadHasUnread: true } })

				expect(store.isEnvelopeUnread(row)).toBe(true)
			})

			it('does not keep a stale local unread message once the server says the thread is read', () => {
				const row = envelope(3, true, { threadHasUnread: true, thread: [1, 3], tags: [] })
				store.envelopes = { 1: envelope(1, false), 3: row }

				store.updateEnvelopeMutation({ envelope: { ...row, threadHasUnread: false } })

				expect(store.isEnvelopeUnread(row)).toBe(false)
			})

			it('does not look at other envelopes', () => {
				const rows = Array.from({ length: 3000 }, (v, i) => envelope(i + 1, true, { threadRootId: `root-${i % 100}`, threadHasUnread: false }))
				store.envelopes = Object.fromEntries(rows.map((row) => [row.databaseId, row]))
				const spy = vi.spyOn(store, 'getEnvelopesByThreadRootId')

				rows.forEach((row) => store.isEnvelopeUnread(row))
				store.addEnvelopesMutation({ envelopes: [envelope(4000, true, { mailboxId: 27, threadRootId: 'root-1' })], query: undefined })
				rows.forEach((row) => store.isEnvelopeUnread(row))

				expect(spy).not.toHaveBeenCalled()
			})
		})

		describe('updateThreadUnreadMutation', () => {
			it('flags every message of the thread when one is unread', () => {
				const row = envelope(3, true, { threadHasUnread: false })
				const older = envelope(1, false, { threadHasUnread: false })
				store.envelopes = { 1: older, 3: row }

				store.updateThreadUnreadMutation(row)

				expect(row.threadHasUnread).toBe(true)
				expect(older.threadHasUnread).toBe(true)
			})

			it('clears the state when a loaded thread has no unread message left', () => {
				const row = envelope(3, true, { threadHasUnread: true, thread: [1, 3] })
				store.envelopes = { 1: envelope(1, true, { threadHasUnread: true }), 3: row }

				store.updateThreadUnreadMutation(row)

				expect(row.threadHasUnread).toBe(false)
			})

			it('keeps the server value of a thread that is not loaded', () => {
				const row = envelope(3, true, { threadHasUnread: true })
				store.envelopes = { 3: row }

				store.updateThreadUnreadMutation(row)

				expect(row.threadHasUnread).toBe(true)
			})

			it('ignores deleted messages and other mailboxes', () => {
				const row = envelope(3, true, { threadHasUnread: true, thread: [1, 2, 3] })
				const sent = envelope(2, false, { mailboxId: 28, threadHasUnread: true })
				store.envelopes = {
					1: envelope(1, false, { flags: { seen: false, deleted: true } }),
					2: sent,
					3: row,
				}

				store.updateThreadUnreadMutation(row)

				expect(row.threadHasUnread).toBe(false)
				expect(sent.threadHasUnread).toBe(true)
			})

			it('does not group unthreaded messages', () => {
				const row = envelope(3, true, { threadRootId: null, threadHasUnread: false })
				const other = envelope(4, false, { threadRootId: null, threadHasUnread: false })
				store.envelopes = { 3: row, 4: other }

				store.updateThreadUnreadMutation(row)

				expect(row.threadHasUnread).toBe(false)
				expect(other.threadHasUnread).toBe(false)
			})
		})

		describe('toggleEnvelopeSeen', () => {
			it('only restores the seen flag when a write fails', async () => {
				const row = envelope(3, true, { threadHasUnread: false })
				store.envelopes = { 3: row }
				MessageService.setEnvelopeFlags.mockRejectedValue(new Error('offline'))

				await expect(store.toggleEnvelopeSeen({ envelope: row, seen: false })).rejects.toThrow('offline')

				expect(row.flags.seen).toBe(true)
				expect(store.isEnvelopeUnread(row)).toBe(false)
			})

			it('keeps the thread unread when another message became unread while a write was pending', async () => {
				const a = envelope(1, true, { thread: [1, 3] })
				const b = envelope(3, true, { thread: [1, 3] })
				store.envelopes = { 1: a, 3: b }
				const writes = controlledWrites()

				const pendingA = store.toggleEnvelopeSeen({ envelope: a, seen: false })
				const pendingB = store.toggleEnvelopeSeen({ envelope: b, seen: false })
				writes[3].resolve({})
				await pendingB
				writes[1].reject(new Error('offline'))
				await expect(pendingA).rejects.toThrow('offline')

				expect(store.isEnvelopeUnread(b)).toBe(true)
			})

			it.each([
				['A then B', [1, 3]],
				['B then A', [3, 1]],
			])('clears the thread unread state when two pending writes fail (%s)', async (name, order) => {
				const a = envelope(1, true, { thread: [1, 3] })
				const b = envelope(3, true, { thread: [1, 3] })
				store.envelopes = { 1: a, 3: b }
				const writes = controlledWrites()

				const pending = {
					1: store.toggleEnvelopeSeen({ envelope: a, seen: false }).catch(() => {}),
					3: store.toggleEnvelopeSeen({ envelope: b, seen: false }).catch(() => {}),
				}
				for (const id of order) {
					writes[id].reject(new Error('offline'))
					await pending[id]
				}

				expect(store.isEnvelopeUnread(b)).toBe(false)
			})

			it('clears the dot of a loaded thread before the write is done', async () => {
				const row = envelope(3, false, { threadHasUnread: true, thread: [3] })
				store.envelopes = { 3: row }
				const writes = controlledWrites()

				const pending = store.toggleEnvelopeSeen({ envelope: row, seen: true })

				expect(store.isEnvelopeUnread(row)).toBe(false)

				writes[3].resolve({})
				await pending
			})

			it('keeps a successful read when a later write on the thread fails', async () => {
				const a = envelope(1, false, { threadHasUnread: true, thread: [1, 3] })
				const b = envelope(3, true, { threadHasUnread: true, thread: [1, 3] })
				store.envelopes = { 1: a, 3: b }
				const writes = controlledWrites()

				const pendingB = store.toggleEnvelopeSeen({ envelope: b, seen: false })
				const pendingA = store.toggleEnvelopeSeen({ envelope: a, seen: true })
				writes[1].resolve({})
				await pendingA
				writes[3].reject(new Error('offline'))
				await expect(pendingB).rejects.toThrow('offline')

				expect(store.isEnvelopeUnread(b)).toBe(false)
			})
		})

		describe('setThreadSeen', () => {
			beforeEach(() => {
				MessageService.setEnvelopeFlags.mockResolvedValue({})
			})

			it('loads the thread and only writes the unread messages when marking a thread read', async () => {
				const row = envelope(30, true, { threadHasUnread: true })
				const siblings = Array.from({ length: 29 }, (v, i) => envelope(i + 1, i >= 2))
				store.envelopes = Object.fromEntries([row, ...siblings].map((message) => [message.databaseId, message]))
				store.fetchThread = vi.fn().mockResolvedValue([])

				await store.setThreadSeen({ envelope: row, seen: true })

				expect(store.fetchThread).toHaveBeenCalledWith(30)
				expect(MessageService.setEnvelopeFlags).toHaveBeenCalledTimes(2)
				expect(MessageService.setEnvelopeFlags).toHaveBeenCalledWith(1, { seen: true })
				expect(MessageService.setEnvelopeFlags).toHaveBeenCalledWith(2, { seen: true })
			})

			it('clears the dot at once and writes one message after another', async () => {
				const row = envelope(3, true, { threadHasUnread: true, thread: [1, 2, 3] })
				store.envelopes = { 1: envelope(1, false), 2: envelope(2, false), 3: row }
				store.fetchThread = vi.fn().mockResolvedValue([])
				const writes = controlledWrites()

				const pending = store.setThreadSeen({ envelope: row, seen: true })
				await Promise.resolve()
				await Promise.resolve()

				expect(store.isEnvelopeUnread(row)).toBe(false)
				expect(Object.keys(writes)).toEqual(['1'])

				writes[1].resolve({})
				await vi.waitFor(() => expect(Object.keys(writes)).toEqual(['1', '2']))
				writes[2].resolve({})
				await pending
			})

			it('restores the messages that were not written when a write fails', async () => {
				const row = envelope(3, true, { threadHasUnread: true, thread: [1, 2, 3] })
				const first = envelope(1, false)
				const second = envelope(2, false)
				store.envelopes = { 1: first, 2: second, 3: row }
				store.fetchThread = vi.fn().mockResolvedValue([])
				const writes = controlledWrites()

				const pending = store.setThreadSeen({ envelope: row, seen: true })
				await vi.waitFor(() => expect(writes[1]).toBeDefined())
				writes[1].reject(new Error('offline'))

				await expect(pending).rejects.toThrow('offline')
				expect(first.flags.seen).toBe(false)
				expect(second.flags.seen).toBe(false)
				expect(store.isEnvelopeUnread(row)).toBe(true)
				expect(Object.keys(writes)).toEqual(['1'])
			})

			it('clears the dot when the older message was read elsewhere in the meantime', async () => {
				const older = envelope(1, false)
				const row = envelope(3, true, { threadHasUnread: true, thread: [1, 3] })
				store.envelopes = { 1: older, 3: row }
				store.fetchThread = vi.fn(async () => {
					older.flags.seen = true
					return []
				})

				await store.setThreadSeen({ envelope: row, seen: true })

				expect(MessageService.setEnvelopeFlags).not.toHaveBeenCalled()
				expect(store.isEnvelopeUnread(row)).toBe(false)
			})

			it('marks an unread message with the deleted flag read', async () => {
				const row = envelope(3, false, { flags: { seen: false, deleted: true }, threadHasUnread: true })
				store.envelopes = { 3: row }
				store.fetchThread = vi.fn().mockResolvedValue([])

				await store.setThreadSeen({ envelope: row, seen: true })

				expect(MessageService.setEnvelopeFlags).toHaveBeenCalledWith(3, { seen: true })
			})

			it('clears the dot at once and restores it when the write fails', async () => {
				const row = envelope(3, false, { threadHasUnread: true, thread: [3] })
				store.envelopes = { 3: row }
				store.fetchThread = vi.fn().mockResolvedValue([])
				const writes = controlledWrites()

				const pending = store.setThreadSeen({ envelope: row, seen: true })
				await vi.waitFor(() => expect(writes[3]).toBeDefined())

				expect(store.isEnvelopeUnread(row)).toBe(false)

				writes[3].reject(new Error('offline'))
				await expect(pending).rejects.toThrow('offline')

				expect(store.isEnvelopeUnread(row)).toBe(true)
			})

			it('marks the current envelopes when the thread is opened while it is written', async () => {
				const row = envelope(3, true, { threadHasUnread: true, thread: [1, 3] })
				store.envelopes = { 1: envelope(1, false), 3: row }
				store.fetchThread = vi.fn().mockResolvedValue([])
				const writes = controlledWrites()

				const pending = store.setThreadSeen({ envelope: row, seen: true })
				await vi.waitFor(() => expect(writes[1]).toBeDefined())
				store.envelopes[1] = envelope(1, false, { thread: undefined })
				writes[1].resolve({})
				await pending

				expect(store.envelopes[1].flags.seen).toBe(true)
			})

			it('flips the row and clears the dot before the thread is loaded', async () => {
				const row = envelope(3, false, { threadHasUnread: true })
				store.envelopes = { 3: row }
				store.fetchThread = vi.fn(() => new Promise(() => {}))
				controlledWrites()

				store.setThreadSeen({ envelope: row, seen: true })

				expect(row.flags.seen).toBe(true)
				expect(store.isEnvelopeUnread(row)).toBe(false)
				expect(MessageService.setEnvelopeFlags).not.toHaveBeenCalled()
			})

			it('flips another row at once while a write of the first one hangs', async () => {
				const first = envelope(3, false, { threadRootId: 'a', threadHasUnread: false })
				const second = envelope(4, false, { threadRootId: 'b', threadHasUnread: false })
				store.envelopes = { 3: first, 4: second }
				const writes = controlledWrites()

				store.setThreadSeen({ envelope: first, seen: true })
				store.setThreadSeen({ envelope: second, seen: true })

				expect(second.flags.seen).toBe(true)
				expect(Object.keys(writes)).toEqual(['3', '4'])
			})

			it('does not let a hanging request block marking another thread read', async () => {
				const first = envelope(3, true, { threadRootId: 'a', threadHasUnread: true })
				const second = envelope(4, false, { threadRootId: 'b', threadHasUnread: false })
				store.envelopes = { 3: first, 4: second }
				store.fetchThread = vi.fn(() => new Promise(() => {}))
				MessageService.setEnvelopeFlags.mockResolvedValue({})

				store.setThreadSeen({ envelope: first, seen: true })
				await store.setThreadSeen({ envelope: second, seen: true })

				expect(MessageService.setEnvelopeFlags).toHaveBeenCalledWith(4, { seen: true })
			})

			it('restores the thread state of the stored envelope when the thread cannot be loaded', async () => {
				const stale = envelope(3, true, { threadHasUnread: true })
				store.envelopes = { 3: stale }
				store.fetchThread = vi.fn(async () => {
					store.envelopes[3] = { ...stale, flags: { seen: true } }
					throw new Error('offline')
				})

				await expect(store.setThreadSeen({ envelope: stale, seen: true })).rejects.toThrow('offline')

				expect(store.envelopes[3].threadHasUnread).toBe(true)
			})

			it('only restores the messages that were not written when a later write fails', async () => {
				const row = envelope(3, true, { threadHasUnread: true, thread: [1, 2, 3] })
				const first = envelope(1, false)
				const second = envelope(2, false)
				const third = envelope(4, false)
				store.envelopes = { 1: first, 2: second, 3: row, 4: third }
				store.fetchThread = vi.fn().mockResolvedValue([])
				const writes = controlledWrites()

				const pending = store.setThreadSeen({ envelope: row, seen: true })
				await vi.waitFor(() => expect(writes[1]).toBeDefined())
				writes[1].resolve({})
				await vi.waitFor(() => expect(writes[2]).toBeDefined())
				writes[2].reject(new Error('offline'))

				await expect(pending).rejects.toThrow('offline')
				expect(first.flags.seen).toBe(true)
				expect(second.flags.seen).toBe(false)
				expect(third.flags.seen).toBe(false)
			})

			it('counts the clicked message once in the mailbox when the thread load replaces its row', async () => {
				const row = envelope(3, false, { threadHasUnread: true, thread: [3] })
				store.envelopes = { 3: row }
				store.mailboxes = { 27: { databaseId: 27, unread: 5 } }
				store.fetchThread = vi.fn().mockImplementation(async () => {
					store.envelopes[3] = { ...row, flags: { seen: false } }
				})

				await store.setThreadSeen({ envelope: row, seen: true })

				expect(store.mailboxes[27].unread).toBe(4)
			})

			it('skips a message that left the store while the others are written', async () => {
				const row = envelope(3, false, { threadHasUnread: true, thread: [1, 2, 3] })
				store.envelopes = { 1: envelope(1, false), 2: envelope(2, false), 3: row }
				store.fetchThread = vi.fn().mockResolvedValue([])
				MessageService.setEnvelopeFlags.mockImplementation(async () => {
					delete store.envelopes[2]
					return {}
				})

				await store.setThreadSeen({ envelope: row, seen: true })

				expect(MessageService.setEnvelopeFlags).toHaveBeenCalledTimes(2)
				expect(MessageService.setEnvelopeFlags).toHaveBeenCalledWith(3, { seen: true })
				expect(MessageService.setEnvelopeFlags).toHaveBeenCalledWith(1, { seen: true })
			})

			it('does not load a thread the server reports as read', async () => {
				const row = envelope(3, false, { threadHasUnread: false })
				store.envelopes = { 3: row }
				store.fetchThread = vi.fn()

				await store.setThreadSeen({ envelope: row, seen: true })

				expect(store.fetchThread).not.toHaveBeenCalled()
				expect(MessageService.setEnvelopeFlags).toHaveBeenCalledWith(3, { seen: true })
			})

			it('marks only the row unread when the thread shows as read', async () => {
				const row = envelope(3, true, { threadHasUnread: false })
				store.envelopes = { 1: envelope(1, true), 3: row }

				await store.setThreadSeen({ envelope: row, seen: false })

				expect(MessageService.setEnvelopeFlags).toHaveBeenCalledTimes(1)
				expect(MessageService.setEnvelopeFlags).toHaveBeenCalledWith(3, { seen: false })
			})

			it('does nothing when the row already is in the requested state', async () => {
				const unread = envelope(3, true, { threadHasUnread: true })
				const read = envelope(4, true, { threadHasUnread: false })
				store.envelopes = { 3: unread, 4: read }
				store.fetchThread = vi.fn()

				await store.setThreadSeen({ envelope: unread, seen: false })
				await store.setThreadSeen({ envelope: read, seen: true })

				expect(MessageService.setEnvelopeFlags).not.toHaveBeenCalled()
				expect(store.fetchThread).not.toHaveBeenCalled()
			})

			it('writes nothing and rejects when the thread cannot be loaded', async () => {
				const row = envelope(3, true, { threadHasUnread: true })
				store.envelopes = { 3: row }
				store.fetchThread = vi.fn().mockRejectedValue(new Error('offline'))

				await expect(store.setThreadSeen({ envelope: row, seen: true })).rejects.toThrow('offline')

				expect(MessageService.setEnvelopeFlags).not.toHaveBeenCalled()
			})

			it('only touches the message in the singleton layout', async () => {
				store.preferences['layout-message-view'] = 'singleton'
				const row = envelope(3, false)
				store.envelopes = { 1: envelope(1, false), 3: row }
				store.fetchThread = vi.fn()

				await store.setThreadSeen({ envelope: row, seen: true })

				expect(store.fetchThread).not.toHaveBeenCalled()
				expect(MessageService.setEnvelopeFlags).toHaveBeenCalledTimes(1)
			})
		})

		it('sends the layout with the sync request', async () => {
			store.preferences['layout-message-view'] = 'singleton'
			MessageService.syncEnvelopes.mockResolvedValue({ newMessages: [], changedMessages: [], vanishedMessages: [], stats: {} })

			await store.syncEnvelopes({ mailboxId: 27, query: 'is:unread' })

			expect(MessageService.syncEnvelopes).toHaveBeenCalledWith(13, 27, expect.anything(), undefined, 'is:unread', false, undefined, 'singleton', undefined)
		})

		describe('sync marker', () => {
			const syncResponse = (extra = {}) => ({ newMessages: [], changedMessages: [], vanishedMessages: [], stats: {}, syncedAt: 1000, idsInUnreadThreads: null, ...extra })
			const sentMarkers = () => MessageService.syncEnvelopes.mock.calls.map((call) => call[8])

			beforeEach(() => {
				normalizedEnvelopeListId.mockImplementation((query) => query ?? '')
				store.mailboxes[27].envelopeLists = { 'is:unread': [1, 2], '': [1, 2] }
				store.envelopes = { 1: envelope(1, false), 2: envelope(2, false) }
				MessageService.syncEnvelopes.mockResolvedValue(syncResponse())
			})

			afterEach(() => {
				normalizedEnvelopeListId.mockImplementation(() => '')
			})

			it('sends the marker of the list', async () => {
				await store.syncEnvelopes({ mailboxId: 27, query: 'is:unread' })
				await store.syncEnvelopes({ mailboxId: 27 })
				await store.syncEnvelopes({ mailboxId: 27, query: 'is:unread' })

				expect(sentMarkers()).toEqual([undefined, undefined, 1000])
			})

			it.each([
				['a keyword', () => store.flagEnvelopeMutation({ envelope: store.envelopes[2], flag: '$junk', value: true }), undefined],
				['the seen flag', () => store.flagEnvelopeMutation({ envelope: store.envelopes[2], flag: 'seen', value: true }), 1000],
				['an added tag', () => store.addEnvelopeTagMutation({ envelope: store.envelopes[2], tagId: 5 }), undefined],
				['a removed tag', () => store.removeEnvelopeTagMutation({ envelope: store.envelopes[2], tagId: 5 }), undefined],
				['a fetch from the HTTP cache', () => store.fetchEnvelopes({ mailboxId: 27, includeCacheBuster: true }), undefined],
				['a fetch from the server', () => store.fetchEnvelopes({ mailboxId: 27 }), 1000],
			])('sends the expected marker after %s', async (_, change, marker) => {
				store.envelopes[2].tags = [5]
				MessageService.fetchEnvelopes.mockResolvedValue([])
				await store.syncEnvelopes({ mailboxId: 27 })
				await change()

				await store.syncEnvelopes({ mailboxId: 27 })

				expect(sentMarkers()).toEqual([undefined, marker])
			})

			it('ignores the marker of a sync that was running during a reset', async () => {
				MessageService.syncEnvelopes.mockImplementationOnce(async () => {
					store.resetSyncMarkersMutation({ mailboxId: 27 })
					return syncResponse()
				})

				await store.syncEnvelopes({ mailboxId: 27 })
				await store.syncEnvelopes({ mailboxId: 27 })

				expect(sentMarkers()).toEqual([undefined, undefined])
			})

			it('keeps the marker when the sync response cannot be applied', async () => {
				await store.syncEnvelopes({ mailboxId: 27 })
				MessageService.syncEnvelopes.mockResolvedValueOnce(syncResponse({ syncedAt: 2000, changedMessages: [envelope(1, true)] }))
				vi.spyOn(store, 'updateEnvelopeMutation').mockImplementationOnce(() => {
					throw new Error('broken envelope')
				})

				await expect(store.syncEnvelopes({ mailboxId: 27 })).rejects.toThrow('broken envelope')
				await store.syncEnvelopes({ mailboxId: 27 })

				expect(sentMarkers()).toEqual([undefined, 1000, 1000])
			})

			it('sets the thread state of the known envelopes after removing the vanished ones', async () => {
				store.mailboxes[27].envelopeLists[''] = [1, 3, 5]
				store.envelopes = {
					1: envelope(1, false),
					3: envelope(3, true, { thread: [1, 3], threadHasUnread: true }),
					5: envelope(5, true, { threadRootId: 'other', threadHasUnread: true }),
				}
				MessageService.syncEnvelopes.mockResolvedValue(syncResponse({ vanishedMessages: [1], idsInUnreadThreads: [3] }))

				await store.syncEnvelopes({ mailboxId: 27 })

				expect(store.envelopes[3].threadHasUnread).toBe(true)
				expect(store.envelopes[5].threadHasUnread).toBe(false)
			})

			it('keeps the thread state when the sync does not report it', async () => {
				store.envelopes[2].threadHasUnread = true

				await store.syncEnvelopes({ mailboxId: 27 })

				expect(store.envelopes[2].threadHasUnread).toBe(true)
			})
		})
	})

	describe('priority inbox preference', () => {
		it('lists the priority inbox among the unified mailboxes by default', () => {
			const ids = store.getMailboxes(UNIFIED_ACCOUNT_ID).map((mailbox) => mailbox.databaseId)

			expect(ids).toContain(PRIORITY_INBOX_ID)
			expect(store.isPriorityInboxShown()).toBe(true)
		})

		it('leaves the priority inbox out when it is turned off', () => {
			store.savePreferenceMutation({ key: 'priority-inbox', value: 'false' })

			const ids = store.getMailboxes(UNIFIED_ACCOUNT_ID).map((mailbox) => mailbox.databaseId)

			expect(ids).not.toContain(PRIORITY_INBOX_ID)
			expect(ids).toContain(UNIFIED_INBOX_ID)
			expect(store.getMailbox(PRIORITY_INBOX_ID)).toBeDefined()
		})

		describe('default mailbox', () => {
			const addAccountWithInbox = (id, inboxId) => {
				const account = { id }
				store.addAccountMutation(account)
				store.addMailboxMutation({ account, mailbox: { name: 'INBOX', databaseId: inboxId, specialRole: 'inbox' } })
			}

			it('is the priority inbox while it is shown', () => {
				addAccountWithInbox(13, 11)

				expect(store.getDefaultMailboxId()).toBe(PRIORITY_INBOX_ID)
			})

			it('is the inbox of the only account when the priority inbox is hidden', () => {
				addAccountWithInbox(13, 11)
				store.savePreferenceMutation({ key: 'priority-inbox', value: 'false' })

				expect(store.getDefaultMailboxId()).toBe(11)
			})

			it('is the unified inbox of several accounts when the priority inbox is hidden', () => {
				addAccountWithInbox(13, 11)
				addAccountWithInbox(26, 21)
				store.savePreferenceMutation({ key: 'priority-inbox', value: 'false' })

				expect(store.getDefaultMailboxId()).toBe(UNIFIED_INBOX_ID)
			})

			it('is the unified inbox when the only account has no inbox', () => {
				store.addAccountMutation({ id: 13 })
				store.savePreferenceMutation({ key: 'priority-inbox', value: 'false' })

				expect(store.getDefaultMailboxId()).toBe(UNIFIED_INBOX_ID)
			})
		})
	})

	describe('inbox sync', () => {
		it.each([
			['unified', UNIFIED_INBOX_ID],
			['priority', PRIORITY_INBOX_ID],
		])('syncs a provisioned account through the %s inbox in a session without a password', async (name, mailboxId) => {
			store.savePreferenceMutation({ key: 'password-is-unavailable', value: true })
			const account = { id: 15, provisioningId: 1 }
			store.addAccountMutation(account)
			store.addMailboxMutation({
				account,
				mailbox: {
					name: 'INBOX',
					databaseId: 16,
					specialRole: 'inbox',
				},
			})
			MessageService.syncEnvelopes.mockResolvedValue({ newMessages: [], changedMessages: [], vanishedMessages: [], stats: {} })

			await store.syncEnvelopes({ mailboxId })

			expect(MessageService.syncEnvelopes.mock.calls.map(([accountId, id]) => [accountId, id])).toContainEqual([15, 16])
		})

		it('syncs the inbox of a provisioned account in a session without a password', async () => {
			store.savePreferenceMutation({ key: 'password-is-unavailable', value: true })
			const account = { id: 13, provisioningId: 1 }
			store.addAccountMutation(account)
			store.addMailboxMutation({
				account,
				mailbox: {
					name: 'INBOX',
					databaseId: 11,
					specialRole: 'inbox',
				},
			})
			store.fetchEnvelopes = vi.fn(async () => {})
			store.syncEnvelopes = vi.fn(async () => {})

			await store.syncInboxes()

			expect(store.fetchEnvelopes).toHaveBeenCalledWith({ mailboxId: 11 })
		})

		it('fetches the inbox first', async () => {
			const account13 = {
				id: 13,
			}
			const account26 = {
				id: 26,
			}

			store.addAccountMutation(account13)
			store.addAccountMutation(account26)
			store.addMailboxMutation({
				account: account13,
				mailbox: {
					name: 'INBOX',
					databaseId: 11,
					specialRole: 'inbox',
				},
			})
			store.addMailboxMutation({
				account: account13,
				mailbox: {
					name: 'Drafts',
					databaseId: 12,
					specialRole: 'draft',
				},
			})
			store.addMailboxMutation({
				account: account26,
				mailbox: {
					name: 'INBOX',
					databaseId: 21,
					specialRole: 'inbox',
				},
			})
			store.addMailboxMutation({
				account: account26,
				mailbox: {
					name: 'Drafts',
					databaseId: 22,
					specialRole: 'draft',
				},
			})

			store.fetchEnvelopes = vi.fn(async () => {})
			store.syncEnvelopes = vi.fn(async () => {})

			await store.syncInboxes()

			expect(store.fetchEnvelopes).toHaveBeenCalledTimes(2)
			expect(store.fetchEnvelopes).toHaveBeenNthCalledWith(1, {
				mailboxId: 11,
			})
			expect(store.fetchEnvelopes).toHaveBeenNthCalledWith(2, {
				mailboxId: 21,
			})

			expect(store.syncEnvelopes).toHaveBeenCalledTimes(2)
			expect(store.syncEnvelopes).toHaveBeenNthCalledWith(1, {
				mailboxId: 11,
			})
			expect(store.syncEnvelopes).toHaveBeenNthCalledWith(2, {
				mailboxId: 21,
			})

			// We can't detect new messages here
			expect(NotificationService.showNewMessagesNotification).not.toHaveBeenCalled()
		})

		it('syncs each individual mailbox', async () => {
			const account13 = {
				id: 13,
			}
			const account26 = {
				id: 26,
			}

			store.addAccountMutation(account13)
			store.addAccountMutation(account26)
			store.addMailboxMutation({
				account: account13,
				mailbox: {
					name: 'INBOX',
					databaseId: 11,
					specialRole: 'inbox',
				},
			})
			store.addMailboxMutation({
				account: account13,
				mailbox: {
					name: 'Drafts',
					databaseId: 12,
					specialRole: 'draft',
				},
			})
			store.addMailboxMutation({
				account: account26,
				mailbox: {
					name: 'INBOX',
					databaseId: 21,
					specialRole: 'inbox',
				},
			})
			store.addMailboxMutation({
				account: account26,
				mailbox: {
					name: 'Drafts',
					databaseId: 22,
					specialRole: 'draft',
				},
			})

			// Mock a pseudo envelope list for each mailbox to simulate existing mailboxes with
			// envelopes (and make sure that store.fetchEnvelopes() is not called).
			const envelopeListId = Symbol()
			normalizedEnvelopeListId.mockReturnValue(envelopeListId)
			for (const mailbox of Object.values(store.mailboxes)) {
				mailbox.envelopeLists[envelopeListId] = {}
			}

			store.fetchEnvelopes = vi.fn(async () => {})
			store.syncEnvelopes = vi.fn(async () => [{ id: 123 }, { id: 321 }])

			await store.syncInboxes()

			expect(store.fetchEnvelopes).not.toHaveBeenCalled()
			expect(store.syncEnvelopes).toHaveBeenCalledTimes(4)
			expect(store.syncEnvelopes).toHaveBeenNthCalledWith(1, {
				mailboxId: 11,
			})
			expect(store.syncEnvelopes).toHaveBeenNthCalledWith(2, {
				mailboxId: 21,
			})
			expect(store.syncEnvelopes).toHaveBeenNthCalledWith(3, {
				mailboxId: UNIFIED_INBOX_ID,
				query: 'is:pi-important',
			})
			expect(store.syncEnvelopes).toHaveBeenNthCalledWith(4, {
				mailboxId: UNIFIED_INBOX_ID,
				query: 'is:pi-other',
			})
			// Here we expect notifications
			expect(NotificationService.showNewMessagesNotification).toHaveBeenCalled()
		})
	})

	describe('sync of an account that cannot connect', () => {
		const syncResponse = {
			newMessages: [],
			changedMessages: [],
			vanishedMessages: [],
			stats: { unread: 0 },
		}

		beforeEach(() => {
			for (const id of [13, 26]) {
				const account = { id }
				store.addAccountMutation(account)
				store.addMailboxMutation({
					account,
					mailbox: {
						name: 'INBOX',
						databaseId: id * 10,
						accountId: id,
						specialRole: 'inbox',
						envelopeLists: {},
					},
				})
			}
		})

		it('marks only the account of the folder', async () => {
			MessageService.syncEnvelopes.mockRejectedValue(new CouldNotConnectError('failed', { reason: 'AUTHENTICATION' }))

			const result = await store.syncEnvelopes({ mailboxId: 130 })

			expect(result).toEqual([])
			expect(store.accountsUnmapped[13].error).toBe(true)
			expect(store.accountsUnmapped[13].errorReason).toBe('AUTHENTICATION')
			expect(store.accountsUnmapped[26].error).toBeFalsy()
		})

		it('keeps the account object while it marks and clears the account', async () => {
			const account = store.accountsUnmapped[13]
			MessageService.syncEnvelopes.mockRejectedValueOnce(new CouldNotConnectError('failed', { reason: 'AUTHENTICATION' }))
			MessageService.syncEnvelopes.mockResolvedValueOnce(syncResponse)

			await store.syncEnvelopes({ mailboxId: 130 })
			await store.syncEnvelopes({ mailboxId: 130 })

			expect(store.accountsUnmapped[13]).toBe(account)
		})

		it('keeps the folders of a concurrent refresh', async () => {
			store.accountsUnmapped[13].error = true
			let finishRefresh
			MailboxService.fetchAll.mockReturnValue(new Promise((resolve) => {
				finishRefresh = resolve
			}))
			MessageService.syncEnvelopes.mockResolvedValue(syncResponse)

			const refresh = store.syncMailboxesForAccount(store.accountsUnmapped[13])
			await store.syncEnvelopes({ mailboxId: 130 })
			finishRefresh([
				{ name: 'INBOX', databaseId: 130, specialRole: 'inbox', specialUse: ['inbox'], mailboxes: [] },
				{ name: 'New', databaseId: 131, specialRole: 'other', specialUse: [], mailboxes: [] },
			])
			await refresh

			expect(store.accountsUnmapped[13].mailboxes).toEqual([130, 131])
		})

		it('rejects an initial sync', async () => {
			const error = new CouldNotConnectError('failed', { reason: 'CONNECTION_ERROR' })
			MessageService.syncEnvelopes.mockRejectedValue(error)

			await expect(store.syncEnvelopes({ mailboxId: 130, init: true })).rejects.toBe(error)

			expect(store.accountsUnmapped[13].error).toBe(true)
			expect(store.accountsUnmapped[13].errorReason).toBe('CONNECTION_ERROR')
		})

		it('does not mark the account for other errors', async () => {
			MessageService.syncEnvelopes.mockRejectedValue(new Error('failed'))

			await expect(store.syncEnvelopes({ mailboxId: 130 })).rejects.toThrow('failed')

			expect(store.accountsUnmapped[13].error).toBeFalsy()
		})

		it('clears the mark once a sync succeeds', async () => {
			store.setAccountErrorMutation({ accountId: 13, error: true, errorReason: 'AUTHENTICATION' })
			MessageService.syncEnvelopes.mockResolvedValue(syncResponse)

			await store.syncEnvelopes({ mailboxId: 130 })

			expect(store.accountsUnmapped[13].error).toBe(false)
			expect(store.accountsUnmapped[13].errorReason).toBeUndefined()
		})

		it('clears the mark once the folders could be refreshed', async () => {
			const account = store.accountsUnmapped[13]
			store.setAccountErrorMutation({ accountId: 13, error: true, errorReason: 'AUTHENTICATION' })
			MailboxService.fetchAll.mockResolvedValue([])

			await store.syncMailboxesForAccount(account)

			expect(store.accountsUnmapped[13]).toBe(account)
			expect(store.accountsUnmapped[13].error).toBe(false)
			expect(store.accountsUnmapped[13].errorReason).toBeUndefined()
		})

		it('keeps the mark if the folders cannot be refreshed', async () => {
			store.setAccountErrorMutation({ accountId: 13, error: true, errorReason: 'AUTHENTICATION' })
			const refusal = new Error('Request failed with status code 503')
			MailboxService.fetchAll.mockRejectedValue(refusal)

			await expect(store.syncMailboxesForAccount(store.accountsUnmapped[13])).rejects.toBe(refusal)

			expect(store.accountsUnmapped[13].error).toBe(true)
			expect(store.accountsUnmapped[13].errorReason).toBe('AUTHENTICATION')
		})

		it('still notifies about new messages of the other accounts', async () => {
			const newMessage = { ...mockEnvelope(260, 1), accountId: 26, flags: {}, tags: [] }
			store.fetchEnvelopes = vi.fn(async () => {})
			MessageService.syncEnvelopes.mockImplementation(async (accountId) => {
				if (accountId === 13) {
					throw new CouldNotConnectError('failed', { reason: 'AUTHENTICATION' })
				}
				return { ...syncResponse, newMessages: [newMessage] }
			})

			await store.syncInboxes()

			expect(NotificationService.showNewMessagesNotification).toHaveBeenCalledWith([newMessage])
		})
	})

	it('should move message to junk, no mailbox configured', async () => {
		store.addAccountMutation({
			id: 42,
			junkMailboxId: null,
		})

		const removeEnvelope = await store.moveEnvelopeToJunk({
			accountId: 42,
			flags: {
				$junk: true,
			},
			mailboxId: 1,
		})

		expect(removeEnvelope).toBeFalsy()
	})

	it('should move message to inbox', async () => {
		const account = {
			id: 42,
			junkMailboxId: 10,
		}

		store.addAccountMutation(account)
		store.addMailboxMutation({
			account,
			mailbox: {
				databaseId: 1,
				specialRole: 'inbox',
				name: 'INBOX',
			},
		})

		const removeEnvelope = await store.moveEnvelopeToJunk({
			accountId: 42,
			flags: {
				$junk: true,
			},
			mailboxId: 10,
		})

		expect(removeEnvelope).toBeTruthy()
	})

	it('should move message to inbox, inbox not found', async () => {
		store.addAccountMutation({
			id: 42,
			junkMailboxId: 10,
		})

		const removeEnvelope = await store.moveEnvelopeToJunk({
			accountId: 42,
			flags: {
				$junk: true,
			},
			mailboxId: 10,
		})

		expect(removeEnvelope).toBeFalsy()
	})

	describe('junk state of an envelope', () => {
		beforeEach(() => {
			const account = {
				id: 42,
				junkMailboxId: 10,
			}
			store.addAccountMutation(account)
			store.addMailboxMutation({
				account,
				mailbox: {
					databaseId: 1,
					specialRole: 'inbox',
					name: 'INBOX',
				},
			})
			store.addMailboxMutation({
				account,
				mailbox: {
					databaseId: 5,
					specialRole: 'junk',
					name: 'Junk',
				},
			})
		})

		it('should treat a flagged message as junk', () => {
			const envelope = { accountId: 42, mailboxId: 1, flags: { $junk: true } }

			expect(store.isEnvelopeJunk(envelope)).toBe(true)
		})

		it('should not treat an unflagged inbox message as junk', () => {
			const envelope = { accountId: 42, mailboxId: 1, flags: {} }

			expect(store.isEnvelopeJunk(envelope)).toBe(false)
		})

		it('should treat an unflagged message in a junk-role mailbox as junk', () => {
			const envelope = { accountId: 42, mailboxId: 5, flags: { $junk: false } }

			expect(store.isEnvelopeJunk(envelope)).toBe(true)
		})

		it('should treat an unflagged message in the configured junk mailbox as junk', () => {
			const envelope = { accountId: 42, mailboxId: 10, flags: {} }

			expect(store.isEnvelopeJunk(envelope)).toBe(true)
		})

		it('should not treat a message marked not junk in a junk mailbox as junk', () => {
			const envelope = { accountId: 42, mailboxId: 5, flags: { $notjunk: true } }

			expect(store.isEnvelopeJunk(envelope)).toBe(false)
		})

		it('should treat a message with both junk keywords in a junk mailbox as junk', () => {
			const envelope = { accountId: 42, mailboxId: 5, flags: { $junk: true, $notjunk: true } }

			expect(store.isEnvelopeJunk(envelope)).toBe(true)
		})

		it('should not treat an envelope without mailbox as junk when the account has no junk mailbox', () => {
			store.addAccountMutation({ id: 43 })
			const envelope = { accountId: 43, flags: {} }

			expect(store.isEnvelopeJunk(envelope)).toBe(false)
		})

		it('should not treat an envelope with a null mailbox as junk when the junk mailbox is also null', () => {
			store.addAccountMutation({ id: 44, junkMailboxId: null })
			const envelope = { accountId: 44, mailboxId: null, flags: {} }

			expect(store.isEnvelopeJunk(envelope)).toBe(false)
		})

		it('should move an unflagged message in the junk mailbox to the inbox', async () => {
			const envelope = { accountId: 42, mailboxId: 10, flags: {} }

			const removeEnvelope = await store.moveEnvelopeToJunk(envelope)

			expect(removeEnvelope).toBeTruthy()
		})

		it('should move an unflagged inbox message to the junk mailbox', async () => {
			const envelope = { accountId: 42, mailboxId: 1, flags: {} }

			const removeEnvelope = await store.moveEnvelopeToJunk(envelope)

			expect(removeEnvelope).toBeTruthy()
		})

		it('should mark an unflagged message in a junk mailbox as not junk', async () => {
			MessageService.setEnvelopeFlags.mockResolvedValue()
			const envelope = {
				databaseId: 99,
				accountId: 42,
				mailboxId: 5,
				flags: { $junk: false, $notjunk: false },
			}

			await store.toggleEnvelopeJunk({ envelope, removeEnvelope: false })

			expect(MessageService.setEnvelopeFlags).toHaveBeenCalledWith(99, { $junk: false, $notjunk: true })
			expect(envelope.flags.$notjunk).toBe(true)
		})

		it('should mark an unflagged inbox message as junk', async () => {
			MessageService.setEnvelopeFlags.mockResolvedValue()
			const envelope = {
				databaseId: 98,
				accountId: 42,
				mailboxId: 1,
				flags: { $junk: false, $notjunk: false },
			}

			await store.toggleEnvelopeJunk({ envelope, removeEnvelope: false })

			expect(MessageService.setEnvelopeFlags).toHaveBeenCalledWith(98, { $junk: true, $notjunk: false })
		})

		it('should restore the original keywords when marking as not junk fails', async () => {
			MessageService.setEnvelopeFlags.mockRejectedValue(new Error('request failed'))
			store.addEnvelopesMutation = vi.fn()
			const envelope = {
				databaseId: 97,
				accountId: 42,
				mailboxId: 5,
				flags: { $junk: false, $notjunk: false },
			}

			await expect(store.toggleEnvelopeJunk({ envelope, removeEnvelope: true })).rejects.toThrow('request failed')

			expect(envelope.flags).toEqual({ $junk: false, $notjunk: false })
			expect(store.addEnvelopesMutation).toHaveBeenCalledWith([envelope])
		})
	})

	it('includes a cache buster if requested', async () => {
		const account = {
			id: 13,
			personalNamespace: 'INBOX.',
			mailboxes: [],
		}

		store.addAccountMutation(account)
		store.addMailboxMutation({
			account,
			mailbox: {
				id: 'INBOX',
				name: 'INBOX',
				databaseId: 21,
				accountId: 13,
				specialRole: 'inbox',
				cacheBuster: 'abcdef123',
			},
		})

		store.addEnvelopesMutation = vi.fn()

		MessageService.fetchEnvelopes.mockResolvedValueOnce([])

		await store.fetchEnvelopes({
			mailboxId: 21,
			includeCacheBuster: true,
		})

		expect(MessageService.fetchEnvelopes).toHaveBeenCalledWith(
			13, // account id
			21, // mailbox id
			undefined, // query
			undefined, // cursor
			20, // limit (PAGE_SIZE)
			undefined, // sort ordre
			undefined, // layout
			'abcdef123', // cache buster
		)
	})

	describe('prepareAttachments', () => {
		const original = {
			mailboxId: 1,
			attachments: [{ id: 'att1', messageId: 42, fileName: 'doc.pdf' }],
			inlineAttachments: [{ id: 'img1', messageId: 42, cid: 'abc@x', fileName: 'logo.png' }],
		}

		it('reply includes only inline attachments', () => {
			const result = store.prepareAttachments(original)

			expect(result).toHaveLength(1)
			expect(result[0]).toMatchObject({
				id: 'img1',
				type: 'message-attachment-inline',
				mailboxId: 1,
				uid: 42,
			})
		})

		it('forward includes regular and inline attachments', () => {
			const result = store.prepareAttachments(original, true)

			expect(result).toHaveLength(2)
			expect(result[0]).toMatchObject({
				id: 'att1',
				type: 'message-attachment',
				mailboxId: 1,
				uid: 42,
			})
			expect(result[1]).toMatchObject({
				id: 'img1',
				type: 'message-attachment-inline',
				mailboxId: 1,
				uid: 42,
			})
		})

		it('returns empty array when message has no attachments', () => {
			expect(store.prepareAttachments({})).toEqual([])
		})

		describe('with an invitation', () => {
			const scheduling = [{ id: '1.2', messageId: 42, method: 'REQUEST', contents: 'BEGIN:VCALENDAR' }]

			it('forward adds an unnamed invitation as event.ics', () => {
				const result = store.prepareAttachments({ mailboxId: 1, attachments: [], scheduling }, true)

				expect(result).toEqual([{
					id: '1.2',
					fileName: 'event.ics',
					mime: 'text/calendar',
					size: 15,
					mailboxId: 1,
					uid: 42,
					type: 'message-attachment',
				}])
			})

			it('forward does not duplicate a named invitation', () => {
				const attachments = [{ id: '2', messageId: 42, fileName: 'event.ics', mime: 'text/calendar' }]

				const result = store.prepareAttachments({ mailboxId: 1, attachments, scheduling }, true)

				expect(result).toHaveLength(1)
				expect(result[0]).toMatchObject({ id: '2', fileName: 'event.ics' })
			})

			it('reply does not add the invitation', () => {
				expect(store.prepareAttachments({ mailboxId: 1, attachments: [], scheduling })).toEqual([])
			})
		})
	})

	describe('startComposerSession from a template message', () => {
		beforeEach(() => {
			vi.spyOn(store, 'startComposerSessionMutation')
		})

		it('copies the attachments of the template message', async () => {
			MessageService.fetchMessage.mockResolvedValue({
				databaseId: 42,
				mailboxId: 1,
				hasHtmlBody: false,
				body: 'Draft body',
				attachments: [{ id: 'att1', messageId: 7, fileName: 'doc.pdf' }],
				inlineAttachments: [],
			})

			await store.startComposerSession({
				data: {
					draftId: 42,
					attachments: [{ id: 'att1', fileName: 'doc.pdf' }],
				},
				templateMessageId: 42,
			})

			expect(store.startComposerSessionMutation).toHaveBeenCalledWith(expect.objectContaining({
				data: expect.objectContaining({
					attachments: [expect.objectContaining({
						id: 'att1',
						type: 'message-attachment',
						mailboxId: 1,
						uid: 7,
					})],
				}),
			}))
		})

		it('starts without attachments when the template message has none', async () => {
			MessageService.fetchMessage.mockResolvedValue({
				databaseId: 43,
				mailboxId: 1,
				hasHtmlBody: false,
				body: 'Draft body',
				attachments: [],
				inlineAttachments: [],
			})

			await store.startComposerSession({
				data: { draftId: 43 },
				templateMessageId: 43,
			})

			expect(store.startComposerSessionMutation).toHaveBeenCalledWith(expect.objectContaining({
				data: expect.objectContaining({ attachments: [] }),
			}))
		})

		it('restores the sensitivity label of a draft', async () => {
			MessageService.fetchMessage.mockResolvedValue({
				databaseId: 44,
				mailboxId: 1,
				hasHtmlBody: false,
				body: 'Draft body',
				attachments: [],
				inlineAttachments: [],
				governanceDraftLabel: { id: '7', reason: 'Customer data', locked: true },
			})

			await store.startComposerSession({
				data: { draftId: 44 },
				templateMessageId: 44,
			})

			expect(store.startComposerSessionMutation).toHaveBeenCalledWith(expect.objectContaining({
				data: expect.objectContaining({
					governanceLabelId: '7',
					governanceLabelReason: 'Customer data',
					governanceLabelLocked: true,
				}),
			}))
		})

		it('does not copy the sensitivity label when editing a message as new', async () => {
			MessageService.fetchMessage.mockResolvedValue({
				databaseId: 45,
				mailboxId: 1,
				hasHtmlBody: false,
				body: 'Sent body',
				attachments: [],
				inlineAttachments: [],
				governanceDraftLabel: { id: '7', reason: null, locked: false },
			})

			await store.startComposerSession({
				data: {},
				templateMessageId: 45,
			})

			const { data } = store.startComposerSessionMutation.mock.calls[0][0]
			expect(data).not.toHaveProperty('governanceLabelId')
			expect(data).not.toHaveProperty('governanceLabelLocked')
		})
	})

	describe('folders below a level without a mailbox of its own', () => {
		beforeEach(() => {
			store.addAccountMutation({
				id: 13,
				personalNamespace: '',
				mailboxes: [
					{ databaseId: 27, name: 'Projects', delimiter: '/', attributes: ['\\nonexistent', '\\noselect'], specialUse: [] },
					{ databaseId: 28, name: 'Projects/Alpha', delimiter: '/', attributes: [], specialUse: [] },
				],
			})
		})

		it('removes the level together with its last folder', async () => {
			MailboxService.deleteMailbox.mockResolvedValue()

			await store.deleteMailbox({ mailbox: store.getMailbox(28) })

			expect(store.getMailbox(27)).toBeUndefined()
			expect(store.accountsUnmapped[13].mailboxes).toEqual([])
		})

		it('keeps the level when its last folder is renamed within it', async () => {
			MailboxService.patchMailbox.mockResolvedValue({ databaseId: 29, name: 'Projects/Beta', delimiter: '/', attributes: [], specialUse: [] })

			await store.renameMailbox({ account: store.accountsUnmapped[13], mailbox: store.getMailbox(28), newName: 'Projects/Beta' })

			expect(store.accountsUnmapped[13].mailboxes).toEqual([27])
			expect(store.getMailbox(27).mailboxes).toEqual([29])
		})

		it('keeps the level when its last folder is renamed to a deeper level below it', async () => {
			MailboxService.patchMailbox.mockResolvedValue({ databaseId: 29, name: 'Projects/2026/Beta', delimiter: '/', attributes: [], specialUse: [] })

			await store.renameMailbox({ account: store.accountsUnmapped[13], mailbox: store.getMailbox(28), newName: 'Projects/2026/Beta' })

			expect(store.getMailbox(27)).toBeDefined()
		})

		it('removes only a deleted top-level folder', async () => {
			store.addMailboxMutation({
				account: store.accountsUnmapped[13],
				mailbox: { databaseId: 30, name: 'Old', delimiter: '/', attributes: [], specialUse: [] },
			})
			MailboxService.deleteMailbox.mockResolvedValue()

			await store.deleteMailbox({ mailbox: store.getMailbox(30) })

			expect(store.accountsUnmapped[13].mailboxes).toEqual([27])
			expect(store.getMailbox(27).mailboxes).toEqual([28])
		})

		it('renames only a top-level folder', async () => {
			store.addMailboxMutation({
				account: store.accountsUnmapped[13],
				mailbox: { databaseId: 30, name: 'Old', delimiter: '/', attributes: [], specialUse: [] },
			})
			MailboxService.patchMailbox.mockResolvedValue({ databaseId: 31, name: 'New', delimiter: '/', attributes: [], specialUse: [] })

			await store.renameMailbox({ account: store.accountsUnmapped[13], mailbox: store.getMailbox(30), newName: 'New' })

			expect(store.accountsUnmapped[13].mailboxes).toEqual([27, 31])
			expect(store.getMailbox(27).mailboxes).toEqual([28])
		})

		it('turns the level into a created folder of the same name', async () => {
			MailboxService.create.mockResolvedValue({ databaseId: 27, accountId: 13, name: 'Projects', delimiter: '/', attributes: [], specialUse: [], mailboxes: [] })

			await store.createMailbox({ account: store.accountsUnmapped[13], name: 'Projects' })

			expect(store.accountsUnmapped[13].mailboxes).toEqual([27])
			expect(store.getMailbox(27).attributes).toEqual([])
			expect(store.getMailbox(27).mailboxes).toEqual([28])
		})

		it('removes the level when its last folder is moved out of it', async () => {
			MailboxService.patchMailbox.mockResolvedValue({ databaseId: 29, name: 'Alpha', delimiter: '/', attributes: [], specialUse: [] })

			await store.renameMailbox({ account: store.accountsUnmapped[13], mailbox: store.getMailbox(28), newName: 'Alpha' })

			expect(store.getMailbox(27)).toBeUndefined()
			expect(store.accountsUnmapped[13].mailboxes).toEqual([29])
		})
	})

	describe('updateAccount', () => {
		it('clears the error flag and syncs mailboxes after a successful settings update', async () => {
			const account = {
				id: 7,
				personalNamespace: '',
				mailboxes: [],
				error: true,
				errorReason: 'AUTHENTICATION',
			}
			store.addAccountMutation(account)

			const updatedAccount = { id: 7, personalNamespace: '', mailboxes: [] }
			AccountService.update.mockResolvedValue(updatedAccount)
			MailboxService.fetchAll.mockResolvedValue([])

			await store.updateAccount({ accountId: 7 })

			expect(store.accountsUnmapped[7].error).toBe(false)
			expect(store.accountsUnmapped[7].errorReason).toBeUndefined()
			expect(MailboxService.fetchAll).toHaveBeenCalledWith(7, true)
		})

		it('keeps the error flag when the folders cannot be refreshed after a settings update', async () => {
			store.addAccountMutation({
				id: 7,
				personalNamespace: '',
				mailboxes: [],
				error: true,
				errorReason: 'AUTHENTICATION_WRONG_PASSWORD',
			})
			AccountService.update.mockResolvedValue({ id: 7, personalNamespace: '', mailboxes: [] })
			const refusal = new Error('Request failed with status code 500')
			MailboxService.fetchAll.mockRejectedValue(refusal)

			await expect(store.updateAccount({ accountId: 7 })).rejects.toBe(refusal)

			expect(store.accountsUnmapped[7].error).toBe(true)
			expect(store.accountsUnmapped[7].errorReason).toBe('AUTHENTICATION_WRONG_PASSWORD')
		})
	})

	describe('sendMdn', () => {
		const unsent = () => ({ databaseId: 1, flags: { $mdnsent: false } })

		const pendingSend = () => {
			let resolve
			MessageService.sendMdn.mockReturnValue(new Promise((res) => {
				resolve = res
			}))
			return { pending: store.sendMdn({ id: 1 }), resolve }
		}

		it('flags the envelope and the message once the receipt is sent', async () => {
			store.envelopes = { 1: unsent() }
			store.messages = { 1: unsent() }
			MessageService.sendMdn.mockResolvedValue(undefined)

			await store.sendMdn({ id: 1 })

			expect(MessageService.sendMdn).toHaveBeenCalledWith(1)
			expect(store.envelopes[1].flags.$mdnsent).toBe(true)
			expect(store.messages[1].flags.$mdnsent).toBe(true)
		})

		it('flags the envelope that replaced the shown one while sending', async () => {
			store.envelopes = { 1: unsent() }
			const { pending, resolve } = pendingSend()
			store.envelopes = { 1: unsent() }

			resolve()
			await pending

			expect(store.envelopes[1].flags.$mdnsent).toBe(true)
		})

		it('succeeds when the envelope was removed while sending', async () => {
			store.envelopes = { 1: unsent() }
			const { pending, resolve } = pendingSend()
			store.envelopes = {}

			resolve()

			await expect(pending).resolves.toBeUndefined()
		})

		it('leaves the envelope unflagged when sending fails', async () => {
			store.envelopes = { 1: unsent() }
			MessageService.sendMdn.mockRejectedValue(new Error('SMTP down'))

			await expect(store.sendMdn({ id: 1 })).rejects.toThrow('SMTP down')

			expect(store.envelopes[1].flags.$mdnsent).toBe(false)
		})
	})

	const exampleDomain = { id: 3, address: 'example.test', type: 'domain' }
	const bob = { id: 7, address: 'bob@other.test', type: 'individual' }

	describe('addInternalAddress', () => {
		it('adds the created internal address', async () => {
			const internalAddress = { id: 3, address: 'example.test', type: 'domain' }
			InternalAddressService.addInternalAddress.mockResolvedValue(internalAddress)

			await store.addInternalAddress({ address: 'example.test', type: 'domain' })

			expect(InternalAddressService.addInternalAddress).toHaveBeenCalledWith('example.test', 'domain')
			expect(store.getInternalAddresses).toEqual([internalAddress])
		})

		it('keeps the internal addresses unchanged if the address already exists', async () => {
			const internalAddress = { id: 3, address: 'example.test', type: 'domain' }
			store.addInternalAddressMutation(internalAddress)
			InternalAddressService.addInternalAddress.mockResolvedValue(null)

			await store.addInternalAddress({ address: 'example.test', type: 'domain' })

			expect(store.getInternalAddresses).toEqual([internalAddress])
		})

		it('lists an address another device added already', async () => {
			InternalAddressService.addInternalAddress.mockResolvedValueOnce(null)
			InternalAddressService.fetchInternalAddresses.mockResolvedValueOnce([exampleDomain])

			await store.addInternalAddress({ address: 'example.test', type: 'domain' })
			await flushPromises()

			expect(store.getInternalAddresses).toEqual([exampleDomain])
		})

		it('applies changes from other devices after adding', async () => {
			InternalAddressService.addInternalAddress.mockResolvedValueOnce(exampleDomain)
			InternalAddressService.fetchInternalAddresses.mockResolvedValueOnce([bob, exampleDomain])

			await store.addInternalAddress({ address: 'example.test', type: 'domain' })
			await flushPromises()

			expect(store.getInternalAddresses).toEqual([bob, exampleDomain])
		})

		it('lists an address once if it is already listed under another id', async () => {
			store.addInternalAddressMutation({ ...exampleDomain, id: 9 })
			InternalAddressService.addInternalAddress.mockResolvedValueOnce(exampleDomain)

			await store.addInternalAddress({ address: 'example.test', type: 'domain' })

			expect(store.getInternalAddresses).toEqual([exampleDomain])
		})
	})

	describe('removeInternalAddress', () => {
		it('applies changes from other devices after removing', async () => {
			store.addInternalAddressMutation(exampleDomain)
			InternalAddressService.fetchInternalAddresses.mockResolvedValueOnce([bob])

			await store.removeInternalAddress(exampleDomain)
			await flushPromises()

			expect(InternalAddressService.removeInternalAddress).toHaveBeenCalledWith('example.test', 'domain')
			expect(store.getInternalAddresses).toEqual([bob])
		})

		it('removes an address listed under another id', async () => {
			store.addInternalAddressMutation({ ...exampleDomain, id: 9 })

			await store.removeInternalAddress(exampleDomain)

			expect(store.getInternalAddresses).toEqual([])
		})
	})

	describe('refreshInternalAddresses', () => {
		it('applies changes from other devices', async () => {
			store.addInternalAddressMutation(bob)
			InternalAddressService.fetchInternalAddresses.mockResolvedValueOnce([exampleDomain])

			await store.refreshInternalAddresses()

			expect(store.getInternalAddresses).toEqual([exampleDomain])
			expect(store.isInternalAddress('bob@other.test')).toBe(false)
		})

		it('keeps an address added while the response was on its way', async () => {
			InternalAddressService.addInternalAddress.mockResolvedValueOnce(exampleDomain)
			InternalAddressService.fetchInternalAddresses.mockImplementationOnce(async () => {
				await store.addInternalAddress({ address: 'example.test', type: 'domain' })
				return []
			})

			await store.refreshInternalAddresses()

			expect(store.getInternalAddresses).toEqual([exampleDomain])
		})

		it('keeps an address removed while the response was on its way', async () => {
			store.addInternalAddressMutation(exampleDomain)
			InternalAddressService.fetchInternalAddresses.mockImplementationOnce(async () => {
				await store.removeInternalAddress(exampleDomain)
				return [exampleDomain]
			})

			await store.refreshInternalAddresses()

			expect(store.getInternalAddresses).toEqual([])
		})

		it('ignores a response that arrives after a newer one', async () => {
			const { promise, resolve: answerEarlier } = Promise.withResolvers()
			InternalAddressService.fetchInternalAddresses
				.mockReturnValueOnce(promise)
				.mockResolvedValueOnce([bob])

			const earlier = store.refreshInternalAddresses()
			await store.refreshInternalAddresses()
			answerEarlier([exampleDomain])
			await earlier

			expect(store.getInternalAddresses).toEqual([bob])
		})

		it('keeps the known addresses if the response is not a list', async () => {
			store.addInternalAddressMutation(exampleDomain)
			InternalAddressService.fetchInternalAddresses.mockResolvedValueOnce(undefined)

			await store.refreshInternalAddresses()

			expect(store.getInternalAddresses).toEqual([exampleDomain])
		})

		it('keeps the known addresses if the refresh fails', async () => {
			store.addInternalAddressMutation(exampleDomain)
			InternalAddressService.fetchInternalAddresses.mockRejectedValueOnce(new Error('Network Error'))

			await store.refreshInternalAddresses()

			expect(store.getInternalAddresses).toEqual([exampleDomain])
		})
	})

	describe('reply sender identities', () => {
		const primary = { email: 'me@example.com', label: 'Me' }
		const alias = { email: 'work@example.com', label: 'Work' }
		const external = { email: 'sender@example.com', label: 'Sender' }
		const other = { email: 'other@example.com', label: 'Other' }
		const envelope = {
			databaseId: 42,
			accountId: 1,
			mailboxId: 10,
			from: [external],
			to: [alias],
			cc: [],
			subject: 'Test subject',
			messageId: 'original-message',
		}

		beforeEach(() => {
			store.addAccountMutation({
				id: 1,
				emailAddress: primary.email,
				name: primary.label,
				sentMailboxId: 11,
				aliases: [{ id: 21, alias: alias.email, name: alias.label }],
			})
			store.addAccountMutation({
				id: 2,
				emailAddress: other.email,
				name: other.label,
				aliases: [{ id: 22, alias: 'other-alias@example.com', name: 'Other alias' }],
			})
			store.mailboxes[10] = { databaseId: 10, accountId: 1, specialRole: 'inbox' }
			store.mailboxes[11] = { databaseId: 11, accountId: 1, specialRole: 'sent' }
			MessageService.fetchMessage.mockResolvedValue({
				databaseId: 42,
				hasHtmlBody: false,
				body: 'Message body',
				attachments: [],
			})
		})

		it.each(['reply', 'replyAll'])('initializes %s with the receiving alias', async (mode) => {
			await store.startComposerSession({ reply: { mode, data: envelope } })

			expect(store.composerMessage.data).toMatchObject({
				accountId: 1,
				aliasId: 21,
				to: [external],
				cc: [],
				subject: 'Re: Test subject',
				bodyPlain: 'Message body',
				replyTo: envelope,
			})
		})

		it('keeps the receiving alias while honoring a mailing list Reply-To', async () => {
			const replyTo = [{ email: 'list@example.com' }]
			MessageService.fetchMessage.mockResolvedValue({
				body: '',
				replyTo,
				unsubscribeMailto: 'mailto:list-unsubscribe@example.com',
			})

			await store.startComposerSession({ reply: { mode: 'reply', data: envelope } })

			expect(store.composerMessage.data).toMatchObject({ accountId: 1, aliasId: 21, to: replyTo, cc: [] })
		})

		it.each([
			['reply', [other]],
			['replyAll', [other]],
			['reply', [{ email: 'other-alias@example.com' }]],
			['replyAll', [{ email: 'other-alias@example.com' }]],
		])('keeps the containing account for %s to %j', async (mode, to) => {
			await store.startComposerSession({ reply: { mode, data: { ...envelope, to } } })

			expect(store.composerMessage.data).toMatchObject({ accountId: 1, aliasId: null })
		})

		it('uses its own Cc alias when To matches another connected account', async () => {
			await store.startComposerSession({ reply: {
				mode: 'reply',
				data: { ...envelope, to: [other], cc: [alias] },
			} })

			expect(store.composerMessage.data).toMatchObject({ accountId: 1, aliasId: 21, to: [external], cc: [] })
		})

		it('uses the alias in Cc and keeps other identities in reply-all recipients', async () => {
			await store.startComposerSession({ reply: {
				mode: 'replyAll',
				data: { ...envelope, to: [external], cc: [alias, other] },
			} })

			expect(store.composerMessage.data).toMatchObject({ accountId: 1, aliasId: 21, cc: [other] })
			expect(store.composerMessage.data.to).not.toContainEqual(alias)
		})

		it.each([
			['no match', { ...envelope, to: [external] }],
			['hidden receiving alias', { ...envelope, to: [], cc: [], bcc: [alias] }],
		])('falls back to the containing account primary for %s', (_, message) => {
			expect(store.getReplyContext(message).identity).toEqual({ accountId: 1, aliasId: null, ...primary })
		})

		it.each([
			['Sent role', { specialRole: 'sent' }],
			['configured Sent mailbox', { specialRole: '' }],
		])('recognizes %s using the message mailbox', (_, mailbox) => {
			store.mailboxes[11] = { databaseId: 11, accountId: 1, ...mailbox }

			const { identity } = store.getReplyContext({ ...envelope, mailboxId: 11, from: [alias], to: [primary] })

			expect(identity).toMatchObject({ accountId: 1, aliasId: 21 })
		})

		it.each(['reply', 'replyAll'])('preserves the sent alias and original recipients for %s', async (mode) => {
			MessageService.fetchMessage.mockResolvedValue({ body: '', replyTo: [{ email: 'reply-elsewhere@example.com' }] })

			await store.startComposerSession({ reply: {
				mode,
				data: { ...envelope, mailboxId: 11, from: [alias], to: [external], cc: [other] },
			} })

			expect(store.composerMessage.data).toMatchObject({
				accountId: 1,
				aliasId: 21,
				to: [external],
				cc: mode === 'replyAll' ? [other] : [],
			})
		})

		it.each(['reply', 'replyAll'])('follows up from the original account for %s when another account is in Cc', async (mode) => {
			await store.startComposerSession({ reply: {
				mode,
				data: { ...envelope, from: [primary], to: [external], cc: [other] },
			} })

			expect(store.composerMessage.data).toMatchObject({
				accountId: 1,
				aliasId: null,
				to: [external],
				cc: mode === 'replyAll' ? [other] : [],
			})
		})

		it.each([
			['received copy', 10, false, 1, null, [alias]],
			['Sent copy', 11, false, 1, 21, [primary]],
			['explicit follow-up', 10, true, 1, 21, [primary]],
		])('uses mailbox context for the %s of mail between own identities', async (_, mailboxId, followUp, accountId, aliasId, to) => {
			await store.startComposerSession({ reply: {
				mode: 'reply',
				data: { ...envelope, mailboxId, from: [alias], to: [primary] },
				followUp,
			} })

			expect(store.composerMessage.data).toMatchObject({ accountId, aliasId, to })
		})

		it('preserves the alias for archived outgoing messages', async () => {
			await store.startComposerSession({ reply: {
				mode: 'reply',
				data: { ...envelope, from: [alias], to: [external] },
			} })

			expect(store.composerMessage.data).toMatchObject({ accountId: 1, aliasId: 21, to: [external] })
		})

		it.each(['reply', 'replyAll'])('keeps outgoing recipients for %s when the original alias is no longer configured', async (mode) => {
			const previousAlias = { email: 'previous-alias@example.com' }
			const cc = [{ email: 'cc-recipient@example.com' }]
			MessageService.fetchMessage.mockResolvedValue({ body: '', replyTo: [previousAlias] })

			await store.startComposerSession({ reply: {
				mode,
				data: { ...envelope, mailboxId: 11, from: [previousAlias], to: [external], cc },
			} })

			expect(store.composerMessage.data).toMatchObject({
				accountId: 1,
				aliasId: null,
				to: [external],
				cc: mode === 'replyAll' ? cc : [],
			})
		})

		it.each([
			['Sent reply', 'reply', 11, false],
			['Sent reply-all', 'replyAll', 11, false],
			['explicit follow-up', 'reply', 10, true],
			['explicit group follow-up', 'replyAll', 10, true],
		])('retains Cc-only recipients for %s', async (_, mode, mailboxId, followUp) => {
			await store.startComposerSession({ reply: {
				mode,
				data: { ...envelope, mailboxId, from: [alias], to: [], cc: [external] },
				followUp,
			} })

			expect(store.composerMessage.data).toMatchObject({
				accountId: 1,
				aliasId: 21,
				to: mode === 'replyAll' ? [] : [external],
				cc: mode === 'replyAll' ? [external] : [],
			})
		})

		it('does not select a matching alias when forwarding', async () => {
			await store.startComposerSession({ reply: { mode: 'forward', data: envelope } })

			expect(store.composerMessage.data.accountId).toBe(1)
			expect(store.composerMessage.data.aliasId).toBeUndefined()
		})
	})

	describe('startComposerSession reply-to resolution', () => {
		const account = {
			id: 1,
			emailAddress: 'me@example.com',
			personalNamespace: '',
			mailboxes: [],
			name: 'Me',
		}
		const from = [{ email: 'sender@example.com', label: 'Sender' }]
		const to = [{ email: 'me@example.com', label: 'Me' }]
		const replyTo = [{ email: 'personal-replyto@example.com', label: 'Reply Here' }]

		const makeEnvelope = (overrides = {}) => ({
			databaseId: 42,
			accountId: 1,
			from,
			to,
			replyTo: undefined,
			subject: 'Test subject',
			...overrides,
		})

		const makeOriginal = (overrides = {}) => ({
			databaseId: 42,
			hasHtmlBody: false,
			body: 'Message body',
			replyTo: undefined,
			unsubscribeUrl: null,
			unsubscribeMailto: null,
			...overrides,
		})

		beforeEach(() => {
			store.addAccountMutation(account)
			vi.spyOn(store, 'startComposerSessionMutation')
		})

		it('uses Reply-To instead of From when available', async () => {
			MessageService.fetchMessage.mockResolvedValue(makeOriginal({ replyTo }))

			await store.startComposerSession({
				reply: {
					mode: 'reply',
					data: makeEnvelope({ replyTo }),
				},
			})

			expect(store.startComposerSessionMutation).toHaveBeenCalledWith(expect.objectContaining({
				data: expect.objectContaining({ to: replyTo }),
			}))
		})

		it('uses From when Reply-To is empty', async () => {
			MessageService.fetchMessage.mockResolvedValue(makeOriginal({ replyTo: [] }))

			await store.startComposerSession({
				reply: {
					mode: 'reply',
					data: makeEnvelope(),
				},
			})

			expect(store.startComposerSessionMutation).toHaveBeenCalledWith(expect.objectContaining({
				data: expect.objectContaining({ to: from }),
			}))
		})

		it('uses To for own sent messages (isOwnMessage follow-up)', async () => {
			const ownFrom = [{ email: 'me@example.com', label: 'Me' }]
			MessageService.fetchMessage.mockResolvedValue(makeOriginal())

			await store.startComposerSession({
				reply: {
					mode: 'reply',
					data: makeEnvelope({ from: ownFrom }),
				},
			})

			expect(store.startComposerSessionMutation).toHaveBeenCalledWith(expect.objectContaining({
				data: expect.objectContaining({ to }),
			}))
		})

		it('uses To when followUp flag is set', async () => {
			MessageService.fetchMessage.mockResolvedValue(makeOriginal())

			await store.startComposerSession({
				reply: {
					mode: 'reply',
					data: makeEnvelope(),
					followUp: true,
				},
			})

			expect(store.startComposerSessionMutation).toHaveBeenCalledWith(expect.objectContaining({
				data: expect.objectContaining({ to }),
			}))
		})
	})

	describe('startComposerSession of an opened draft', () => {
		const openDraft = () => store.startComposerSession({
			data: { draftId: 42, bodyPlain: 'Draft body' },
			templateMessageId: 42,
		})

		beforeEach(() => {
			MessageService.fetchMessage.mockResolvedValue({
				databaseId: 42,
				mailboxId: 1,
				hasHtmlBody: false,
				body: 'Draft body',
				attachments: [],
				inlineAttachments: [],
			})
		})

		it('starts as saved', async () => {
			await openDraft()

			expect(store.composerMessageIsSaved).toBe(true)
		})

		it('stays saved when the composer reports an unedited body', async () => {
			await openDraft()

			store.patchComposerData({ bodyPlain: '<p>Draft body</p>' }, { edited: false })

			expect(store.composerMessageIsSaved).toBe(true)
			expect(store.composerMessage.data.bodyPlain).toBe('<p>Draft body</p>')
		})

		it('does not ask for confirmation when a new message follows an untouched draft', async () => {
			await openDraft()
			store.patchComposerData({ bodyPlain: '<p>Draft body</p>' }, { edited: false })
			store.hideMessageComposerMutation()

			await store.startComposerSession({ data: {}, isBlankMessage: true })

			expect(showConfirmation).not.toHaveBeenCalled()
		})

		it('asks for confirmation when a new message follows an edited draft', async () => {
			await openDraft()
			store.patchComposerData({ bodyPlain: '<p>Draft body!</p>' })
			store.hideMessageComposerMutation()

			await store.startComposerSession({ data: {}, isBlankMessage: true })

			expect(showConfirmation).toHaveBeenCalledTimes(1)
		})

		it('stays unsaved when an edit is reverted', async () => {
			await openDraft()
			store.patchComposerData({ bodyPlain: '<p>Draft body!</p>' })

			store.patchComposerData({ bodyPlain: '<p>Draft body</p>' }, { edited: false })

			expect(store.composerMessageIsSaved).toBe(false)
		})

		it('starts a message without a draft as unsaved', async () => {
			await store.startComposerSession({ data: { subject: 'New' } })

			expect(store.composerMessageIsSaved).toBe(false)
		})
	})

	describe('startComposerSession outbox editing', () => {
		it('uses the server-updated message when stopping a scheduled outbox message', async () => {
			vi.spyOn(store, 'startComposerSessionMutation')

			const outboxStore = useOutboxStore()
			const pastSendAt = Math.floor(Date.now() / 1000) - 3600
			const message = {
				id: 42,
				accountId: 1,
				sendAt: pastSendAt,
				to: [],
				subject: 'Past due',
			}
			outboxStore.addMessageMutation({ message })
			OutboxService.updateMessage.mockResolvedValue({
				...message,
				sendAt: undefined,
			})

			await store.startComposerSession({
				type: 'outbox',
				data: { ...message },
			})

			expect(store.startComposerSessionMutation).toHaveBeenCalledWith(expect.objectContaining({
				data: expect.objectContaining({ sendAt: undefined }),
				originalSendAt: pastSendAt,
			}))
		})
	})

	describe('while an outbox message is being edited', () => {
		const originalSendAt = 1800000000
		const editedMessage = {
			id: 42,
			accountId: 1,
			subject: 'Edited',
			sendAt: null,
			attachments: [{ id: 5, type: 'local' }],
		}
		let outboxStore

		beforeEach(() => {
			OutboxService.updateMessage.mockImplementation(async (message) => ({ ...message }))
			outboxStore = useOutboxStore()
			outboxStore.addMessageMutation({ message: { ...editedMessage } })
			store.startComposerSessionMutation({
				type: 'outbox',
				data: { ...editedMessage, subject: 'Stale' },
				originalSendAt,
			})
			store.setComposerMessageSavedMutation(true)
		})

		it('restores its schedule before a new session replaces it', async () => {
			await store.startComposerSession({ data: {}, isBlankMessage: true })

			expect(OutboxService.updateMessage).toHaveBeenCalledWith({ ...editedMessage, sendAt: originalSendAt }, 42)
			expect(outboxStore.getMessage(42).sendAt).toBe(originalSendAt)
			expect(store.composerMessage.type).toBe('imap')
		})

		it('shows its composer with the unsaved changes again when it is reopened', async () => {
			const sessionId = store.composerSessionId
			store.hideMessageComposerMutation()
			store.patchComposerData({ subject: 'Unsaved' })

			await store.startComposerSession({ type: 'outbox', data: { ...editedMessage } })

			expect(store.composerSessionId).toBe(sessionId)
			expect(store.showMessageComposer).toBe(true)
			expect(store.composerMessage.data.subject).toBe('Unsaved')
			expect(store.composerMessage.options.originalSendAt).toBe(originalSendAt)
			expect(OutboxService.updateMessage).not.toHaveBeenCalled()
		})

		it('keeps its composer hidden while it is being saved when it is reopened', async () => {
			store.hideMessageComposerMutation()
			store.setComposerIndicatorDisabledMutation(true)

			await store.startComposerSession({ type: 'outbox', data: { ...editedMessage } })

			expect(store.showMessageComposer).toBe(false)
			expect(OutboxService.updateMessage).not.toHaveBeenCalled()
		})

		it('skips restoring its schedule once it left the outbox', async () => {
			outboxStore.deleteMessageMutation({ id: 42 })

			await store.startComposerSession({ data: {}, isBlankMessage: true })

			expect(OutboxService.updateMessage).not.toHaveBeenCalled()
			expect(store.composerMessage.type).toBe('imap')
		})

		it('starts the new session when restoring its schedule fails', async () => {
			OutboxService.updateMessage.mockRejectedValue(new Error('Database unavailable'))

			await store.startComposerSession({ data: {}, isBlankMessage: true })

			expect(store.composerMessage.type).toBe('imap')
			expect(showError).toHaveBeenCalledWith('Could not schedule the edited message again', { timeout: TOAST_DEFAULT_TIMEOUT * 4 })
		})

		it('keeps it paused when the new session cannot be prepared', async () => {
			MessageService.fetchMessage.mockRejectedValue(new Error('IMAP unavailable'))

			await expect(store.startComposerSession({
				reply: { mode: 'reply', data: { databaseId: 9, accountId: 1 } },
			})).rejects.toThrow('IMAP unavailable')

			expect(OutboxService.updateMessage).not.toHaveBeenCalled()
			expect(store.composerMessage.data.id).toBe(42)
		})

		it('restores its schedule with its saved state when the session is closed', async () => {
			await store.stopComposerSession({ restoreOriginalSendAt: true, moveToImap: true, id: 42 })

			expect(OutboxService.updateMessage).toHaveBeenCalledWith({ ...editedMessage, sendAt: originalSendAt }, 42)
			expect(DraftService.updateDraft).not.toHaveBeenCalled()
			expect(DraftService.moveDraft).not.toHaveBeenCalled()
			expect(outboxStore.getMessage(42).sendAt).toBe(originalSendAt)
			expect(store.composerMessage).toBeUndefined()
		})

		it('closes its session once it left the outbox', async () => {
			outboxStore.deleteMessageMutation({ id: 42 })

			await store.stopComposerSession({ restoreOriginalSendAt: true, moveToImap: true, id: 42 })

			expect(OutboxService.updateMessage).not.toHaveBeenCalled()
			expect(store.composerMessage).toBeUndefined()
		})

		it('keeps its session when restoring the schedule on close fails', async () => {
			OutboxService.updateMessage.mockRejectedValue(new Error('Database unavailable'))

			await expect(store.stopComposerSession({ restoreOriginalSendAt: true, moveToImap: true, id: 42 }))
				.rejects.toThrow('Database unavailable')

			expect(store.composerMessage.data.id).toBe(42)
		})
	})

	describe('stopComposerSession', () => {
		it('keeps an unscheduled outbox message out of the drafts', async () => {
			store.startComposerSessionMutation({
				type: 'outbox',
				data: { id: 42, accountId: 1, subject: 'Failed', attachments: [] },
			})

			await store.stopComposerSession({ restoreOriginalSendAt: true, moveToImap: true, id: 42 })

			expect(OutboxService.updateMessage).not.toHaveBeenCalled()
			expect(DraftService.updateDraft).not.toHaveBeenCalled()
			expect(DraftService.moveDraft).not.toHaveBeenCalled()
		})

		it('moves a changed draft to IMAP', async () => {
			store.startComposerSessionMutation({
				type: 'imap',
				data: { id: 7, accountId: 1, subject: 'Draft', attachments: [] },
			})

			await store.stopComposerSession({ restoreOriginalSendAt: true, moveToImap: true, id: 7 })

			expect(DraftService.moveDraft).toHaveBeenCalledWith(7)
			expect(OutboxService.updateMessage).not.toHaveBeenCalled()
		})
	})

	describe('markMailboxRead', () => {
		let accounts

		beforeEach(() => {
			accounts = [{ id: 13 }, { id: 26 }]
			store.syncEnvelopes = vi.fn(async () => {})
			MailboxService.markMailboxRead.mockResolvedValue(undefined)
			for (const account of accounts) {
				store.addAccountMutation(account)
			}
			store.addMailboxMutation({
				account: accounts[0],
				mailbox: { name: 'INBOX', databaseId: 11, specialRole: 'inbox', unread: 5 },
			})
			store.addMailboxMutation({
				account: accounts[0],
				mailbox: { name: 'Drafts', databaseId: 12, specialRole: 'draft', unread: 2 },
			})
			store.addMailboxMutation({
				account: accounts[1],
				mailbox: { name: 'INBOX', databaseId: 21, specialRole: 'inbox', unread: 5 },
			})
		})

		it('marks a mailbox as read', async () => {
			await store.markMailboxRead({ accountId: 13, mailboxId: 11 })

			expect(MailboxService.markMailboxRead).toHaveBeenCalledTimes(1)
			expect(MailboxService.markMailboxRead).toHaveBeenCalledWith(11)
			expect(store.getMailbox(11).unread).toBe(0)
			expect(store.syncEnvelopes).toHaveBeenCalledWith({ accountId: 13, mailboxId: 11 })
		})

		it('marks the inbox of every account as read for the unified inbox', async () => {
			await store.markMailboxRead({ accountId: UNIFIED_ACCOUNT_ID, mailboxId: UNIFIED_INBOX_ID })

			expect(MailboxService.markMailboxRead).toHaveBeenCalledTimes(2)
			expect(MailboxService.markMailboxRead).toHaveBeenCalledWith(11)
			expect(MailboxService.markMailboxRead).toHaveBeenCalledWith(21)
			expect(store.getMailbox(11).unread).toBe(0)
			expect(store.getMailbox(21).unread).toBe(0)
			expect(store.getMailbox(12).unread).toBe(2)
			expect(store.syncEnvelopes).toHaveBeenCalledWith({ accountId: 13, mailboxId: 11 })
			expect(store.syncEnvelopes).toHaveBeenCalledWith({ accountId: 26, mailboxId: 21 })
		})

		it('skips an inbox without the seen right for the unified inbox', async () => {
			store.updateMailboxMutation({ mailbox: { ...store.getMailbox(21), myAcls: 'lr' } })

			await store.markMailboxRead({ accountId: UNIFIED_ACCOUNT_ID, mailboxId: UNIFIED_INBOX_ID })

			expect(MailboxService.markMailboxRead).toHaveBeenCalledTimes(1)
			expect(MailboxService.markMailboxRead).toHaveBeenCalledWith(11)
			expect(store.getMailbox(21).unread).toBe(5)
		})

		it('rejects for the unified inbox when one inbox fails', async () => {
			MailboxService.markMailboxRead.mockImplementation((id) => (id === 21
				? Promise.reject(new Error('boom'))
				: Promise.resolve()))

			await expect(store.markMailboxRead({ accountId: UNIFIED_ACCOUNT_ID, mailboxId: UNIFIED_INBOX_ID }))
				.rejects.toThrow('boom')

			expect(MailboxService.markMailboxRead).toHaveBeenCalledWith(11)
			expect(store.getMailbox(21).unread).toBe(5)
		})
	})

	describe('S/MIME certificate lookups', () => {
		it('skips unreadable certificates when looking up by email', () => {
			store.smimeCertificates = [
				{ id: 1, emailAddress: 'broken@example.com', info: null, error: 'Cannot parse certificate' },
				{ id: 2, emailAddress: 'valid@example.com', info: { emailAddress: 'valid@example.com' } },
			]

			expect(store.getSmimeCertificateByEmail('broken@example.com')).toBeUndefined()
			expect(store.getSmimeCertificateByEmail('valid@example.com')).toEqual(store.smimeCertificates[1])
		})

		it('skips unreadable certificates when looking up by id', () => {
			store.smimeCertificates = [
				{ id: 1, emailAddress: 'broken@example.com', info: null, error: 'Cannot parse certificate' },
			]

			expect(store.getSmimeCertificate(1)).toBeUndefined()
		})
	})

	describe('processHtmlBody', () => {
		it.each([
			'notes://server/database.nsf',
			'Notes://somewhere-else',
			'notes:///C12574E4004C2B5F/0/A1B2C3?OpenDocument',
		])('keeps the destination of the link %s', async (url) => {
			MessageService.fetchMessageHtmlBody.mockResolvedValue(`<a href="${url}">Link</a>`)

			const body = await store.processHtmlBody(1)

			expect(body).toContain(`href="${url}"`)
		})

		it.each([
			'<a href="obsidian://open">Link</a>',
			'<img src="notes://server/image.png">',
			'<map name="m"><area href="notes://server/database.nsf"></map>',
		])('strips the destination from %s', async (html) => {
			MessageService.fetchMessageHtmlBody.mockResolvedValue(html)

			const body = await store.processHtmlBody(1)

			expect(body).not.toContain('://')
		})
	})
})
