/*!
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { createTestingPinia } from '@pinia/testing'
import { shallowMount } from '@vue/test-utils'
import { setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import MailboxThread from '../../../components/MailboxThread.vue'
import SectionTitle from '../../../components/SectionTitle.vue'
import Nextcloud from '../../../mixins/Nextcloud.js'
import useMainStore from '../../../store/mainStore.js'

describe('MailboxThread', () => {
	let store

	beforeEach(() => {
		setActivePinia(createTestingPinia())
		store = useMainStore()
		store.getPreference = vi.fn().mockImplementation((key, fallback) => (key === 'sort-favorites' ? 'true' : fallback))
		store.getMailbox = vi.fn().mockReturnValue({ databaseId: 'unified' })
		store.getEnvelopes = vi.fn().mockReturnValue([])
	})

	it('passes inline help to the priority inbox section titles', () => {
		const view = shallowMount(MailboxThread, {
			global: {
				mixins: [Nextcloud],
				mocks: {
					$route: { name: 'mailbox', params: {}, query: {} },
					$router: { replace: vi.fn() },
				},
				stubs: {
					NcAppContent: { template: '<div><slot name="list" /></div>' },
				},
				directives: {
					infiniteScroll: {},
					shortkey: {},
				},
			},
			props: {
				account: { accountId: 1 },
				mailbox: { databaseId: 'priority', isPriorityInbox: true },
			},
		})

		const titles = view.findAllComponents(SectionTitle).map((title) => ({
			name: title.props('name'),
			inlineHelpLabel: title.props('inlineHelpLabel'),
			hasInlineHelp: Boolean(title.props('inlineHelp')),
		}))

		expect(titles).toMatchObject([
			{ name: 'Favorites', inlineHelpLabel: 'Favorites info', hasInlineHelp: true },
			{ name: 'Follow up', inlineHelpLabel: 'Follow up info', hasInlineHelp: true },
			{ name: 'Important', inlineHelpLabel: 'Important info', hasInlineHelp: true },
			{ name: 'Other', hasInlineHelp: false },
		])
	})

	it('moves focus to the closed message in the list', async () => {
		const item = document.createElement('li')
		item.dataset.envelopeId = '123'
		const anchor = document.createElement('a')
		anchor.href = '#'
		anchor.className = 'list-item__anchor'
		item.appendChild(anchor)
		document.body.appendChild(item)

		const view = shallowMount(MailboxThread, {
			global: {
				mixins: [Nextcloud],
				mocks: {
					$route: { name: 'message', params: { mailboxId: 'inbox', threadId: '123' }, query: {} },
					$router: { replace: vi.fn().mockResolvedValue() },
				},
				stubs: {
					NcAppContent: { template: '<div><slot name="list" /></div>' },
				},
				directives: {
					infiniteScroll: {},
					shortkey: {},
				},
			},
			props: {
				account: { accountId: 1 },
				mailbox: { databaseId: 'inbox' },
			},
		})

		await view.vm.hideMessage()

		expect(document.activeElement).toBe(anchor)

		item.remove()
		view.unmount()
	})
})
