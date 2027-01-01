/*!
 * SPDX-FileCopyrightText: 2024 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { createTestingPinia } from '@pinia/testing'
import { shallowMount } from '@vue/test-utils'
import { setActivePinia } from 'pinia'
import EventModal from '../../../components/EventModal.vue'
import Nextcloud from '../../../mixins/Nextcloud.js'
import { importCalendarEvent } from '../../../service/DAVService.js'
import useMainStore from '../../../store/mainStore.js'

// toasts need a real layout, which jsdom does not have
vi.mock('@nextcloud/dialogs', async (importOriginal) => ({
	...await importOriginal(),
	showError: vi.fn(),
	showSuccess: vi.fn(),
}))

vi.mock('../../../service/DAVService.js', () => ({
	getUserCalendars: vi.fn().mockResolvedValue([]),
	importCalendarEvent: vi.fn().mockResolvedValue(),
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

	const mountModal = () => shallowMount(EventModal, {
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

	const save = async (view) => {
		view.vm.selectedCalendar = { url: '/cal/' }
		await view.vm.onSave()
		return importCalendarEvent.mock.calls.at(-1)?.[1]
	}

	const dates = (ics) => ics.split('\r\n').filter((line) => /^DT(START|END)[;:]/.test(line))

	it('starts on the next full hour and lasts one hour', () => {
		vi.useFakeTimers()
		vi.setSystemTime(new Date(2027, 0, 5, 14, 25, 31))

		const view = mountModal()

		expect(view.vm.startDate).toEqual(new Date(2027, 0, 5, 15, 0))
		expect(view.vm.endDate).toEqual(new Date(2027, 0, 5, 16, 0))
		vi.useRealTimers()
	})

	it('moves the end with the start and keeps the duration', async () => {
		const view = mountModal()
		view.vm.startDate = new Date(2027, 0, 5, 14, 0)
		await view.vm.$nextTick()
		view.vm.endDate = new Date(2027, 0, 5, 16, 30)
		await view.vm.$nextTick()

		view.vm.startDate = new Date(2027, 0, 12, 9, 0)
		await view.vm.$nextTick()

		expect(view.vm.endDate).toEqual(new Date(2027, 0, 12, 11, 30))
	})

	it.each([
		['before', new Date(2027, 0, 18, 15, 0)],
		['equal to', new Date(2027, 0, 19, 14, 0)],
	])('does not save when the end is %s the start', async (_, end) => {
		importCalendarEvent.mockClear()
		const view = mountModal()
		view.vm.startDate = new Date(2027, 0, 19, 14, 0)
		await view.vm.$nextTick()
		view.vm.endDate = end
		await view.vm.$nextTick()

		await save(view)

		expect(view.vm.isDateRangeValid).toBe(false)
		expect(importCalendarEvent).not.toHaveBeenCalled()
		expect(view.text()).toContain('The end must be after the start')
		expect(view.find('button.primary').attributes('disabled')).toBeDefined()
	})

	it('saves a one day all-day event with an exclusive end date', async () => {
		const view = mountModal()
		view.vm.startDate = new Date(2027, 0, 5, 14, 0)
		view.vm.isAllDay = true
		await view.vm.$nextTick()

		const ics = await save(view)

		expect(dates(ics)).toEqual(['DTSTART;VALUE=DATE:20270105', 'DTEND;VALUE=DATE:20270106'])
	})

	it('saves every picked day of a multi day all-day event', async () => {
		const view = mountModal()
		view.vm.startDate = new Date(2027, 0, 5)
		view.vm.isAllDay = true
		await view.vm.$nextTick()
		view.vm.endDate = new Date(2027, 0, 7)

		const ics = await save(view)

		expect(dates(ics)).toEqual(['DTSTART;VALUE=DATE:20270105', 'DTEND;VALUE=DATE:20270108'])
	})

	it('moves an all-day event by whole days, whatever the time of day', async () => {
		const view = mountModal()
		view.vm.startDate = new Date(2027, 0, 5, 14, 0)
		view.vm.isAllDay = true
		await view.vm.$nextTick()
		// the date picker returns midnight
		view.vm.endDate = new Date(2027, 0, 7)
		await view.vm.$nextTick()
		view.vm.startDate = new Date(2027, 0, 12)
		await view.vm.$nextTick()

		const ics = await save(view)

		expect(dates(ics)).toEqual(['DTSTART;VALUE=DATE:20270112', 'DTEND;VALUE=DATE:20270115'])
	})
})
