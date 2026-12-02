/**
 * SPDX-FileCopyrightText: 2022 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { shallowMount } from '@vue/test-utils'
import { createPinia } from 'pinia'
import AccountForm from '../../../components/AccountForm.vue'
import Nextcloud from '../../../mixins/Nextcloud.js'
import { queryIspdb, queryMx, testConnectivity } from '../../../service/AutoConfigService.js'
import useMainStore from '../../../store/mainStore.js'

const pinia = createPinia()

vi.mock('../../../service/AutoConfigService.js')

describe('AccountForm', () => {
	let save
	let store
	let view

	beforeEach(() => {
		save = vi.fn()

		view = shallowMount(AccountForm, {
			props: {
				displayName: 'Tom Turbo',
				email: 'tom@tom.turbo',
				save,
			},
			global: {
				mixins: [Nextcloud],
				plugins: [pinia],
			},
		})

		store = useMainStore()
		store.googleOauthUrl = 'https://google.oauth'
	})

	afterEach(() => {
		vi.restoreAllMocks()
	})

	it('uses name and email from nextcloud account', () => {
		expect(view.vm.accountName).toBe('Tom Turbo')
		expect(view.vm.emailAddress).toBe('tom@tom.turbo')
	})

	it('applies server ISP DB config', async () => {
		queryIspdb.mockImplementation(() => Promise.resolve({
			imapConfig: {
				host: 'imap.tom.turbo',
				port: 993,
				security: 'ssl',
				username: 'tom',
			},
			smtpConfig: {
				host: 'smtp.tom.turbo',
				port: 465,
				security: 'ssl',
				username: 'tom',
			},
		}))

		view.vm.autoConfig.password = 'secret'
		const detected = await view.vm.detectConfig()

		expect(queryIspdb).toHaveBeenCalled()
		expect(queryMx).not.toHaveBeenCalled()
		expect(detected).toBe(true)
		expect(view.vm.manualConfig.imapUser).toBe('tom')
		expect(view.vm.manualConfig.imapHost).toBe('imap.tom.turbo')
		expect(view.vm.manualConfig.imapPort).toBe(993)
		expect(view.vm.manualConfig.imapSslMode).toBe('ssl')
		expect(view.vm.manualConfig.imapPassword).toBe('secret')
		expect(view.vm.manualConfig.smtpUser).toBe('tom')
		expect(view.vm.manualConfig.smtpHost).toBe('smtp.tom.turbo')
		expect(view.vm.manualConfig.smtpPort).toBe(465)
		expect(view.vm.manualConfig.smtpSslMode).toBe('ssl')
		expect(view.vm.manualConfig.smtpPassword).toBe('secret')
	})

	it('fails to find auto config', async () => {
		queryIspdb.mockImplementation(() => Promise.resolve(undefined))
		queryMx.mockImplementation(() => Promise.resolve(['mx.tom.turbo']))
		testConnectivity.mockImplementation(() => Promise.resolve(false))

		view.vm.autoConfig.password = 'secret'
		const detected = await view.vm.detectConfig()

		expect(queryIspdb).toHaveBeenCalled()
		expect(queryMx).toHaveBeenCalled()
		expect(testConnectivity).toHaveBeenCalledTimes(4)
		expect(detected).toBe(false)
		expect(view.vm.error).not.toBe(null)
	})

	it('applies server MX config', async () => {
		queryIspdb.mockImplementation(() => Promise.resolve(undefined))
		queryMx.mockImplementation(() => Promise.resolve(['mx.tom.turbo']))
		testConnectivity.mockImplementation((host, port) => Promise.resolve(host === 'mx.tom.turbo' && [993, 465].includes(port)))

		view.vm.autoConfig.password = 'secret'
		const detected = await view.vm.detectConfig()

		expect(queryIspdb).toHaveBeenCalled()
		expect(queryMx).toHaveBeenCalled()
		expect(testConnectivity).toHaveBeenCalledTimes(4)
		expect(detected).toBe(true)
		expect(view.vm.manualConfig.imapUser).toBe('tom@tom.turbo')
		expect(view.vm.manualConfig.imapHost).toBe('mx.tom.turbo')
		expect(view.vm.manualConfig.imapPort).toBe(993)
		expect(view.vm.manualConfig.imapSslMode).toBe('ssl')
		expect(view.vm.manualConfig.imapPassword).toBe('secret')
		expect(view.vm.manualConfig.smtpUser).toBe('tom@tom.turbo')
		expect(view.vm.manualConfig.smtpHost).toBe('mx.tom.turbo')
		expect(view.vm.manualConfig.smtpPort).toBe(465)
		expect(view.vm.manualConfig.smtpSslMode).toBe('ssl')
		expect(view.vm.manualConfig.smtpPassword).toBe('secret')
	})

	describe('SMTP user of an OAuth account', () => {
		beforeEach(() => {
			view.vm.manualConfig.imapHost = 'imap.gmail.com'
			view.vm.manualConfig.smtpUser = 'tom@tom.turbo'
		})

		it('follows a changed email address', async () => {
			view.vm.emailAddress = 'tom@turbo.example'
			await view.vm.$nextTick()

			expect(view.vm.manualConfig.smtpUser).toBe('tom@turbo.example')
		})

		it('keeps an explicitly set value when the email address changes', async () => {
			view.vm.manualConfig.smtpUser = 'delegate@tom.turbo'

			view.vm.emailAddress = 'tom@turbo.example'
			await view.vm.$nextTick()

			expect(view.vm.manualConfig.smtpUser).toBe('delegate@tom.turbo')
		})

		it('is not overwritten by the IMAP user', () => {
			view.vm.manualConfig.imapUser = 'tom'

			view.vm.syncCredentials()

			expect(view.vm.manualConfig.smtpUser).toBe('tom@tom.turbo')
		})
	})

	it('copies the IMAP user to the SMTP user of a password account', () => {
		view.vm.manualConfig.imapHost = 'imap.tom.turbo'
		view.vm.manualConfig.imapUser = 'tom'

		view.vm.syncCredentials()

		expect(view.vm.manualConfig.smtpUser).toBe('tom')
	})

	it('prefills a missing SMTP user with the email address', async () => {
		view.vm.manualConfig.smtpUser = null

		view.vm.mode = 'manual'
		await view.vm.$nextTick()

		expect(view.vm.manualConfig.smtpUser).toBe('tom@tom.turbo')
	})

	describe('rate limited login', () => {
		const hint = 'Too many failed login attempts with these credentials. Please check them or try again later.'

		beforeEach(() => {
			view.vm.mode = 'manual'
			Object.assign(view.vm.manualConfig, {
				imapHost: 'imap.tom.turbo',
				imapPort: 993,
				imapUser: 'tom',
				imapPassword: 'secret',
				smtpHost: 'smtp.tom.turbo',
				smtpPort: 465,
				smtpUser: 'tom',
				smtpPassword: 'secret',
			})
		})

		it.each([
			[true, true],
			[undefined, false],
		])('adds a hint to a refused login that was rate limited (rateLimited: %s)', async (rateLimited, hinted) => {
			vi.spyOn(store, 'startAccountSetup')
				.mockRejectedValue({ data: { error: 'AUTHENTICATION_WRONG_PASSWORD', service: 'IMAP', rateLimited } })

			await view.vm.onSubmit()
			await view.vm.$nextTick()

			expect(view.vm.feedback).toBe('IMAP username or password is wrong')
			expect(view.text().includes(hint)).toBe(hinted)
		})

		it('drops the hint with the next attempt', async () => {
			vi.spyOn(store, 'startAccountSetup')
				.mockRejectedValue({ data: { error: 'AUTHENTICATION_WRONG_PASSWORD', service: 'IMAP', rateLimited: true } })
			await view.vm.onSubmit()
			await view.vm.$nextTick()
			expect(view.text()).toContain(hint)
			queryIspdb.mockResolvedValueOnce(undefined)
			queryMx.mockResolvedValueOnce([])
			view.vm.mode = 'auto'
			view.vm.autoConfig.password = 'secret'

			await view.vm.onSubmit()
			await view.vm.$nextTick()

			expect(view.vm.feedback).toBe('Configuration discovery failed. Please use the manual settings')
			expect(view.text()).not.toContain(hint)
		})
	})
})
