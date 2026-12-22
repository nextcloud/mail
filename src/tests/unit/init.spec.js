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

	it.each([
		['modal-size', 'large'],
		['reply-mode', 'bottom'],
	])('restores the saved preference %s', (preference, value) => {
		const state = {
			'outbox-messages': [],
			preferences: { [preference]: value },
		}
		loadState.mockImplementation((app, key, fallback) => state[key] ?? fallback)

		initAfterAppCreation()

		expect(useMainStore().getPreference(preference)).toBe(value)
	})
})
