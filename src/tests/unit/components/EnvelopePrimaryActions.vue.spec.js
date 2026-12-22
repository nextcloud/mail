/*!
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { mount } from '@vue/test-utils'
import { h } from 'vue'
import NcActions from '@nextcloud/vue/components/NcActions'
import EnvelopePrimaryActions from '../../../components/EnvelopePrimaryActions.vue'

describe('EnvelopePrimaryActions', () => {
	beforeEach(() => {
		vi.stubGlobal('ResizeObserver', class {
			observe() {}
			unobserve() {}
			disconnect() {}
		})
	})

	afterEach(() => {
		vi.unstubAllGlobals()
	})

	it('is not discarded by NcActions', () => {
		const view = mount(NcActions, {
			slots: {
				default: () => h(EnvelopePrimaryActions),
			},
		})

		expect(view.find('button').exists()).toBe(true)
	})
})
