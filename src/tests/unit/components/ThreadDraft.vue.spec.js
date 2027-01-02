/*!
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { shallowMount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import ThreadDraft from '../../../components/ThreadDraft.vue'
import Nextcloud from '../../../mixins/Nextcloud.js'
import useMainStore from '../../../store/mainStore.js'

describe('ThreadDraft', () => {
	const envelope = {
		databaseId: 42,
		accountId: 1,
		mailboxId: 5,
		subject: 'Re: Hello',
		previewText: '  Thanks, I will check it  ',
		to: [{ label: 'Jane Doe', email: 'jane@example.com' }, { email: 'john@example.com' }],
	}

	let store

	beforeEach(() => {
		setActivePinia(createPinia())
		store = useMainStore()
		store.startComposerSession = vi.fn().mockResolvedValue()
	})

	const mountComponent = (props = {}) => shallowMount(ThreadDraft, {
		global: {
			mixins: [Nextcloud],
		},
		props: {
			envelope,
			...props,
		},
	})

	it('lists the recipients and the beginning of the draft', () => {
		const view = mountComponent()

		expect(view.vm.recipients).toBe('Jane Doe, john@example.com')
		expect(view.vm.preview).toBe('Thanks, I will check it')
	})

	it('copes with a draft without recipients or preview', () => {
		const view = mountComponent({ envelope: { databaseId: 43 } })

		expect(view.vm.recipients).toBe('')
		expect(view.vm.preview).toBe('')
	})

	it('opens the draft in the composer', async () => {
		const view = mountComponent()

		await view.findComponent({ name: 'NcButton' }).vm.$emit('click')

		expect(store.startComposerSession).toHaveBeenCalledWith({
			data: {
				...envelope,
				draftId: 42,
			},
			templateMessageId: 42,
		})
	})
})
