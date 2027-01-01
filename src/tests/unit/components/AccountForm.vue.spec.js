/*!
 * SPDX-FileCopyrightText: 2022 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { shallowMount } from '@vue/test-utils'
import { createPinia } from 'pinia'
import AccountForm from '../../../components/AccountForm.vue'
import { POPUP_MESSAGE_DONE } from '../../../integration/oauth.js'
import Nextcloud from '../../../mixins/Nextcloud.js'
import { discover, DiscoveryError } from '../../../service/DiscoveryService.ts'
import useMainStore from '../../../store/mainStore.js'

const pinia = createPinia()

vi.mock('../../../service/DiscoveryService.ts', async (importOriginal) => ({
	...await importOriginal(),
	discover: vi.fn(),
}))

vi.mock('../../../service/OauthStateService.js', () => ({
	generateOauthState: vi.fn().mockResolvedValue('state'),
}))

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

	describe('SMTP user of an OAuth account', () => {
		beforeEach(() => {
			view.vm.imapConfig.imapHost = 'imap.gmail.com'
			view.vm.imapConfig.smtpUser = 'tom@tom.turbo'
		})

		it('follows a changed email address', async () => {
			view.vm.emailAddress = 'tom@turbo.example'
			await view.vm.$nextTick()

			expect(view.vm.imapConfig.smtpUser).toBe('tom@turbo.example')
		})

		it('keeps an explicitly set value when the email address changes', async () => {
			view.vm.imapConfig.smtpUser = 'delegate@tom.turbo'

			view.vm.emailAddress = 'tom@turbo.example'
			await view.vm.$nextTick()

			expect(view.vm.imapConfig.smtpUser).toBe('delegate@tom.turbo')
		})
	})

	describe('auto setup without a password', () => {
		afterEach(() => {
			store.googleOauthUrl = 'https://google.oauth'
			store.microsoftOauthUrl = null
		})

		it.each([
			['Google', 'https://google.oauth', null],
			['Microsoft', null, 'https://microsoft.oauth'],
			['Google and Microsoft', 'https://google.oauth', 'https://microsoft.oauth'],
		])('can be submitted when %s OAuth is configured', (provider, googleOauthUrl, microsoftOauthUrl) => {
			store.googleOauthUrl = googleOauthUrl
			store.microsoftOauthUrl = microsoftOauthUrl

			expect(view.vm.isDisabledAuto).toBe(false)
		})

		it('needs a password when no OAuth provider is configured', () => {
			store.googleOauthUrl = null
			store.microsoftOauthUrl = null

			expect(view.vm.isDisabledAuto).toBe(true)
		})

		it('can be submitted for an OIDC account when no OAuth provider is configured', () => {
			store.googleOauthUrl = null
			store.microsoftOauthUrl = null
			view.vm.oidcProviders = [{ name: 'IdP', emailDomain: 'tom.turbo' }]

			expect(view.vm.isDisabledAuto).toBe(false)
		})
	})

	describe('auto mode for an existing account', () => {
		let existing

		beforeEach(async () => {
			existing = shallowMount(AccountForm, {
				props: {
					displayName: 'Tom Turbo',
					email: 'tom@tom.turbo',
					account: {
						id: 7,
						emailAddress: 'tom@tom.turbo',
						imapHost: 'imap.tom.turbo',
						imapUser: 'tom@tom.turbo',
						smtpHost: 'smtp.tom.turbo',
						smtpUser: 'tom@tom.turbo',
					},
				},
				global: {
					mixins: [Nextcloud],
					plugins: [pinia],
				},
			})
			existing.vm.mode = 'auto'
			await existing.vm.$nextTick()
		})

		afterEach(() => {
			store.googleOauthUrl = 'https://google.oauth'
			store.microsoftOauthUrl = null
		})

		it.each([
			['Google', 'https://google.oauth', null],
			['Microsoft', null, 'https://microsoft.oauth'],
			['no', null, null],
		])('needs a password when %s OAuth is configured', (provider, googleOauthUrl, microsoftOauthUrl) => {
			store.googleOauthUrl = googleOauthUrl
			store.microsoftOauthUrl = microsoftOauthUrl

			expect(existing.vm.isDisabledAuto).toBe(true)
		})

		it('can be saved once the password is entered', () => {
			store.microsoftOauthUrl = 'https://microsoft.oauth'
			existing.vm.autoConfig.password = 'secret'

			expect(existing.vm.isDisabledAuto).toBe(false)
		})
	})

	it('prefills a missing SMTP user with the email address', async () => {
		view.vm.imapConfig.smtpUser = null

		view.vm.mode = 'manual'
		await view.vm.$nextTick()

		expect(view.vm.imapConfig.smtpUser).toBe('tom@tom.turbo')
	})

	it.each([
		[{ error: 'AUTHENTICATION_WRONG_PASSWORD', service: 'SMTP' }, 'SMTP username or password is wrong'],
		[{ error: 'CONNECTION_ERROR', service: 'IMAP' }, 'IMAP server is not reachable'],
		[{ error: 'AUTHENTICATION_DENIED', service: 'JMAP' }, 'JMAP server denied authentication'],
		[{ error: 'ACCOUNT_EXISTS' }, 'Account already exists'],
		[{}, 'There was an error while setting up your account'],
	])('names why the account %o could not be saved', async (data, feedback) => {
		view.vm.mode = 'manual'
		Object.assign(view.vm.imapConfig, {
			imapHost: 'imap.tom.turbo',
			imapPort: 993,
			imapUser: 'tom',
			imapPassword: 'secret',
			smtpHost: 'smtp.tom.turbo',
			smtpPort: 465,
			smtpUser: 'tom',
			smtpPassword: 'secret',
		})
		vi.spyOn(store, 'startAccountSetup').mockRejectedValue({ data })

		await view.vm.onSubmit()

		expect(view.vm.feedback).toBe(feedback)
	})

	it('reports a blocked authorization pop-up and removes the temporary account', async () => {
		const account = { id: 13, emailAddress: 'tom@tom.turbo' }
		view.vm.mode = 'manual'
		Object.assign(view.vm.imapConfig, {
			imapHost: 'imap.gmail.com',
			imapPort: 993,
			imapUser: 'tom@tom.turbo',
			smtpHost: 'smtp.gmail.com',
			smtpPort: 465,
			smtpUser: 'tom@tom.turbo',
		})
		vi.spyOn(store, 'startAccountSetup').mockResolvedValue(account)
		vi.spyOn(store, 'deleteAccount').mockResolvedValue()
		vi.spyOn(window, 'open').mockReturnValue(null)

		await view.vm.onSubmit()

		expect(window.open).toHaveBeenCalledTimes(1)
		expect(store.deleteAccount).toHaveBeenCalledWith(account)
		expect(view.vm.feedback).toBe('Authorization pop-up blocked. Allow pop-ups for this site and try again.')
	})

	describe('rate limited login', () => {
		const hint = 'Too many failed login attempts with these credentials. Please check them or try again later.'

		beforeEach(() => {
			view.vm.mode = 'manual'
			Object.assign(view.vm.imapConfig, {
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
			discover.mockResolvedValueOnce(undefined)
			view.vm.mode = 'auto'
			view.vm.autoConfig.password = 'secret'

			await view.vm.onSubmit()
			await view.vm.$nextTick()

			expect(view.vm.feedback).toBe('Configuration discovery failed. Please use the manual settings')
			expect(view.text()).not.toContain(hint)
		})
	})
})

describe('AccountForm with JMAP', () => {
	let store

	const mount = (props = {}) => shallowMount(AccountForm, {
		props: {
			displayName: 'Tom Turbo',
			email: 'tom@tom.turbo',
			...props,
		},
		global: {
			mixins: [Nextcloud],
			plugins: [pinia],
		},
	})

	beforeEach(() => {
		store = useMainStore()
		store.googleOauthUrl = undefined
		store.microsoftOauthUrl = undefined
	})

	it('creates a JMAP account without SMTP settings', async () => {
		const account = { id: 7, emailAddress: 'tom@tom.turbo' }
		vi.spyOn(store, 'startAccountSetup').mockResolvedValue(account)
		vi.spyOn(store, 'finishAccountSetup').mockResolvedValue(account)
		const view = mount()
		view.vm.mode = 'manual'
		view.vm.protocol = 'jmap'
		await view.vm.$nextTick()
		view.vm.jmapConfig.host = ' jmap.tom.turbo '
		view.vm.jmapConfig.password = 'secret'

		await view.vm.onSubmit()

		expect(store.startAccountSetup).toHaveBeenCalledWith({
			protocol: 'jmap',
			accountName: 'Tom Turbo',
			emailAddress: 'tom@tom.turbo',
			imapHost: 'jmap.tom.turbo',
			imapPort: 443,
			imapSslMode: 'yes',
			imapUser: 'tom@tom.turbo',
			imapPassword: 'secret',
			path: null,
			authMethod: 'password',
			classificationEnabled: true,
		})
		expect(view.emitted('accountCreated')).toEqual([[account]])
	})

	it('requires a password to create a JMAP account', async () => {
		const view = mount()
		view.vm.mode = 'manual'
		view.vm.protocol = 'jmap'
		view.vm.jmapConfig.host = 'jmap.tom.turbo'
		view.vm.jmapConfig.user = 'tom'

		expect(view.vm.isDisabledManual).toBe(true)

		view.vm.jmapConfig.password = 'secret'

		expect(view.vm.isDisabledManual).toBe(false)
	})

	it('never uses OAuth for JMAP', () => {
		store.googleOauthUrl = 'https://google.oauth'
		const view = mount()
		view.vm.imapConfig.imapHost = 'imap.gmail.com'
		view.vm.mode = 'manual'
		view.vm.protocol = 'jmap'

		expect(view.vm.isGoogleAccount).toBe(false)
		expect(view.vm.useOauth).toBe(false)
	})

	it('updates a JMAP account and keeps the stored password', async () => {
		const account = {
			id: 7,
			protocol: 'jmap',
			imapHost: 'jmap.tom.turbo',
			imapPort: 8443,
			imapSslMode: 'yes',
			imapUser: 'tom',
			path: '/jmap/session',
			classificationEnabled: false,
		}
		vi.spyOn(store, 'updateAccount').mockResolvedValue(account)
		const view = mount({ account })

		expect(view.vm.isJmap).toBe(true)
		expect(view.vm.jmapConfig.port).toBe(8443)
		expect(view.vm.jmapConfig.path).toBe('/jmap/session')

		await view.vm.onSubmit()

		expect(store.updateAccount).toHaveBeenCalledWith({
			protocol: 'jmap',
			accountId: 7,
			accountName: 'Tom Turbo',
			emailAddress: 'tom@tom.turbo',
			imapHost: 'jmap.tom.turbo',
			imapPort: 8443,
			imapSslMode: 'yes',
			imapUser: 'tom',
			path: '/jmap/session',
			authMethod: 'password',
			classificationEnabled: false,
		})
	})
})

describe('AccountForm auto discovery', () => {
	let store

	const endpoint = (host, port) => ({ host, port, security: 'ssl', username: 'tom@tom.turbo' })
	const jmapEvent = {
		type: 'candidate',
		protocol: 'jmap',
		source: 'well-known',
		config: { jmap: { endpoint: endpoint('jmap.tom.turbo', 443), path: '/.well-known/jmap', authentication: ['password'] } },
	}
	const imapEvent = {
		type: 'candidate',
		protocol: 'imap',
		source: 'autoconfig',
		config: { imap: { incoming: endpoint('imap.tom.turbo', 993), outgoing: endpoint('smtp.tom.turbo', 465) } },
	}
	const connectionFailure = (service, error = 'AUTHENTICATION_WRONG_PASSWORD') => ({ data: { error, service } })

	const mount = () => {
		const view = shallowMount(AccountForm, {
			props: {
				displayName: 'Tom Turbo',
				email: 'tom@tom.turbo',
			},
			global: {
				mixins: [Nextcloud],
				plugins: [pinia],
			},
		})
		view.vm.autoConfig.password = 'secret'
		return view
	}

	const discovers = (...events) => discover.mockImplementation(async (email, onEvent) => {
		for (const event of events) {
			onEvent(event)
		}
	})

	beforeEach(() => {
		store = useMainStore()
		store.googleOauthUrl = undefined
		store.microsoftOauthUrl = undefined
		discover.mockReset()
	})

	it('creates the account with the only usable candidate without asking', async () => {
		const account = { id: 7, emailAddress: 'tom@tom.turbo' }
		discovers(jmapEvent)
		vi.spyOn(store, 'startAccountSetup').mockResolvedValue(account)
		vi.spyOn(store, 'finishAccountSetup').mockResolvedValue(account)
		const view = mount()

		await view.vm.onSubmit()

		expect(discover).toHaveBeenCalledWith('tom@tom.turbo', expect.any(Function), expect.any(AbortSignal))
		expect(view.vm.discoveryChoices).toEqual([])
		expect(store.startAccountSetup).toHaveBeenCalledTimes(1)
		expect(store.startAccountSetup.mock.calls[0][0]).toMatchObject({ protocol: 'jmap', imapHost: 'jmap.tom.turbo', imapSslMode: 'yes', imapPassword: 'secret' })
		expect(view.emitted('accountCreated')).toEqual([[account]])
		expect(view.vm.discoveryProgress).toBe(null)
	})

	it('lets the user choose when both protocols are found', async () => {
		const account = { id: 7, emailAddress: 'tom@tom.turbo' }
		discovers(imapEvent, jmapEvent)
		vi.spyOn(store, 'startAccountSetup').mockResolvedValue(account)
		vi.spyOn(store, 'finishAccountSetup').mockResolvedValue(account)
		const view = mount()

		const submit = view.vm.onSubmit()
		await vi.waitFor(() => expect(view.vm.discoveryChoices).toHaveLength(2))
		await view.vm.$nextTick()

		const progress = view.findComponent({ name: 'AccountFormDiscoveryProgress' })
		expect(progress.props('choices')).toEqual(['jmap', 'imap'])
		expect(store.startAccountSetup).not.toHaveBeenCalled()

		progress.vm.$emit('choose', 'imap')
		await submit

		expect(store.startAccountSetup).toHaveBeenCalledTimes(1)
		expect(store.startAccountSetup.mock.calls[0][0]).toMatchObject({ imapHost: 'imap.tom.turbo', smtpHost: 'smtp.tom.turbo', imapPassword: 'secret', smtpPassword: 'secret' })
		expect(store.startAccountSetup.mock.calls[0][0].protocol).toBeUndefined()
		expect(view.emitted('accountCreated')).toEqual([[account]])
		expect(view.vm.discoveryChoices).toEqual([])
	})

	it('hides the inputs and shows the progress while discovering', async () => {
		let failSetup
		discovers(jmapEvent)
		vi.spyOn(store, 'startAccountSetup').mockReturnValueOnce(new Promise((resolve, reject) => {
			failSetup = reject
		}))
		const view = mount()

		const submit = view.vm.onSubmit()
		await vi.waitFor(() => expect(store.startAccountSetup).toHaveBeenCalled())
		await view.vm.$nextTick()

		expect(view.find('.account-form__fields').attributes('style')).toContain('display: none')
		const progress = view.findComponent({ name: 'AccountFormDiscoveryProgress' })
		expect(progress.props('email')).toBe('tom@tom.turbo')
		expect(progress.props('message')).toBe('Testing authentication')

		failSetup(connectionFailure('JMAP'))
		await submit
		await view.vm.$nextTick()

		expect(view.find('.account-form__fields').attributes('style')).not.toContain('display: none')
		expect(view.findComponent({ name: 'AccountFormDiscoveryProgress' }).exists()).toBe(false)
	})

	it('switches to manual mode with the candidate when it fails to connect', async () => {
		discovers(jmapEvent)
		vi.spyOn(store, 'startAccountSetup').mockRejectedValueOnce(connectionFailure('JMAP'))
		const view = mount()

		await view.vm.onSubmit()

		expect(store.startAccountSetup).toHaveBeenCalledTimes(1)
		expect(view.vm.mode).toBe('manual')
		expect(view.vm.protocol).toBe('jmap')
		expect(view.vm.jmapConfig.host).toBe('jmap.tom.turbo')
		expect(view.vm.feedback).toBe('JMAP username or password is wrong')
	})

	it('stays in auto mode after an unrelated error', async () => {
		discovers(imapEvent)
		vi.spyOn(store, 'startAccountSetup').mockRejectedValueOnce(new Error('server error'))
		const view = mount()

		await view.vm.onSubmit()

		expect(store.startAccountSetup).toHaveBeenCalledTimes(1)
		expect(view.vm.mode).toBe('auto')
		expect(view.vm.feedback).toBe('There was an error while setting up your account')
	})

	it('reports when nothing was discovered', async () => {
		discovers({ type: 'complete', protocol: 'jmap', found: false }, { type: 'complete', protocol: 'imap', found: false })
		vi.spyOn(store, 'startAccountSetup')
		const view = mount()

		await view.vm.onSubmit()

		expect(store.startAccountSetup).not.toHaveBeenCalled()
		expect(view.vm.mode).toBe('auto')
		expect(view.vm.feedback).toBe('Configuration discovery failed. Please use the manual settings')
	})

	it('fills the manual form with a candidate that needs more input', async () => {
		discovers({ ...imapEvent, config: { imap: { incoming: endpoint('imap.tom.turbo', 993), outgoing: null } } })
		vi.spyOn(store, 'startAccountSetup')
		const view = mount()

		await view.vm.onSubmit()

		expect(store.startAccountSetup).not.toHaveBeenCalled()
		expect(view.vm.mode).toBe('manual')
		expect(view.vm.imapConfig.imapHost).toBe('imap.tom.turbo')
		expect(view.vm.imapConfig.smtpHost).toBe('')
	})

	it('reports a rate limited discovery', async () => {
		discover.mockRejectedValue(new DiscoveryError('Discovery failed with status 429', 429))
		const view = mount()

		await view.vm.onSubmit()

		expect(view.vm.feedback).toBe('Configuration discovery temporarily not available. Please try again later.')
	})

	describe('OAuth sign-in', () => {
		const microsoftEvent = {
			type: 'candidate',
			protocol: 'imap',
			source: 'autoconfig',
			config: { imap: { incoming: endpoint('outlook.office365.com', 993), outgoing: endpoint('smtp.office365.com', 587) } },
		}
		const microsoftOauthUrl = 'https://login.microsoft/authorize?state=_state_&login_hint=_email_'
		const signInUrl = 'https://login.microsoft/authorize?state=state&login_hint=tom%40tom.turbo'

		const consentWindow = () => {
			const popup = { closed: false, location: { href: '' }, focus: vi.fn() }
			popup.close = vi.fn(() => {
				popup.closed = true
			})
			return popup
		}

		const waitForSignIn = async (view) => {
			await vi.waitFor(() => expect(view.vm.signInLabel).not.toBe(''))
			await view.vm.$nextTick()
			return view.findComponent({ name: 'AccountFormDiscoveryProgress' })
		}

		beforeEach(() => {
			store.microsoftOauthUrl = microsoftOauthUrl
		})

		afterEach(() => {
			vi.restoreAllMocks()
		})

		it('opens the pop-up from the sign-in button after discovery', async () => {
			const account = { id: 7, emailAddress: 'tom@tom.turbo' }
			const popup = consentWindow()
			discovers(microsoftEvent)
			vi.spyOn(store, 'startAccountSetup').mockResolvedValue(account)
			vi.spyOn(store, 'finishAccountSetup').mockResolvedValue(account)
			vi.spyOn(window, 'open').mockReturnValue(popup)
			const view = mount()

			const submit = view.vm.onSubmit()
			const progress = await waitForSignIn(view)

			expect(progress.props('signInLabel')).toBe('Sign in with Microsoft')
			expect(store.startAccountSetup).not.toHaveBeenCalled()
			expect(window.open).not.toHaveBeenCalled()

			progress.vm.$emit('signIn')

			expect(window.open).toHaveBeenCalledWith('', expect.any(String), expect.any(String))
			await vi.waitFor(() => expect(popup.location.href).toBe(signInUrl))
			window.dispatchEvent(new MessageEvent('message', { data: POPUP_MESSAGE_DONE }))
			await submit

			expect(window.open).toHaveBeenCalledTimes(1)
			expect(store.startAccountSetup.mock.calls[0][0]).toMatchObject({ imapHost: 'outlook.office365.com', authMethod: 'xoauth2' })
			expect(view.emitted('accountCreated')).toEqual([[account]])
			expect(view.vm.signInLabel).toBe('')
		})

		it('signs in with Google in the pop-up opened by the button', async () => {
			const account = { id: 7, emailAddress: 'tom@tom.turbo' }
			const popup = consentWindow()
			store.googleOauthUrl = 'https://accounts.google/auth?state=_state_&login_hint=_email_'
			discovers({
				...microsoftEvent,
				config: { imap: { incoming: endpoint('imap.gmail.com', 993), outgoing: endpoint('smtp.gmail.com', 465) } },
			})
			vi.spyOn(store, 'startAccountSetup').mockResolvedValue(account)
			vi.spyOn(store, 'finishAccountSetup').mockResolvedValue(account)
			vi.spyOn(window, 'open').mockReturnValue(popup)
			const view = mount()

			const submit = view.vm.onSubmit()
			const progress = await waitForSignIn(view)

			expect(progress.props('signInLabel')).toBe('Sign in with Google')
			expect(store.startAccountSetup).not.toHaveBeenCalled()

			progress.vm.$emit('signIn')
			await vi.waitFor(() => expect(popup.location.href).toBe('https://accounts.google/auth?state=state&login_hint=tom%40tom.turbo'))
			window.dispatchEvent(new MessageEvent('message', { data: POPUP_MESSAGE_DONE }))
			await submit

			expect(window.open).toHaveBeenCalledTimes(1)
			expect(view.emitted('accountCreated')).toEqual([[account]])
		})

		it('reports a blocked pop-up without creating an account', async () => {
			discovers(microsoftEvent)
			vi.spyOn(store, 'startAccountSetup').mockResolvedValue({ id: 7, emailAddress: 'tom@tom.turbo' })
			vi.spyOn(window, 'open').mockReturnValue(null)
			const view = mount()

			const submit = view.vm.onSubmit()
			const progress = await waitForSignIn(view)
			progress.vm.$emit('signIn')
			await submit

			expect(store.startAccountSetup).not.toHaveBeenCalled()
			expect(view.vm.feedback).toBe('Authorization pop-up blocked. Allow pop-ups for this site and try again.')
		})

		it('closes the pop-up when the account cannot be created', async () => {
			const popup = consentWindow()
			discovers(microsoftEvent)
			vi.spyOn(store, 'startAccountSetup').mockRejectedValue(new Error('server error'))
			vi.spyOn(window, 'open').mockReturnValue(popup)
			const view = mount()

			const submit = view.vm.onSubmit()
			const progress = await waitForSignIn(view)
			progress.vm.$emit('signIn')
			await submit

			expect(popup.close).toHaveBeenCalled()
			expect(popup.location.href).toBe('')
			expect(view.vm.feedback).toBe('There was an error while setting up your account')
		})

		it('stops when the pop-up is closed while the account is being created', async () => {
			const account = { id: 7, emailAddress: 'tom@tom.turbo' }
			const popup = consentWindow()
			discovers(microsoftEvent)
			vi.spyOn(store, 'startAccountSetup').mockImplementation(async () => {
				popup.close()
				return account
			})
			vi.spyOn(store, 'finishAccountSetup')
			vi.spyOn(store, 'deleteAccount').mockResolvedValue()
			vi.spyOn(window, 'open').mockReturnValue(popup)
			const view = mount()

			const submit = view.vm.onSubmit()
			const progress = await waitForSignIn(view)
			progress.vm.$emit('signIn')
			await submit

			expect(popup.location.href).toBe('')
			expect(store.deleteAccount).toHaveBeenCalledWith(account)
			expect(store.finishAccountSetup).not.toHaveBeenCalled()
			expect(view.vm.feedback).toBe('Authorization pop-up closed')
		})

		it('asks to reconnect an existing account before updating it', async () => {
			const account = {
				id: 7,
				protocol: 'imap',
				emailAddress: 'tom@tom.turbo',
				imapHost: 'outlook.office365.com',
				imapPort: 993,
				imapSslMode: 'ssl',
				imapUser: 'tom@tom.turbo',
				smtpHost: 'smtp.office365.com',
				smtpPort: 587,
				smtpSslMode: 'tls',
				smtpUser: 'tom@tom.turbo',
			}
			const popup = consentWindow()
			discovers(microsoftEvent)
			vi.spyOn(store, 'updateAccount').mockResolvedValue(account)
			vi.spyOn(window, 'open').mockReturnValue(popup)
			const view = shallowMount(AccountForm, {
				props: { displayName: 'Tom Turbo', email: 'tom@tom.turbo', account },
				global: { mixins: [Nextcloud], plugins: [pinia] },
			})
			view.vm.mode = 'auto'
			view.vm.autoConfig.password = 'secret'

			const submit = view.vm.onSubmit()
			const progress = await waitForSignIn(view)

			expect(progress.props('signInLabel')).toBe('Reconnect Microsoft account')
			expect(store.updateAccount).not.toHaveBeenCalled()

			progress.vm.$emit('signIn')
			await vi.waitFor(() => expect(popup.location.href).toBe(signInUrl))
			window.dispatchEvent(new MessageEvent('message', { data: POPUP_MESSAGE_DONE }))
			await submit

			expect(store.updateAccount).toHaveBeenCalledTimes(1)
			expect(view.vm.feedback).toBe('Account updated')
		})

		it('continues without a sign-in step when the provider has no OAuth configured', async () => {
			const account = { id: 7, emailAddress: 'tom@tom.turbo' }
			store.microsoftOauthUrl = undefined
			discovers(microsoftEvent)
			vi.spyOn(store, 'startAccountSetup').mockResolvedValue(account)
			vi.spyOn(store, 'finishAccountSetup').mockResolvedValue(account)
			vi.spyOn(window, 'open')
			const view = mount()

			await view.vm.onSubmit()

			expect(window.open).not.toHaveBeenCalled()
			expect(store.startAccountSetup.mock.calls[0][0]).toMatchObject({ imapHost: 'outlook.office365.com', imapPassword: 'secret', authMethod: 'password' })
			expect(view.emitted('accountCreated')).toEqual([[account]])
		})
	})
})
