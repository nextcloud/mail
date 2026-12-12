/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { flushPromises, shallowMount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import Home from '../../../views/Home.vue'
import useMainStore from '../../../store/mainStore.js'

vi.mock('../../../service/AccountService.js', () => ({
	testAccountConnection: vi.fn().mockResolvedValue('ok'),
}))

describe('Home', () => {
	it('mounts a fresh NewMessageModal for every composer session', async () => {
		const mountedModals = []
		const previousModals = []

		const NewMessageModalStub = {
			name: 'NewMessageModal',
			template: '<div class="new-message-modal-stub" />',
			mounted() {
				mountedModals.push(this)
			},
		}

		setActivePinia(createPinia())
		const store = useMainStore()

		const view = shallowMount(Home, {
			global: {
				mocks: {
					$route: { name: 'mailbox', params: {} },
					$router: { replace: vi.fn() },
				},
				stubs: {
					NewMessageModal: NewMessageModalStub,
				},
			},
		})

		for (const subject of ['First', 'Second', 'Third']) {
			const mountedBefore = mountedModals.length

			await store.startComposerSession({ data: { subject } })
			store.setComposerMessageSavedMutation(true)
			await flushPromises()

			const modal = view.findComponent(NewMessageModalStub)
			expect(modal.exists()).toBe(true)
			expect(mountedModals.length).toBeGreaterThan(mountedBefore)
			expect(mountedModals.at(-1)).toBe(modal.vm)
			expect(previousModals).not.toContain(modal.vm)
			previousModals.push(modal.vm)
		}
	})
})
