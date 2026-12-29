/*!
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { createTestingPinia } from '@pinia/testing'
import { enableAutoUnmount, flushPromises, shallowMount } from '@vue/test-utils'
import NcButton from '@nextcloud/vue/components/NcButton'
import CalendarPickerOption from '../../../components/CalendarPickerOption.vue'
import Imip from '../../../components/Imip.vue'
import EventData from '../../../components/imip/EventData.vue'
import Nextcloud from '../../../mixins/Nextcloud.js'
import useMainStore from '../../../store/mainStore.js'

function ics(method, attendee, lines = []) {
	return [
		'BEGIN:VCALENDAR',
		'VERSION:2.0',
		'PRODID:-//test//EN',
		`METHOD:${method}`,
		'BEGIN:VEVENT',
		'UID:alias-event',
		'DTSTAMP:20261113T124459Z',
		'DTSTART:20991113T130000Z',
		'DTEND:20991113T131500Z',
		'SUMMARY:Planning',
		'ORGANIZER;CN=Organizer:mailto:organizer@example.com',
		`ATTENDEE;CN=Invitee;PARTSTAT=NEEDS-ACTION:mailto:${attendee}`,
		...lines,
		'END:VEVENT',
		'END:VCALENDAR',
	].join('\r\n')
}

describe('Imip', () => {
	enableAutoUnmount(afterEach)

	let calendar
	let savedEvent

	beforeEach(() => {
		savedEvent = {
			data: '',
			update: vi.fn().mockResolvedValue(undefined),
		}
		calendar = {
			displayname: 'Personal',
			color: '#0082c9',
			order: 0,
			currentUserPrivilegeSet: ['{DAV:}write'],
			url: '/remote.php/dav/calendars/bob/personal/',
			calendarQuery: vi.fn().mockResolvedValue([]),
			createVObject: vi.fn(async (data) => {
				savedEvent.data = data
				calendar.calendarQuery.mockResolvedValue([savedEvent])
			}),
		}
	})

	function mountImip({
		attendee,
		method = 'REQUEST',
		lines = [],
		contents = ics(method, attendee, lines),
		accounts = [{ emailAddress: 'bob@example.com', aliases: [] }],
		calendarUserAddressSet = ['mailto:bob@example.com'],
	}) {
		const pinia = createTestingPinia({
			initialState: {
				main: {
					currentUserPrincipal: {
						email: 'bob@example.com',
						displayname: 'Bob',
						calendarUserAddressSet,
					},
				},
			},
		})
		const store = useMainStore(pinia)
		store.getClonedWriteableCalendars = [calendar]
		store.getAccounts = accounts

		return shallowMount(Imip, {
			global: {
				plugins: [pinia],
				mixins: [Nextcloud],
			},
			props: {
				scheduling: { id: 1, method, contents },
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
		expect(wrapper.vm.canRespond).toBe(false)
		expect(wrapper.text()).toContain('B@Example.com')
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
			calendarUserAddressSet: ['mailto:bob@example.com', 'mailto:bob%2btest@example.com'],
		})

		expect(wrapper.vm.userIsAttendee).toBe(true)
		expect(wrapper.vm.canRespond).toBe(true)
	})

	it('names the invited calendar address', async () => {
		const wrapper = mountImip({
			attendee: 'Bob+Test@example.com',
			calendarUserAddressSet: ['mailto:bob@example.com', 'mailto:bob%2btest@example.com'],
		})
		await flushPromises()

		expect(wrapper.text()).toContain('Bob+Test@example.com has been invited to this event')
	})

	it('lets an uninvited user respond to a request', async () => {
		const wrapper = mountImip({ attendee: 'alice@example.com' })
		await flushPromises()

		expect(wrapper.vm.userIsAttendee).toBe(false)
		expect(wrapper.vm.canRespond).toBe(true)
		expect(wrapper.text()).toContain('You are not on the guest list')
	})

	it('shows the generic hint if the organizer disallowed forwarding', () => {
		const wrapper = mountImip({ attendee: 'alice@example.com', lines: ['X-NC-INVITATION-FORWARDING:FALSE'] })

		expect(wrapper.vm.canRespond).toBe(false)
		expect(wrapper.text()).toContain('does not contain a participant')
	})

	it('does not let an uninvited user respond to a cancellation', () => {
		const wrapper = mountImip({ attendee: 'alice@example.com', method: 'CANCEL' })

		expect(wrapper.vm.canRespond).toBe(false)
	})

	it('adds an uninvited user as attendee when accepting', async () => {
		const wrapper = mountImip({ attendee: 'alice@example.com' })
		await flushPromises()

		await wrapper.vm.accept()

		expect(calendar.createVObject).toHaveBeenCalledTimes(1)
		expect(savedEvent.update).toHaveBeenCalledTimes(1)
		expect(savedEvent.data).toMatch(/ATTENDEE;CN=Bob;PARTSTAT=ACCEPTED[^\r\n]*:mailto:bob@example\.com/)
		expect(savedEvent.data).toMatch(/ATTENDEE;CN=Invitee;PARTSTAT=NEEDS-ACTION:mailto:alice@example\.com/)
	})

	it('shows the only writable calendar as target', async () => {
		const wrapper = mountImip({ attendee: 'bob@example.com' })
		await flushPromises()

		await wrapper.setData({ showMoreOptions: true })

		expect(wrapper.findComponent(CalendarPickerOption).props('displayname')).toBe('Personal')
	})

	it('closes more options again', async () => {
		const wrapper = mountImip({ attendee: 'bob@example.com' })
		await flushPromises()
		const moreOptions = wrapper.findAllComponents(NcButton).at(-1)

		await moreOptions.trigger('click')
		await moreOptions.trigger('click')

		expect(wrapper.vm.showMoreOptions).toBe(false)
		expect(moreOptions.attributes('aria-expanded')).toBe('false')
	})

	it.each([
		[true, {}],
		[false, { 'Schedule-Reply': 'F' }],
	])('saves with send reply %s', async (sendReply, headers) => {
		const wrapper = mountImip({ attendee: 'bob@example.com' })
		await flushPromises()
		await wrapper.setData({ sendReply })

		await wrapper.vm.accept()

		expect(calendar.createVObject).toHaveBeenCalledWith(expect.any(String), { headers })
		expect(savedEvent.update).toHaveBeenCalledWith(headers)
	})

	it.each([
		['REQUEST', 'two calendars', `${ics('REQUEST', 'bob@example.com')}\r\n${ics('REQUEST', 'bob@example.com')}`],
		['REQUEST', 'a cut off calendar', ics('REQUEST', 'bob@example.com').split('PARTSTAT')[0]],
		['REQUEST', 'no event', 'BEGIN:VCALENDAR\r\nVERSION:2.0\r\nEND:VCALENDAR'],
		['REPLY', 'a cut off calendar', ics('REPLY', 'bob@example.com').split('PARTSTAT')[0]],
		['CANCEL', 'a cut off calendar', ics('CANCEL', 'bob@example.com').split('PARTSTAT')[0]],
	])('says that a %s with %s cannot be read', async (method, _, contents) => {
		const wrapper = mountImip({ method, contents })
		await flushPromises()

		expect(wrapper.text()).toBe('This message has an attached invitation that cannot be read')
		expect(wrapper.findComponent(EventData).exists()).toBe(false)
		expect(wrapper.findComponent(NcButton).exists()).toBe(false)
		expect(calendar.calendarQuery).not.toHaveBeenCalled()
	})
})
