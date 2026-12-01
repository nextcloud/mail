/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { createTestingPinia } from '@pinia/testing'
import { enableAutoUnmount, shallowMount } from '@vue/test-utils'
import Imip from '../../../components/Imip.vue'
import Nextcloud from '../../../mixins/Nextcloud.js'
import useMainStore from '../../../store/mainStore.js'

function ics(attendee) {
	return [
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
		`ATTENDEE;CN=Bob;PARTSTAT=NEEDS-ACTION:mailto:${attendee}`,
		'END:VEVENT',
		'END:VCALENDAR',
	].join('\r\n')
}

describe('Imip', () => {
	enableAutoUnmount(afterEach)

	function mountImip({ attendee, calendarUserAddressSet }) {
		const pinia = createTestingPinia({
			initialState: {
				main: {
					currentUserPrincipal: {
						email: 'bob@example.com',
						calendarUserAddressSet,
					},
				},
			},
		})
		const store = useMainStore(pinia)
		store.getClonedWriteableCalendars = []

		return shallowMount(Imip, {
			global: {
				plugins: [pinia],
				mixins: [Nextcloud],
			},
			props: {
				scheduling: { id: 1, method: 'REQUEST', contents: ics(attendee) },
			},
		})
	}

	it('recognizes a URL encoded calendar address as attendee', () => {
		const wrapper = mountImip({
			attendee: 'bob+test@example.com',
			calendarUserAddressSet: ['mailto:bob@example.com', 'mailto:bob%2btest@example.com'],
		})

		expect(wrapper.vm.userIsAttendee).toBe(true)
	})
})
