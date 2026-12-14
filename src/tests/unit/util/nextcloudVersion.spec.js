/*!
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { loadState } from '@nextcloud/initial-state'
import { isAtLeastVersion } from '../../../util/nextcloudVersion.js'

vi.mock('@nextcloud/initial-state')

describe('isAtLeastVersion', () => {
	beforeEach(() => {
		loadState.mockReturnValue({ version: '34.0.2' })
	})

	it('is true for the same major version', () => {
		expect(isAtLeastVersion(34)).toBe(true)
	})

	it('is true for an older major version', () => {
		expect(isAtLeastVersion(33)).toBe(true)
	})

	it('is false for a newer major version', () => {
		expect(isAtLeastVersion(35)).toBe(false)
	})
})
