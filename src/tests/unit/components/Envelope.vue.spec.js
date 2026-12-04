/**
 * SPDX-FileCopyrightText: 2022 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { showError, showSuccess } from '@nextcloud/dialogs'
import { createLocalVue, shallowMount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import Envelope from '../../../components/Envelope.vue'
import Nextcloud from '../../../mixins/Nextcloud.js'
import useMainStore from '../../../store/mainStore.js'

vi.mock('@nextcloud/dialogs', async (importOriginal) => ({
	...(await importOriginal()),
	showError: vi.fn(),
	showSuccess: vi.fn(),
	showWarning: vi.fn(),
}))

const localVue = createLocalVue()
const $route = {
	params: {
		id: 1,
	},
}

const pinia = createPinia()

localVue.mixin(Nextcloud)

describe('Envelope', () => {
	let store

	beforeEach(() => {
		setActivePinia(createPinia())

		store = useMainStore()

		store.accountsUnmapped[123] = { sentMailboxId: '1' }
	})
	describe('unread state of a thread row', () => {
		beforeEach(() => {
			vi.clearAllMocks()
		})

		const mountRow = (data, layout = 'threaded') => {
			store.preferences['layout-message-view'] = layout
			return shallowMount(Envelope, {
				mocks: {
					$route,
				},
				propsData: {
					data: {
						accountId: 123,
						databaseId: 3,
						threadRootId: 'root',
						from: [{ email: 'info@test.com' }],
						flags: { seen: true, flagged: false, $junk: false, answered: false, hasAttachments: false, draft: false },
						...data,
					},
					mailbox: { specialRole: '', databaseId: '3', myAcls: undefined },
				},
				store,
				localVue,
			})
		}

		it('is unread when the shown message is unread', () => {
			const view = mountRow({ flags: { seen: false } })

			expect(view.vm.isUnread).toBe(true)
		})

		it('is read when the server reports a read thread', () => {
			const view = mountRow({ threadHasUnread: false })

			expect(view.vm.isUnread).toBe(false)
		})

		it('is unread when the server reports an unread thread', () => {
			const view = mountRow({ threadHasUnread: true })

			expect(view.vm.isUnread).toBe(true)
		})

		it('ignores the thread state in the singleton layout', () => {
			const view = mountRow({ threadHasUnread: true }, 'singleton')

			expect(view.vm.isUnread).toBe(false)
		})

		it.each([
			['a read message in an unread thread', { threadHasUnread: true }, 'This thread has unread messages'],
			['an unread message', { flags: { seen: false }, threadHasUnread: true }, 'This message is unread'],
		])('labels the dot of %s', (name, data, label) => {
			store.preferences['layout-message-view'] = 'threaded'
			const view = shallowMount(Envelope, {
				mocks: { $route },
				stubs: { EnvelopeSkeleton: { template: '<div><slot name="indicator" /></div>' } },
				propsData: {
					data: {
						accountId: 123,
						databaseId: 3,
						threadRootId: 'root',
						from: [{ email: 'info@test.com' }],
						flags: { seen: true },
						...data,
					},
					account: { sentMailboxId: '1' },
					mailbox: { specialRole: '', databaseId: '3', myAcls: undefined },
				},
				store,
				localVue,
			})

			expect(view.html()).toContain(`aria-label="${label}"`)
		})

		const mountForActions = (data) => {
			store.preferences['layout-message-view'] = 'threaded'
			store.accountsUnmapped[123] = { id: 123, sentMailboxId: '1', archiveMailboxId: '4', mailboxes: [] }
			store.mailboxes[4] = { databaseId: 4, accountId: 123, myAcls: undefined }
			store.mailboxes[3] = { databaseId: 3, accountId: 123, specialRole: '', myAcls: undefined }
			return shallowMount(Envelope, {
				mocks: { $route },
				stubs: {
					EnvelopeSkeleton: { template: '<div><slot name="actions" /></div>' },
					EnvelopePrimaryActions: { template: '<div><slot /></div>' },
					NcActionButton: { template: '<button><slot /></button>' },
				},
				propsData: {
					data: {
						accountId: 123,
						databaseId: 3,
						mailboxId: 3,
						threadRootId: 'root',
						from: [{ email: 'info@test.com' }],
						to: [],
						cc: [],
						bcc: [],
						flags: { seen: true },
						...data,
					},
					account: { sentMailboxId: '1' },
					mailbox: { specialRole: '', databaseId: '3', myAcls: undefined },
				},
				store,
				localVue,
			})
		}

		it.each([
			['a thread with an unread message offers to mark it read', { threadHasUnread: true }, 'Read'],
			['a read thread offers to mark it unread', { threadHasUnread: false }, 'Unread'],
		])('%s', (name, data, label) => {
			const view = mountForActions(data)

			expect(view.findAll('button').wrappers.map((button) => button.text())).toContain(label)
		})

		it.each([
			['is not marked as seen when the thread has an unread message', { threadHasUnread: true }, false],
			['is marked as seen when the whole thread is read', { threadHasUnread: false }, true],
		])('the row %s', (name, data, seen) => {
			const view = mountRow(data)

			expect(view.classes('seen')).toBe(seen)
		})

		it('delegates marking to the store, which decides from the current state', async () => {
			const row = { accountId: 123, databaseId: 3, threadRootId: 'root', flags: { seen: true }, threadHasUnread: true }
			store.setThreadSeen = vi.fn()
			const view = mountRow(row)

			await view.vm.onToggleSeen()

			expect(store.setThreadSeen).toHaveBeenCalledWith({ envelope: view.vm.data })
		})

		const quickAction = (...names) => ({ actionSteps: names.map((name) => ({ name })) })

		it('passes an explicit target state for the quick actions', async () => {
			const row = { accountId: 123, databaseId: 3, threadRootId: 'root', flags: { seen: true }, threadHasUnread: true }
			store.setThreadSeen = vi.fn()
			const view = mountRow(row)

			await view.vm.executeQuickAction(quickAction('markAsRead', 'markAsUnread'))

			expect(store.setThreadSeen).toHaveBeenNthCalledWith(1, { envelope: view.vm.data, seen: true })
			expect(store.setThreadSeen).toHaveBeenNthCalledWith(2, { envelope: view.vm.data, seen: false })
			expect(showSuccess).toHaveBeenCalled()
		})

		it('reports a failed quick action step instead of success', async () => {
			const row = { accountId: 123, databaseId: 3, threadRootId: 'root', flags: { seen: true }, threadHasUnread: true }
			store.setThreadSeen = vi.fn().mockRejectedValue(new Error('offline'))
			const view = mountRow(row)

			await view.vm.executeQuickAction(quickAction('markAsRead', 'markAsUnread'))

			expect(store.setThreadSeen).toHaveBeenCalledTimes(1)
			expect(showError).toHaveBeenCalled()
			expect(showSuccess).not.toHaveBeenCalled()
		})
	})

	it('allows toggling seen flag without ACLs', () => {
		const view = shallowMount(Envelope, {
			mocks: {
				$route,
			},
			propsData: {
				data: {
					accountId: 123,
					from: [{ email: 'info@test.com' }],
					flags: { seen: false, flagged: false, $junk: false, answered: false, hasAttachments: false, draft: false },
				},
				account: { sentMailboxId: '1' },
				mailbox: {
					myAcls: undefined,
					databaseId: '3',
					specialRole: '',
				},
			},
			store,
			localVue,
		})

		expect(view.vm.hasSeenAcl).toBe(true)
	})

	it('disallows toggling seen flag without s ACL right', () => {
		const view = shallowMount(Envelope, {
			mocks: {
				$route,
			},
			propsData: {
				mailbox: {
					specialRole: '',
					databaseId: '3',
					myAcls: 'x',
				},
				data: {
					accountId: 123,
					from: [{ email: 'info@test.com' }],
					flags: { seen: false, flagged: false, $junk: false, answered: false, hasAttachments: false, draft: false },
				},
			},
			store,
			pinia,
			localVue,
		})

		expect(view.vm.hasSeenAcl).toBe(false)
	})

	it('allows toggling seen flag with s ACL right', () => {
		const view = shallowMount(Envelope, {
			mocks: {
				$route,
			},
			propsData: {
				mailbox: {
					specialRole: '',
					databaseId: '3',
					myAcls: 's',
				},
				data: {
					accountId: 123,
					from: [{ email: 'info@test.com' }],
					flags: { seen: false, flagged: false, $junk: false, answered: false, hasAttachments: false, draft: false },
				},
			},
			store,
			localVue,
		})

		expect(view.vm.hasSeenAcl).toBe(true)
	})
	it('allows toggling archive action without ACLs', () => {
		const view = shallowMount(Envelope, {
			mocks: {
				$route,
			},
			propsData: {
				mailbox: {
					specialRole: '',
					databaseId: '3',
					myAcls: undefined,
				},
				data: {
					accountId: 123,
					from: [{ email: 'info@test.com' }],
					flags: { seen: false, flagged: false, $junk: false, answered: false, hasAttachments: false, draft: false },
				},
			},
			computed: {
				archiveMailbox() {
					return { myAcls: undefined }
				},
			},
			store,
			localVue,
		})

		expect(view.vm.hasArchiveAcl).toBe(true)
	})

	it('source mailbox has te and archive mailbox has i ACLs for archiving', () => {
		const view = shallowMount(Envelope, {
			mocks: {
				$route,
			},
			propsData: {
				mailbox: {
					specialRole: '',
					databaseId: '3',
					myAcls: 'te',
				},
				data: {
					accountId: 123,
					from: [{ email: 'info@test.com' }],
					flags: { seen: false, flagged: false, $junk: false, answered: false, hasAttachments: false, draft: false },
				},
			},
			computed: {
				archiveMailbox() {
					return { myAcls: 'i' }
				},
			},
			store,
			localVue,
		})

		expect(view.vm.hasArchiveAcl).toBe(true)
	})

	it('source mailbox has te and archive mailbox has no ACLs for archiving', () => {
		const view = shallowMount(Envelope, {
			mocks: {
				$route,
			},
			propsData: {
				mailbox: {
					specialRole: '',
					databaseId: '3',
					myAcls: 'te',
				},
				data: {
					accountId: 123,
					from: [{ email: 'info@test.com' }],
					flags: { seen: false, flagged: false, $junk: false, answered: false, hasAttachments: false, draft: false },
				},
			},
			computed: {
				archiveMailbox() {
					return { myAcls: undefined }
				},
			},
			store,
			localVue,
		})

		expect(view.vm.hasArchiveAcl).toBe(true)
	})

	it('source mailbox has no acls and archive mailbox has i ACL for archiving', () => {
		const view = shallowMount(Envelope, {
			mocks: {
				$route,
			},
			propsData: {
				mailbox: {
					specialRole: '',
					databaseId: '3',
					myAcls: undefined,
				},
				data: {
					accountId: 123,
					from: [{ email: 'info@test.com' }],
					flags: { seen: false, flagged: false, $junk: false, answered: false, hasAttachments: false, draft: false },
				},
			},
			computed: {
				archiveMailbox() {
					return { myAcls: 'i' }
				},
			},
			store,
			localVue,
		})

		expect(view.vm.hasArchiveAcl).toBe(true)
	})

	it('disallows toggling archive action without i ACL right', () => {
		const view = shallowMount(Envelope, {
			mocks: {
				$route,
			},
			propsData: {
				mailbox: {
					specialRole: '',
					databaseId: '3',
					myAcls: 'x',
				},
				data: {
					accountId: 123,
					from: [{ email: 'info@test.com' }],
					flags: { seen: false, flagged: false, $junk: false, answered: false, hasAttachments: false, draft: false },
				},
			},
			store,
			localVue,
		})

		expect(view.vm.hasArchiveAcl).toBe(false)
	})

	it('allows toggling delete action without ACLs', () => {
		const view = shallowMount(Envelope, {
			mocks: {
				$route,
			},
			propsData: {
				mailbox: {
					specialRole: '',
					databaseId: '3',
					myAcls: undefined,
				},
				data: {
					accountId: 123,
					from: [{ email: 'info@test.com' }],
					flags: { seen: false, flagged: false, $junk: false, answered: false, hasAttachments: false, draft: false },

				},
			},
			store,
			localVue,
		})

		expect(view.vm.hasDeleteAcl).toBe(true)
	})
	it('disallows toggling delete action without x ACL right', () => {
		const view = shallowMount(Envelope, {
			mocks: {
				$route,
			},
			propsData: {
				mailbox: {
					specialRole: '',
					databaseId: '3',
					myAcls: 's',
				},
				data: {
					accountId: 123,
					from: [{ email: 'info@test.com' }],
					flags: { seen: false, flagged: false, $junk: false, answered: false, hasAttachments: false, draft: false },

				},
			},
			store,
			localVue,
		})

		expect(view.vm.hasDeleteAcl).toBe(false)
	})
	it('allows toggling delete action with te ACL right', () => {
		const view = shallowMount(Envelope, {
			mocks: {
				$route,
			},
			propsData: {
				mailbox: {
					specialRole: '',
					databaseId: '3',
					sentMailboxId: '1',
				},
				data: {
					accountId: 123,
					from: [{ email: 'info@test.com' }],
					flags: { seen: false, flagged: false, $junk: false, answered: false, hasAttachments: false, draft: false },
				},
			},
			store,
			localVue,
		})

		expect(view.vm.hasDeleteAcl).toBe(true)
	})
	it('allows toggling favorite, important and spam action with w ACL right', () => {
		const view = shallowMount(Envelope, {
			mocks: {
				$route,
			},
			propsData: {
				mailbox: {
					specialRole: '',
					databaseId: '3',
					myAcls: 'w',
				},
				data: {
					accountId: 123,
					from: [{ email: 'info@test.com' }],
					flags: { seen: false, flagged: false, $junk: false, answered: false, hasAttachments: false, draft: false },
				},
			},
			store,
			localVue,
		})

		expect(view.vm.hasWriteAcl).toBe(true)
	})
	it('allows toggling favorite, important and spam action without w ACL right', () => {
		const view = shallowMount(Envelope, {
			mocks: {
				$route,
			},
			propsData: {
				mailbox: {
					specialRole: '',
					databaseId: '3',
					myAcls: 's',
				},
				data: {
					accountId: 123,
					from: [{ email: 'info@test.com' }],
					flags: { seen: false, flagged: false, $junk: false, answered: false, hasAttachments: false, draft: false },
				},
			},
			store,
			localVue,
		})

		expect(view.vm.hasWriteAcl).toBe(false)
	})
	it('allows toggling favorite, important and spam action without ACL right', () => {
		const view = shallowMount(Envelope, {
			mocks: {
				$route,
			},
			propsData: {
				mailbox: {
					specialRole: '',
					databaseId: '3',
					myAcls: undefined,
				},
				data: {
					accountId: 123,
					from: [{ email: 'info@test.com' }],
					flags: { seen: false, flagged: false, $junk: false, answered: false, hasAttachments: false, draft: false },
				},
			},
			store,
			localVue,
		})

		expect(view.vm.hasWriteAcl).toBe(true)
	})
})

describe('Envelope junk state', () => {
	let store

	beforeEach(() => {
		setActivePinia(createPinia())

		store = useMainStore()

		store.accountsUnmapped[123] = { id: 123, sentMailboxId: '1', archiveMailboxId: 99, junkMailboxId: 10, mailboxes: [] }
		store.mailboxes[3] = { databaseId: 3, specialRole: 'inbox', myAcls: undefined }
		store.mailboxes[5] = { databaseId: 5, specialRole: 'junk', myAcls: undefined }
		store.toggleEnvelopeJunk = vi.fn()
		store.moveEnvelopeToJunk = vi.fn().mockResolvedValue(true)
	})

	const mountInMailbox = (mailboxId, flags = {}) => {
		return shallowMount(Envelope, {
			mocks: {
				$route,
			},
			propsData: {
				mailbox: {
					myAcls: undefined,
					databaseId: mailboxId,
				},
				data: {
					databaseId: 1,
					accountId: 123,
					mailboxId,
					threadRootId: 'thread',
					dateInt: 1,
					from: [{ email: 'info@test.com' }],
					flags: { seen: true, flagged: false, $junk: false, answered: false, hasAttachments: false, draft: false, ...flags },
				},
			},
			store,
			localVue,
		})
	}

	it('treats an unflagged message in the junk mailbox as junk', () => {
		const view = mountInMailbox(5)

		expect(view.vm.isJunk).toBe(true)
	})

	it('does not treat an unflagged message in the inbox as junk', () => {
		const view = mountInMailbox(3)

		expect(view.vm.isJunk).toBe(false)
	})

	it('treats a flagged message outside the junk mailbox as junk', () => {
		const view = mountInMailbox(3, { $junk: true })

		expect(view.vm.isJunk).toBe(true)
	})

	it('does not treat a message with $notjunk in the junk mailbox as junk', () => {
		const view = mountInMailbox(5, { $notjunk: true })

		expect(view.vm.isJunk).toBe(false)
	})

	it('does not toggle an unflagged junk-folder message from the quick action', async () => {
		const view = mountInMailbox(5)

		await view.vm.executeQuickAction({ actionSteps: [{ name: 'markAsSpam' }] })

		expect(store.toggleEnvelopeJunk).not.toHaveBeenCalled()
	})

	it('marks only the non-junk siblings of a thread as spam from the quick action', async () => {
		const root = {
			databaseId: 1,
			accountId: 123,
			mailboxId: 5,
			threadRootId: 'thread',
			dateInt: 1,
			from: [{ email: 'info@test.com' }],
			flags: { seen: true, flagged: false, $junk: false, answered: false, hasAttachments: false, draft: false },
		}
		const sibling = { ...root, databaseId: 2, mailboxId: 3 }
		store.getEnvelopesByThreadRootId = vi.fn().mockReturnValue([root, sibling])
		const view = shallowMount(Envelope, {
			mocks: {
				$route,
			},
			propsData: {
				mailbox: {
					myAcls: undefined,
					databaseId: 5,
				},
				data: root,
			},
			store,
			localVue,
		})

		await view.vm.executeQuickAction({ actionSteps: [{ name: 'markAsSpam' }] })

		await vi.waitFor(() => expect(store.toggleEnvelopeJunk).toHaveBeenCalledWith({ envelope: sibling, removeEnvelope: true }))
		expect(store.toggleEnvelopeJunk).toHaveBeenCalledTimes(1)
	})

	it('selects a range on shift click of the compact checkbox', async () => {
		store.preferences['compact-mode'] = 'true'

		const view = shallowMount(Envelope, {
			mocks: {
				$route,
			},
			stubs: {
				EnvelopeSkeleton: {
					template: '<div><slot name="icon" /></div>',
				},
				NcCheckboxRadioSwitch: true,
			},
			propsData: {
				mailbox: {
					specialRole: '',
					databaseId: '3',
					myAcls: undefined,
				},
				data: {
					accountId: 123,
					from: [{ email: 'info@test.com' }],
					flags: { seen: false, flagged: false, $junk: false, answered: false, hasAttachments: false, draft: false },
				},
			},
		})

		await view.find('.compact-checkbox-wrapper').trigger('click', { shiftKey: true })

		expect(view.emitted('select-multiple')).toHaveLength(1)
		expect(view.emitted('update:selected')).toBeUndefined()
	})
})
