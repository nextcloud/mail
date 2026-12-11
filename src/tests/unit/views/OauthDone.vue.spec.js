/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { mount } from '@vue/test-utils'
import OauthDone from '../../../views/OauthDone.vue'
import Nextcloud from '../../../mixins/Nextcloud.js'

describe('OauthDone', () => {
	function mountView(props = {}) {
		return mount(OauthDone, {
			props,
			global: {
				mixins: [Nextcloud],
				stubs: {
					NcGuestContent: { template: '<div><slot /></div>' },
				},
			},
		})
	}

	it('confirms a successful authorization', () => {
		const view = mountView()

		expect(view.find('h2').text()).toBe('Account connected')
	})

	it('tells the user when the authorization failed', () => {
		const view = mountView({ failed: true })

		expect(view.find('h2').text()).toBe('Account not connected')
	})
})
