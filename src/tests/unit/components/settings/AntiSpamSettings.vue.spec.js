/*!
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { shallowMount } from '@vue/test-utils'
import NcInputField from '@nextcloud/vue/components/NcInputField'
import AntiSpamSettings from '../../../../components/settings/AntiSpamSettings.vue'
import Nextcloud from '../../../../mixins/Nextcloud.js'
import { deleteAntiSpamEmail, setAntiSpamEmail } from '../../../../service/SettingsService.js'

vi.mock('@nextcloud/initial-state', () => ({
	loadState: vi.fn(() => ({ spam: 'spam-old@example.com', ham: 'ham-old@example.com' })),
}))
vi.mock('@nextcloud/dialogs', () => ({
	showError: vi.fn(),
	showSuccess: vi.fn(),
}))
vi.mock('../../../../service/SettingsService.js', () => ({
	deleteAntiSpamEmail: vi.fn(),
	setAntiSpamEmail: vi.fn(),
}))

describe('AntiSpamSettings', () => {
	const mountSettings = () => shallowMount(AntiSpamSettings, {
		global: {
			mixins: [Nextcloud],
		},
	})

	const findFields = (wrapper) => {
		const [spam, ham] = wrapper.findAllComponents(NcInputField)
		return { spam, ham }
	}

	afterEach(() => {
		vi.clearAllMocks()
	})

	it('saves the addresses entered after a reset', async () => {
		const wrapper = mountSettings()
		await wrapper.vm.resetForm()
		const { spam, ham } = findFields(wrapper)
		await spam.vm.$emit('update:modelValue', 'spam-new@example.com')
		await ham.vm.$emit('update:modelValue', 'ham-new@example.com')

		await wrapper.vm.submitForm()

		expect(deleteAntiSpamEmail).toHaveBeenCalled()
		expect(setAntiSpamEmail).toHaveBeenCalledWith({ spam: 'spam-new@example.com', ham: 'ham-new@example.com' })
	})

	it('keeps the addresses when the reset fails', async () => {
		deleteAntiSpamEmail.mockRejectedValue(new Error('Server error'))
		const wrapper = mountSettings()

		await wrapper.vm.resetForm()

		const { spam, ham } = findFields(wrapper)
		expect(spam.props('modelValue')).toBe('spam-old@example.com')
		expect(ham.props('modelValue')).toBe('ham-old@example.com')
	})
})
