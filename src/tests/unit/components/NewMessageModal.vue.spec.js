/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { showSuccess } from '@nextcloud/dialogs'
import { createLocalVue, shallowMount } from '@vue/test-utils'
import { createPinia, PiniaVuePlugin, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import NewMessageModal from '../../../components/NewMessageModal.vue'
import Nextcloud from '../../../mixins/Nextcloud.js'
import { saveDraft, updateDraft } from '../../../service/DraftService.js'
import useMainStore from '../../../store/mainStore.js'

vi.mock('@nextcloud/dialogs', async (importOriginal) => ({
	...await importOriginal(),
	showError: vi.fn(),
	showSuccess: vi.fn(),
}))

vi.mock('../../../service/DraftService.js', () => ({
	deleteDraft: vi.fn(),
	saveDraft: vi.fn(),
	updateDraft: vi.fn(),
}))

const flushPromises = () => new Promise((resolve) => setTimeout(resolve))

const localVue = createLocalVue()
localVue.mixin(Nextcloud)
localVue.use(PiniaVuePlugin)

const ComposerStub = {
	render: (h) => h('div'),
	methods: {
		getMessageData: () => ({ isHtml: true, attachments: [] }),
	},
}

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

	describe('smart reply', () => {
		it('clears the smart reply once the composer inserted it', async () => {
			const pinia = createPinia()
			setActivePinia(pinia)
			const store = useMainStore()
			store.newMessage = { type: 'imap', data: { isHtml: true, smartReply: 'SMARTTEXT' }, options: {} }
			store.showMessageComposer = true
			const view = shallowMount(NewMessageModal, {
				propsData: { accounts: [] },
				mocks: { $route: { params: {} } },
				stubs: { Composer: { ...ComposerStub, name: 'Composer' } },
				localVue,
				pinia,
			})
			view.vm.mainStore.patchComposerData = vi.fn().mockResolvedValue()
			await flushPromises()

			view.findComponent({ name: 'Composer' }).vm.$emit('update:smart-reply', null)
			await flushPromises()

			expect(view.vm.mainStore.patchComposerData).toHaveBeenCalledWith({ smartReply: null, isHtml: true }, { edited: false })
		})
	})

	describe('composer size', () => {
		let pinia

		beforeEach(() => {
			pinia = createPinia()
			setActivePinia(pinia)
			const store = useMainStore()
			store.newMessage = { type: 'imap', data: {}, options: {} }
			store.showMessageComposer = true
		})

		function mountModal() {
			return shallowMount(NewMessageModal, {
				propsData: { accounts: [] },
				mocks: { $route: { params: {} } },
				stubs: { Composer: ComposerStub },
				localVue,
				pinia,
			})
		}

		it('opens maximized if the saved size is large', async () => {
			useMainStore().savePreferenceMutation({ key: 'modal-size', value: 'large' })

			const view = mountModal()
			await flushPromises()

			expect(view.classes()).toContain('floating-composer--maximized')
		})

		it('saves the size when switching to full screen', async () => {
			const view = mountModal()
			await flushPromises()
			view.vm.mainStore.savePreference = vi.fn().mockResolvedValue()

			await view.vm.onMaximize()

			expect(view.vm.mainStore.savePreference).toHaveBeenCalledWith({ key: 'modal-size', value: 'large' })
		})
	})

	describe('closing an opened draft', () => {
		let view

		beforeEach(() => {
			saveDraft.mockResolvedValue({ id: 7 })
			const pinia = createPinia()
			setActivePinia(pinia)
			const store = useMainStore()
			store.newMessage = { type: 'imap', data: { isHtml: false, draftId: 5, accountId: 1 }, options: {} }
			store.showMessageComposer = true
			view = shallowMount(NewMessageModal, {
				propsData: { accounts: [] },
				mocks: { $route: { params: {} } },
				stubs: { Composer: ComposerStub },
				localVue,
				pinia,
			})
			view.vm.mainStore.stopComposerSession = vi.fn().mockResolvedValue()
			view.vm.mainStore.patchComposerData = vi.fn().mockResolvedValue()
			view.vm.cookedComposerData = { isHtml: false, attachments: [], accountId: 1 }
		})

		it('keeps an untouched draft where it is', async () => {
			await view.vm.patchEditorBody('<p>Draft</p>', false)

			await view.vm.onClose()

			expect(view.vm.changed).toBe(false)
			expect(saveDraft).not.toHaveBeenCalled()
			expect(view.vm.mainStore.stopComposerSession).toHaveBeenCalledWith(expect.objectContaining({ moveToImap: false }))
			expect(showSuccess).not.toHaveBeenCalled()
			expect(view.vm.mainStore.patchComposerData).toHaveBeenCalledWith({ bodyPlain: '<p>Draft</p>', isHtml: true }, { edited: false })
		})

		it('does not save an untouched draft when it is minimized', async () => {
			await view.vm.patchEditorBody('<p>Draft</p>', false)

			await view.vm.onMinimize()

			expect(saveDraft).not.toHaveBeenCalled()
		})

		it('saves and moves a draft after a body edit', async () => {
			view.vm.mainStore.composerMessageIsSaved = false
			await view.vm.patchEditorBody('<p>Draft!</p>', true)

			await view.vm.onClose()

			expect(saveDraft).toHaveBeenCalledTimes(1)
			expect(view.vm.mainStore.stopComposerSession).toHaveBeenCalledWith(expect.objectContaining({ moveToImap: true }))
			expect(showSuccess).toHaveBeenCalledWith('Draft saved')
		})

		it('still saves a draft whose edit was reverted', async () => {
			view.vm.mainStore.composerMessageIsSaved = false
			await view.vm.patchEditorBody('<p>Draft!</p>', true)
			await view.vm.patchEditorBody('<p>Draft</p>', false)

			await view.vm.onClose()

			expect(view.vm.changed).toBe(true)
			expect(saveDraft).toHaveBeenCalledTimes(1)
			expect(view.vm.mainStore.stopComposerSession).toHaveBeenCalledWith(expect.objectContaining({ moveToImap: true }))
		})

		it('saves a draft after a subject change', async () => {
			view.vm.mainStore.composerMessageIsSaved = false
			await view.vm.patchComposerData({ subject: 'New' })

			await view.vm.onClose()

			expect(saveDraft).toHaveBeenCalledTimes(1)
			expect(view.vm.mainStore.stopComposerSession).toHaveBeenCalledWith(expect.objectContaining({ moveToImap: true }))
		})

		it('treats a body update without edit information as an edit', async () => {
			await view.vm.patchEditorBody('a last keystroke')

			expect(view.vm.changed).toBe(true)
		})
	})

	describe('saving a draft after an earlier save', () => {
		const message = { subject: 'Hello', attachments: [], isHtml: false, bodyPlain: 'Hi there', accountId: 1 }
		let view

		beforeEach(async () => {
			const pinia = createPinia()
			setActivePinia(pinia)
			const store = useMainStore()
			store.newMessage = { type: 'imap', data: { isHtml: false }, options: {} }
			store.showMessageComposer = true
			store.patchComposerData = vi.fn()
			view = shallowMount(NewMessageModal, {
				propsData: { accounts: [] },
				mocks: { $route: { params: {} } },
				stubs: { Composer: ComposerStub },
				localVue,
				pinia,
			})
			saveDraft.mockResolvedValue({ id: 7 })
			await view.vm.onDraft(message)
		})

		it('keeps the draft id when a later save fails', async () => {
			updateDraft.mockRejectedValueOnce(new Error('Network error'))

			const id = await view.vm.onDraft(message)

			expect(id).toBe(7)
			expect(view.vm.canSaveDraft).toBe(false)
		})

		it('updates the existing draft instead of creating a duplicate after a failed save', async () => {
			updateDraft.mockRejectedValueOnce(new Error('Network error'))
			await view.vm.onDraft(message)
			updateDraft.mockResolvedValueOnce()

			await view.vm.onDraft(message)

			expect(saveDraft).toHaveBeenCalledTimes(1)
			expect(updateDraft).toHaveBeenLastCalledWith(expect.objectContaining({ id: 7 }))
			expect(view.vm.canSaveDraft).toBe(true)
		})
	})
})
