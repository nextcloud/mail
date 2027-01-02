/*!
 * SPDX-FileCopyrightText: 2022 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { showWarning } from '@nextcloud/dialogs'
import { shallowMount } from '@vue/test-utils'
import { createPinia } from 'pinia'
import { vi } from 'vitest'
import Composer from '../../../components/Composer.vue'
import Nextcloud from '../../../mixins/Nextcloud.js'
import { findRecipient } from '../../../service/AutocompleteService.js'
import { DRAFT_KEEP_ALIVE_INTERVAL } from '../../../store/constants.js'
import useMainStore from '../../../store/mainStore.js'

vi.mock('@nextcloud/dialogs', async (importOriginal) => ({
	...(await importOriginal()),
	showWarning: vi.fn(),
}))

const governanceLabelsByAccount = {}
vi.mock('../../../service/GovernanceLabelService.ts', () => ({
	getGovernanceLabels: (accountId) => governanceLabelsByAccount[accountId] ?? [],
}))

vi.mock('../../../service/AutocompleteService.js')

const pinia = createPinia()

const $route = {
	params: {
		mailboxId: '123', // String because it comes from URL params
	},
}

describe('Composer', () => {
	let store

	beforeEach(() => {
		Object.defineProperty(window, 'firstDay', {
			value: 0,
		})

		const defaultAccount = {
			id: 123,
			editorMode: 'plaintext',
			isUnified: false,
			aliases: [],
			connectionStatus: true,
			emailAddress: 'test@example.com',
			name: 'Test Account',
		}

		shallowMount(Composer, {
			props: {
				isFirstOpen: true,
				accounts: [defaultAccount],
			},
			global: {
				mixins: [Nextcloud],
				plugins: [pinia],
				mocks: {
					$route,
				},
			},
		})
		store = useMainStore()

		// Add a mailbox to the store for the route param to reference
		store.mailboxes[123] = {
			id: 123,
			databaseId: 123,
			accountId: 123,
			name: 'INBOX',
			attributes: [],
			specialUse: ['inbox'],
			envelopeLists: {},
			mailboxes: [],
		}
	})

	it('emits the recipients when one is picked', async () => {
		const view = shallowMount(Composer, {
			props: {
				isFirstOpen: true,
				accounts: [
					{
						id: 123,
						editorMode: 'plaintext',
						isUnified: false,
						aliases: [],
					},
				],
			},
			global: {
				mixins: [Nextcloud],
				mocks: {
					$route,
				},
			},
		})

		view.vm.onNewToAddr({ id: 1, email: 'test@domain.tld', label: 'test' })
		await view.vm.$nextTick()

		expect(view.emitted('update:to').at(-1)[0]).toEqual([
			expect.objectContaining({ email: 'test@domain.tld' }),
		])
	})

	describe('internal addresses', () => {
		afterEach(() => {
			vi.restoreAllMocks()
			store.savePreferenceMutation({ key: 'internal-addresses', value: 'false' })
		})

		it.each([
			['true', 1],
			['false', 0],
		])('are refreshed if external ones are highlighted: %s', (highlight, refreshes) => {
			const refresh = vi.spyOn(store, 'refreshInternalAddresses').mockResolvedValue()
			store.savePreferenceMutation({ key: 'internal-addresses', value: highlight })

			shallowMount(Composer, {
				props: {
					isFirstOpen: true,
					accounts: [
						{
							id: 123,
							editorMode: 'plaintext',
							isUnified: false,
							aliases: [],
						},
					],
				},
				global: {
					mixins: [Nextcloud],
					mocks: {
						$route,
					},
				},
			})

			expect(refresh).toHaveBeenCalledTimes(refreshes)
		})
	})

	it('does not allow clearing the sender', () => {
		const view = shallowMount(Composer, {
			props: {
				isFirstOpen: true,
				accounts: [
					{
						id: 123,
						editorMode: 'plaintext',
						isUnified: false,
						aliases: [],
					},
				],
			},
			global: {
				mixins: [Nextcloud],
				mocks: {
					$route,
				},
			},
		})

		const from = view.findAllComponents({ name: 'NcSelect' }).find((select) => select.attributes('id') === 'from')

		expect(from.props('clearable')).toBe(false)
	})

	it('shows the Cc/Bcc toggle below the recipient picker', async () => {
		const view = shallowMount(Composer, {
			props: {
				isFirstOpen: true,
				accounts: [
					{
						id: 123,
						editorMode: 'plaintext',
						isUnified: false,
						aliases: [],
					},
				],
			},
			global: {
				mixins: [Nextcloud],
				mocks: {
					$route,
				},
			},
		})

		const toggle = view.findComponent('.composer-fields__to-footer .copy-toggle')
		toggle.vm.$emit('click')
		await view.vm.$nextTick()

		expect(toggle.exists()).toBe(true)
		expect(view.find('#cc').exists()).toBe(true)
	})

	it('initializes the alias identity, signature, certificate, and reply message ID', () => {
		const alias = { id: 21, alias: 'work@example.com', name: 'Work', signature: 'Work signature', smimeCertificateId: 31 }
		const view = shallowMount(Composer, {
			props: {
				fromAccount: 456,
				fromAlias: alias.id,
				isFirstOpen: true,
				replyTo: { messageId: 'original-message', from: [{ email: 'sender@example.com' }], dateInt: 0 },
				accounts: [{
					id: 456,
					emailAddress: 'other@example.com',
					name: 'Other',
					editorMode: 'plaintext',
					connectionStatus: true,
					aliases: [alias],
				}],
			},
			global: {
				mixins: [Nextcloud],
				mocks: { $route },
			},
		})

		const data = view.vm.getMessageData()

		expect(data).toMatchObject({ accountId: 456, aliasId: 21, inReplyToMessageId: 'original-message' })
		expect(view.vm.selectedAlias).toMatchObject({
			emailAddress: alias.alias,
			signature: alias.signature,
			smimeCertificateId: alias.smimeCertificateId,
		})
	})

	it.each([456, 789])('keeps a manually selected primary address on account %s when reopening', (accountId) => {
		const accounts = [456, 789].map((id) => ({
			id,
			emailAddress: `account${id}@example.com`,
			name: `Account ${id}`,
			editorMode: 'plaintext',
			connectionStatus: true,
			aliases: id === 456 ? [{ id: 21, alias: 'work@example.com', name: 'Work' }] : [],
		}))
		for (const account of accounts) {
			store.addAccountMutation(account)
		}
		store.startComposerSessionMutation({ data: { accountId: 456, aliasId: 21 } })
		const mountComposer = () => shallowMount(Composer, {
			props: {
				accounts,
				fromAccount: store.composerMessage.data.accountId,
				fromAlias: store.composerMessage.data.aliasId,
				isFirstOpen: true,
				'onUpdate:fromAccount': (accountId) => store.patchComposerDataMutation({ accountId }),
				'onUpdate:fromAlias': (aliasId) => store.patchComposerDataMutation({ aliasId }),
			},
			global: {
				mixins: [Nextcloud],
				mocks: { $route },
				stubs: {
					TextEditor: {
						template: '<div />',
						methods: { editorExecute: vi.fn() },
					},
				},
			},
		})
		const view = mountComposer()
		const primary = view.vm.aliases.find((identity) => identity.id === accountId && identity.aliasId === null)

		view.vm.onAliasChange(primary)

		expect(store.composerMessage.data).toMatchObject({ accountId, aliasId: null })
		view.unmount()
		const reopened = mountComposer()
		expect(reopened.vm.getMessageData()).toMatchObject({ accountId, aliasId: null })
		reopened.unmount()
	})

	it('does not drop the reply message ID', () => {
		const view = shallowMount(Composer, {
			props: {
				inReplyToMessageId: 'abc123',
				isFirstOpen: true,
				accounts: [
					{
						id: 123,
						editorMode: 'plaintext',
						isUnified: false,
						aliases: [],
					},
				],
			},
			global: {
				mixins: [Nextcloud],
				mocks: {
					$route,
				},
			},
		})

		const composerData = view.vm.getMessageData()

		expect(composerData.inReplyToMessageId).toEqual('abc123')
	})

	it.each([
		['plaintext', '<div class="signature">--&nbsp;<p>&nbsp;</p><p>Jane Doe</p></div>'],
		['richtext', '<div class="signature"><p>Jane Doe</p></div>'],
	])('treats an unchanged signature as an empty body in %s mode', (editorMode, editorBody) => {
		const view = shallowMount(Composer, {
			props: {
				isFirstOpen: true,
				editorBody,
				accounts: [
					{
						id: 123,
						editorMode,
						isUnified: false,
						aliases: [],
						signature: '<p>Jane Doe</p>',
					},
				],
			},
			global: {
				mixins: [Nextcloud],
				mocks: {
					$route,
				},
			},
		})

		const composerData = view.vm.getMessageData()

		expect(composerData.bodyIsEmpty).toBe(true)
	})

	it.each([
		['plaintext', '<div class="signature">--&nbsp;<p>&nbsp;</p><p>Jane Doe<br>ACME</p></div>'],
		['richtext', '<div class="signature"><p>Jane Doe<br>ACME</p></div>'],
	])('treats an unchanged multi-line plain text signature as an empty body in %s mode', (editorMode, editorBody) => {
		const view = shallowMount(Composer, {
			props: {
				isFirstOpen: true,
				editorBody,
				accounts: [
					{
						id: 123,
						editorMode,
						isUnified: false,
						aliases: [],
						signature: 'Jane Doe\nACME',
					},
				],
			},
			global: {
				mixins: [Nextcloud],
				mocks: {
					$route,
				},
			},
		})

		const composerData = view.vm.getMessageData()

		expect(composerData.bodyIsEmpty).toBe(true)
	})

	it.each([
		['plaintext', '<div class="signature">--&nbsp;<p>&nbsp;</p><p>Jane Doe</p><p>bonjour bonjour</p></div>'],
		['richtext', '<div class="signature"><p>Jane Doe</p><p>bonjour bonjour</p></div>'],
	])('keeps text added inside the signature block in %s mode', (editorMode, editorBody) => {
		const view = shallowMount(Composer, {
			props: {
				isFirstOpen: true,
				editorBody,
				accounts: [
					{
						id: 123,
						editorMode,
						isUnified: false,
						aliases: [],
						signature: '<p>Jane Doe</p>',
					},
				],
			},
			global: {
				mixins: [Nextcloud],
				mocks: {
					$route,
				},
			},
		})

		const composerData = view.vm.getMessageData()

		expect(composerData.bodyIsEmpty).toBe(false)
	})

	it('disabled the send button', () => {
		const view = shallowMount(Composer, {
			props: {
				inReplyToMessageId: 'abc123',
				isFirstOpen: true,
				accounts: [
					{
						id: 123,
						editorMode: 'plaintext',
						isUnified: false,
						aliases: [],
					},
				],
			},
			global: {
				mixins: [Nextcloud],
				mocks: {
					$route,
				},
			},
		})

		const canSend = view.vm.canSend

		expect(canSend).toEqual(false)
	})

	it('enables the send button if data is entered', () => {
		const view = shallowMount(Composer, {
			props: {
				inReplyToMessageId: 'abc123',
				to: [
					{ label: 'test', email: 'test@domain.tld' },
				],
				isFirstOpen: true,
				accounts: [
					{
						id: 123,
						editorMode: 'plaintext',
						isUnified: false,
						aliases: [],
					},
				],
			},
			global: {
				mixins: [Nextcloud],
				mocks: {
					$route,
				},
			},
		})

		const canSend = view.vm.canSend

		expect(canSend).toEqual(true)
	})

	it('does not send while attachments block sending', async () => {
		const view = shallowMount(Composer, {
			props: {
				to: [
					{ label: 'test', email: 'test@domain.tld' },
				],
				isFirstOpen: true,
				accounts: [
					{
						id: 123,
						editorMode: 'plaintext',
						isUnified: false,
						aliases: [],
					},
				],
			},
			global: {
				mixins: [Nextcloud],
				mocks: {
					$route,
				},
			},
		})

		await view.findComponent({ name: 'ComposerAttachments' }).vm.$emit('update:blocksSending', true)
		await view.vm.onSend()

		expect(view.vm.canSend).toEqual(false)
		expect(view.emitted('send')).toBeUndefined()
	})

	it('saves the draft when the attachments change', async () => {
		const view = shallowMount(Composer, {
			props: {
				isFirstOpen: true,
				accounts: [
					{
						id: 123,
						editorMode: 'plaintext',
						isUnified: false,
						aliases: [],
					},
				],
			},
			global: {
				mixins: [Nextcloud],
				mocks: {
					$route,
				},
			},
		})
		view.vm.saveDraftDebounced = vi.fn()

		await view.findComponent({ name: 'ComposerAttachments' }).vm.$emit('update:modelValue', [{ id: 1, fileName: 'a.txt', type: 'local' }])

		expect(view.vm.saveDraftDebounced).toHaveBeenCalled()
	})

	it('should not S/MIME sign messages if there are no certs', () => {
		const view = shallowMount(Composer, {
			props: {
				isFirstOpen: true,
				accounts: [
					{
						id: 123,
						editorMode: 'plaintext',
						isUnified: false,
						aliases: [],
					},
				],
			},
			global: {
				mixins: [Nextcloud],
				mocks: {
					$route,
				},
			},
		})

		view.vm.wantsSmimeSign = false
		expect(view.vm.shouldSmimeSign).toEqual(false)

		view.vm.wantsSmimeSign = true
		expect(view.vm.shouldSmimeSign).toEqual(false)
	})

	it('should S/MIME sign messages if there are certs', () => {
		store.smimeCertificates = [{ id: 1, emailAddress: 'test@example.com', info: { emailAddress: 'test@example.com' } }]

		const view = shallowMount(Composer, {
			props: {
				isFirstOpen: true,
				accounts: [
					{
						id: 123,
						editorMode: 'plaintext',
						isUnified: false,
						aliases: [],
						smimeCertificateId: 1,
					},
				],
			},
			global: {
				mixins: [Nextcloud],
				mocks: {
					$route,
				},
			},
		})

		view.vm.wantsSmimeSign = true
		expect(view.vm.shouldSmimeSign).toEqual(true)

		view.vm.wantsSmimeSign = false
		expect(view.vm.shouldSmimeSign).toEqual(false)
	})

	it('should not S/MIME encrypt messages if there are no certs', () => {
		const view = shallowMount(Composer, {
			props: {
				isFirstOpen: true,
				accounts: [
					{
						id: 123,
						editorMode: 'plaintext',
						isUnified: false,
						aliases: [],
					},
				],
			},
			global: {
				mixins: [Nextcloud],
				mocks: {
					$route,
				},
			},
		})

		view.vm.wantsSmimeEncrypt = false
		expect(view.vm.shouldSmimeEncrypt).toEqual(false)

		view.vm.wantsSmimeEncrypt = true
		expect(view.vm.shouldSmimeEncrypt).toEqual(false)
	})

	it('should not S/MIME encrypt messages if there are missing recipient certs', () => {
		store.smimeCertificates = [{ id: 1, emailAddress: 'test@example.com', info: { emailAddress: 'test@example.com' } }]

		const view = shallowMount(Composer, {
			props: {
				isFirstOpen: true,
				to: [
					{ label: 'john', email: 'john@foo.bar' },
				],
				accounts: [
					{
						id: 123,
						editorMode: 'plaintext',
						isUnified: false,
						aliases: [],
						smimeCertificateId: 1,
					},
				],
			},
			global: {
				mixins: [Nextcloud],
				mocks: {
					$route,
				},
			},
		})

		// Simulate a recipient whose certificate is not in the store
		view.vm.selectTo = [{ email: 'john@foo.bar' }]

		view.vm.wantsSmimeEncrypt = false
		expect(view.vm.shouldSmimeEncrypt).toEqual(false)

		view.vm.wantsSmimeEncrypt = true
		expect(view.vm.shouldSmimeEncrypt).toEqual(false)
	})

	it('should S/MIME sign messages if there are certs', () => {
		store.smimeCertificates = [{ id: 1, emailAddress: 'test@example.com', info: { emailAddress: 'test@example.com' } }]

		const view = shallowMount(Composer, {
			props: {
				isFirstOpen: true,
				accounts: [
					{
						id: 123,
						editorMode: 'plaintext',
						isUnified: false,
						aliases: [],
						smimeCertificateId: 1,
					},
				],
			},
			global: {
				mixins: [Nextcloud],
				mocks: {
					$route,
				},
			},
		})

		view.vm.wantsSmimeEncrypt = true
		expect(view.vm.shouldSmimeEncrypt).toEqual(true)

		view.vm.wantsSmimeEncrypt = false
		expect(view.vm.shouldSmimeEncrypt).toEqual(false)
	})

	it('generate title for submit button', () => {
		const view = shallowMount(Composer, {
			props: {
				isFirstOpen: true,
				accounts: [
					{
						id: 123,
						editorMode: 'plaintext',
						isUnified: false,
						aliases: [],
					},
				],
			},
			global: {
				mixins: [Nextcloud],
				mocks: {
					$route,
				},
			},
		})

		expect(view.vm.submitButtonTitle).toEqual('Send')

		view.vm.wantsSmimeEncrypt = true
		expect(view.vm.submitButtonTitle).toEqual('Encrypt with S/MIME and send')

		view.vm.wantsSmimeEncrypt = false
		view.vm.mailvelope.available = true
		view.vm.encrypt = true

		expect(view.vm.submitButtonTitle).toEqual('Encrypt with Mailvelope and send')
	})

	it('generate title for submit button (send later)', () => {
		const view = shallowMount(Composer, {
			props: {
				isFirstOpen: true,
				accounts: [
					{
						id: 123,
						editorMode: 'plaintext',
						isUnified: false,
						aliases: [],
					},
				],
			},
			global: {
				mixins: [Nextcloud],
				mocks: {
					$route,
				},
			},
		})

		view.vm.sendAtVal = '2023-01-01 14:00'

		expect(view.vm.submitButtonTitle).toEqual('Send later Jan 1, 02:00 PM')

		view.vm.wantsSmimeEncrypt = true
		expect(view.vm.submitButtonTitle).toEqual('Encrypt with S/MIME and send later Jan 1, 02:00 PM')

		view.vm.wantsSmimeEncrypt = false
		view.vm.mailvelope.available = true
		view.vm.encrypt = true

		expect(view.vm.submitButtonTitle).toEqual('Encrypt with Mailvelope and send later Jan 1, 02:00 PM')
	})

	it('does not open the recipient dropdown on focus without a search term', () => {
		const view = shallowMount(Composer, {
			props: {
				isFirstOpen: true,
				accounts: [
					{
						id: 123,
						editorMode: 'plaintext',
						isUnified: false,
						aliases: [],
					},
				],
			},
			global: {
				mixins: [Nextcloud],
				mocks: {
					$route,
				},
			},
		})

		expect(view.vm.shouldOpenRecipientDropdown({
			noDrop: false,
			open: true,
			search: '',
		})).toEqual(false)
	})

	it('opens the recipient dropdown once a search term is entered', () => {
		const view = shallowMount(Composer, {
			props: {
				isFirstOpen: true,
				accounts: [
					{
						id: 123,
						editorMode: 'plaintext',
						isUnified: false,
						aliases: [],
					},
				],
			},
			global: {
				mixins: [Nextcloud],
				mocks: {
					$route,
				},
			},
		})

		expect(view.vm.shouldOpenRecipientDropdown({
			noDrop: false,
			open: true,
			search: 'alice',
		})).toEqual(true)
	})

	it('finds a reply recipient by the contact name after removing it', async () => {
		vi.useFakeTimers()
		findRecipient.mockResolvedValue([
			{ id: 1, email: 'yankovsky_ol@example.com', label: 'Янковский Олег Леонидович' },
		])
		const view = shallowMount(Composer, {
			props: {
				isFirstOpen: true,
				to: [{ email: 'yankovsky_ol@example.com', label: 'yankovsky_ol@example.com' }],
				accounts: [
					{
						id: 123,
						editorMode: 'plaintext',
						isUnified: false,
						aliases: [],
						emailAddress: 'test@example.com',
						name: 'Test Account',
					},
				],
			},
			global: {
				mixins: [Nextcloud],
				mocks: {
					$route,
				},
			},
		})

		view.vm.removeRecipientTo({ email: 'yankovsky_ol@example.com' })
		view.vm.onAutocomplete('янковский', 'cc')
		await vi.advanceTimersByTimeAsync(500)
		vi.useRealTimers()

		const option = view.vm.selectableRecipients.find((recipient) => recipient.email === 'yankovsky_ol@example.com')
		expect(view.vm.filterOption(option, option.label, 'янковский', 'cc')).toEqual(true)
	})

	it('keeps the reply recipient name when the search result has no name', async () => {
		vi.useFakeTimers()
		findRecipient.mockResolvedValue([
			{ id: 1, email: 'yankovsky_ol@example.com', label: 'yankovsky_ol@example.com' },
		])
		const view = shallowMount(Composer, {
			props: {
				isFirstOpen: true,
				to: [{ email: 'yankovsky_ol@example.com', label: 'Янковский Олег Леонидович' }],
				accounts: [
					{
						id: 123,
						editorMode: 'plaintext',
						isUnified: false,
						aliases: [],
						emailAddress: 'test@example.com',
						name: 'Test Account',
					},
				],
			},
			global: {
				mixins: [Nextcloud],
				mocks: {
					$route,
				},
			},
		})

		view.vm.removeRecipientTo({ email: 'yankovsky_ol@example.com' })
		view.vm.onAutocomplete('yankovsky', 'cc')
		await vi.advanceTimersByTimeAsync(500)
		vi.useRealTimers()

		const option = view.vm.selectableRecipients.find((recipient) => recipient.email === 'yankovsky_ol@example.com')
		expect(option.label).toEqual('Янковский Олег Леонидович')
		expect(view.vm.filterOption(option, option.label, 'янковский', 'cc')).toEqual(true)
	})

	it('keeps the order of the suggestions when search results carry a name', async () => {
		vi.useFakeTimers()
		findRecipient.mockResolvedValue([
			{ id: 1, email: 'annabel@example.com', label: 'Annabel Contact' },
			{ id: 2, email: 'anna@example.com', label: 'Anna Contact' },
		])
		const view = shallowMount(Composer, {
			props: {
				isFirstOpen: true,
				to: [{ email: 'anna@example.com', label: 'Anna Header' }],
				accounts: [
					{
						id: 123,
						editorMode: 'plaintext',
						isUnified: false,
						aliases: [],
						emailAddress: 'test@example.com',
						name: 'Test Account',
					},
				],
			},
			global: {
				mixins: [Nextcloud],
				mocks: {
					$route,
				},
			},
		})

		view.vm.removeRecipientTo({ email: 'anna@example.com' })
		view.vm.onAutocomplete('ann', 'cc')
		await vi.advanceTimersByTimeAsync(500)
		vi.useRealTimers()

		const emails = view.vm.selectableRecipients.map((recipient) => recipient.email)
		expect(emails.indexOf('anna@example.com')).toBeLessThan(emails.indexOf('annabel@example.com'))
		const anna = view.vm.selectableRecipients.find((recipient) => recipient.email === 'anna@example.com')
		expect(anna.label).toEqual('Anna Contact')
	})

	it('keeps the first named search result for an address', async () => {
		vi.useFakeTimers()
		findRecipient.mockResolvedValue([
			{ id: 1, email: 'anna@example.com', label: 'Anna Contact' },
			{ id: 2, email: 'anna@example.com', label: 'Anna Header' },
		])
		const view = shallowMount(Composer, {
			props: {
				isFirstOpen: true,
				accounts: [
					{
						id: 123,
						editorMode: 'plaintext',
						isUnified: false,
						aliases: [],
						emailAddress: 'test@example.com',
						name: 'Test Account',
					},
				],
			},
			global: {
				mixins: [Nextcloud],
				mocks: {
					$route,
				},
			},
		})

		view.vm.onAutocomplete('an', 'to')
		await vi.advanceTimersByTimeAsync(500)
		view.vm.onAutocomplete('ann', 'to')
		await vi.advanceTimersByTimeAsync(500)
		vi.useRealTimers()

		const anna = view.vm.selectableRecipients.find((recipient) => recipient.email === 'anna@example.com')
		expect(anna.label).toEqual('Anna Contact')
	})

	it('inserts the signature when composing a new message', () => {
		const view = shallowMount(Composer, {
			props: {
				isFirstOpen: true,
				isDraft: false,
				accounts: [
					{
						id: 123,
						editorMode: 'plaintext',
						isUnified: false,
						aliases: [],
					},
				],
			},
			global: {
				mixins: [Nextcloud],
				mocks: {
					$route,
				},
			},
		})
		const insertSignature = vi.spyOn(view.vm, 'insertSignature').mockImplementation(() => {})

		view.vm.onEditorReady({ getData: () => '' })

		expect(insertSignature).toHaveBeenCalled()
	})

	it('does not insert the signature when opening a draft', () => {
		const view = shallowMount(Composer, {
			props: {
				isFirstOpen: true,
				isDraft: true,
				accounts: [
					{
						id: 123,
						editorMode: 'plaintext',
						isUnified: false,
						aliases: [],
					},
				],
			},
			global: {
				mixins: [Nextcloud],
				mocks: {
					$route,
				},
			},
		})
		const insertSignature = vi.spyOn(view.vm, 'insertSignature').mockImplementation(() => {})

		view.vm.onEditorReady({ getData: () => '' })

		expect(insertSignature).not.toHaveBeenCalled()
	})

	it('inserts the signature on alias change even when opening a draft', () => {
		const view = shallowMount(Composer, {
			props: {
				isFirstOpen: true,
				isDraft: true,
				accounts: [
					{
						id: 123,
						editorMode: 'plaintext',
						isUnified: false,
						aliases: [],
					},
				],
			},
			global: {
				mixins: [Nextcloud],
				mocks: {
					$route,
				},
			},
		})
		const insertSignature = vi.spyOn(view.vm, 'insertSignature').mockImplementation(() => {})
		view.vm.changeSignature = true

		view.vm.onEditorReady({ getData: () => '' })

		expect(insertSignature).toHaveBeenCalled()
	})

	describe('reporting body edits', () => {
		const mountComposer = (isDraft) => shallowMount(Composer, {
			props: {
				isFirstOpen: true,
				isDraft,
				editorBody: 'Draft body',
				accounts: [
					{
						id: 123,
						editorMode: 'plaintext',
						isUnified: false,
						aliases: [],
					},
				],
			},
			global: {
				mixins: [Nextcloud],
				mocks: {
					$route,
				},
			},
		})
		const lastEmit = (view) => view.emitted('update:editorBody').at(-1)

		beforeEach(() => {
			vi.useFakeTimers()
		})

		afterEach(() => {
			vi.useRealTimers()
		})

		it('does not report the body loaded into the draft editor as an edit', async () => {
			const view = mountComposer(true)
			vi.spyOn(view.vm, 'insertSignature').mockImplementation(() => {})

			view.vm.onEditorReady({ getData: () => '<p>Draft body (loaded)</p>' })
			await view.vm.$nextTick()

			expect(lastEmit(view)).toEqual(['<p>Draft body (loaded)</p>', false])
			expect(view.emitted('update:editorBody').every(([, edited]) => edited === false)).toBe(true)
		})

		it('reports a typed change of a draft as an edit', async () => {
			const view = mountComposer(true)
			view.vm.onEditorReady({ getData: () => '<p>Draft body (loaded)</p>' })
			await view.vm.$nextTick()

			view.vm.onEditorInput('<p>Draft body, edited</p>')
			await view.vm.$nextTick()

			expect(lastEmit(view)).toEqual(['<p>Draft body, edited</p>', true])
		})

		it('reports a draft body changed back to the loaded one as unedited', async () => {
			const view = mountComposer(true)
			view.vm.onEditorReady({ getData: () => '<p>Draft body (loaded)</p>' })
			await view.vm.$nextTick()
			view.vm.onEditorInput('<p>Draft body, edited</p>')
			await view.vm.$nextTick()

			view.vm.onEditorInput('<p>Draft body (loaded)</p>')
			await view.vm.$nextTick()

			expect(lastEmit(view)).toEqual(['<p>Draft body (loaded)</p>', false])
		})

		it('keeps the first loaded body as reference when the editor is recreated', async () => {
			const view = mountComposer(true)
			view.vm.onEditorReady({ getData: () => '<p>Draft body (loaded)</p>' })
			await view.vm.$nextTick()

			view.vm.onEditorReady({ getData: () => '<p>Other format</p>' })
			await view.vm.$nextTick()

			expect(lastEmit(view)).toEqual(['<p>Other format</p>', true])
		})

		it('keeps reporting typed text as an edit once a new message became a draft', async () => {
			const view = mountComposer(false)
			vi.spyOn(view.vm, 'insertSignature').mockImplementation(() => {})
			view.vm.onEditorReady({ getData: () => '<p>Draft body (loaded)</p>' })
			await view.vm.$nextTick()

			await view.setProps({ isDraft: true })
			view.vm.onEditorInput('<p>Typed after the autosave</p>')
			await view.vm.$nextTick()

			expect(lastEmit(view)).toEqual(['<p>Typed after the autosave</p>', true])
		})

		it('reports every body of a new message as an edit', async () => {
			const view = mountComposer(false)
			vi.spyOn(view.vm, 'insertSignature').mockImplementation(() => {})

			view.vm.onEditorReady({ getData: () => '<p>Draft body (loaded)</p>' })
			await view.vm.$nextTick()

			expect(lastEmit(view)).toEqual(['<p>Draft body (loaded)</p>', true])
			expect(view.emitted('update:editorBody').every(([, edited]) => edited === true)).toBe(true)
		})
	})

	it('starts in rich text when the signature contains an image', () => {
		const view = shallowMount(Composer, {
			props: {
				isFirstOpen: true,
				accounts: [
					{
						id: 123,
						editorMode: 'plaintext',
						isUnified: false,
						aliases: [],
						connectionStatus: true,
						signature: '<p>Regards<img src="cid:logo"></p>',
					},
				],
			},
			global: {
				mixins: [Nextcloud],
				mocks: {
					$route,
				},
			},
		})

		expect(view.vm.editorMode).toEqual('richtext')
	})

	it('switches to rich text when the signature contains an image', () => {
		const editorExecute = vi.fn()
		const view = shallowMount(Composer, {
			props: {
				isFirstOpen: true,
				accounts: [
					{
						id: 123,
						editorMode: 'plaintext',
						isUnified: false,
						aliases: [],
					},
				],
			},
			global: {
				mixins: [Nextcloud],
				mocks: {
					$route,
				},
				stubs: {
					TextEditor: {
						template: '<div />',
						methods: { editorExecute },
					},
				},
			},
		})
		view.vm.selectedAlias = {
			id: 123,
			signature: '<p>Regards<img src="cid:logo"></p>',
			signatureAboveQuote: false,
		}

		view.vm.insertSignature()

		expect(view.vm.editorMode).toEqual('richtext')
		expect(editorExecute).not.toHaveBeenCalled()
	})

	it('keeps plain text when the signature contains no image', () => {
		const editorExecute = vi.fn()
		const view = shallowMount(Composer, {
			props: {
				isFirstOpen: true,
				accounts: [
					{
						id: 123,
						editorMode: 'plaintext',
						isUnified: false,
						aliases: [],
					},
				],
			},
			global: {
				mixins: [Nextcloud],
				mocks: {
					$route,
				},
				stubs: {
					TextEditor: {
						template: '<div />',
						methods: { editorExecute },
					},
				},
			},
		})
		view.vm.selectedAlias = {
			id: 123,
			signature: '<p>Regards</p>',
			signatureAboveQuote: false,
		}

		view.vm.insertSignature()

		expect(view.vm.editorMode).toEqual('plaintext')
		expect(editorExecute).toHaveBeenCalled()
	})

	describe('sensitivity label when the From account changes', () => {
		const label = { id: '7', name: 'Confidential', color: null, description: null, priority: 1, reasonRequired: false }
		const mountComposer = (props = {}) => shallowMount(Composer, {
			props: {
				isFirstOpen: true,
				governanceLabelId: '7',
				accounts: [
					{ id: 123, editorMode: 'plaintext', isUnified: false, aliases: [], emailAddress: 'a@example.com' },
					{ id: 456, editorMode: 'plaintext', isUnified: false, aliases: [], emailAddress: 'b@example.com' },
				],
				...props,
			},
			global: {
				mixins: [Nextcloud],
				mocks: {
					$route,
				},
			},
		})
		const selectAccount = async (view, accountId) => {
			view.vm.selectedAlias = view.vm.aliases.find((alias) => alias.id === accountId)
			await view.vm.$nextTick()
		}

		beforeEach(() => {
			governanceLabelsByAccount[123] = [label]
			showWarning.mockClear()
		})

		afterEach(() => {
			delete governanceLabelsByAccount[123]
			delete governanceLabelsByAccount[456]
		})

		it('drops a label the new account cannot use', async () => {
			const view = mountComposer()
			await view.vm.$nextTick()

			await selectAccount(view, 456)

			expect(view.vm.governanceLabelIdVal).toBeNull()
			expect(view.emitted('update:governanceLabelId').at(-1)).toEqual([null])
			expect(showWarning).toHaveBeenCalledOnce()
		})

		it('keeps a label the new account can use', async () => {
			governanceLabelsByAccount[456] = [label]
			const view = mountComposer()
			await view.vm.$nextTick()

			await selectAccount(view, 456)

			expect(view.vm.governanceLabelIdVal).toBe('7')
			expect(showWarning).not.toHaveBeenCalled()
		})

		it('keeps a label inherited from a forwarded message', async () => {
			const view = mountComposer({ governanceLabelLocked: true })
			await view.vm.$nextTick()

			await selectAccount(view, 456)

			expect(view.vm.governanceLabelIdVal).toBe('7')
			expect(showWarning).not.toHaveBeenCalled()
		})

		it('keeps an unknown stored label when the composer opens', async () => {
			delete governanceLabelsByAccount[123]
			const view = mountComposer()
			await view.vm.$nextTick()

			expect(view.vm.governanceLabelIdVal).toBe('7')
			expect(showWarning).not.toHaveBeenCalled()
		})
	})

	describe('reply position', () => {
		const original = {
			from: [{ label: 'Dan', email: 'dan@example.com' }],
			dateInt: 1765000000,
		}

		function mountComposer(props, editorExecute) {
			return shallowMount(Composer, {
				props: {
					...props,
					accounts: [
						{
							id: 123,
							editorMode: 'plaintext',
							isUnified: false,
							aliases: [],
						},
					],
				},
				global: {
					mixins: [Nextcloud],
					mocks: {
						$route,
					},
					stubs: {
						TextEditor: {
							template: '<div />',
							methods: { editorExecute },
						},
					},
				},
			})
		}

		afterEach(() => {
			store.savePreferenceMutation({ key: 'reply-mode', value: 'top' })
		})

		it.each([
			['a reply', { replyTo: original, isFirstOpen: true }],
			['a forward', { forwardFrom: original, isFirstOpen: true }],
			['a reopened reply', { replyTo: original, isFirstOpen: false }],
			['a reopened forward', { forwardFrom: original, isFirstOpen: false }],
		])('moves the cursor below the quote of %s at the bottom', (kind, props) => {
			const editorExecute = vi.fn()
			store.savePreferenceMutation({ key: 'reply-mode', value: 'bottom' })
			const view = mountComposer(props, editorExecute)

			view.vm.onEditorReady({ getData: () => '' })

			expect(editorExecute).toHaveBeenCalledWith('moveCursorBelowQuote')
		})

		it('moves the cursor before it appends the smart reply', () => {
			const editorExecute = vi.fn()
			store.savePreferenceMutation({ key: 'reply-mode', value: 'bottom' })
			const view = mountComposer({ replyTo: original, isFirstOpen: true, smartReply: 'Sounds good' }, editorExecute)
			const emit = vi.spyOn(view.vm.bus, 'emit')

			view.vm.onEditorReady({ getData: () => '' })

			const moved = editorExecute.mock.calls.findIndex(([command]) => command === 'moveCursorBelowQuote')
			expect(emit).toHaveBeenCalledWith('append-to-body-at-cursor', 'Sounds good')
			expect(editorExecute.mock.invocationCallOrder[moved]).toBeLessThan(emit.mock.invocationCallOrder[0])
		})

		it.each([
			['a reply at the top', 'top', { replyTo: original, isFirstOpen: true }],
			['a forward at the top', 'top', { forwardFrom: original, isFirstOpen: true }],
			['a new message', 'bottom', { isFirstOpen: true }],
		])('leaves the cursor of %s', (kind, replyMode, props) => {
			const editorExecute = vi.fn()
			store.savePreferenceMutation({ key: 'reply-mode', value: replyMode })
			const view = mountComposer(props, editorExecute)

			view.vm.onEditorReady({ getData: () => '' })

			expect(editorExecute).not.toHaveBeenCalledWith('moveCursorBelowQuote')
		})
	})

	describe('smart picker', () => {
		it('inserts the picked text with its line breaks and special characters', () => {
			const view = shallowMount(Composer, {
				props: {
					isFirstOpen: true,
					accounts: [
						{
							id: 123,
							editorMode: 'plaintext',
							isUnified: false,
							aliases: [],
						},
					],
				},
				global: {
					mixins: [Nextcloud],
					mocks: {
						$route,
					},
				},
			})
			const emit = vi.spyOn(view.vm.bus, 'emit')
			view.vm.openPicker()

			view.vm.onPicked('Dear <all>,\n\nBye')

			expect(view.vm.isPickerOpen).toBe(false)
			expect(emit).toHaveBeenCalledWith('append-to-body-at-cursor', '<p>Dear &lt;all&gt;,</p><p></p><p>Bye</p>')
		})
	})

	describe('smart reply', () => {
		const mountWithSmartReply = (smartReply) => {
			const view = shallowMount(Composer, {
				props: {
					isFirstOpen: true,
					smartReply,
					accounts: [
						{
							id: 123,
							editorMode: 'plaintext',
							isUnified: false,
							aliases: [],
						},
					],
				},
				global: {
					mixins: [Nextcloud],
					mocks: {
						$route,
					},
				},
			})
			vi.spyOn(view.vm, 'insertSignature').mockImplementation(() => {})
			return view
		}

		it('inserts the smart reply and marks it as consumed', () => {
			const view = mountWithSmartReply('SMARTTEXT')
			const emit = vi.spyOn(view.vm.bus, 'emit')

			view.vm.onEditorReady({ getData: () => '' })

			expect(emit).toHaveBeenCalledWith('append-to-body-at-cursor', 'SMARTTEXT')
			expect(view.vm.isAiGeneratedVal).toBe(true)
			expect(view.emitted('update:smartReply')).toEqual([[null]])
		})

		it('does not insert the smart reply again once it was consumed', async () => {
			const view = mountWithSmartReply('SMARTTEXT')
			const emit = vi.spyOn(view.vm.bus, 'emit')
			view.vm.onEditorReady({ getData: () => '' })
			await view.setProps({ smartReply: null })
			view.vm.isAiGeneratedVal = false

			view.vm.onEditorReady({ getData: () => '' })

			expect(emit.mock.calls.filter(([name]) => name === 'append-to-body-at-cursor')).toEqual([['append-to-body-at-cursor', 'SMARTTEXT']])
			expect(view.vm.isAiGeneratedVal).toBe(false)
			expect(view.emitted('update:smartReply')).toHaveLength(1)
		})

		it('does not touch the body without a smart reply', () => {
			const view = mountWithSmartReply(undefined)
			const emit = vi.spyOn(view.vm.bus, 'emit')

			view.vm.onEditorReady({ getData: () => '' })

			expect(emit).not.toHaveBeenCalledWith('append-to-body-at-cursor', expect.anything())
			expect(view.vm.isAiGeneratedVal).toBe(false)
			expect(view.emitted('update:smartReply')).toBeUndefined()
		})
	})

	describe('draft keep-alive', () => {
		const mountComposer = (props = {}) => shallowMount(Composer, {
			props: {
				isFirstOpen: true,
				subject: 'Hello',
				accounts: [
					{
						id: 123,
						editorMode: 'plaintext',
						isUnified: false,
						aliases: [],
					},
				],
				...props,
			},
			global: {
				mixins: [Nextcloud],
				mocks: {
					$route,
				},
			},
		})
		const draftEmits = (view) => view.emitted('draft') ?? []

		beforeEach(() => {
			vi.useFakeTimers()
		})

		afterEach(() => {
			vi.useRealTimers()
		})

		it('saves the draft again once the interval has passed since the last save', () => {
			const view = mountComposer()

			view.vm.saveDraft()
			vi.advanceTimersByTime(DRAFT_KEEP_ALIVE_INTERVAL - 1)

			expect(draftEmits(view)).toHaveLength(1)

			vi.advanceTimersByTime(1)

			expect(draftEmits(view)).toHaveLength(2)
			expect(draftEmits(view)[1][0].subject).toBe('Hello')
		})

		it('saves an opened draft once the interval has passed without changes', () => {
			const view = mountComposer({ isDraft: true })

			vi.advanceTimersByTime(DRAFT_KEEP_ALIVE_INTERVAL - 1)

			expect(draftEmits(view)).toHaveLength(0)

			vi.advanceTimersByTime(1)

			expect(draftEmits(view)).toHaveLength(1)
			expect(draftEmits(view)[0][0].subject).toBe('Hello')
		})

		it('restarts the interval when the draft is saved because of a change', () => {
			const view = mountComposer()
			view.vm.saveDraft()
			vi.advanceTimersByTime(DRAFT_KEEP_ALIVE_INTERVAL / 2)

			view.vm.saveDraft()
			vi.advanceTimersByTime(DRAFT_KEEP_ALIVE_INTERVAL - 1)

			expect(draftEmits(view)).toHaveLength(2)

			vi.advanceTimersByTime(1)

			expect(draftEmits(view)).toHaveLength(3)
		})

		it('keeps saving after the message could not be sent', async () => {
			const view = mountComposer({ to: [{ label: 'Test', email: 'test@example.com' }] })

			await view.vm.onSend()
			vi.advanceTimersByTime(DRAFT_KEEP_ALIVE_INTERVAL)

			expect(view.emitted('send')).toHaveLength(1)
			expect(draftEmits(view)).toHaveLength(1)
		})

		it('stops saving once the composer is closed', () => {
			const view = mountComposer()
			view.vm.saveDraft()

			view.unmount()

			expect(vi.getTimerCount()).toBe(0)
		})
	})
})
