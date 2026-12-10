/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { enableAutoUnmount, flushPromises, mount, RouterLinkStub } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import InboxTriageCard from '../../../components/InboxTriageCard.vue'
import Nextcloud from '../../../mixins/Nextcloud.js'
import { fetchInboxTriage } from '../../../service/InboxTriageService.js'
import useMainStore from '../../../store/mainStore.js'

vi.mock('@nextcloud/initial-state', () => ({ loadState: vi.fn(() => true) }))
vi.mock('@nextcloud/auth', () => ({ getCurrentUser: () => ({ displayName: 'Alice Martin' }) }))
vi.mock('../../../service/InboxTriageService.js', () => ({ fetchInboxTriage: vi.fn() }))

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
		window.localStorage.clear()
	})

	const mountCard = async () => {
		const view = mount(InboxTriageCard, {
			global: {
				mixins: [Nextcloud],
				plugins: [pinia],
				stubs: { RouterLink: RouterLinkStub },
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
})
