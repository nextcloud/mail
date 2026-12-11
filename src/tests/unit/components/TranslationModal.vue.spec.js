/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { showError } from '@nextcloud/dialogs'
import { shallowMount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import TranslationModal from '../../../components/TranslationModal.vue'
import Nextcloud from '../../../mixins/Nextcloud.js'
import { translateMessage } from '../../../service/AiIntergrationsService.js'
import useMainStore from '../../../store/mainStore.js'

const { getLanguage } = vi.hoisted(() => ({ getLanguage: vi.fn() }))

vi.mock('@nextcloud/l10n', async () => ({
	...await vi.importActual('@nextcloud/l10n'),
	getLanguage,
}))

vi.mock('@nextcloud/dialogs', async () => ({
	...await vi.importActual('@nextcloud/dialogs'),
	showError: vi.fn(),
	showSuccess: vi.fn(),
}))
vi.mock('../../../service/AiIntergrationsService.js', () => ({
	translateMessage: vi.fn(),
}))

describe('TranslationModal', () => {
	const language = (value) => ({ id: value, value, name: value })

	const mountModal = ({ input = [], output = [], detectedForeignLanguage = null } = {}) => {
		const store = useMainStore()
		store.translationInputLanguages = input.map(language)
		store.translationOutputLanguages = output.map(language)

		return shallowMount(TranslationModal, {
			global: {
				mixins: [Nextcloud],
			},
			props: {
				messageId: 1,
				message: 'Bonjour tout le monde',
				richParameters: {},
				detectedForeignLanguage,
			},
		})
	}

	beforeEach(() => {
		setActivePinia(createPinia())
		getLanguage.mockReturnValue('en')
		vi.clearAllMocks()
	})

	describe('translation errors', () => {
		it.each([
			['backend message', { response: { data: { message: 'Encrypted messages cannot be translated.' } } }, 'Encrypted messages cannot be translated.'],
			['missing backend message', { response: { data: {} } }, 'The message could not be translated'],
			['network failure', new Error('Network error'), 'The message could not be translated'],
		])('shows the %s and resets loading', async (_, error, expectedMessage) => {
			const wrapper = mountModal({ input: ['detect_language'], output: ['en'] })
			let rejectTranslation
			translateMessage.mockReturnValueOnce(new Promise((resolve, reject) => {
				rejectTranslation = reject
			}))

			const request = wrapper.vm.translateMessage()
			expect(wrapper.vm.isLoading).toBe(true)
			rejectTranslation(error)
			await request

			expect(showError).toHaveBeenCalledWith(expectedMessage)
			expect(wrapper.vm.isLoading).toBe(false)
			expect(wrapper.vm.translatedMessage).toBe('')
		})
	})

	describe('target language', () => {
		it('picks the interface language', () => {
			getLanguage.mockReturnValue('de')

			const view = mountModal({ output: ['en', 'de'] })

			expect(view.vm.selectedTo?.value).toBe('de')
		})

		it('matches the interface hyphen against the provider underscore', () => {
			getLanguage.mockReturnValue('pt-BR')

			const view = mountModal({ output: ['pt_PT', 'pt_BR'] })

			expect(view.vm.selectedTo?.value).toBe('pt_BR')
		})

		it('settles for the primary language when the provider offers no regional variant', () => {
			getLanguage.mockReturnValue('pt_BR')

			const view = mountModal({ output: ['en', 'pt'] })

			expect(view.vm.selectedTo?.value).toBe('pt')
		})

		it('prefers the exact match over the primary language', () => {
			getLanguage.mockReturnValue('pt-BR')

			const view = mountModal({ output: ['pt', 'pt_BR'] })

			expect(view.vm.selectedTo?.value).toBe('pt_BR')
		})

		it('selects nothing when the provider does not offer the language at all', () => {
			getLanguage.mockReturnValue('de')

			const view = mountModal({ output: ['en', 'fr'] })

			expect(view.vm.selectedTo).toBeNull()
		})
	})

	describe('source language', () => {
		it('lets the provider detect the language when it can', () => {
			const view = mountModal({ input: ['detect_language', 'fr'], detectedForeignLanguage: 'fr' })

			expect(view.vm.selectedFrom?.value).toBe('detect_language')
		})

		it('falls back to the detected language', () => {
			const view = mountModal({ input: ['en', 'fr'], detectedForeignLanguage: 'fr' })

			expect(view.vm.selectedFrom?.value).toBe('fr')
		})

		it('matches a regional variant of the detected language', () => {
			const view = mountModal({ input: ['en', 'pt_BR'], detectedForeignLanguage: 'pt' })

			expect(view.vm.selectedFrom?.value).toBe('pt_BR')
		})

		it('selects nothing when there is no detected language', () => {
			const view = mountModal({ input: ['en', 'fr'] })

			expect(view.vm.selectedFrom).toBeNull()
		})
	})
})
