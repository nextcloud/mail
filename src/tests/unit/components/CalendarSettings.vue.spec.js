/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { createTestingPinia } from '@pinia/testing'
import { enableAutoUnmount, shallowMount } from '@vue/test-utils'
import { setActivePinia } from 'pinia'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import CalendarSettings from '../../../components/CalendarSettings.vue'
import Nextcloud from '../../../mixins/Nextcloud.js'
import useMainStore from '../../../store/mainStore.js'

describe('CalendarSettings', () => {
	enableAutoUnmount(afterEach)

	let pinia
	let store

	beforeEach(() => {
		pinia = createTestingPinia()
		setActivePinia(pinia)
		store = useMainStore()
	})

	function mountWithAccount(account) {
		return shallowMount(CalendarSettings, {
			props: {
				account: { imipCreate: false, aliases: [], ...account },
			},
			global: {
				plugins: [pinia],
				mixins: [Nextcloud],
			},
		})
	}

	it('shows no hint while the principal is not loaded', () => {
		store.currentUserPrincipal = undefined

		const wrapper = mountWithAccount({ emailAddress: 'alice@example.com' })

		expect(wrapper.findComponent(NcNoteCard).exists()).toBe(false)
	})

	it('shows no hint when every address is a calendar address', () => {
		store.currentUserPrincipal = {
			calendarUserAddressSet: ['mailto:Alice@Example.com', 'mailto:alice%2btest@example.com', '/remote.php/dav/principals/users/alice/'],
		}

		const wrapper = mountWithAccount({
			emailAddress: 'alice@example.com',
			aliases: [{ id: 1, alias: 'alice+test@example.com' }],
		})

		expect(wrapper.findComponent(NcNoteCard).exists()).toBe(false)
	})

	it('lists the account address and aliases missing from the calendar addresses', () => {
		store.currentUserPrincipal = {
			calendarUserAddressSet: ['mailto:alice@example.com'],
		}

		const wrapper = mountWithAccount({
			emailAddress: 'alice@work.example',
			aliases: [{ id: 1, alias: 'alice@example.com' }, { id: 2, alias: 'a@example.com' }],
		})

		expect(wrapper.vm.unknownAddresses).toEqual(['alice@work.example', 'a@example.com'])
		expect(wrapper.findComponent(NcNoteCard).exists()).toBe(true)
	})
})
