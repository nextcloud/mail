/**
 * SPDX-FileCopyrightText: 2022 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { createTestingPinia } from '@pinia/testing'
import { shallowMount } from '@vue/test-utils'
import { setActivePinia } from 'pinia'
import NavigationMailbox from '../../../components/NavigationMailbox.vue'
import Nextcloud from '../../../mixins/Nextcloud.js'
import useMainStore from '../../../store/mainStore.js'

describe('NavigationMailbox', () => {
	const subMailboxes = []
	let store

	beforeEach(() => {
		setActivePinia(createTestingPinia())
		store = useMainStore()

		store.getSubMailboxes = vi.fn().mockReturnValue([])
	})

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
		store.getSubMailboxes = vi.fn().mockReturnValue(subMailboxes)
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

		expect(view.vm.showUnreadCounter).toBe(true)
		expect(view.vm.subCounter).toBe(7)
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

	describe('dragging an envelope', () => {
		const ACCOUNT_ID = 3

		/**
		 * @param {boolean} collapsed whether the account was collapsed before the drag
		 * @return {object} the mounted wrapper
		 */
		function mountMailbox(collapsed) {
			return shallowMount(NavigationMailbox, {
				global: {
					mixins: [Nextcloud],
				},
				props: {
					account: { id: ACCOUNT_ID, collapsed },
					mailbox: { accountId: ACCOUNT_ID, unread: 0 },
				},
			})
		}

		it('collapses the account again when it was collapsed before the drag', () => {
			const view = mountMailbox(true)

			view.vm.onDragStart({ accountId: ACCOUNT_ID })
			view.vm.onDragEnd({ accountId: ACCOUNT_ID })

			expect(store.expandAccountMutation).toHaveBeenCalledWith(ACCOUNT_ID)
			expect(store.collapseAccountMutation).toHaveBeenCalledWith(ACCOUNT_ID)
		})

		it('keeps the account expanded when it was expanded before the drag', () => {
			const view = mountMailbox(false)

			view.vm.onDragStart({ accountId: ACCOUNT_ID })
			view.vm.onDragEnd({ accountId: ACCOUNT_ID })

			expect(store.collapseAccountMutation).not.toHaveBeenCalled()
		})

		it('ignores drags from other accounts', () => {
			const view = mountMailbox(true)

			view.vm.onDragStart({ accountId: ACCOUNT_ID + 1 })
			view.vm.onDragEnd({ accountId: ACCOUNT_ID + 1 })

			expect(store.expandAccountMutation).not.toHaveBeenCalled()
			expect(store.collapseAccountMutation).not.toHaveBeenCalled()
		})
	})
})
