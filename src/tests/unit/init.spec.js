/*!
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { loadState } from '@nextcloud/initial-state'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import initAfterAppCreation from '../../init.js'
import useMainStore from '../../store/mainStore.js'

vi.mock('@nextcloud/initial-state', () => ({ loadState: vi.fn() }))

describe('initAfterAppCreation', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
	})

	it('restores the saved composer size', () => {
		const state = {
			'outbox-messages': [],
			preferences: { 'modal-size': 'large' },
		}
		loadState.mockImplementation((app, key, fallback) => state[key] ?? fallback)

		initAfterAppCreation()

		expect(useMainStore().getPreference('modal-size')).toBe('large')
	})
})
