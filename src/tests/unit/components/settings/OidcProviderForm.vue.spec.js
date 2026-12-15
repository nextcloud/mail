/*!
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { shallowMount } from '@vue/test-utils'
import OidcProviderForm from '../../../../components/settings/OidcProviderForm.vue'

describe('OidcProviderForm', () => {
	it('shows the security mode labels on the IMAP and SMTP buttons', () => {
		const wrapper = shallowMount(OidcProviderForm, {
			props: {
				setting: {},
				submit: vi.fn(),
			},
			global: { stubs: { NcRadioGroup: false, NcRadioGroupButton: false } },
		})

		const rows = wrapper.findAll('.ssl-row')
		expect(rows).toHaveLength(2)
		for (const row of rows) {
			expect(row.findAllComponents({ name: 'NcRadioGroupButton' }).map((button) => button.text())).toEqual(['None', 'SSL/TLS', 'STARTTLS'])
		}
	})
})
