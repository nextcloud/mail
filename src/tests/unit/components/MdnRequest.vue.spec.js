/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { showError } from '@nextcloud/dialogs'
import { createLocalVue, enableAutoDestroy, mount } from '@vue/test-utils'
import { createPinia, PiniaVuePlugin, setActivePinia } from 'pinia'
import Vue from 'vue'
import MdnRequest from '../../../components/MdnRequest.vue'
import Nextcloud from '../../../mixins/Nextcloud.js'
import { sendMdn } from '../../../service/MessageService.js'
import useMainStore from '../../../store/mainStore.js'

vi.mock('@nextcloud/dialogs', async (importOriginal) => ({ ...await importOriginal(), showError: vi.fn() }))
vi.mock('../../../service/MessageService.js', () => ({ sendMdn: vi.fn() }))

const localVue = createLocalVue()
localVue.mixin(Nextcloud)
localVue.use(PiniaVuePlugin)

const flushPromises = () => new Promise((resolve) => setTimeout(resolve))

describe('MdnRequest', () => {
	enableAutoDestroy(afterEach)

	let pinia
	let store

	beforeEach(() => {
		pinia = createPinia()
		setActivePinia(pinia)
		store = useMainStore()
		sendMdn.mockReset()
		showError.mockReset()
	})

	const addEnvelope = (mdnsent) => {
		Vue.set(store.envelopes, 1, {
			databaseId: 1,
			flags: { $mdnsent: mdnsent },
		})
	}

	const addMessage = (mdnsent) => {
		Vue.set(store.messages, 1, {
			databaseId: 1,
			dispositionNotificationTo: [{ email: 'alice@example.com' }],
			flags: { $mdnsent: mdnsent },
		})
	}

	const mountRequest = () => mount(MdnRequest, {
		localVue,
		pinia,
		propsData: {
			message: store.messages[1],
		},
	})

	const sentNote = 'You sent a read confirmation to the sender of this message.'

	const notifyButton = (view) => view.findAll('button').wrappers.find((button) => button.text() === 'Notify the sender')

	it('shows the sent note when the envelope has the receipt but the cached body does not', () => {
		addEnvelope(true)
		addMessage(false)

		const view = mountRequest()

		expect(view.text()).toContain(sentNote)
		expect(notifyButton(view)).toBeUndefined()
	})

	it('shows the sent note when the body has the receipt but the envelope does not yet', () => {
		addEnvelope(false)
		addMessage(true)

		const view = mountRequest()

		expect(view.text()).toContain(sentNote)
		expect(notifyButton(view)).toBeUndefined()
	})

	it('asks to notify the sender when no receipt was sent', () => {
		addEnvelope(false)
		addMessage(false)

		const view = mountRequest()

		expect(view.text()).toContain('The sender of this message has asked to be notified when you read this message.')
		expect(notifyButton(view)).toBeDefined()
	})

	it('shows the sent note after the receipt was sent', async () => {
		addEnvelope(false)
		addMessage(false)
		sendMdn.mockResolvedValue(undefined)
		const view = mountRequest()

		await notifyButton(view).trigger('click')
		await flushPromises()

		expect(sendMdn).toHaveBeenCalledWith(1)
		expect(view.text()).toContain(sentNote)
	})

	it('keeps the sent note when an outdated envelope replaces the flagged one', async () => {
		addEnvelope(false)
		addMessage(false)
		sendMdn.mockResolvedValue(undefined)
		const view = mountRequest()
		await notifyButton(view).trigger('click')
		await flushPromises()

		addEnvelope(false)
		await flushPromises()

		expect(view.text()).toContain(sentNote)
	})

	it('keeps asking when sending the receipt fails', async () => {
		addEnvelope(false)
		addMessage(false)
		sendMdn.mockRejectedValue(new Error('SMTP down'))
		const view = mountRequest()

		await notifyButton(view).trigger('click')
		await flushPromises()

		expect(showError).toHaveBeenCalledOnce()
		expect(notifyButton(view).attributes('disabled')).toBeUndefined()
	})
})
