/*!
 * SPDX-FileCopyrightText: 2020 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { createTestingPinia } from '@pinia/testing'
import { setActivePinia } from 'pinia'
import {
	PRIORITY_INBOX_ID,
	UNIFIED_ACCOUNT_ID,
	UNIFIED_INBOX_ID,
} from '../../../store/constants.js'
import useMainStore from '../../../store/mainStore.js'

describe('Pinia store mutations', () => {
	let store

	beforeEach(() => {
		setActivePinia(createTestingPinia({ stubActions: false }))
		store = useMainStore()
		store.$patch({
			accountList: [],
			accounts: {},
			envelopes: {},
			mailboxes: {},
			tagList: [],
			tags: {},
		})
	})

	it('adds an account with no mailboxes', () => {
		store.addAccountMutation({
			accountId: 13,
			id: 13,
			mailboxes: [],
			aliases: [],
		})

		expect(store).toMatchObject({
			accountList: [13],
			accountsUnmapped: {
				13: {
					accountId: 13,
					id: 13,
					mailboxes: [],
					aliases: [],
					collapsed: true,
				},
			},
			envelopes: {},
			mailboxes: {},
			tagList: [],
			tags: {},
		})
	})

	it('adds an account with sorted aliases', () => {
		store.addAccountMutation({
			accountId: 13,
			id: 13,
			mailboxes: [],
			aliases: [
				{ id: 1, alias: 'user@zebra.com' },
				{ id: 2, alias: 'user@alpha.com' },
			],
		})

		expect(store.accountsUnmapped[13].aliases).toEqual([
			{ id: 2, alias: 'user@alpha.com' },
			{ id: 1, alias: 'user@zebra.com' },
		])
	})

	it('sorts aliases on createAliasMutation', () => {
		const account = {
			id: 1,
			aliases: [
				{ id: 1, alias: 'user@zebra.com' },
			],
		}
		store.createAliasMutation({
			account,
			alias: { id: 2, alias: 'user@alpha.com' },
		})
		expect(account.aliases).toEqual([
			{ id: 2, alias: 'user@alpha.com' },
			{ id: 1, alias: 'user@zebra.com' },
		])
	})

	it('sorts aliases on patchAliasMutation', () => {
		const account = {
			id: 1,
			aliases: [
				{ id: 1, alias: 'user@beta.com' },
				{ id: 2, alias: 'user@gamma.com' },
			],
		}
		store.patchAliasMutation({
			account,
			aliasId: 2,
			data: { alias: 'user@alpha.com' },
		})
		expect(account.aliases).toEqual([
			{ id: 2, alias: 'user@alpha.com' },
			{ id: 1, alias: 'user@beta.com' },
		])
	})

	it('adds an account unfolded by default', () => {
		store.addAccountMutation({
			accountId: 13,
			id: 13,
			mailboxes: [],
			aliases: [],
		})

		expect(store.accountsUnmapped[13].folded).toBe(false)
	})

	it('keeps a persisted folded state when adding an account', () => {
		store.addAccountMutation({
			accountId: 13,
			id: 13,
			mailboxes: [],
			aliases: [],
			folded: true,
		})

		expect(store.accountsUnmapped[13].folded).toBe(true)
	})

	it('toggles the folded state of an account', () => {
		store.addAccountMutation({
			accountId: 13,
			id: 13,
			mailboxes: [],
			aliases: [],
		})

		store.toggleAccountFoldedMutation(13)
		expect(store.accountsUnmapped[13].folded).toBe(true)

		store.toggleAccountFoldedMutation(13)
		expect(store.accountsUnmapped[13].folded).toBe(false)
	})

	it('adds an account with one level of mailboxes', () => {
		store.addAccountMutation({
			accountId: 13,
			id: 13,
			mailboxes: [
				{
					databaseId: 345,
					name: 'INBOX',
					delimiter: '.',
				},
			],
			aliases: [],
		})

		expect(store).toMatchObject({
			accountList: [13],
			accountsUnmapped: {
				13: {
					accountId: 13,
					id: 13,
					mailboxes: [
						345,
					],
					aliases: [],
					collapsed: true,
				},
			},
			envelopes: {},
			mailboxes: {
				345: {
					accountId: 13,
					databaseId: 345,
					name: 'INBOX',
					displayName: 'INBOX',
					delimiter: '.',
					envelopeLists: {},
					path: '',
					mailboxes: [],
				},
			},
			tagList: [],
			tags: {},
		})
	})

	it('adds an account with a personal namespace', () => {
		store.addAccountMutation({
			accountId: 13,
			id: 13,
			mailboxes: [
				{
					databaseId: 345,
					name: 'INBOX',
					delimiter: '.',
					specialUse: ['inbox'],
					specialRole: 'inbox',
				},
				{
					databaseId: 346,
					name: 'INBOX.Sent',
					delimiter: '.',
					specialUse: ['sent'],
					specialRole: 'sent',
				},
			],
			aliases: [],
			personalNamespace: 'INBOX.',
		})

		expect(store).toMatchObject({
			accountList: [13],
			accountsUnmapped: {
				13: {
					accountId: 13,
					id: 13,
					mailboxes: [
						345,
						346,
					],
					aliases: [],
					collapsed: true,
					personalNamespace: 'INBOX.',
				},
			},
			envelopes: {},
			mailboxes: {
				345: {
					accountId: 13,
					databaseId: 345,
					name: 'INBOX',
					displayName: 'INBOX',
					specialUse: ['inbox'],
					specialRole: 'inbox',
					delimiter: '.',
					envelopeLists: {},
					path: '',
					mailboxes: [],
				},
				346: {
					accountId: 13,
					databaseId: 346,
					name: 'INBOX.Sent',
					displayName: 'Sent',
					specialUse: ['sent'],
					specialRole: 'sent',
					delimiter: '.',
					envelopeLists: {},
					path: 'INBOX.',
					mailboxes: [],
				},
			},
			tagList: [],
			tags: {},
		})
	})

	it('adds an account with two levels of mailboxes', () => {
		store.addAccountMutation({
			accountId: 13,
			id: 13,
			mailboxes: [
				{
					databaseId: 345,
					name: 'Archive',
					delimiter: '.',
					specialUse: ['archive'],
					specialRole: 'archive',
				},
				{
					databaseId: 346,
					name: 'Archive.2020',
					delimiter: '.',
					specialUse: ['archive'],
					specialRole: 'archive',
				},
			],
			aliases: [],
		})

		expect(store).toMatchObject({
			accountList: [13],
			accountsUnmapped: {
				13: {
					accountId: 13,
					id: 13,
					mailboxes: [
						345,
					],
					aliases: [],
					collapsed: true,
				},
			},
			envelopes: {},
			mailboxes: {
				345: {
					accountId: 13,
					databaseId: 345,
					name: 'Archive',
					displayName: 'Archive',
					delimiter: '.',
					envelopeLists: {},
					path: '',
					specialUse: ['archive'],
					specialRole: 'archive',
					mailboxes: [
						346,
					],
				},
				346: {
					accountId: 13,
					databaseId: 346,
					name: 'Archive.2020',
					displayName: '2020',
					delimiter: '.',
					envelopeLists: {},
					path: 'Archive',
					specialUse: ['archive'],
					specialRole: 'archive',
					mailboxes: [],
				},
			},
			tagList: [],
			tags: {},
		})
	})

	it('adds an account with three levels of mailboxes', () => {
		store.addAccountMutation({
			accountId: 13,
			id: 13,
			mailboxes: [
				{
					databaseId: 345,
					name: 'Archive',
					delimiter: '.',
					specialUse: ['archive'],
					specialRole: 'archive',
				},
				{
					databaseId: 346,
					name: 'Archive.2020',
					delimiter: '.',
					specialUse: ['archive'],
					specialRole: 'archive',
				},
				{
					databaseId: 347,
					name: 'Archive.2020.08',
					delimiter: '.',
					specialUse: ['archive'],
					specialRole: 'archive',
				},
			],
			aliases: [],
		})

		expect(store).toMatchObject({
			accountList: [13],
			accountsUnmapped: {
				13: {
					accountId: 13,
					id: 13,
					mailboxes: [
						345,
					],
					aliases: [],
					collapsed: true,
				},
			},
			envelopes: {},
			mailboxes: {
				345: {
					accountId: 13,
					databaseId: 345,
					name: 'Archive',
					displayName: 'Archive',
					delimiter: '.',
					envelopeLists: {},
					path: '',
					specialUse: ['archive'],
					specialRole: 'archive',
					mailboxes: [
						346,
					],
				},
				346: {
					accountId: 13,
					databaseId: 346,
					name: 'Archive.2020',
					displayName: '2020',
					delimiter: '.',
					envelopeLists: {},
					path: 'Archive',
					specialUse: ['archive'],
					specialRole: 'archive',
					mailboxes: [
						347,
					],
				},
				347: {
					accountId: 13,
					databaseId: 347,
					name: 'Archive.2020.08',
					displayName: '08',
					delimiter: '.',
					envelopeLists: {},
					path: 'Archive.2020',
					specialUse: ['archive'],
					specialRole: 'archive',
					mailboxes: [],
				},
			},
			tagList: [],
			tags: {},
		})
	})

	it('adds a special-use mailbox below its ordinary parents', () => {
		store.addAccountMutation({
			accountId: 13,
			id: 13,
			mailboxes: [
				{
					databaseId: 345,
					name: 'shared/team@example.com/Sent Items',
					delimiter: '/',
					specialUse: ['sent'],
				},
				{
					databaseId: 346,
					name: 'shared/team@example.com',
					delimiter: '/',
					specialUse: [],
				},
				{
					databaseId: 347,
					name: 'shared',
					delimiter: '/',
					specialUse: [],
				},
			],
			aliases: [],
		})

		expect(store.accountsUnmapped[13].mailboxes).toEqual([347])
		expect(store.mailboxes[347].mailboxes).toEqual([346])
		expect(store.mailboxes[346].mailboxes).toEqual([345])
		expect(store.mailboxes[345].displayName).toEqual('Sent Items')
	})

	it('adds a top level mailbox', () => {
		const account = {
			accountId: 13,
			id: 13,
			mailboxes: [
				345,
			],
			collapsed: true,
		}
		store.$patch({
			accountList: [13],
			accountsUnmapped: {
				13: account,
			},
			envelopes: {},
			mailboxes: {
				345: {
					accountId: 13,
					databaseId: 345,
					name: 'Archive',
					displayName: 'Archive',
					delimiter: '.',
					envelopeLists: {},
					path: '',
					specialUse: ['archive'],
					specialRole: 'archive',
					mailboxes: [],
				},
			},
			tagList: [],
			tags: {},
		})

		store.addMailboxMutation({
			account,
			mailbox: {
				databaseId: 346,
				name: 'Brchive',
				delimiter: '.',
				specialUse: ['archive'],
				specialRole: 'archive',
			},
		})

		expect(store).toMatchObject({
			accountList: [13],
			accountsUnmapped: {
				13: {
					accountId: 13,
					id: 13,
					mailboxes: [
						345,
						346,
					],
					collapsed: true,
				},
			},
			envelopes: {},
			mailboxes: {
				345: {
					accountId: 13,
					databaseId: 345,
					name: 'Archive',
					displayName: 'Archive',
					delimiter: '.',
					envelopeLists: {},
					path: '',
					specialUse: ['archive'],
					specialRole: 'archive',
					mailboxes: [],
				},
				346: {
					accountId: 13,
					databaseId: 346,
					name: 'Brchive',
					displayName: 'Brchive',
					delimiter: '.',
					envelopeLists: {},
					path: '',
					specialUse: ['archive'],
					specialRole: 'archive',
					mailboxes: [],
				},
			},
			tagList: [],
			tags: {},
		})
	})

	it('adds a sub-mailbox', () => {
		const account = {
			accountId: 13,
			id: 13,
			mailboxes: [
				345,
			],
			collapsed: true,
		}
		store.$patch({
			accountList: [13],
			accountsUnmapped: {
				13: account,
			},
			envelopes: {},
			mailboxes: {
				345: {
					accountId: 13,
					databaseId: 345,
					name: 'Archive',
					displayName: 'Archive',
					delimiter: '.',
					envelopeLists: {},
					path: '',
					specialUse: ['archive'],
					specialRole: 'archive',
					mailboxes: [],
				},
			},
			tagList: [],
			tags: {},
		})

		store.addMailboxMutation({
			account,
			mailbox: {
				databaseId: 346,
				name: 'Archive.2020',
				delimiter: '.',
				specialUse: ['archive'],
				specialRole: 'archive',
			},
		})

		expect(store).toMatchObject({
			accountList: [13],
			accountsUnmapped: {
				13: {
					accountId: 13,
					id: 13,
					mailboxes: [
						345,
					],
					collapsed: true,
				},
			},
			envelopes: {},
			mailboxes: {
				345: {
					accountId: 13,
					databaseId: 345,
					name: 'Archive',
					displayName: 'Archive',
					delimiter: '.',
					envelopeLists: {},
					path: '',
					specialUse: ['archive'],
					specialRole: 'archive',
					mailboxes: [
						346,
					],
				},
				346: {
					accountId: 13,
					databaseId: 346,
					name: 'Archive.2020',
					displayName: '2020',
					delimiter: '.',
					envelopeLists: {},
					path: 'Archive',
					specialUse: ['archive'],
					specialRole: 'archive',
					mailboxes: [],
				},
			},
			tagList: [],
			tags: {},
		})
	})

	it('removes a mailbox', () => {
		store.$patch({
			accountsUnmapped: {
				13: {
					accountId: 13,
					id: 13,
					mailboxes: [27],
				},
			},
			mailboxes: {
				27: {
					accountId: 13,
					specialUse: ['inbox'],
					specialRole: 'inbox',
					mailboxes: [],
				},
			},
			tagList: [],
			tags: {},
		})

		store.removeMailboxMutation({
			id: 27,
		})

		expect(store).toMatchObject({
			accountsUnmapped: {
				13: {
					accountId: 13,
					id: 13,
					mailboxes: [],
				},
			},
			mailboxes: {},
			tagList: [],
			tags: {},
		})
	})

	it('removes a sub-mailbox', () => {
		store.$patch({
			accountsUnmapped: {
				13: {
					accountId: 13,
					id: 13,
					mailboxes: [27],
				},
			},
			mailboxes: {
				27: {
					accountId: 13,
					specialUse: ['inbox'],
					specialRole: 'inbox',
					mailboxes: [28],
				},
				28: {
					accountId: 13,
					specialUse: ['inbox'],
					specialRole: 'inbox',
					mailboxes: [],
				},
			},
			tagList: [],
			tags: {},
		})

		store.removeMailboxMutation({
			id: 28,
		})

		expect(store).toMatchObject({
			accountsUnmapped: {
				13: {
					accountId: 13,
					id: 13,
					mailboxes: [27],
				},
			},
			mailboxes: {
				27: {
					accountId: 13,
					specialUse: ['inbox'],
					specialRole: 'inbox',
					mailboxes: [],
				},
			},
			tagList: [],
			tags: {},
		})
	})

	it('keeps the sub-mailboxes and envelope lists of an updated mailbox', () => {
		store.$patch({
			accountsUnmapped: {
				13: {
					accountId: 13,
					id: 13,
					mailboxes: [27],
				},
			},
			mailboxes: {
				27: {
					accountId: 13,
					databaseId: 27,
					name: 'Work',
					delimiter: '/',
					attributes: [],
					syncInBackground: false,
					mailboxes: [28],
					envelopeLists: { '': [100] },
				},
			},
		})

		store.updateMailboxMutation({
			mailbox: {
				accountId: 13,
				databaseId: 27,
				name: 'Work',
				delimiter: '/',
				attributes: ['\\subscribed'],
				syncInBackground: true,
				mailboxes: [],
			},
		})

		expect(store.mailboxes[27]).toMatchObject({
			syncInBackground: true,
			mailboxes: [28],
			envelopeLists: { '': [100] },
		})
		expect(store.mailboxes[27].isSubscribed).toBe(true)
	})

	it('ignores the update of a mailbox removed in the meantime', () => {
		store.$patch({
			accountsUnmapped: {
				13: {
					accountId: 13,
					id: 13,
					mailboxes: [],
				},
			},
		})

		store.updateMailboxMutation({
			mailbox: {
				accountId: 13,
				databaseId: 27,
				name: 'Work',
				delimiter: '/',
				attributes: [],
				mailboxes: [],
			},
		})

		expect(store.mailboxes[27]).toBeUndefined()
	})

	describe('removing empty levels without a mailbox of their own', () => {
		beforeEach(() => {
			store.$patch({
				accountsUnmapped: {
					13: {
						accountId: 13,
						id: 13,
						mailboxes: [26],
					},
				},
				mailboxes: {
					26: { accountId: 13, databaseId: 26, attributes: ['\\nonexistent', '\\noselect'], mailboxes: [27] },
					27: { accountId: 13, databaseId: 27, attributes: ['\\nonexistent', '\\noselect'], mailboxes: [] },
				},
			})
		})

		it('removes an empty level and the levels above it that are left empty', () => {
			store.removeEmptyLevelsMutation({ id: 27 })

			expect(store.mailboxes[26]).toBeUndefined()
			expect(store.mailboxes[27]).toBeUndefined()
			expect(store.accountsUnmapped[13].mailboxes).toEqual([])
		})

		it('keeps a level with another sub-mailbox', () => {
			store.$patch({
				mailboxes: {
					26: { mailboxes: [27, 28] },
					28: { accountId: 13, databaseId: 28, attributes: [], mailboxes: [] },
				},
			})

			store.removeEmptyLevelsMutation({ id: 27 })

			expect(store.mailboxes[26].mailboxes).toEqual([28])
			expect(store.mailboxes[27]).toBeUndefined()
		})

		it('keeps an empty mailbox', () => {
			store.$patch({
				mailboxes: {
					27: { attributes: [] },
				},
			})

			store.removeEmptyLevelsMutation({ id: 27 })

			expect(store.mailboxes[26].mailboxes).toEqual([27])
			expect(store.mailboxes[27]).toBeDefined()
		})
	})

	it('adds envelopes', () => {
		store.$patch({
			accountsUnmapped: {
				[UNIFIED_ACCOUNT_ID]: {
					accountId: UNIFIED_ACCOUNT_ID,
					id: UNIFIED_ACCOUNT_ID,
					mailboxes: [],
				},
			},
			envelopes: {},
			mailboxes: {
				27: {
					name: 'INBOX',
					accountId: 13,
					envelopeLists: {},
				},
			},
			tagList: [],
			tags: {},
			preferences: { 'sort-order': 'newest' },
		})

		store.addEnvelopesMutation({
			query: undefined,
			envelopes: [{
				mailboxId: 27,
				databaseId: 12345,
				id: 123,
				subject: 'henlo',
				uid: 321,
			}],
		})

		expect(store).toMatchObject({
			accountsUnmapped: {
				[UNIFIED_ACCOUNT_ID]: {
					accountId: UNIFIED_ACCOUNT_ID,
					id: UNIFIED_ACCOUNT_ID,
					mailboxes: [],
				},
			},
			envelopes: {
				12345: {
					mailboxId: 27,
					databaseId: 12345,
					uid: 321,
					id: 123,
					subject: 'henlo',
					tags: [],
				},
			},
			mailboxes: {
				27: {
					name: 'INBOX',
					accountId: 13,
					envelopeLists: {
						'': [12345],
					},
				},
			},
			tagList: [],
			tags: {},
			preferences: { 'sort-order': 'newest' },
		})
	})

	it('adds envelopes with overlapping timestamps', () => {
		store.$patch({
			accountsUnmapped: {
				[UNIFIED_ACCOUNT_ID]: {
					accountId: UNIFIED_ACCOUNT_ID,
					id: UNIFIED_ACCOUNT_ID,
					mailboxes: [],
				},
			},
			envelopes: {},
			mailboxes: {
				27: {
					name: 'INBOX',
					accountId: 13,
					envelopeLists: {},
				},
			},
			tagList: [],
			tags: {},
			preferences: { 'sort-order': 'newest' },
		})

		store.addEnvelopesMutation({
			query: undefined,
			envelopes: [{
				mailboxId: 27,
				databaseId: 12345,
				id: 123,
				subject: 'henlo',
				uid: 321,
				threadRootId: '123-456-789',
			}],
		})
		store.addEnvelopesMutation({
			query: undefined,
			envelopes: [{
				mailboxId: 27,
				databaseId: 12346,
				id: 124,
				subject: 'henlo 2',
				uid: 322,
				threadRootId: '234-567-890',
			}],
		})

		expect(store).toMatchObject({
			accountsUnmapped: {
				[UNIFIED_ACCOUNT_ID]: {
					accountId: UNIFIED_ACCOUNT_ID,
					id: UNIFIED_ACCOUNT_ID,
					mailboxes: [],
				},
			},
			envelopes: {
				12345: {
					mailboxId: 27,
					databaseId: 12345,
					uid: 321,
					id: 123,
					subject: 'henlo',
					tags: [],
					threadRootId: '123-456-789',
				},
				12346: {
					mailboxId: 27,
					databaseId: 12346,
					id: 124,
					subject: 'henlo 2',
					uid: 322,
					tags: [],
					threadRootId: '234-567-890',
				},
			},
			mailboxes: {
				27: {
					name: 'INBOX',
					accountId: 13,
					envelopeLists: {
						'': [12345, 12346],
					},
				},
			},
			tagList: [],
			tags: {},
			preferences: { 'sort-order': 'newest' },
		})
	})

	it('adds new envelopes to the unified inbox as well', () => {
		store.$patch({
			accountsUnmapped: {
				[UNIFIED_ACCOUNT_ID]: {
					accountId: UNIFIED_ACCOUNT_ID,
					id: UNIFIED_ACCOUNT_ID,
					mailboxes: [UNIFIED_INBOX_ID],
				},
			},
			envelopes: {},
			mailboxes: {
				27: {
					name: 'INBOX',
					databaseId: 27,
					accountId: 2,
					envelopeLists: {},
					specialRole: 'inbox',
				},
				[UNIFIED_INBOX_ID]: {
					specialRole: 'inbox',
					envelopeLists: {},
				},
			},
			tagList: [],
			tags: {},
			preferences: { 'sort-order': 'newest' },
		})

		store.addEnvelopesMutation({
			query: undefined,
			envelopes: [{
				mailboxId: 27,
				databaseId: 12345,
				subject: 'henlo',
				uid: 321,
			}],
		})

		expect(store).toMatchObject({
			accountsUnmapped: {
				[UNIFIED_ACCOUNT_ID]: {
					accountId: UNIFIED_ACCOUNT_ID,
					id: UNIFIED_ACCOUNT_ID,
					mailboxes: [UNIFIED_INBOX_ID],
				},
			},
			envelopes: {
				12345: {
					databaseId: 12345,
					mailboxId: 27,
					uid: 321,
					subject: 'henlo',
					tags: [],
				},
			},
			mailboxes: {
				27: {
					name: 'INBOX',
					databaseId: 27,
					accountId: 2,
					specialRole: 'inbox',
					envelopeLists: {
						'': [12345],
					},
				},
				[UNIFIED_INBOX_ID]: {
					specialRole: 'inbox',
					envelopeLists: {
						'': [12345],
					},
				},
			},
			tagList: [],
			tags: {},
			preferences: { 'sort-order': 'newest' },
		})
	})

	it('removes an envelope', () => {
		store.$patch({
			accountsUnmapped: {
				[UNIFIED_ACCOUNT_ID]: {
					accountId: UNIFIED_ACCOUNT_ID,
					id: UNIFIED_ACCOUNT_ID,
					mailboxes: [UNIFIED_INBOX_ID, PRIORITY_INBOX_ID],
				},
			},
			envelopes: {
				12345: {
					mailboxId: 27,
					id: 123,
					uid: 12345,
					flags: { seen: true },
				},
				12346: {
					mailboxId: 27,
					id: 123,
					uid: 12345,
					flags: { seen: true },
					thread: [12345, 12346],
				},
			},
			mailboxes: {
				27: {
					specialUse: ['inbox'],
					specialRole: 'inbox',
					envelopeLists: {
						'': [12345],
					},
				},
				[UNIFIED_INBOX_ID]: {
					id: UNIFIED_INBOX_ID,
					specialUse: ['inbox'],
					specialRole: 'inbox',
					envelopeLists: {
						'': [12345],
					},
				},
				[PRIORITY_INBOX_ID]: {
					id: PRIORITY_INBOX_ID,
					specialUse: ['inbox'],
					specialRole: 'inbox',
					envelopeLists: {
						'is:starred not:important': [12345],
					},
				},
			},
			tagList: [],
			tags: {},
		})

		store.removeEnvelopeMutation({
			id: 12345,
		})

		expect(store).toMatchObject({
			accountsUnmapped: {
				[UNIFIED_ACCOUNT_ID]: {
					accountId: UNIFIED_ACCOUNT_ID,
					id: UNIFIED_ACCOUNT_ID,
					mailboxes: [UNIFIED_INBOX_ID, PRIORITY_INBOX_ID],
				},
			},
			envelopes: {
				12346: {
					mailboxId: 27,
					id: 123,
					uid: 12345,
					thread: [12346],
				},
			},
			mailboxes: {
				27: {
					specialUse: ['inbox'],
					specialRole: 'inbox',
					envelopeLists: {
						'': [],
					},
				},
				[UNIFIED_INBOX_ID]: {
					id: UNIFIED_INBOX_ID,
					specialUse: ['inbox'],
					specialRole: 'inbox',
					envelopeLists: {
						'': [],
					},
				},
				[PRIORITY_INBOX_ID]: {
					id: PRIORITY_INBOX_ID,
					specialUse: ['inbox'],
					specialRole: 'inbox',
					envelopeLists: {
						'is:starred not:important': [],
					},
				},
			},
			tagList: [],
			tags: {},
		})
	})

	it('adds a thread', () => {
		const envelope = {
			databaseId: 123,
			mailboxId: 27,
			uid: 12345,
			attachments: [{ id: 1, fileName: 'example' }],
		}
		store.$patch({
			mailboxes: {
				27: {
					databaseId: 27,
					accountId: 1,
				},
			},
			envelopes: {
				[envelope.databaseId]: envelope,
			},
			tagList: [],
			tags: {},
		})

		store.addEnvelopeThreadMutation({
			id: 123,
			thread: [
				{
					databaseId: 122,
					mailboxId: 27,
					uid: 12344,
				},
				{
					databaseId: 123,
					mailboxId: 27,
					uid: 12345,
					attachments: [],
				},
				{
					databaseId: 124,
					mailboxId: 27,
					uid: 12346,
				},
			],
		})

		expect(store).toMatchObject({
			mailboxes: {
				27: {
					databaseId: 27,
					accountId: 1,
				},
			},
			envelopes: {
				122: {
					databaseId: 122,
					mailboxId: 27,
					accountId: 1,
					uid: 12344,
					tags: [],
				},
				123: {
					databaseId: 123,
					mailboxId: 27,
					accountId: 1,
					uid: 12345,
					thread: [
						122,
						123,
						124,
					],
					tags: [],
					attachments: [{ id: 1, fileName: 'example' }],
				},
				124: {
					databaseId: 124,
					mailboxId: 27,
					accountId: 1,
					uid: 12346,
					tags: [],
				},
			},
			tagList: [],
			tags: {},
		})
	})

	it('normalizes tags from envelopes', () => {
		store.$patch({
			accountsUnmapped: {
				[UNIFIED_ACCOUNT_ID]: {
					accountId: UNIFIED_ACCOUNT_ID,
					id: UNIFIED_ACCOUNT_ID,
					mailboxes: [],
				},
			},
			envelopes: {},
			mailboxes: {
				27: {
					name: 'INBOX',
					accountId: 13,
					envelopeLists: {},
				},
			},
			tagList: [],
			tags: {},
			preferences: { 'sort-order': 'newest' },
		})

		store.addEnvelopesMutation({
			query: undefined,
			envelopes: [{
				mailboxId: 27,
				databaseId: 12345,
				attachments: [],
				id: 123,
				subject: 'henlo',
				uid: 321,
				tags: {
					1: {
						id: 1,
						userId: 'user',
						displayName: 'Important',
						imapLabel: '$label1',
						color: '#ffffff',
						isDefaultTag: true,
					},
				},
			}],
		})

		expect(store).toMatchObject({
			accountsUnmapped: {
				[UNIFIED_ACCOUNT_ID]: {
					accountId: UNIFIED_ACCOUNT_ID,
					id: UNIFIED_ACCOUNT_ID,
					mailboxes: [],
				},
			},
			envelopes: {
				12345: {
					mailboxId: 27,
					databaseId: 12345,
					attachments: [],
					uid: 321,
					id: 123,
					subject: 'henlo',
					tags: [1],
				},
			},
			mailboxes: {
				27: {
					name: 'INBOX',
					accountId: 13,
					envelopeLists: {
						'': [12345],
					},
				},
			},
			tagList: [
				1,
			],
			tags: {
				1: {
					id: 1,
					userId: 'user',
					displayName: 'Important',
					imapLabel: '$label1',
					color: '#ffffff',
					isDefaultTag: true,
				},
			},
			preferences: { 'sort-order': 'newest' },
		})
	})

	it('normalizes tags from envelope threads', () => {
		const tag = {
			id: 1,
			userId: 'user',
			displayName: 'Important',
			imapLabel: '$label1',
			color: '#ffffff',
			isDefaultTag: true,
		}
		const envelope = {
			databaseId: 123,
			mailboxId: 27,
			uid: 12345,
		}
		store.$patch({
			mailboxes: {
				27: {
					databaseId: 27,
					accountId: 1,
				},
			},
			envelopes: {
				[envelope.databaseId]: envelope,
			},
			// State contains old version of envelope with no label
			tagList: [],
			tags: {},
		})

		store.addEnvelopeThreadMutation({
			id: 123,
			thread: [
				{
					databaseId: 122,
					mailboxId: 27,
					uid: 12344,
					tags: {
						$label1: tag,
					},
				},
				{
					databaseId: 123,
					mailboxId: 27,
					uid: 12345,
					tags: {
						$label1: tag,
					},
				},
			],
		})

		expect(store).toMatchObject({
			mailboxes: {
				27: {
					databaseId: 27,
					accountId: 1,
				},
			},
			envelopes: {
				122: {
					databaseId: 122,
					mailboxId: 27,
					accountId: 1,
					uid: 12344,
					tags: [1],
				},
				123: {
					databaseId: 123,
					mailboxId: 27,
					accountId: 1,
					uid: 12345,
					thread: [
						122,
						123,
					],
					tags: [1],
				},
			},
			tagList: [
				1,
			],
			tags: {
				1: {
					id: 1,
					userId: 'user',
					displayName: 'Important',
					imapLabel: '$label1',
					color: '#ffffff',
					isDefaultTag: true,
				},
			},
		})
	})

	it('normalizes tags from updated envelopes', () => {
		const envelope = {
			databaseId: 123,
			mailboxId: 27,
			uid: 12345,
			accountId: 1,
		}
		store.$patch({
			mailboxes: {
				27: {
					databaseId: 27,
					accountId: 1,
				},
			},
			envelopes: {
				[envelope.databaseId]: envelope,
			},
			// State contains old version of envelope with no label
			tagList: [],
			tags: {},
		})

		store.updateEnvelopeMutation({
			envelope: {
				...envelope,
				tags: {
					$label1: {
						id: 1,
						userId: 'user',
						displayName: 'Important',
						imapLabel: '$label1',
						color: '#ffffff',
						isDefaultTag: true,
					},
				},
			},
		})

		expect(store).toMatchObject({
			mailboxes: {
				27: {
					databaseId: 27,
					accountId: 1,
				},
			},
			envelopes: {
				123: {
					databaseId: 123,
					mailboxId: 27,
					accountId: 1,
					uid: 12345,
					tags: [1],
				},
			},
			tagList: [
				1,
			],
			tags: {
				1: {
					id: 1,
					userId: 'user',
					displayName: 'Important',
					imapLabel: '$label1',
					color: '#ffffff',
					isDefaultTag: true,
				},
			},
		})
	})

	it('keeps flags and tags references when an updated envelope is unchanged', () => {
		const flags = { seen: true, flagged: false }
		const tags = [1]
		store.$patch({
			envelopes: {
				123: { databaseId: 123, flags, tags },
			},
		})

		const storedFlags = store.envelopes[123].flags
		const storedTags = store.envelopes[123].tags

		store.updateEnvelopeMutation({
			envelope: { databaseId: 123, flags: { ...flags }, tags: [...tags] },
		})

		expect(store.envelopes[123].flags).toBe(storedFlags)
		expect(store.envelopes[123].tags).toBe(storedTags)
	})

	it('updates flags and tags when an updated envelope changed', () => {
		store.$patch({
			envelopes: {
				123: { databaseId: 123, flags: { seen: false }, tags: [] },
			},
		})

		store.updateEnvelopeMutation({
			envelope: { databaseId: 123, flags: { seen: true }, tags: [2] },
		})

		expect(store.envelopes[123].flags).toEqual({ seen: true })
		expect(store.envelopes[123].tags).toEqual([2])
	})

	it.each([true, false])('updates the download permission of an updated envelope to %s', (downloadAllowed) => {
		store.$patch({
			envelopes: {
				123: { databaseId: 123, flags: {}, tags: [], downloadAllowed: !downloadAllowed },
			},
		})

		store.updateEnvelopeMutation({
			envelope: { databaseId: 123, flags: {}, tags: [], downloadAllowed },
		})

		expect(store.envelopes[123].downloadAllowed).toBe(downloadAllowed)
	})

	it('keeps the flags reference when only the tags of an updated envelope changed', () => {
		const flags = { seen: true }
		store.$patch({
			envelopes: {
				123: { databaseId: 123, flags, tags: [] },
			},
		})
		const storedFlags = store.envelopes[123].flags

		store.updateEnvelopeMutation({
			envelope: { databaseId: 123, flags: { ...flags }, tags: [2] },
		})

		expect(store.envelopes[123].flags).toBe(storedFlags)
		expect(store.envelopes[123].tags).toEqual([2])
	})

	it('removes a tag from an envelope', () => {
		const tag = {
			id: 1,
			userId: 'user',
			displayName: 'Important',
			imapLabel: '$label1',
			color: '#ffffff',
			isDefaultTag: true,
		}
		const envelope = {
			mailboxId: 27,
			databaseId: 12345,
			id: 123,
			subject: 'henlo',
			uid: 321,
			tags: [tag.id],
		}
		store.$patch({
			envelopes: {
				[envelope.databaseId]: envelope,
			},
			tags: {
				[tag.id]: tag,
			},
		})

		store.removeEnvelopeTagMutation({
			envelope,
			tagId: tag.id,
		})

		expect(store).toMatchObject({
			envelopes: {
				12345: {
					mailboxId: 27,
					databaseId: 12345,
					uid: 321,
					id: 123,
					subject: 'henlo',
					tags: [],
				},
			},
			tags: {
				[tag.id]: tag,
			},
		})
	})

	it('adds a tag to an envelope', () => {
		const tag = {
			id: 1,
			userId: 'user',
			displayName: 'Important',
			imapLabel: '$label1',
			color: '#ffffff',
			isDefaultTag: true,
		}
		const envelope = {
			mailboxId: 27,
			databaseId: 12345,
			id: 123,
			subject: 'henlo',
			uid: 321,
			tags: [],
		}
		store.$patch({
			envelopes: {
				[envelope.databaseId]: envelope,
			},
			tags: {
				[tag.id]: tag,
			},
		})

		store.addEnvelopeTagMutation({
			envelope,
			tagId: tag.id,
		})

		expect(store).toMatchObject({
			envelopes: {
				12345: {
					mailboxId: 27,
					databaseId: 12345,
					uid: 321,
					id: 123,
					subject: 'henlo',
					tags: [1],
				},
			},
			tags: {
				[tag.id]: tag,
			},
		})
	})

	it('adds a global tag', () => {
		store.$patch({
			tagList: [],
			tags: {},
		})

		store.addTagMutation({
			tag: {
				id: 1,
				userId: 'user',
				displayName: 'Important',
				imapLabel: '$label1',
				color: '#ffffff',
				isDefaultTag: true,
			},
		})

		expect(store).toMatchObject({
			tagList: [
				1,
			],
			tags: {
				1: {
					id: 1,
					userId: 'user',
					displayName: 'Important',
					imapLabel: '$label1',
					color: '#ffffff',
					isDefaultTag: true,
				},
			},
		})
	})

	it('replace envelope for existing thread root id', () => {
		store.$patch({
			accounts: {
				[UNIFIED_ACCOUNT_ID]: {
					accountId: UNIFIED_ACCOUNT_ID,
					id: UNIFIED_ACCOUNT_ID,
					mailboxes: [],
				},
			},
			envelopes: {},
			mailboxes: {
				27: {
					name: 'INBOX',
					accountId: 13,
					envelopeLists: {},
				},
			},
			tagList: [],
			tags: {},
			preferences: { 'sort-order': 'newest' },
		})

		store.addEnvelopesMutation({
			query: undefined,
			envelopes: [{
				mailboxId: 27,
				databaseId: 12345,
				id: 123,
				subject: 'henlo',
				uid: 321,
				threadRootId: '123-456-789',
			}],
		})

		expect(store.mailboxes[27].envelopeLists[''].length).toEqual(1)

		store.addEnvelopesMutation({
			query: undefined,
			envelopes: [{
				mailboxId: 27,
				databaseId: 12347,
				id: 234,
				subject: 'henlo',
				uid: 432,
				threadRootId: '123-456-789',
			}],
		})

		expect(store.mailboxes[27].envelopeLists[''].length).toEqual(1)
	})

	describe('thread unread state', () => {
		const envelope = (databaseId, seen, extra = {}) => ({
			databaseId,
			accountId: 13,
			mailboxId: 27,
			threadRootId: 'root',
			flags: { seen, deleted: false },
			...extra,
		})

		it('takes the thread unread state from a synced envelope', () => {
			const row = envelope(3, true, { threadHasUnread: false, tags: [] })
			store.envelopes = { 3: row }

			store.updateEnvelopeMutation({ envelope: { ...envelope(3, true), threadHasUnread: true, tags: [] } })

			expect(row.threadHasUnread).toBe(true)
		})

		it('keeps the thread unread state when a synced envelope does not carry it', () => {
			const row = envelope(3, true, { threadHasUnread: true, tags: [] })
			store.envelopes = { 3: row }

			store.updateEnvelopeMutation({ envelope: { ...envelope(3, true), tags: [] } })

			expect(row.threadHasUnread).toBe(true)
		})
	})

	describe('removing an envelope of a thread', () => {
		const envelope = (databaseId, seen, extra = {}) => ({
			databaseId,
			accountId: 13,
			mailboxId: 27,
			threadRootId: 'root',
			flags: { seen },
			...extra,
		})

		beforeEach(() => {
			store.$patch({
				accountsUnmapped: { [UNIFIED_ACCOUNT_ID]: { id: UNIFIED_ACCOUNT_ID, mailboxes: [] } },
				mailboxes: { 27: { databaseId: 27, accountId: 13, unread: 0, envelopeLists: { '': [3] } } },
			})
		})

		it('clears the unread state of the row when the only unread message of a loaded thread is removed', () => {
			const row = envelope(3, true, { threadHasUnread: true, thread: [1, 3] })
			store.envelopes = { 1: envelope(1, false), 3: row }

			store.removeEnvelopeMutation({ id: 1 })

			expect(row.threadHasUnread).toBe(false)
		})

		it('does not scan all loaded envelopes for a thread when one is removed', () => {
			const row = envelope(3, true, { threadHasUnread: true, thread: [1, 3] })
			store.envelopes = { 1: envelope(1, false), 3: row }
			const spy = vi.spyOn(store, 'getEnvelopesByThreadRootId')

			store.removeEnvelopeMutation({ id: 1 })

			expect(spy).not.toHaveBeenCalled()
		})

		it('keeps the unread state while another message of the thread is unread', () => {
			const row = envelope(3, true, { threadHasUnread: true, thread: [1, 2, 3] })
			store.envelopes = { 1: envelope(1, false), 2: envelope(2, false), 3: row }

			store.removeEnvelopeMutation({ id: 1 })

			expect(row.threadHasUnread).toBe(true)
		})
	})

	it('collapses an account', () => {
		store.accountsUnmapped[13] = { id: 13, collapsed: false }

		store.collapseAccountMutation(13)

		expect(store.accountsUnmapped[13].collapsed).toBe(true)
	})
})
