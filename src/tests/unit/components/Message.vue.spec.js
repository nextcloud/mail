/*!
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { createTestingPinia } from '@pinia/testing'
import { shallowMount } from '@vue/test-utils'
import { setActivePinia } from 'pinia'
import Message from '../../../components/Message.vue'
import MessageHTMLBody from '../../../components/MessageHTMLBody.vue'
import Nextcloud from '../../../mixins/Nextcloud.js'

describe('Message', () => {
	beforeEach(() => {
		setActivePinia(createTestingPinia())
	})

	it.each(['load', 'settled', 'printShortcut'])('passes on the %s event of an HTML body', (event) => {
		const view = shallowMount(Message, {
			global: {
				mixins: [Nextcloud],
			},
			props: {
				envelope: { databaseId: 1 },
				message: {
					attachments: [],
					body: '',
					hasHtmlBody: true,
					phishingDetails: {},
					scheduling: [],
					smime: {},
				},
				replyButtonLabel: 'Reply',
			},
		})

		view.findComponent(MessageHTMLBody).vm.$emit(event)

		expect(view.emitted(event)).toHaveLength(1)
	})
})
