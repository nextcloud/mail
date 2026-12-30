/*!
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcPopover from '@nextcloud/vue/components/NcPopover'
import SectionTitle from '../../../components/SectionTitle.vue'

describe('SectionTitle', () => {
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

	it('renders only the name without inline help', () => {
		const view = mount(SectionTitle, {
			props: { name: 'Other' },
		})

		expect(view.find('h2').text()).toBe('Other')
		expect(view.findComponent(NcPopover).exists()).toBe(false)
	})

	it('opens the inline help on hover and keyboard focus', () => {
		const view = mount(SectionTitle, {
			props: {
				name: 'Favorites',
				inlineHelp: 'Messages you starred',
				inlineHelpLabel: 'Favorites info',
			},
		})

		const popover = view.findComponent(NcPopover)

		expect(popover.exists()).toBe(true)
		expect(popover.props('triggers')).toEqual(['hover', 'focus'])
		expect(view.findComponent(NcButton).attributes('aria-label')).toBe('Favorites info')
	})
})
