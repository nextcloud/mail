/**
 * SPDX-FileCopyrightText: 2024 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { createTestingPinia } from '@pinia/testing'
import { shallowMount } from '@vue/test-utils'
import { setActivePinia } from 'pinia'
import EventModal from '../../../components/EventModal.vue'
import Nextcloud from '../../../mixins/Nextcloud.js'
import useMainStore from '../../../store/mainStore.js'

vi.mock('../../../service/DAVService.js', () => ({
	getUserCalendars: vi.fn().mockResolvedValue([]),
	importCalendarEvent: vi.fn(),
}))

describe('EventModal', () => {
	beforeEach(() => {
		setActivePinia(createTestingPinia())
	})

	it('renders default values', () => {
		const view = shallowMount(EventModal, {
			global: {
				mixins: [Nextcloud],
			},
			props: {
				envelope: {
					subject: 'Sub?',
					previewText: 'prev',
				},
			},
		})

		expect(view.vm.llmProcessingEnabled).toBe(false)
		expect(view.vm.eventTitle).toBe('Sub?')
		expect(view.vm.description).toBe('prev')
	})

	it('does not allow clearing the calendar', () => {
		const view = shallowMount(EventModal, {
			global: {
				mixins: [Nextcloud],
			},
			props: {
				envelope: {
					subject: 'Sub?',
					previewText: 'prev',
				},
			},
		})

		const calendarPicker = view.findComponent('.modal-content__calendar-picker')

		expect(calendarPicker.props('clearable')).toBe(false)
	})

	it.each([
		['true', 1],
		['false', 0],
	])('refreshes the internal addresses if external ones are highlighted: %s', (highlight, refreshes) => {
		const store = useMainStore()
		store.getPreference.mockReturnValue(highlight)

		shallowMount(EventModal, {
			global: {
				mixins: [Nextcloud],
			},
			props: {
				envelope: {
					subject: 'Sub?',
					previewText: 'prev',
				},
			},
		})

		expect(store.refreshInternalAddresses).toHaveBeenCalledTimes(refreshes)
	})
})
