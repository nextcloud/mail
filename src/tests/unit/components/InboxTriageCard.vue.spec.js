/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { enableAutoUnmount, flushPromises, mount, RouterLinkStub } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import InboxTriageCard from '../../../components/InboxTriageCard.vue'
import Nextcloud from '../../../mixins/Nextcloud.js'
import { draftInboxTriageReply, fetchInboxTriage, moveInboxTriageMessage } from '../../../service/InboxTriageService.js'
import useMainStore from '../../../store/mainStore.js'

vi.mock('@nextcloud/initial-state', () => ({ loadState: vi.fn(() => true) }))
vi.mock('@nextcloud/auth', () => ({ getCurrentUser: () => ({ displayName: 'Alice Martin' }) }))
vi.mock('@nextcloud/dialogs', async (importOriginal) => ({ ...await importOriginal(), showError: vi.fn() }))
vi.mock('../../../service/InboxTriageService.js', () => ({ draftInboxTriageReply: vi.fn(), fetchInboxTriage: vi.fn(), moveInboxTriageMessage: vi.fn() }))

function message(databaseId, triageCategory, label) {
	return {
		databaseId,
		triageCategory,
		subject: `Subject ${databaseId}`,
		from: [{ label, email: `${label.toLowerCase()}@example.com` }],
	}
}

describe('InboxTriageCard', () => {
	enableAutoUnmount(afterEach)

	let pinia
	let store

	beforeEach(() => {
		pinia = createPinia()
		setActivePinia(pinia)
		store = useMainStore()
		store.accountList = [1]
		store.accountsUnmapped[1] = { accountId: 1, triageEnabled: true }
		fetchInboxTriage.mockReset()
		moveInboxTriageMessage.mockReset()
		draftInboxTriageReply.mockReset()
		window.localStorage.clear()
	})

	const mountCard = async () => {
		const view = mount(InboxTriageCard, {
			global: {
				mixins: [Nextcloud],
				plugins: [pinia],
				stubs: { RouterLink: RouterLinkStub, NcActions: true, NcActionButton: true, NcActionCaption: true },
				mocks: { $route: { params: { mailboxId: 'priority' } } },
			},
		})
		await flushPromises()
		return view
	}

	it('groups the unread messages by category', async () => {
		fetchInboxTriage.mockResolvedValue({
			pending: false,
			messages: [
				message(1, 'reply', 'Tom'),
				message(2, 'newsletter', 'Digest'),
				message(3, 'reply', 'Priya'),
			],
		})

		const view = await mountCard()

		const groups = view.findAll('.inbox-triage__group')
		expect(groups).toHaveLength(2)
		expect(groups[0].text()).toContain('Needs a reply')
		expect(groups[0].find('.inbox-triage__count').text()).toBe('2')
		expect(groups[1].text()).toContain('Newsletters')
		expect(view.findAllComponents(RouterLinkStub)[0].props('to')).toEqual({
			name: 'message',
			params: { mailboxId: 'priority', threadId: 1 },
		})
	})

	it('leaves out messages that were read in the meantime', async () => {
		store.envelopes[1] = { databaseId: 1, flags: { seen: true } }
		fetchInboxTriage.mockResolvedValue({
			pending: false,
			messages: [message(1, 'reply', 'Tom'), message(2, 'fyi', 'Facilities')],
		})

		const view = await mountCard()

		expect(view.text()).not.toContain('Tom')
		expect(view.text()).toContain('Facilities')
	})

	it('does not load anything without an account that has inbox triage enabled', async () => {
		store.accountsUnmapped[1].triageEnabled = false

		const view = await mountCard()

		expect(fetchInboxTriage).not.toHaveBeenCalled()
		expect(view.find('.inbox-triage').exists()).toBe(false)
	})

	it('keeps polling while messages are being sorted', async () => {
		vi.useFakeTimers()
		fetchInboxTriage
			.mockResolvedValueOnce({ pending: true, messages: [] })
			.mockResolvedValueOnce({ pending: false, messages: [message(1, 'reply', 'Tom')] })

		const view = await mountCard()
		expect(view.text()).toContain('Sorting your unread messages')

		await vi.advanceTimersByTimeAsync(10 * 1000)
		await flushPromises()

		expect(fetchInboxTriage).toHaveBeenCalledTimes(2)
		expect(view.text()).toContain('Tom')
		vi.useRealTimers()
	})

	it('hides the card for the rest of the day', async () => {
		fetchInboxTriage.mockResolvedValue({ pending: false, messages: [message(1, 'reply', 'Tom')] })
		const view = await mountCard()

		await view.find('button[aria-label="Hide inbox overview for today"]').trigger('click')

		expect(view.find('.inbox-triage').exists()).toBe(false)
		const remounted = await mountCard()
		expect(remounted.find('.inbox-triage').exists()).toBe(false)
	})

	it('moves a message to another group', async () => {
		fetchInboxTriage.mockResolvedValue({ pending: false, messages: [message(1, 'newsletter', 'Taskflow')] })
		moveInboxTriageMessage.mockResolvedValue()
		const view = await mountCard()

		await view.vm.move(view.vm.messages[0], 'fyi')

		expect(moveInboxTriageMessage).toHaveBeenCalledWith(1, 'fyi')
		const groups = view.findAll('.inbox-triage__group')
		expect(groups).toHaveLength(1)
		expect(groups[0].text()).toContain('FYI')
	})

	it('keeps the group when moving fails', async () => {
		fetchInboxTriage.mockResolvedValue({ pending: false, messages: [message(1, 'newsletter', 'Taskflow')] })
		moveInboxTriageMessage.mockRejectedValue(new Error('offline'))
		const view = await mountCard()

		await view.vm.move(view.vm.messages[0], 'fyi')

		expect(view.vm.messages[0].triageCategory).toBe('newsletter')
	})

	it('drafts a reply and opens it for review', async () => {
		const draft = { id: 7, subject: 'Re: Subject 1', isAiGenerated: true }
		fetchInboxTriage.mockResolvedValue({ pending: false, messages: [message(1, 'reply', 'Tom'), message(2, 'fyi', 'Facilities')] })
		draftInboxTriageReply.mockResolvedValue(draft)
		store.startComposerSession = vi.fn()
		const view = await mountCard()
		const draftButton = () => view.find('.inbox-triage__draft')
		expect(view.findAll('.inbox-triage__draft')).toHaveLength(1)

		await draftButton().trigger('click')
		await flushPromises()

		expect(draftInboxTriageReply).toHaveBeenCalledWith(1)
		expect(draftButton().text()).toBe('Draft ready – Review')

		await draftButton().trigger('click')

		expect(draftInboxTriageReply).toHaveBeenCalledTimes(1)
		expect(store.startComposerSession).toHaveBeenCalledWith({ data: draft })
		expect(view.find('.inbox-triage__draft').exists()).toBe(false)
	})
})
