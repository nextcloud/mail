/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { NcActions, NcAppNavigationCaption } from '@nextcloud/vue'
import { createTestingPinia } from '@pinia/testing'
import { createLocalVue, shallowMount } from '@vue/test-utils'
import { PiniaVuePlugin } from 'pinia'
import NavigationAccount from '../../../components/NavigationAccount.vue'
import Nextcloud from '../../../mixins/Nextcloud.js'

const localVue = createLocalVue()
localVue.use(PiniaVuePlugin)
localVue.mixin(Nextcloud)

describe('NavigationAccount', () => {
	const mountAccount = (account) => shallowMount(NavigationAccount, {
		localVue,
		pinia: createTestingPinia(),
		propsData: {
			account: {
				id: 13,
				emailAddress: 'jane@example.com',
				quotaPercentage: null,
				...account,
			},
		},
		stubs: {
			NcAppNavigationCaption,
		},
	})

	it('has no actions menu for a disabled account', () => {
		const view = mountAccount({ isDisabled: true })

		expect(view.findComponent(NcActions).exists()).toBe(false)
	})
})
