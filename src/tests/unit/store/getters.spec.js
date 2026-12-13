/*!
 * SPDX-FileCopyrightText: 2020 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { createTestingPinia } from '@pinia/testing'
import { setActivePinia } from 'pinia'
import useMainStore from '../../../store/mainStore.js'

describe('Pinia main store getters', () => {
	let store

	beforeEach(() => {
		setActivePinia(createTestingPinia({ stubActions: false }))
		store = useMainStore()
		store.$patch({
			isExpiredSession: false,
			accountList: [],
			accounts: {},
			mailboxes: {},
			envelopes: {},
			messages: {},
			tagList: [],
			tags: {},
			calendars: [],
		})
	})

	it('gets session expiry', () => {
		expect(store.isExpiredSession).toEqual(false)
	})
	it('gets all accounts', () => {
		store.accountList.push('13')
		store.accountsUnmapped[13] = {
			accountId: 13,
		}

		const accounts = store.accountsUnmapped

		expect(accounts['13']).toEqual({
			accountId: 13,
		})
	})
	it('gets a specific account', () => {
		store.accountList.push('13')
		store.accountsUnmapped[13] = {
			accountId: 13,
		}

		const accounts = store.getAccount(13)

		expect(accounts).toEqual({
			accountId: 13,
		})
	})
	it('returns an envelope\'s empty thread', () => {
		store.envelopes[1] = {
			databaseId: 1,
			uid: 101,
			mailboxId: 13,
		}

		const thread = store.getEnvelopeThread(1)

		expect(thread.length).toEqual(0)
	})
	it('returns an envelope\'s empty thread', () => {
		store.envelopes[1] = {
			databaseId: 1,
			uid: 101,
			mailboxId: 13,
			thread: [
				1,
				2,
				3,
			],
		}
		store.envelopes[2] = {
			databaseId: 1,
			uid: 101,
			mailboxId: 13,
		}
		store.envelopes[3] = {
			databaseId: 1,
			uid: 101,
			mailboxId: 13,
		}

		const thread = store.getEnvelopeThread(1)

		expect(thread.length).toBeGreaterThanOrEqual(1)
		expect(thread).toEqual([
			{
				databaseId: 1,
				uid: 101,
				mailboxId: 13,
				thread: [
					1,
					2,
					3,
				],
			},
			{
				databaseId: 1,
				uid: 101,
				mailboxId: 13,
			},
			{
				databaseId: 1,
				uid: 101,
				mailboxId: 13,
			},
		])
	})

	it('return envelopes by thread root id', () => {
		store.envelopes[0] = {
			accountId: 1,
			databaseId: 1,
			uid: 101,
			mailboxId: 13,
			threadRootId: '123-456-789',
		}
		store.envelopes[1] = {
			accountId: 1,
			databaseId: 2,
			uid: 102,
			mailboxId: 13,
			threadRootId: '123-456-789',
		}
		store.envelopes[2] = {
			accountId: 1,
			databaseId: 3,
			uid: 103,
			mailboxId: 13,
			threadRootId: '234-567-890',
		}
		store.envelopes[3] = {
			accountId: 1,
			databaseId: 4,
			uid: 104,
			mailboxId: 13,
			threadRootId: '234-567-890',
		}
		store.envelopes[4] = {
			accountId: 2,
			databaseId: 5,
			uid: 105,
			mailboxId: 23,
			threadRootId: '123-456-789',
		}

		const envelopesA = store.getEnvelopesByThreadRootId(1, '123-456-789')
		expect(envelopesA.length).toEqual(2)
		expect(envelopesA).toEqual([
			{
				accountId: 1,
				databaseId: 1,
				uid: 101,
				mailboxId: 13,
				threadRootId: '123-456-789',
			},
			{
				accountId: 1,
				databaseId: 2,
				uid: 102,
				mailboxId: 13,
				threadRootId: '123-456-789',
			},
		])

		const envelopesB = store.getEnvelopesByThreadRootId('345-678-901')
		expect(envelopesB.length).toEqual(0)
	})

	it('returns envelopes by thread root id newest first', () => {
		store.preferences['thread-order'] = 'newest'
		store.envelopes[0] = {
			accountId: 1,
			databaseId: 1,
			uid: 101,
			mailboxId: 13,
			threadRootId: '123-456-789',
			dateInt: 1000,
		}
		store.envelopes[1] = {
			accountId: 1,
			databaseId: 2,
			uid: 102,
			mailboxId: 13,
			threadRootId: '123-456-789',
			dateInt: 3000,
		}
		store.envelopes[2] = {
			accountId: 1,
			databaseId: 3,
			uid: 103,
			mailboxId: 13,
			threadRootId: '123-456-789',
			dateInt: 2000,
		}

		const envelopes = store.getEnvelopesByThreadRootId(1, '123-456-789')
		expect(envelopes.map((envelope) => envelope.databaseId)).toEqual([2, 3, 1])
	})

	it('find mailbox by special role: inbox', () => {
		store.getMailboxes = vi.fn().mockReturnValue([
			{
				name: 'Test',
				specialRole: 0,
			},
			{
				name: 'INBOX',
				specialRole: 'inbox',
			},
			{
				name: 'Trash',
				specialRole: 'trash',
			},
		])

		const result = store.findMailboxBySpecialRole('100', 'inbox')

		expect(result).toEqual({
			name: 'INBOX',
			specialRole: 'inbox',
		})
	})

	describe('a hierarchy of mailboxes', () => {
		beforeEach(() => {
			store.$patch({
				accountsUnmapped: {
					13: { accountId: 13, mailboxes: [1, 5] },
				},
				mailboxes: {
					1: { databaseId: 1, accountId: 13, name: 'shared', mailboxes: [2] },
					2: { databaseId: 2, accountId: 13, name: 'shared/bob', mailboxes: [3] },
					3: { databaseId: 3, accountId: 13, name: 'shared/bob/INBOX', mailboxes: [4] },
					4: { databaseId: 4, accountId: 13, name: 'shared/bob/INBOX/Projects', mailboxes: [] },
					5: { databaseId: 5, accountId: 13, name: 'INBOX', mailboxes: [] },
				},
			})
		})

		it('iterates over mailboxes at any depth', () => {
			const ids = [...store.getRecursiveMailboxIterator(13)].map((mailbox) => mailbox.databaseId)

			expect(ids).toEqual([1, 2, 3, 4, 5])
		})

		it.each([
			[4, 3],
			[3, 2],
			[2, 1],
			[1, undefined],
		])('finds the parent of mailbox %s', (id, parentId) => {
			const parent = store.getParentMailbox(id)

			expect(parent?.databaseId).toBe(parentId)
		})
	})

	it('find mailbox by special role: undefined', () => {
		store.getMailboxes = vi.fn().mockReturnValue([
			{
				name: 'Test',
				specialRole: 0,
			},
			{
				name: 'INBOX',
				specialRole: 'inbox',
			},
			{
				name: 'Trash',
				specialRole: 'trash',
			},
		])

		const result = store.findMailboxBySpecialRole('100', 'drafts')

		expect(result).toEqual(undefined)
	})
	it('gets writable event calendars', () => {
		const calendar = (name, components, writeable) => ({
			url: `/remote.php/dav/calendars/user/${name}/`,
			displayname: name,
			components,
			isWriteable: () => writeable,
			isShareable: () => false,
		})
		store.calendars = [
			calendar('personal', ['VEVENT'], true),
			calendar('tasks', ['VTODO'], true),
			calendar('mixed', ['VEVENT', 'VTODO'], true),
			calendar('shared-readonly', ['VEVENT'], false),
		]

		const calendars = store.getEventCalendarsForCurrentUser

		expect(calendars.map((c) => c.displayname)).toEqual(['personal', 'mixed'])
	})
	it('gets no event calendars when there are only task calendars', () => {
		store.calendars = [{
			url: '/remote.php/dav/calendars/user/tasks/',
			displayname: 'tasks',
			components: ['VTODO'],
			isWriteable: () => true,
			isShareable: () => false,
		}]

		const calendars = store.getEventCalendarsForCurrentUser

		expect(calendars).toEqual([])
	})
	describe('exposed tags', () => {
		beforeEach(() => {
			store.$patch({
				tagList: [1, 2, 3, 4, 5],
				tags: {
					1: { id: 1, imapLabel: 'custom', displayName: 'Custom' },
					2: { id: 2, imapLabel: '$label1', displayName: 'Important' },
					3: { id: 3, imapLabel: 'notjunk', displayName: 'NotJunk' },
					4: { id: 4, imapLabel: '', displayName: 'No label' },
					5: { id: 5, imapLabel: 'other', displayName: 'Other' },
				},
				envelopes: {
					10: { databaseId: 10, tags: [1, 2, 3, 4] },
					11: { databaseId: 11, tags: [] },
				},
			})
		})

		it('excludes hidden, $label1 and label-less tags', () => {
			const result = store.getExposedTags()

			expect(result.map((tag) => tag.id)).toEqual([1, 5])
		})

		it('returns only the exposed tags of an envelope', () => {
			const result = store.getEnvelopeExposedTags(10)

			expect(result.map((tag) => tag.id)).toEqual([1])
		})

		it('returns no exposed tags for an envelope without tags', () => {
			const result = store.getEnvelopeExposedTags(11)

			expect(result).toEqual([])
		})
	})
})
