/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { shallowMount } from '@vue/test-utils'
import RecipientBubble from '../../../components/RecipientBubble.vue'
import Nextcloud from '../../../mixins/Nextcloud.js'

vi.mock('@nextcloud/dialogs', () => ({
	showError: vi.fn(),
	showSuccess: vi.fn(),
}))

vi.mock('../../../service/AvatarService.js', () => ({
	fetchAvatarUrlMemoized: vi.fn().mockResolvedValue(undefined),
}))

vi.mock('../../../service/ContactIntegrationService.js', () => ({
	addToContact: vi.fn(),
	autoCompleteByName: vi.fn(),
	findMatches: vi.fn(),
	newContact: vi.fn(),
}))

describe('RecipientBubble contact saving feedback', () => {
	beforeEach(() => {
		vi.clearAllMocks()
	})

	it('shows success feedback after creating a contact', async () => {
		const { newContact } = await import('../../../service/ContactIntegrationService.js')
		const { showError, showSuccess } = await import('@nextcloud/dialogs')
		newContact.mockResolvedValue({})
		const view = shallowMount(RecipientBubble, {
			global: {
				mixins: [Nextcloud],
			},
			props: {
				email: 'alice@example.com',
				label: 'Alice',
			},
		})

		view.vm.selection = view.vm.ContactSelectionStateEnum.new
		view.vm.newContactName = ' Alice '
		await view.vm.onClickAddToContact()

		expect(newContact).toHaveBeenCalledWith('Alice', 'alice@example.com')
		expect(showSuccess).toHaveBeenCalledOnce()
		expect(showError).not.toHaveBeenCalled()
	})

	it('shows success feedback after adding an address to an existing contact', async () => {
		const { addToContact } = await import('../../../service/ContactIntegrationService.js')
		const { showError, showSuccess } = await import('@nextcloud/dialogs')
		addToContact.mockResolvedValue({})
		const view = shallowMount(RecipientBubble, {
			global: {
				mixins: [Nextcloud],
			},
			props: {
				email: 'alice@example.com',
				label: 'Alice',
			},
		})

		view.vm.selection = view.vm.ContactSelectionStateEnum.existing
		view.vm.selectedContact = { id: 'contact-1' }
		await view.vm.onClickAddToContact()

		expect(addToContact).toHaveBeenCalledWith('contact-1', 'alice@example.com')
		expect(showSuccess).toHaveBeenCalledOnce()
		expect(showError).not.toHaveBeenCalled()
	})

	it('shows error feedback when creating a contact fails', async () => {
		const { newContact } = await import('../../../service/ContactIntegrationService.js')
		const { showError, showSuccess } = await import('@nextcloud/dialogs')
		newContact.mockRejectedValue(new Error('failed'))
		const view = shallowMount(RecipientBubble, {
			global: {
				mixins: [Nextcloud],
			},
			props: {
				email: 'alice@example.com',
				label: 'Alice',
			},
		})

		view.vm.selection = view.vm.ContactSelectionStateEnum.new
		view.vm.newContactName = 'Alice'
		await view.vm.onClickAddToContact()

		expect(showError).toHaveBeenCalledOnce()
		expect(showSuccess).not.toHaveBeenCalled()
	})
})
