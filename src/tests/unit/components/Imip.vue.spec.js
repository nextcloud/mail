/*!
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

	function mountImip({ attendee, accounts, calendarUserAddressSet = ['mailto:bob@example.com'] }) {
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
		store.getAccounts = accounts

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

	it('names an alias that is not a calendar address', () => {
		const wrapper = mountImip({
			attendee: 'B@Example.com',
			accounts: [
				{ isUnified: true },
				{ emailAddress: 'bob@example.com', aliases: [{ id: 1, alias: 'b@example.com' }] },
			],
		})

		expect(wrapper.vm.unrecognizedAddress).toBe('B@Example.com')
		expect(wrapper.text()).toContain('B@Example.com')
	})

	it('keeps the generic hint when no mail address is invited', () => {
		const wrapper = mountImip({
			attendee: 'B@Example.com',
			accounts: [{ emailAddress: 'bob@example.com', aliases: [] }],
		})

		expect(wrapper.vm.unrecognizedAddress).toBeUndefined()
		expect(wrapper.text()).toContain('does not contain a participant')
	})

	it.each([
		'100%real@example.com',
		'a%41b@example.com',
	])('matches the alias %s without URL decoding it', (alias) => {
		const wrapper = mountImip({
			attendee: alias,
			accounts: [{ emailAddress: 'bob@example.com', aliases: [{ id: 1, alias }] }],
		})

		expect(wrapper.vm.unrecognizedAddress).toBe(alias)
	})

	it('recognizes a URL encoded calendar address as attendee', () => {
		const wrapper = mountImip({
			attendee: 'bob+test@example.com',
			accounts: [{ emailAddress: 'bob@example.com', aliases: [] }],
			calendarUserAddressSet: ['mailto:bob@example.com', 'mailto:bob%2btest@example.com'],
		})

		expect(wrapper.vm.userIsAttendee).toBe(true)
	})
})
