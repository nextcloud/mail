/*!
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { createTestingPinia } from '@pinia/testing'
import { shallowMount } from '@vue/test-utils'
import OutboxMessageListItem from '../../../components/OutboxMessageListItem.vue'
import Nextcloud from '../../../mixins/Nextcloud.js'
import { STATUS_MESSAGE_TOO_LARGE } from '../../../store/constants.js'

vi.mock('@nextcloud/l10n', async (importOriginal) => ({
	...await importOriginal(),
	getLanguage: () => 'en',
}))

describe('OutboxMessageListItem', () => {
	it('shows that the message is too large', () => {
		const view = shallowMount(OutboxMessageListItem, {
			global: {
				mixins: [Nextcloud],
				mocks: { $route: { params: {} } },
				plugins: [createTestingPinia()],
			},
			props: {
				message: { id: 1, status: STATUS_MESSAGE_TOO_LARGE, subject: 'Photos', to: [], cc: [], bcc: [] },
			},
		})

		expect(view.vm.details).toBe('Message is too large')
	})
})
