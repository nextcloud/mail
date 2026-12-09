/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { createLocalVue, shallowMount } from '@vue/test-utils'
import { createPinia, PiniaVuePlugin, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import NewMessageModal from '../../../components/NewMessageModal.vue'
import Nextcloud from '../../../mixins/Nextcloud.js'
import { updateDraft } from '../../../service/DraftService.js'
import useMainStore from '../../../store/mainStore.js'

vi.mock('../../../service/DraftService.js', () => ({
	deleteDraft: vi.fn(),
	saveDraft: vi.fn(),
	updateDraft: vi.fn(),
}))

const localVue = createLocalVue()
localVue.mixin(Nextcloud)
localVue.use(PiniaVuePlugin)

describe('NewMessageModal', () => {
	let view

	beforeEach(() => {
		vi.clearAllMocks()
		const pinia = createPinia()
		setActivePinia(pinia)
		useMainStore().newMessage = { type: 'outbox', data: { id: 42, isHtml: false }, options: {} }
		view = shallowMount(NewMessageModal, {
			propsData: {
				accounts: [],
			},
			mocks: {
				$route: { params: {} },
			},
			localVue,
			pinia,
		})
		view.vm.mainStore.stopComposerSession = vi.fn().mockResolvedValue()
		view.vm.outboxStore.updateMessage = vi.fn().mockResolvedValue()
		view.vm.outboxStore.enqueueFromDraft = vi.fn()
		view.vm.outboxStore.sendMessageWithUndo = vi.fn().mockResolvedValue()
	})

	it('updates a message of the outbox and sends it', async () => {
		const message = { subject: 'Hello', attachments: [], isHtml: false, bodyPlain: 'Hi there', accountId: 1 }

		await view.vm.onSend(message)

		expect(view.vm.outboxStore.updateMessage).toHaveBeenCalledWith({ message: expect.objectContaining({ id: 42 }), id: 42 })
		expect(updateDraft).not.toHaveBeenCalled()
		expect(view.vm.outboxStore.enqueueFromDraft).not.toHaveBeenCalled()
		expect(view.vm.outboxStore.sendMessageWithUndo).toHaveBeenCalledWith({ id: 42 })
	})
})
