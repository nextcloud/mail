/*!
 * SPDX-FileCopyrightText: 2022 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { flushPromises, shallowMount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { vi } from 'vitest'
import Message from '../../../components/Message.vue'
import ThreadEnvelope from '../../../components/ThreadEnvelope.vue'
import Nextcloud from '../../../mixins/Nextcloud.js'
import * as MessageService from '../../../service/MessageService.js'
import useMainStore from '../../../store/mainStore.js'

vi.mock('../../../service/MessageService.js')

const MAILBOX_ID = 1
const ARCHIVE_MAILBOX_ID = 2
const ACCOUNT_ID = 123

describe('ThreadEnvelope', () => {
	let store

	beforeEach(() => {
		setActivePinia(createPinia())
		store = useMainStore()
		store.accountsUnmapped[ACCOUNT_ID] = { archiveMailboxId: ARCHIVE_MAILBOX_ID }
	})

	const baseProps = () => ({
		envelope: {
			accountId: ACCOUNT_ID,
			mailboxId: MAILBOX_ID,
			from: [{ email: 'info@test.com' }],
			flags: { seen: false, flagged: false, $junk: false, answered: false, hasAttachments: false, draft: false },
			subject: '',
			dateInt: 1692200926180,
		},
		threadSubject: '',
		threadIndex: 0,
	})

	describe('settling', () => {
		const mountLoaded = async () => {
			store.mailboxes[MAILBOX_ID] = { myAcls: undefined }
			store.mailboxes[ARCHIVE_MAILBOX_ID] = { myAcls: undefined }
			vi.spyOn(store, 'getEnvelopeTags').mockReturnValue([])
			vi.spyOn(store, 'fetchMessage').mockResolvedValue({
				attachments: [],
				dkimValid: true,
				hasHtmlBody: true,
				itineraries: [],
				smime: {},
			})
			const view = shallowMount(ThreadEnvelope, {
				global: { mixins: [Nextcloud] },
				props: { ...baseProps(), envelope: { ...baseProps().envelope, to: [], cc: [] } },
			})
			vi.spyOn(view.vm, 'handleThreadScrolling').mockImplementation(() => {})
			await view.setProps({ expanded: true })
			await flushPromises()
			view.findComponent(Message).vm.$emit('load')
			return view
		}

		it('lasts from loading the message until its sender was checked', async () => {
			const view = await mountLoaded()
			expect(view.vm.settling).toBe(true)
			expect(view.vm.printable).toBe(false)

			view.findComponent(Message).vm.$emit('settled')

			expect(view.vm.settling).toBe(false)
			expect(view.vm.printable).toBe(true)
		})

		it('ends when the message is collapsed', async () => {
			const view = await mountLoaded()

			await view.setProps({ expanded: false })

			expect(view.vm.settling).toBe(false)
		})
	})

	afterEach(() => {
		vi.restoreAllMocks()
		vi.clearAllMocks()
		vi.unstubAllGlobals()
	})

	it.each([
		['one-to-one alias mail', [{ email: 'work@example.com' }], 'Reply'],
		['group mail', [{ email: 'work@example.com' }, { email: 'other@example.com' }], 'Reply all'],
	])('labels the reply action for %s', (_, to, label) => {
		vi.stubGlobal('t', vi.fn((_, message) => message))
		const store = useMainStore()
		store.addAccountMutation({
			id: 123,
			emailAddress: 'me@example.com',
			aliases: [{ id: 21, alias: 'work@example.com', name: 'Work' }],
		})
		const envelope = { databaseId: 42, accountId: 123, from: [{ email: 'sender@example.com' }], to, cc: [] }
		const context = { mainStore: store, account: store.getAccount(123), envelope, showFollowUpHeader: false }

		const hasMultipleRecipients = ThreadEnvelope.computed.hasMultipleRecipients.call(context)
		const replyLabel = ThreadEnvelope.computed.replyButtonLabel.call({ ...context, hasMultipleRecipients })

		expect(replyLabel).toBe(label)
	})

	it('retains a Cc-only follow-up through the reply action', async () => {
		const store = useMainStore()
		store.addAccountMutation({
			id: 123,
			emailAddress: 'me@example.com',
			aliases: [{ id: 21, alias: 'work@example.com', name: 'Work' }],
		})
		store.mailboxes[11] = { databaseId: 11, accountId: 123, specialRole: 'sent' }
		MessageService.fetchMessage.mockResolvedValue({ body: '', attachments: [] })
		const recipient = { email: 'recipient@example.com' }
		const envelope = {
			databaseId: 42,
			accountId: 123,
			mailboxId: 11,
			from: [{ email: 'work@example.com' }],
			to: [],
			cc: [recipient],
			subject: 'Test subject',
		}
		const context = { mainStore: store, account: store.getAccount(123), envelope, showFollowUpHeader: false }
		context.hasMultipleRecipients = ThreadEnvelope.computed.hasMultipleRecipients.call(context)
		const startComposer = vi.spyOn(store, 'startComposerSession')

		ThreadEnvelope.methods.onReply.call(context)
		await startComposer.mock.results[0].value

		expect(context.hasMultipleRecipients).toBe(false)
		expect(startComposer.mock.calls[0][0].reply.mode).toBe('reply')
		expect(store.composerMessage.data).toMatchObject({
			accountId: 123,
			aliasId: 21,
			to: [],
			cc: [recipient],
		})
	})

	it('allows toggling seen flag without ACLs', () => {
		store.mailboxes[MAILBOX_ID] = { myAcls: undefined }
		const view = shallowMount(ThreadEnvelope, {
			global: { mixins: [Nextcloud] },
			props: baseProps(),
		})

		expect(view.vm.hasSeenAcl).toBe(true)
	})

	it('disallows toggling seen flag without s ACL right', () => {
		store.mailboxes[MAILBOX_ID] = { myAcls: 'x' }
		const view = shallowMount(ThreadEnvelope, {
			global: { mixins: [Nextcloud] },
			props: baseProps(),
		})

		expect(view.vm.hasSeenAcl).toBe(false)
	})

	it('allows toggling seen flag with s ACL right', () => {
		store.mailboxes[MAILBOX_ID] = { myAcls: 's' }
		const view = shallowMount(ThreadEnvelope, {
			global: { mixins: [Nextcloud] },
			props: baseProps(),
		})

		expect(view.vm.hasSeenAcl).toBe(true)
	})

	it('allows toggling archive action without ACLs', () => {
		store.mailboxes[MAILBOX_ID] = { myAcls: undefined }
		store.mailboxes[ARCHIVE_MAILBOX_ID] = { myAcls: undefined }
		const view = shallowMount(ThreadEnvelope, {
			global: { mixins: [Nextcloud] },
			props: baseProps(),
		})

		expect(view.vm.hasArchiveAcl).toBe(true)
	})

	it('source mailbox has te and archive mailbox has i ACLs for archiving', () => {
		store.mailboxes[MAILBOX_ID] = { myAcls: 'te' }
		store.mailboxes[ARCHIVE_MAILBOX_ID] = { myAcls: 'i' }
		const view = shallowMount(ThreadEnvelope, {
			global: { mixins: [Nextcloud] },
			props: baseProps(),
		})

		expect(view.vm.hasArchiveAcl).toBe(true)
	})

	it('source mailbox has te and archive mailbox has no ACLs for archiving', () => {
		store.mailboxes[MAILBOX_ID] = { myAcls: 'te' }
		store.mailboxes[ARCHIVE_MAILBOX_ID] = { myAcls: undefined }
		const view = shallowMount(ThreadEnvelope, {
			global: { mixins: [Nextcloud] },
			props: baseProps(),
		})

		expect(view.vm.hasArchiveAcl).toBe(true)
	})

	it('source mailbox has no acls and archive mailbox has i ACL for archiving', () => {
		store.mailboxes[MAILBOX_ID] = { myAcls: undefined }
		store.mailboxes[ARCHIVE_MAILBOX_ID] = {}
		const view = shallowMount(ThreadEnvelope, {
			global: { mixins: [Nextcloud] },
			props: baseProps(),
		})

		expect(view.vm.hasArchiveAcl).toBe(true)
	})

	it('disallows toggling archive action without w ACL right', () => {
		store.mailboxes[MAILBOX_ID] = { myAcls: 'x' }
		const view = shallowMount(ThreadEnvelope, {
			global: { mixins: [Nextcloud] },
			props: baseProps(),
		})

		expect(view.vm.hasArchiveAcl).toBe(false)
	})

	it('allows toggling delete action without ACLs', () => {
		store.mailboxes[MAILBOX_ID] = { myAcls: undefined }
		const view = shallowMount(ThreadEnvelope, {
			global: { mixins: [Nextcloud] },
			props: baseProps(),
		})

		expect(view.vm.hasDeleteAcl).toBe(true)
	})

	it('disallows toggling delete action without x ACL right', () => {
		store.mailboxes[MAILBOX_ID] = { myAcls: 's' }
		const view = shallowMount(ThreadEnvelope, {
			global: { mixins: [Nextcloud] },
			props: baseProps(),
		})

		expect(view.vm.hasDeleteAcl).toBe(false)
	})

	it('allows toggling delete action with te ACL right', () => {
		store.mailboxes[MAILBOX_ID] = { myAcls: 'te' }
		const view = shallowMount(ThreadEnvelope, {
			global: { mixins: [Nextcloud] },
			props: baseProps(),
		})

		expect(view.vm.hasDeleteAcl).toBe(true)
	})

	it('allows toggling favorite, important and spam action with w ACL right', () => {
		store.mailboxes[MAILBOX_ID] = { myAcls: 'w' }
		const view = shallowMount(ThreadEnvelope, {
			global: { mixins: [Nextcloud] },
			props: baseProps(),
		})

		expect(view.vm.hasWriteAcl).toBe(true)
	})

	it('allows toggling favorite, important and spam action without w ACL right', () => {
		store.mailboxes[MAILBOX_ID] = { myAcls: 's' }
		store.mailboxes[ARCHIVE_MAILBOX_ID] = {}
		const view = shallowMount(ThreadEnvelope, {
			global: { mixins: [Nextcloud] },
			props: baseProps(),
		})

		expect(view.vm.hasWriteAcl).toBe(false)
	})

	it('allows toggling favorite, important and spam action without ACL right', () => {
		store.mailboxes[MAILBOX_ID] = { myAcls: undefined }
		store.mailboxes[ARCHIVE_MAILBOX_ID] = {}
		const view = shallowMount(ThreadEnvelope, {
			global: { mixins: [Nextcloud] },
			props: baseProps(),
		})

		expect(view.vm.hasWriteAcl).toBe(true)
	})

	it('passes the envelope to the junk toggle', () => {
		store.mailboxes[MAILBOX_ID] = { myAcls: undefined }
		store.toggleEnvelopeJunk = vi.fn()
		const props = baseProps()
		const view = shallowMount(ThreadEnvelope, {
			global: { mixins: [Nextcloud] },
			props,
		})

		view.vm.onToggleJunk()

		expect(store.toggleEnvelopeJunk).toHaveBeenCalledWith({ envelope: props.envelope })
	})

	it('treats an unflagged message in the junk mailbox as junk', () => {
		store.mailboxes[MAILBOX_ID] = { myAcls: undefined, specialRole: 'junk' }
		const props = baseProps()
		props.envelope.mailboxId = MAILBOX_ID
		const view = shallowMount(ThreadEnvelope, {
			global: { mixins: [Nextcloud] },
			props,
		})

		expect(view.vm.isJunk).toBe(true)
	})

	it('does not treat an unflagged message in the inbox as junk', () => {
		store.mailboxes[MAILBOX_ID] = { myAcls: undefined, specialRole: 'inbox' }
		const props = baseProps()
		props.envelope.mailboxId = MAILBOX_ID
		const view = shallowMount(ThreadEnvelope, {
			global: { mixins: [Nextcloud] },
			props,
		})

		expect(view.vm.isJunk).toBe(false)
	})

	it('keeps the delete button in the header while more actions are open', async () => {
		store.accountsUnmapped[ACCOUNT_ID] = { archiveMailboxId: null }
		store.mailboxes[MAILBOX_ID] = { myAcls: undefined }
		vi.spyOn(Element.prototype, 'clientWidth', 'get').mockReturnValue(1000)
		vi.spyOn(store, 'getEnvelopeTags').mockReturnValue([])
		vi.spyOn(store, 'fetchMessage').mockResolvedValue({ attachments: [], itineraries: [], smime: {} })
		vi.spyOn(ThreadEnvelope.methods, 'handleThreadScrolling').mockImplementation(() => {})
		const view = shallowMount(ThreadEnvelope, {
			global: {
				mixins: [Nextcloud],
				stubs: {
					MenuEnvelope: { template: '<div><slot /></div>' },
					NcActionButton: { template: '<button><slot /></button>' },
				},
			},
			props: { ...baseProps(), expanded: true, envelope: { ...baseProps().envelope, to: [], cc: [] } },
		})

		await view.setData({ recomputeMenuSize: 1, moreActionsOpen: true })

		expect(view.text()).toContain('Delete message')
	})
})
