/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { NcButton } from '@nextcloud/vue'
import { createTestingPinia } from '@pinia/testing'
import { createLocalVue, shallowMount } from '@vue/test-utils'
import { PiniaVuePlugin, setActivePinia } from 'pinia'
import CalendarPickerOption from '../../../components/CalendarPickerOption.vue'
import Imip from '../../../components/Imip.vue'
import Nextcloud from '../../../mixins/Nextcloud.js'

const localVue = createLocalVue()
localVue.use(PiniaVuePlugin)
localVue.mixin(Nextcloud)

const flushPromises = () => new Promise((resolve) => setTimeout(resolve))

const ics = [
	'BEGIN:VCALENDAR',
	'VERSION:2.0',
	'PRODID:-//test//EN',
	'METHOD:REQUEST',
	'BEGIN:VEVENT',
	'UID:alias-event',
	'DTSTAMP:20261113T124459Z',
	'DTSTART:20991113T130000Z',
	'DTEND:20991113T131500Z',
	'SUMMARY:Planning',
	'ORGANIZER;CN=Organizer:mailto:organizer@example.com',
	'ATTENDEE;CN=Bob;PARTSTAT=NEEDS-ACTION:mailto:bob@example.com',
	'END:VEVENT',
	'END:VCALENDAR',
].join('\r\n')

describe('Imip', () => {
	function mountWithCalendar() {
		setActivePinia(createTestingPinia({
			initialState: {
				main: {
					currentUserPrincipal: {
						email: 'bob@example.com',
						calendarUserAddressSet: ['mailto:bob@example.com'],
					},
				},
			},
		}))
		const calendar = {
			displayname: 'Personal',
			color: '#0082c9',
			order: 0,
			currentUserPrivilegeSet: ['{DAV:}write'],
			url: '/remote.php/dav/calendars/bob/personal/',
			calendarQuery: vi.fn().mockResolvedValue([]),
		}

		return shallowMount(Imip, {
			localVue,
			computed: {
				clonedWriteableCalendars: () => [calendar],
			},
			propsData: {
				scheduling: { id: 1, method: 'REQUEST', contents: ics },
			},
		})
	}

	it('shows the only writable calendar as target', async () => {
		const wrapper = mountWithCalendar()
		await flushPromises()

		await wrapper.setData({ showMoreOptions: true })

		expect(wrapper.findComponent(CalendarPickerOption).props('displayname')).toBe('Personal')
	})

	it('closes more options again', async () => {
		const wrapper = mountWithCalendar()
		await flushPromises()
		const moreOptions = wrapper.findAllComponents(NcButton).at(-1)

		moreOptions.vm.$emit('click')
		await wrapper.vm.$nextTick()
		moreOptions.vm.$emit('click')
		await wrapper.vm.$nextTick()

		expect(wrapper.vm.showMoreOptions).toBe(false)
		expect(moreOptions.attributes('aria-expanded')).toBe('false')
	})
})
