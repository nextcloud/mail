/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { shallowMount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import ComposerAttachment from '../../../components/ComposerAttachment.vue'
import Nextcloud from '../../../mixins/Nextcloud.js'

const attachment = {
	fileName: 'cat.png',
	displayName: 'cat.png',
	fileType: 'image/png',
	imageBlobURL: 'blob:cat',
	finished: true,
	percent: 100,
	sizeString: '1 KB',
}

function mountAttachment(props = {}) {
	return shallowMount(ComposerAttachment, {
		props: {
			attachment,
			...props,
		},
		global: {
			mixins: [Nextcloud],
			stubs: {
				NcButton: false,
			},
		},
	})
}

describe('ComposerAttachment', () => {
	beforeEach(() => {
		global.OC.MimeType = { getIconUrl: vi.fn(() => 'icon-url') }
	})

	it('renders the preview as a button when the attachment is previewable', async () => {
		const view = mountAttachment({ canPreview: true })
		const button = view.find('button.composer-attachment__preview')

		expect(button.exists()).toBe(true)

		await button.trigger('click')

		expect(view.emitted('preview')).toHaveLength(1)
	})

	it('renders a non-interactive element when the attachment cannot be previewed', () => {
		const view = mountAttachment({ canPreview: false })

		expect(view.find('button.composer-attachment__preview').exists()).toBe(false)
		expect(view.find('.composer-attachment__main').element.tagName).toBe('DIV')
	})

	it('does not trigger a preview when removing the attachment', async () => {
		const view = mountAttachment({ canPreview: true })

		await view.find('.composer-attachment__remove').trigger('click')

		expect(view.emitted('preview')).toBeUndefined()
		expect(view.emitted('onDeleteAttachment')).toHaveLength(1)
	})
})
