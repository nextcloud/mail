/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { showError, showSuccess } from '@nextcloud/dialogs'
import { shallowMount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import MoveModal from '../../../components/MoveModal.vue'
import useMainStore from '../../../store/mainStore.js'

vi.mock('@nextcloud/dialogs', async (importOriginal) => ({
	...await importOriginal(),
	showError: vi.fn(),
	showSuccess: vi.fn(),
}))

describe('MoveModal', () => {
	let store

	const mountModal = (props = {}) => shallowMount(MoveModal, {
		props: {
			account: { id: 1 },
			envelopes: [{ databaseId: 10, mailboxId: 1 }],
			...props,
		},
	})

	beforeEach(() => {
		setActivePinia(createPinia())
		store = useMainStore()
		store.copyMessage = vi.fn().mockResolvedValue()
		store.copyThread = vi.fn().mockResolvedValue()
		store.moveMessage = vi.fn().mockResolvedValue()
		store.moveThread = vi.fn().mockResolvedValue()
		store.syncEnvelopes = vi.fn().mockResolvedValue()
		vi.clearAllMocks()
	})

	it('copies a message, shows a success toast, and does not emit move', async () => {
		const wrapper = mountModal({ mode: 'copy' })
		wrapper.vm.destMailboxId = 2

		await wrapper.vm.onTransfer()

		expect(store.copyMessage).toHaveBeenCalledWith({ id: 10, destMailboxId: 2 })
		expect(store.syncEnvelopes).toHaveBeenCalledWith({ mailboxId: 2 })
		expect(showSuccess).toHaveBeenCalledTimes(1)
		expect(showError).not.toHaveBeenCalled()
		expect(wrapper.emitted('move')).toBeUndefined()
		expect(wrapper.emitted('copy')).toEqual([[]])
		expect(wrapper.emitted('close')).toEqual([[]])
	})

	it('shows an error toast when copying fails', async () => {
		store.copyThread.mockRejectedValue(new Error('copy failed'))
		const wrapper = mountModal({ mode: 'copy', moveThread: true })
		wrapper.vm.destMailboxId = 2

		await wrapper.vm.onTransfer()

		expect(store.copyThread).toHaveBeenCalledWith({
			envelope: { databaseId: 10, mailboxId: 1 },
			destMailboxId: 2,
		})
		expect(showError).toHaveBeenCalledTimes(1)
		expect(showSuccess).not.toHaveBeenCalled()
		expect(wrapper.emitted('copy')).toBeUndefined()
		expect(wrapper.emitted('close')).toEqual([[]])
	})

	it('emits move before transferring in move mode without copy toasts', async () => {
		const wrapper = mountModal({ mode: 'move' })
		wrapper.vm.destMailboxId = 2

		await wrapper.vm.onTransfer()

		expect(wrapper.emitted('move')).toEqual([[[10]]])
		expect(store.moveMessage).toHaveBeenCalledWith({ id: 10, destMailboxId: 2 })
		expect(showSuccess).not.toHaveBeenCalled()
		expect(showError).not.toHaveBeenCalled()
		expect(wrapper.emitted('close')).toEqual([[]])
	})
})
