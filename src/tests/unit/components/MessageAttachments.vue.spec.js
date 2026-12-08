/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { showError, showSuccess } from '@nextcloud/dialogs'
import { shallowMount } from '@vue/test-utils'
import MessageAttachments from '../../../components/MessageAttachments.vue'
import Nextcloud from '../../../mixins/Nextcloud.js'
import { saveAttachmentsToFiles } from '../../../service/AttachmentService.js'

vi.mock('@nextcloud/dialogs', async (importOriginal) => ({
	...await importOriginal(),
	showError: vi.fn(),
	showSuccess: vi.fn(),
}))
vi.mock('../../../service/AttachmentService.js', () => ({
	saveAttachmentsToFiles: vi.fn(),
}))
vi.mock('../../../util/filePicker.js', () => ({
	pickFolder: vi.fn().mockResolvedValue('/Documents'),
}))

globalThis.OCA = {}
globalThis.t = (app, text) => text ?? app
globalThis.n = (app, singular) => singular

function mountAttachments() {
	return shallowMount(MessageAttachments, {
		global: {
			mixins: [Nextcloud],
		},
		props: {
			envelope: { databaseId: 41 },
			attachments: [
				{
					id: '1',
					fileName: 'a.pdf',
					size: 10,
					downloadUrl: '/a',
					isImage: false,
					isCalendarEvent: false,
					mime: 'application/pdf',
					mimeUrl: '/a.svg',
				},
				{
					id: '2',
					fileName: 'b.pdf',
					size: 20,
					downloadUrl: '/b',
					isImage: false,
					isCalendarEvent: false,
					mime: 'application/pdf',
					mimeUrl: '/b.svg',
				},
			],
		},
	})
}

describe('MessageAttachments', () => {
	afterEach(() => {
		vi.clearAllMocks()
	})

	it('links to the target folder after saving all attachments', async () => {
		saveAttachmentsToFiles.mockResolvedValueOnce([
			{ fileId: 7, path: '/Documents' },
			{ fileId: 8, path: '/Documents' },
		])

		await mountAttachments().vm.saveAll()

		expect(saveAttachmentsToFiles).toHaveBeenCalledWith(41, '/Documents')
		expect(showSuccess).toHaveBeenCalledWith(
			expect.stringContaining('/apps/files/files?dir='),
			expect.objectContaining({ isHTML: true }),
		)
	})

	it('does not render a link when no file was saved', async () => {
		saveAttachmentsToFiles.mockResolvedValueOnce([])

		await mountAttachments().vm.saveAll()

		expect(showSuccess).toHaveBeenCalledWith('Attachments saved to Files')
	})

	it('shows an error when saving fails', async () => {
		saveAttachmentsToFiles.mockRejectedValueOnce(new Error('boom'))

		await mountAttachments().vm.saveAll()

		expect(showError).toHaveBeenCalledWith('Error while saving attachments')
	})
})
