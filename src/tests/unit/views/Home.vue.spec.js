/*!
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { flushPromises, shallowMount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import Home from '../../../views/Home.vue'
import useMainStore from '../../../store/mainStore.js'

vi.mock('../../../service/AccountService.js', () => ({
	testAccountConnection: vi.fn().mockResolvedValue('ok'),
}))

describe('Home', () => {
	let store
	let mountedModals

	const NewMessageModalStub = {
		name: 'NewMessageModal',
		template: '<div class="new-message-modal-stub" />',
		mounted() {
			mountedModals.push(this)
		},
	}

	const mountHome = () => shallowMount(Home, {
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

	beforeEach(() => {
		mountedModals = []
		setActivePinia(createPinia())
		store = useMainStore()
	})

	it('mounts a fresh NewMessageModal for every composer session', async () => {
		const previousModals = []
		const view = mountHome()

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

	it('shows the composer in loading state while the message is being fetched', async () => {
		let resolveMessage
		vi.spyOn(store, 'fetchMessage').mockReturnValue(new Promise((resolve) => {
			resolveMessage = resolve
		}))
		const view = mountHome()

		const session = store.startComposerSession({ templateMessageId: 42 })
		await flushPromises()

		expect(store.composerLoading).toBe(true)
		expect(store.showMessageComposer).toBe(true)
		expect(store.composerSessionId).toBeUndefined()
		expect(view.findComponent(NewMessageModalStub).exists()).toBe(true)

		resolveMessage({ hasHtmlBody: false, body: 'Hello' })
		await session
		await flushPromises()

		expect(store.composerLoading).toBe(false)
		expect(store.composerSessionId).toBeDefined()
		expect(store.composerMessage.data.bodyPlain).toBe('Hello')
		expect(view.findComponent(NewMessageModalStub).exists()).toBe(true)
	})

	it('closes the composer when loading the message fails', async () => {
		const error = new Error('Request failed')
		vi.spyOn(store, 'fetchMessage').mockRejectedValue(error)
		const view = mountHome()

		await expect(store.startComposerSession({ templateMessageId: 42 })).rejects.toBe(error)
		await flushPromises()

		expect(store.composerLoading).toBe(false)
		expect(store.showMessageComposer).toBe(false)
		expect(store.composerSessionId).toBeUndefined()
		expect(view.findComponent(NewMessageModalStub).exists()).toBe(false)
	})
})
