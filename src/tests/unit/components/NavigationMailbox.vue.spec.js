/*!
 * SPDX-FileCopyrightText: 2022 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { createTestingPinia } from '@pinia/testing'
import { flushPromises, shallowMount } from '@vue/test-utils'
import { setActivePinia } from 'pinia'
import NcAppNavigationItem from '@nextcloud/vue/components/NcAppNavigationItem'
import NcCounterBubble from '@nextcloud/vue/components/NcCounterBubble'
import NavigationMailbox from '../../../components/NavigationMailbox.vue'
import Nextcloud from '../../../mixins/Nextcloud.js'
import { getMailboxStatus } from '../../../service/MailboxService.js'
import { clearCache } from '../../../service/MessageService.js'
import useMainStore from '../../../store/mainStore.js'

vi.mock('@nextcloud/dialogs', async (importOriginal) => ({
	...await importOriginal(),
	showConfirmation: vi.fn(() => Promise.resolve(true)),
}))
vi.mock('../../../service/MailboxService.js')
vi.mock('../../../service/MessageService.js')

describe('NavigationMailbox', () => {
	const subMailboxes = []
	let store

	beforeEach(() => {
		setActivePinia(createTestingPinia())
		store = useMainStore()

		store.getSubMailboxes = vi.fn().mockReturnValue([])
	})

	/**
	 * @param {string[]} attributes IMAP attributes of the mailbox
	 * @param {object} options what to mount
	 * @param {object} options.account other properties of the account
	 * @param {object} options.mailbox other properties of the mailbox
	 * @param {object} options.stubs components to replace
	 * @return {object} the mounted wrapper
	 */
	function mountMailbox(attributes, { account = {}, mailbox = {}, stubs = {} } = {}) {
		return shallowMount(NavigationMailbox, {
			global: {
				mixins: [Nextcloud],
				mocks: { $route: { params: {} } },
				stubs,
			},
			props: {
				account: { showSubscribedOnly: false, ...account },
				mailbox: { databaseId: 5, attributes, specialUse: [], ...mailbox },
			},
		})
	}

	it('shows no counter', () => {
		const view = shallowMount(NavigationMailbox, {
			global: {
				mixins: [Nextcloud],
			},
			props: {
				account: {},
				mailbox: {
					unread: 0,
				},
			},
		})

		expect(view.vm.showUnreadCounter).toBe(false)
		expect(view.vm.subCounter).toBe(0)
	})

	it('shows a counter', () => {
		subMailboxes.push({
			unread: 0,
		})
		const view = shallowMount(NavigationMailbox, {
			global: {
				mixins: [Nextcloud],
			},
			props: {
				account: {},
				mailbox: {
					unread: 3,
				},
			},
		})

		expect(view.vm.showUnreadCounter).toBe(true)
		expect(view.vm.subCounter).toBe(0)
	})

	it('shows a counter for its children', () => {
		subMailboxes.push({
			unread: 5,
		})
		subMailboxes.push({
			unread: 2,
		})
		subMailboxes.push({
			unread: 0,
		})
		store.getSubMailboxes = vi.fn((id) => (id === 1 ? subMailboxes : []))
		const view = shallowMount(NavigationMailbox, {
			global: {
				mixins: [Nextcloud],
				mocks: { $route: { params: {} } },
			},
			props: {
				account: { showSubscribedOnly: false },
				mailbox: {
					databaseId: 1,
					unread: 0,
					specialUse: [],
				},
			},
		})

		expect(view.vm.showUnreadCounter).toBe(true)
		expect(view.vm.subCounter).toBe(7)
	})

	describe('selectable and non-selectable mailboxes', () => {
		beforeEach(() => {
			getMailboxStatus.mockClear()
		})

		it('opens a selectable mailbox', () => {
			const view = mountMailbox([])
			const event = { preventDefault: vi.fn() }

			view.findComponent(NcAppNavigationItem).vm.$emit('click', event)

			expect(view.vm.to).toMatchObject({ name: 'mailbox', params: { mailboxId: 5 } })
			expect(event.preventDefault).not.toHaveBeenCalled()
			expect(view.vm.showSubMailboxes).toBe(false)
		})

		it.each([
			['shows own and sub-folders\' unread messages of a selectable mailbox', [], { count: '1\u00a0(2)', raw: true }],
			['shows only the sub-folders\' unread messages of a non-selectable mailbox', ['\\noselect'], { count: '(2)', raw: true }],
		])('%s', (_, attributes, counter) => {
			store.getSubMailboxes = vi.fn((id) => (id === 5 ? [{ databaseId: 6, unread: 2 }] : []))

			const view = mountMailbox(attributes, {
				mailbox: { unread: 1 },
				stubs: {
					NcAppNavigationItem: { template: '<div><slot name="counter" /></div>' },
				},
			})

			expect(view.findComponent(NcCounterBubble).props()).toMatchObject(counter)
		})

		it('shows no unread messages of a non-selectable mailbox itself', () => {
			store.getSubMailboxes = vi.fn().mockReturnValue([])

			const view = mountMailbox(['\\noselect'], { mailbox: { unread: 3 } })

			expect(view.vm.showUnreadCounter).toBe(false)
		})

		it('expands a non-selectable mailbox instead of following its link', () => {
			store.getSubMailboxes = vi.fn((id) => (id === 5 ? [{ databaseId: 6, unread: 0 }] : []))
			const view = mountMailbox(['\\noselect'])
			const event = { preventDefault: vi.fn() }

			view.findComponent(NcAppNavigationItem).vm.$emit('click', event)

			expect(view.vm.to).toBeUndefined()
			expect(event.preventDefault).toHaveBeenCalled()
			expect(view.vm.showSubMailboxes).toBe(true)
		})

		it('does nothing on a click on a non-selectable mailbox without sub-folders', () => {
			const view = mountMailbox(['\\noselect'])
			const event = { preventDefault: vi.fn() }

			view.findComponent(NcAppNavigationItem).vm.$emit('click', event)

			expect(event.preventDefault).toHaveBeenCalled()
			expect(view.vm.showSubMailboxes).toBe(false)
		})

		it('accepts drops and offers message actions on a selectable mailbox', () => {
			const view = mountMailbox([])

			expect(view.vm.isValidDropTarget).toBe(true)
			expect(view.vm.hasMessageActions).toBe(true)
			expect(view.vm.hasMessageStats).toBe(true)
		})

		it('accepts no drops and offers no message actions on a non-selectable mailbox', () => {
			const view = mountMailbox(['\\noselect'])

			expect(view.vm.isValidDropTarget).toBe(false)
			expect(view.vm.hasMessageActions).toBe(false)
			expect(view.vm.hasMessageStats).toBe(false)
		})

		it('loads the stats of a selectable mailbox when its menu opens', () => {
			getMailboxStatus.mockResolvedValue({ total: 2, unread: 1 })
			const view = mountMailbox([])

			view.vm.onMenuToggle(true)

			expect(getMailboxStatus).toHaveBeenCalledWith(5)
		})

		it('loads no stats of a non-selectable mailbox when its menu opens', () => {
			const view = mountMailbox(['\\noselect'])

			view.vm.onMenuToggle(true)

			expect(getMailboxStatus).not.toHaveBeenCalled()
		})
	})

	it('counts unread messages below non-selectable sub-folders', () => {
		const subMailboxesById = {
			1: [
				{ databaseId: 2, unread: 0, attributes: ['\\nonexistent', '\\noselect'] },
				{ databaseId: 4, unread: 1, attributes: [] },
			],
			2: [{ databaseId: 3, unread: 5, attributes: [] }],
			4: [{ databaseId: 5, unread: 3, attributes: [] }],
		}
		store.getSubMailboxes = vi.fn((id) => subMailboxesById[id] ?? [])

		const view = mountMailbox([], { mailbox: { databaseId: 1, unread: 0 } })

		expect(view.vm.showUnreadCounter).toBe(true)
		expect(view.vm.subCounter).toBe(6)
	})

	it('allows rename with no ACLs set', () => {
		const view = shallowMount(NavigationMailbox, {
			global: {
				mixins: [Nextcloud],
			},
			props: {
				account: {},
				mailbox: {
					myAcls: undefined,
				},
			},
		})

		expect(view.vm.hasRenameAcl).toBe(true)
	})

	it('allows rename with missing ACLs on parent', () => {
		store.getParentMailbox = vi.fn().mockReturnValue({
			myAcls: undefined,
		})
		const view = shallowMount(NavigationMailbox, {
			global: {
				mixins: [Nextcloud],
			},
			props: {
				account: {},
				mailbox: {
					myAcls: 'x',
				},
			},
		})

		expect(view.vm.hasRenameAcl).toBe(true)
	})

	it('allows rename with x ACL right', () => {
		const view = shallowMount(NavigationMailbox, {
			global: {
				mixins: [Nextcloud],
			},
			props: {
				account: {},
				mailbox: {
					myAcls: 'x',
				},
			},
		})

		expect(view.vm.hasRenameAcl).toBe(true)
	})

	it('disallows rename without x ACL right', () => {
		const view = shallowMount(NavigationMailbox, {
			global: {
				mixins: [Nextcloud],
			},
			props: {
				account: {},
				mailbox: {
					myAcls: 's',
				},
			},
		})

		expect(view.vm.hasRenameAcl).toBe(false)
	})

	it('disallows rename without k ACL right on parent', () => {
		store.getParentMailbox = vi.fn().mockReturnValue({
			myAcls: 'x',
		})

		const view = shallowMount(NavigationMailbox, {
			global: {
				mixins: [Nextcloud],
			},
			props: {
				account: {},
				mailbox: {
					myAcls: 'x',
				},
			},
		})

		expect(view.vm.hasRenameAcl).toBe(false)
	})

	it('allows rename with k ACL right on parent', () => {
		const view = shallowMount(NavigationMailbox, {
			global: {
				mixins: [Nextcloud],
			},
			props: {
				account: {},
				mailbox: {
					myAcls: 'x',
				},
			},
		})

		expect(view.vm.hasRenameAcl).toBe(true)
	})

	it('allows toggling seen flag without ACLs', () => {
		const view = shallowMount(NavigationMailbox, {
			global: {
				mixins: [Nextcloud],
			},
			props: {
				account: {},
				mailbox: {
					myAcls: undefined,
				},
			},
		})

		expect(view.vm.hasSeenAcl).toBe(true)
	})

	it('disallows toggling seen flag without s ACL right', () => {
		const view = shallowMount(NavigationMailbox, {
			global: {
				mixins: [Nextcloud],
			},
			props: {
				account: {},
				mailbox: {
					myAcls: 'x',
				},
			},
		})

		expect(view.vm.hasSeenAcl).toBe(false)
	})

	it('allows toggling seen flag with s ACL right', () => {
		const view = shallowMount(NavigationMailbox, {
			global: {
				mixins: [Nextcloud],
			},
			props: {
				account: {},
				mailbox: {
					myAcls: 's',
				},
			},
		})

		expect(view.vm.hasSeenAcl).toBe(true)
	})
	it('allows toggling submailbox action without ACLs', () => {
		const view = shallowMount(NavigationMailbox, {
			global: {
				mixins: [Nextcloud],
			},
			props: {
				account: {},
				mailbox: {
					myAcls: undefined,
				},
			},
		})

		expect(view.vm.hasSubmailboxActionAcl).toBe(true)
	})
	it('disallows toggling submailbox action without k ACL right', () => {
		const view = shallowMount(NavigationMailbox, {
			global: {
				mixins: [Nextcloud],
			},
			props: {
				account: {},
				mailbox: {
					myAcls: 'x',
				},
			},
		})

		expect(view.vm.hasSubmailboxActionAcl).toBe(false)
	})
	it('allows toggling submailbox action with k ACL right', () => {
		const view = shallowMount(NavigationMailbox, {
			global: {
				mixins: [Nextcloud],
			},
			props: {
				account: {},
				mailbox: {
					myAcls: 'k',
				},
			},
		})

		expect(view.vm.hasSubmailboxActionAcl).toBe(true)
	})

	it.each([
		['allows adding sub-folders to a personal level without a mailbox of its own', ['\\nonexistent', '\\noselect'], false, true],
		['disallows adding sub-folders to a shared level without a mailbox of its own', ['\\nonexistent', '\\noselect'], true, false],
	])('%s', (_, attributes, shared, expected) => {
		const view = mountMailbox(attributes, { mailbox: { myAcls: null, shared } })

		expect(view.vm.hasSubmailboxActionAcl).toBe(expected)
	})

	it('allows toggling delete action without ACLs', () => {
		const view = shallowMount(NavigationMailbox, {
			global: {
				mixins: [Nextcloud],
			},
			props: {
				account: {},
				mailbox: {
					myAcls: undefined,
				},
			},
		})

		expect(view.vm.hasDeleteAcl).toBe(true)
	})
	it('disallows toggling delete action without x ACL right', () => {
		const view = shallowMount(NavigationMailbox, {
			global: {
				mixins: [Nextcloud],
			},
			props: {
				account: {},
				mailbox: {
					myAcls: 's',
				},
			},
		})

		expect(view.vm.hasDeleteAcl).toBe(false)
	})
	it('allows toggling delete action with x ACL right', () => {
		const view = shallowMount(NavigationMailbox, {
			global: {
				mixins: [Nextcloud],
			},
			props: {
				account: {},
				mailbox: {
					myAcls: 'x',
				},
			},
		})

		expect(view.vm.hasDeleteAcl).toBe(true)
	})

	describe('deleting the open folder', () => {
		it('opens the default mailbox', async () => {
			const push = vi.fn()
			store.deleteMailbox = vi.fn().mockResolvedValue()
			store.getDefaultMailboxId = vi.fn().mockReturnValue(11)
			const view = shallowMount(NavigationMailbox, {
				global: {
					mixins: [Nextcloud],
					mocks: {
						$route: { name: 'mailbox', params: { mailboxId: '7' } },
						$router: { push },
					},
				},
				props: {
					account: {},
					mailbox: {
						databaseId: 7,
						displayName: 'Old',
					},
				},
			})

			view.vm.deleteMailbox()
			await flushPromises()

			expect(push).toHaveBeenCalledWith({ name: 'mailbox', params: { mailboxId: 11 } })
		})
	})

	describe('dragging an envelope', () => {
		const ACCOUNT_ID = 3

		/**
		 * @param {boolean} collapsed whether the account was collapsed before the drag
		 * @return {object} the mounted wrapper
		 */
		function mountInAccount(collapsed) {
			return mountMailbox([], {
				account: { id: ACCOUNT_ID, collapsed },
				mailbox: { accountId: ACCOUNT_ID, unread: 0 },
			})
		}

		it('collapses the account again when it was collapsed before the drag', () => {
			const view = mountInAccount(true)

			view.vm.onDragStart({ accountId: ACCOUNT_ID })
			view.vm.onDragEnd({ accountId: ACCOUNT_ID })

			expect(store.expandAccountMutation).toHaveBeenCalledWith(ACCOUNT_ID)
			expect(store.collapseAccountMutation).toHaveBeenCalledWith(ACCOUNT_ID)
		})

		it('keeps the account expanded when it was expanded before the drag', () => {
			const view = mountInAccount(false)

			view.vm.onDragStart({ accountId: ACCOUNT_ID })
			view.vm.onDragEnd({ accountId: ACCOUNT_ID })

			expect(store.collapseAccountMutation).not.toHaveBeenCalled()
		})

		it('ignores drags from other accounts', () => {
			const view = mountInAccount(true)

			view.vm.onDragStart({ accountId: ACCOUNT_ID + 1 })
			view.vm.onDragEnd({ accountId: ACCOUNT_ID + 1 })

			expect(store.expandAccountMutation).not.toHaveBeenCalled()
			expect(store.collapseAccountMutation).not.toHaveBeenCalled()
		})
	})

	describe('showing only subscribed folders', () => {
		/**
		 * @param {object} subMailboxesById the sub-folders of each folder, by database ID
		 * @return {object} the mounted wrapper of the unsubscribed folder with database ID 1
		 */
		function mountWithSubMailboxes(subMailboxesById) {
			store.getSubMailboxes = vi.fn((id) => subMailboxesById[id] ?? [])
			return mountMailbox([], {
				account: { showSubscribedOnly: true },
				mailbox: { databaseId: 1, isSubscribed: false },
			})
		}

		it('shows an unsubscribed folder on the path to a subscribed one', () => {
			const view = mountWithSubMailboxes({
				1: [{ databaseId: 2, isSubscribed: false }],
				2: [{ databaseId: 3, isSubscribed: true }],
			})

			expect(view.vm.visible).toBe(true)
		})

		it('hides an unsubscribed folder without subscribed sub-folders', () => {
			const view = mountWithSubMailboxes({
				1: [{ databaseId: 2, isSubscribed: false }],
			})

			expect(view.vm.visible).toBe(false)
		})

		it('counts only unread messages of shown sub-folders', () => {
			const view = mountWithSubMailboxes({
				1: [
					{ databaseId: 2, isSubscribed: true, unread: 0, attributes: ['\\nonexistent', '\\noselect'] },
					{ databaseId: 4, isSubscribed: false, unread: 7, attributes: [] },
				],
				2: [
					{ databaseId: 3, isSubscribed: false, unread: 300, attributes: [] },
					{ databaseId: 5, isSubscribed: true, unread: 2, attributes: [] },
				],
			})

			expect(view.vm.subCounter).toBe(2)
		})
	})

	it.each([
		['allows renaming and deleting a folder', [], [], true],
		['disallows renaming and deleting a folder with sub-folders', [], [{ databaseId: 2 }], false],
		['disallows renaming and deleting a level without a mailbox of its own', ['\\nonexistent', '\\noselect'], [], false],
	])('%s', (_, attributes, subMailboxes, expected) => {
		store.getSubMailboxes = vi.fn().mockReturnValue(subMailboxes)

		const view = mountMailbox(attributes)

		expect(view.vm.canRenameOrDelete).toBe(expected)
	})

	it('resets the loading state when clearing the cache fails', async () => {
		clearCache.mockRejectedValue(new Error('Clearing failed'))
		const view = mountMailbox([])

		await expect(view.vm.clearCache()).rejects.toThrow('Clearing failed')

		expect(view.vm.clearingCache).toBe(false)
	})

	describe('changing the subscription', () => {
		it.each([
			['is offered for a mailbox', [], false, true],
			['is not offered for a level without a mailbox of its own', ['\\nonexistent', '\\noselect'], false, false],
			['is offered to unsubscribe from a level without a mailbox of its own', ['\\nonexistent', '\\noselect'], true, true],
		])('%s', (_, attributes, isSubscribed, expected) => {
			const view = mountMailbox(attributes, { mailbox: { isSubscribed } })

			expect(view.vm.canChangeSubscription).toBe(expected)
		})
	})

	describe('marking all messages as read', () => {
		it.each([
			['is offered when one inbox grants the seen right', 'lrs', true],
			['is not offered when no inbox grants the seen right', 'lr', false],
		])('%s', (_, myAcls, expected) => {
			setActivePinia(createTestingPinia({ stubActions: false }))
			store = useMainStore()
			store.getAccounts = [{ id: 1 }, { id: 2 }]
			store.getMailboxes = vi.fn((id) => [{ specialRole: 'inbox', myAcls: id === 1 ? 'lr' : myAcls }])

			const view = mountMailbox([], {
				account: { isUnified: true },
				mailbox: { isUnified: true, specialRole: 'inbox', specialUse: ['inbox'] },
			})

			expect(view.vm.canMarkAllAsRead).toBe(expected)
			expect(view.vm.hasMessageActions).toBe(false)
		})

		it.each([
			['the priority inbox', { isPriorityInbox: true, specialRole: 'inbox', specialUse: ['inbox'] }],
			['the follow-up reminders', { isUnified: true, specialRole: 'sent', specialUse: ['sent'] }],
		])('is not offered for %s', (_, mailbox) => {
			const view = mountMailbox([], { account: { isUnified: true }, mailbox })

			expect(view.vm.canMarkAllAsRead).toBe(false)
		})

		it.each([
			['is offered for a mailbox', {}, undefined, true],
			['is not offered without the seen right', { myAcls: 'lr' }, undefined, false],
			['is not offered for a non-selectable mailbox', {}, ['\\noselect'], false],
		])('%s', (_, mailbox, attributes, expected) => {
			const view = mountMailbox(attributes ?? [], { mailbox })

			expect(view.vm.canMarkAllAsRead).toBe(expected)
		})

		it('is not offered for the starred filter', () => {
			const view = shallowMount(NavigationMailbox, {
				global: {
					mixins: [Nextcloud],
					mocks: { $route: { params: {} } },
				},
				props: {
					account: { showSubscribedOnly: false },
					mailbox: { databaseId: 5, attributes: [], specialUse: [] },
					filter: 'starred',
				},
			})

			expect(view.vm.canMarkAllAsRead).toBe(false)
		})
	})
})
