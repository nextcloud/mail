/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { createTestingPinia } from '@pinia/testing'
import { createLocalVue, shallowMount } from '@vue/test-utils'
import { PiniaVuePlugin, setActivePinia } from 'pinia'
import Navigation from '../../../components/Navigation.vue'
import NavigationMailbox from '../../../components/NavigationMailbox.vue'
import Nextcloud from '../../../mixins/Nextcloud.js'
import useMainStore from '../../../store/mainStore.js'

const localVue = createLocalVue()
localVue.use(PiniaVuePlugin)
localVue.mixin(Nextcloud)

describe('Navigation', () => {
	let store

	const mountNavigation = (account = {}) => {
		store.addAccountMutation({
			id: 13,
			emailAddress: 'alice@example.test',
			mailboxes: [
				{ databaseId: 1, name: 'INBOX', specialUse: ['inbox'], specialRole: 'inbox', mailboxes: [] },
				{ databaseId: 2, name: 'Sent', specialUse: ['sent'], specialRole: 'sent', mailboxes: [] },
			],
			...account,
		})

		return shallowMount(Navigation, {
			localVue,
			stubs: {
				NcAppNavigation: { template: '<div><slot name="list" /></div>' },
				NcButton: { template: '<button @click="$emit(\'click\', $event)"><slot /></button>' },
			},
		})
	}

	const folders = (view) => view.findAllComponents(NavigationMailbox).wrappers
		.filter((folder) => folder.props('account').id === 13 && !folder.props('filter'))
		.map((folder) => folder.props('mailbox').databaseId)

	beforeEach(() => {
		setActivePinia(createTestingPinia({ stubActions: false }))
		store = useMainStore()
	})

	it('shows no error for an account that can connect', () => {
		const view = mountNavigation()

		expect(view.find('.mail-navigation__error-message').exists()).toBe(false)
		expect(folders(view)).toEqual([1, 2])
	})

	it('keeps the folders of an account that cannot connect', () => {
		const view = mountNavigation({ error: true })

		expect(view.find('.mail-navigation__error-message').exists()).toBe(true)
		expect(folders(view)).toEqual([1, 2])
	})

	it('shows the error once a sync marks the account', async () => {
		const view = mountNavigation()

		store.setAccountErrorMutation({ accountId: 13, error: true, errorReason: 'CONNECTION_ERROR' })
		await view.vm.$nextTick()

		expect(view.find('.mail-navigation__error-message span').text()).toContain('IMAP server is not reachable')
		expect(folders(view)).toEqual([1, 2])
	})

	it.each([
		{ provisioningId: 3 },
		{ isDelegated: true },
	])('offers no fix for an account without server settings (%o)', async (account) => {
		store.showSettingsForAccountMutation = vi.fn()
		const view = mountNavigation({ error: true, ...account })

		await view.find('.mail-navigation__error-message span:last-child').trigger('click')

		expect(view.find('.mail-navigation__error-message button').exists()).toBe(false)
		expect(store.showSettingsForAccountMutation).not.toHaveBeenCalled()
	})

	it.each([
		[{}, 'Account settings'],
		[{ errorReason: 'AUTHENTICATION_WRONG_PASSWORD' }, 'Change password'],
		[{ errorReason: 'AUTHENTICATION_WRONG_PASSWORD', authMethod: 'xoauth2' }, 'Reconnect to Mailbox'],
		[{ errorReason: 'AUTHENTICATION_DENIED' }, 'Change password'],
		[{ errorReason: 'AUTHENTICATION' }, 'Change password'],
		[{ errorReason: 'AUTHORIZATION' }, 'Account settings'],
		[{ errorReason: 'CONNECTION_ERROR' }, 'Account settings'],
		[{ errorReason: 'OTHER' }, 'Account settings'],
	])('offers the matching fix for %o', async (account, label) => {
		store.showSettingsForAccountMutation = vi.fn()
		const view = mountNavigation({ error: true, ...account })

		const button = view.find('.mail-navigation__error-message button')
		await button.trigger('click')

		expect(button.text()).toBe(label)
		expect(store.showSettingsForAccountMutation).toHaveBeenCalledWith(13, 'mail-server')
	})

	it.each([
		[{}, 'Connection failed. Please verify your information and try again'],
		[{ errorReason: 'AUTHENTICATION_WRONG_PASSWORD' }, 'IMAP username or password is wrong'],
		[{ errorReason: 'AUTHENTICATION_WRONG_PASSWORD', authMethod: 'xoauth2' }, 'IMAP authentication error'],
		[{ errorReason: 'AUTHENTICATION_DENIED' }, 'IMAP server denied authentication'],
		[{ errorReason: 'AUTHENTICATION' }, 'IMAP authentication error'],
		[{ errorReason: 'AUTHORIZATION' }, 'IMAP server denied authentication'],
		[{ errorReason: 'CONNECTION_ERROR' }, 'IMAP server is not reachable'],
		[{ errorReason: 'OTHER' }, 'IMAP connection failed'],
	])('names why the account %o cannot connect', (account, message) => {
		const view = mountNavigation({ error: true, ...account })

		expect(view.find('.mail-navigation__error-message span').text()).toContain(message)
	})

	it.each([
		['a disabled account', {}],
		['a disabled account with a connection error', { error: true }],
	])('shows a hint instead of the folders of %s', (name, account) => {
		const view = mountNavigation({ isDisabled: true, ...account })

		expect(folders(view)).toEqual([])
		expect(view.find('.mail-navigation__error-message').text()).toContain('Please login using a password to enable this account.')
		expect(view.findAll('.mail-navigation__error-message')).toHaveLength(1)
	})
})
