/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { showConfirmation, showError, showSuccess } from '@nextcloud/dialogs'
import { shallowMount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import TagItem from '../../../components/TagItem.vue'
import TagModal from '../../../components/TagModal.vue'
import Nextcloud from '../../../mixins/Nextcloud.js'
import useMainStore from '../../../store/mainStore.js'
import { validateTag } from '../../../util/tag.js'

vi.mock('@nextcloud/dialogs', async (importOriginal) => ({
	...await importOriginal(),
	showConfirmation: vi.fn(),
	showError: vi.fn(),
	showSuccess: vi.fn(),
}))

vi.mock('../../../util/tag.js', () => ({
	tagBackgroundColor: vi.fn(),
	tagTextColor: vi.fn(),
	translateTagDisplayName: vi.fn(),
	validateTag: vi.fn(),
}))

let pinia
let store

function mountModal({ envelopes, tags = [] }) {
	store = useMainStore()
	store.$patch({
		tags: Object.fromEntries(tags.map((tag) => [tag.id, tag])),
		tagList: tags.map((tag) => tag.id),
	})
	store.createTag = vi.fn().mockResolvedValue()
	store.deleteTag = vi.fn().mockResolvedValue()
	store.removeEnvelopeTag = vi.fn()

	return shallowMount(TagModal, {
		props: { envelopes },
		global: {
			plugins: [pinia],
			mixins: [Nextcloud],
			renderStubDefaultSlot: true,
		},
	})
}

describe('TagModal', () => {
	const envelopes = [
		{ databaseId: 1, accountId: 3, subject: 'First', tags: [] },
		{ databaseId: 2, accountId: 3, subject: 'Second', tags: [] },
	]
	const tags = [
		{ id: 10, displayName: 'Work', imapLabel: 'work', color: '#ff0000', isDefaultTag: false },
		{ id: 11, displayName: 'Private', imapLabel: 'private', color: '#00ff00', isDefaultTag: false },
		{ id: 12, displayName: 'Important', imapLabel: '$label1', color: '#0000ff', isDefaultTag: true },
	]

	beforeEach(() => {
		vi.clearAllMocks()
		pinia = createPinia()
		setActivePinia(pinia)
		validateTag.mockReturnValue(true)
		showConfirmation.mockResolvedValue(true)
	})

	it('creates a tag', async () => {
		const view = mountModal({ envelopes, tags })
		view.vm.color = '#123456'
		view.vm.newTagName = '  Invoices  '

		await view.vm.createTag()

		expect(validateTag).toHaveBeenCalledWith(null, 'Invoices', view.vm.mainStore.getTags)
		expect(store.createTag).toHaveBeenCalledWith({
			displayName: 'Invoices',
			color: '#123456',
		})
	})

	it('deletes a tag', async () => {
		const view = mountModal({ envelopes, tags })

		// first item is "Private" (sorted by name)
		await view.findAllComponents(TagItem)[0].vm.$emit('deleteTag')
		await vi.waitFor(() => expect(view.vm.mainStore.deleteTag).toHaveBeenCalled())

		expect(showConfirmation).toHaveBeenCalledWith(expect.objectContaining({
			name: 'Delete tag',
			text: 'The tag will be deleted from all messages.',
		}))
		expect(store.removeEnvelopeTag).toHaveBeenCalledTimes(2)
		envelopes.forEach((envelope) => {
			expect(store.removeEnvelopeTag).toHaveBeenCalledWith({ envelope, imapLabel: 'private' })
		})
		expect(store.deleteTag).toHaveBeenCalledWith({
			tag: expect.objectContaining({ id: 11 }),
			accountId: 3,
		})
		expect(showSuccess).toHaveBeenCalledWith('Tag: Private deleted')
		expect(showError).not.toHaveBeenCalled()
	})
})
