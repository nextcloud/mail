/*!
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { flushPromises, shallowMount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import NcDateTimePickerNative from '@nextcloud/vue/components/NcDateTimePickerNative'
import NcTextArea from '@nextcloud/vue/components/NcTextArea'
import OutOfOfficeForm from '../../../components/OutOfOfficeForm.vue'
import Nextcloud from '../../../mixins/Nextcloud.js'
import * as OutOfOfficeService from '../../../service/OutOfOfficeService.js'

vi.mock('../../../service/OutOfOfficeService.js', () => ({
	fetch: vi.fn(),
	update: vi.fn(),
	followSystem: vi.fn(),
}))

/**
 * @param {boolean} enabled whether the stored autoresponder is on
 * @return {Promise<object>} the mounted wrapper
 */
async function mountForm(inputState) {
	const defaults = {
		enabled: true,
		start: '2026-11-01T00:00:00+00:00',
		end: null,
		subject: 'Away',
		message: 'Back soon',
	}

	const state = {
		...defaults,
		...inputState,
	}

	OutOfOfficeService.fetch.mockResolvedValue({ state })

	const view = shallowMount(OutOfOfficeForm, {
		global: { mixins: [Nextcloud] },
		props: {
			account: {
				id: 1,
				name: 'Jane',
				emailAddress: 'jane@example.com',
				aliases: [],
				outOfOfficeFollowsSystem: false,
			},
		},
	})
	await flushPromises()

	return view
}

describe('OutOfOfficeForm', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
	})

	describe('validation', () => {
		it('disables the date fields while the autoresponder is off', async () => {
			const view = await mountForm({
				enabled: true,
			})

			await view.setData({
				enabled: 'disabled',
			})

			expect(view.findComponent(NcDateTimePickerNative).exists()).toBe(false)
			expect(view.findComponent(NcTextArea).exists()).toBe(false)
		})

		it('disables the date fields while the autoresponder is system', async () => {
			const view = await mountForm({
				enabled: true,
			})

			await view.setData({
				enabled: 'system',
			})

			expect(view.findComponent(NcDateTimePickerNative).exists()).toBe(false)
			expect(view.findComponent(NcTextArea).exists()).toBe(false)
		})

		it('enables the date fields while the autoresponder is on', async () => {
			const view = await mountForm({
				enabled: true,
			})

			await view.setData({
				enabled: 'enabled',
			})

			expect(view.findComponent(NcDateTimePickerNative).exists()).toBe(true)
			expect(view.findComponent(NcTextArea).exists()).toBe(true)
		})

		it('check valid contents', async () => {
			const view = await mountForm({
				enabled: true,
			})

			await view.setData({
				subject: '',
			})
			expect(view.vm.valid).toBe(false)

			await view.setData({
				subject: 'Away',
			})
			expect(view.vm.valid).toBe(true)

			await view.setData({
				message: '',
			})
			expect(view.vm.valid).toBe(false)

			await view.setData({
				message: 'Back soon',
			})
			expect(view.vm.valid).toBe(true)
		})

		describe('check dates combinations', () => {
			it('has no first day', async () => {
				const view = await mountForm({
					enabled: true,
				})

				await view.setData({
					lastDay: new Date(),
					enableLastDay: true,
				})

				await view.setData({
					firstDay: null,
				})

				expect(view.vm.valid).toBe(false)
			})

			it('has no last day', async () => {
				const view = await mountForm({
					enabled: true,
				})

				await view.setData({
					firstDay: new Date(),
					enableLastDay: true,
				})

				await view.setData({
					lastDay: null,
				})

				expect(view.vm.valid).toBe(false)
			})

			it('has all days', async () => {
				const view = await mountForm({
					enabled: true,
				})

				await view.setData({
					firstDay: new Date(),
					enableLastDay: false,
				})

				expect(view.vm.valid).toBe(true)
			})
		})
	})

	describe('submit', () => {
		it('saves an enabled autoresponder without a last day', async () => {
			const view = await mountForm({
				enabled: true,
			})

			OutOfOfficeService.update.mockResolvedValue()

			await view.find('form').trigger('submit')
			await flushPromises()

			const testFirstDay = new Date('2026-11-01T00:00:00+00:00')
			testFirstDay.setHours(0, 0, 0, 0)

			expect(OutOfOfficeService.update).toHaveBeenCalledTimes(1)
			expect(OutOfOfficeService.update).toHaveBeenCalledWith(1, {
				enabled: true,
				start: testFirstDay.toISOString(),
				end: null,
				subject: 'Away',
				message: 'Back soon',
				allowedRecipients: ['Jane <jane@example.com>'],
			})
		})

		it('saves an enabled autoresponder with a last day', async () => {
			const view = await mountForm({
				enabled: true,
				end: '2026-12-01T00:00:00+00:00',
			})

			OutOfOfficeService.update.mockResolvedValue()

			const testFirstDay = new Date('2026-11-01T00:00:00+00:00')
			testFirstDay.setHours(0, 0, 0, 0)
			const testLastDay = new Date('2026-12-01T00:00:00+00:00')
			testLastDay.setHours(testLastDay.getHours() - 23, 0, 0, 0)
			testLastDay.setHours(24, 0, 0, 0)

			await view.find('form').trigger('submit')
			await flushPromises()

			expect(OutOfOfficeService.update).toHaveBeenCalledWith(1, {
				enabled: true,
				start: testFirstDay.toISOString(),
				end: testLastDay.toISOString(),
				subject: 'Away',
				message: 'Back soon',
				allowedRecipients: ['Jane <jane@example.com>'],
			})
		})

		it('saves a disabled autoresponder', async () => {
			const view = await mountForm({
				enabled: false,
			})

			OutOfOfficeService.update.mockResolvedValue()

			const testFirstDay = new Date()
			testFirstDay.setHours(0, 0, 0, 0)

			await view.find('form').trigger('submit')
			await flushPromises()

			expect(OutOfOfficeService.update).toHaveBeenCalledWith(1, {
				enabled: false,
				start: testFirstDay.toISOString(),
				end: null,
				subject: 'Away',
				message: 'Back soon',
				allowedRecipients: ['Jane <jane@example.com>'],
			})
		})
	})
})
