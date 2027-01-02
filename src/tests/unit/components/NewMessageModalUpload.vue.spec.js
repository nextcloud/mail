/*!
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { showError } from '@nextcloud/dialogs'
import { flushPromises, shallowMount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import NewMessageModal from '../../../components/NewMessageModal.vue'
import Nextcloud from '../../../mixins/Nextcloud.js'
import { uploadLocalAttachment } from '../../../service/AttachmentService.js'
import { saveDraft, updateDraft } from '../../../service/DraftService.js'
import useMainStore from '../../../store/mainStore.js'

vi.mock('@nextcloud/dialogs', async (importOriginal) => ({
	...await importOriginal(),
	showError: vi.fn(),
	showLoading: vi.fn(),
	showSuccess: vi.fn(),
}))
vi.mock('../../../service/AttachmentService.js')
vi.mock('../../../service/DraftService.js', () => ({
	deleteDraft: vi.fn(),
	saveDraft: vi.fn(),
	updateDraft: vi.fn(),
}))

describe('NewMessageModal with a running upload', () => {
	const focusEditor = vi.fn()
	const TextEditorStub = { name: 'TextEditor', template: '<div />', methods: { focusEditor } }
	let finishUpload
	let failUpload
	let store
	let view

	beforeEach(async () => {
		vi.clearAllMocks()
		setActivePinia(createPinia())
		store = useMainStore()
		saveDraft.mockResolvedValue({ id: 7 })
		uploadLocalAttachment.mockImplementation((file) => new Promise((resolve, reject) => {
			finishUpload = () => resolve({ file, id: 42 })
			failUpload = () => reject(new Error('Request failed with status code 500'))
		}))
		store.startComposerSessionMutation({
			type: 'imap',
			data: { accountId: 1, to: [], cc: [], bcc: [], subject: 'Hello', attachments: [], isHtml: false, bodyPlain: '' },
		})
		view = shallowMount(NewMessageModal, {
			props: {
				accounts: [{ id: 1, accountId: 1, name: 'Test', emailAddress: 'test@example.com', editorMode: 'plaintext', isUnified: false, aliases: [] }],
			},
			global: {
				mixins: [Nextcloud],
				mocks: { $route: { params: {} } },
				stubs: { Composer: false, ComposerAttachments: false, TextEditor: TextEditorStub, KeepAlive: false },
			},
		})
		await flushPromises()
		view.findComponent({ name: 'ComposerAttachments' }).vm.addLocalFiles([new File(['a'], 'a.txt')])
		await flushPromises()
	})

	it('keeps the attachment when the composer is minimized', async () => {
		await view.vm.onMinimize()
		await flushPromises()
		finishUpload()
		await flushPromises()
		store.showMessageComposerMutation()
		await flushPromises()

		expect(store.composerMessage.data.attachments).toEqual([expect.objectContaining({ id: 42, fileName: 'a.txt' })])
		expect(view.findComponent({ name: 'ComposerAttachments' }).vm.attachments).toHaveLength(1)
	})

	it('saves the attachment when the minimized composer is closed after the upload', async () => {
		store.stopComposerSession = vi.fn().mockResolvedValue()
		view.findComponent({ name: 'Composer' }).vm.subjectVal = 'Hello again'
		await flushPromises()
		await view.vm.onMinimize()
		await flushPromises()
		finishUpload()
		await flushPromises()

		await view.vm.onClose()

		const lastSave = [...saveDraft.mock.calls, ...updateDraft.mock.calls].at(-1)[0]
		expect(lastSave.attachments).toEqual([expect.objectContaining({ id: 42, fileName: 'a.txt' })])
	})

	it('hides the minimized composer', async () => {
		await view.vm.onMinimize()
		await flushPromises()

		expect(view.findComponent({ name: 'Composer' }).exists()).toBe(true)
		expect(view.find('.floating-composer').element.style.display).toBe('none')
	})

	it('focuses the editor when the composer is expanded', async () => {
		await view.vm.onMinimize()
		await flushPromises()
		expect(focusEditor).not.toHaveBeenCalled()

		store.showMessageComposerMutation()
		await flushPromises()

		expect(focusEditor).toHaveBeenCalledOnce()
	})

	it('measures the lines of attachments again when the composer is expanded', async () => {
		const attachments = view.findComponent({ name: 'ComposerAttachments' })
		attachments.vm.addLocalFiles([new File(['b'], 'b.txt')])
		await flushPromises()
		await view.vm.onMinimize()
		await flushPromises()
		attachments.vm.$refs.attachments.forEach(({ $el }, line) => {
			$el.getBoundingClientRect = () => ({ top: line })
		})

		store.showMessageComposerMutation()
		await flushPromises()

		expect(attachments.vm.hasNextLine).toBe(true)
	})

	it('still shows the running upload after the composer is expanded', async () => {
		await view.vm.onMinimize()
		await flushPromises()
		store.showMessageComposerMutation()
		await flushPromises()

		const attachments = view.findComponent({ name: 'ComposerAttachments' }).vm
		expect(attachments.attachments).toEqual([expect.objectContaining({ fileName: 'a.txt', uploading: true })])
		expect(attachments.blocksSending).toBe(true)
	})

	it('still shows a failed upload after the composer is expanded', async () => {
		await view.vm.onMinimize()
		await flushPromises()
		failUpload()
		await flushPromises()
		store.showMessageComposerMutation()
		await flushPromises()

		expect(showError).toHaveBeenCalledWith('Could not upload a.txt')
		const attachments = view.findComponent({ name: 'ComposerAttachments' }).vm
		expect(attachments.attachments).toEqual([expect.objectContaining({ fileName: 'a.txt', error: true })])
		expect(attachments.blocksSending).toBe(true)
	})
})
