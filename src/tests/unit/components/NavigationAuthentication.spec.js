/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import Navigation from '../../../components/Navigation.vue'

describe('Navigation authentication', () => {
	it('disables accounts that cannot authenticate IMAP', () => {
		expect(Navigation.methods.isDisabled({ canAuthenticateImap: false })).toBe(true)
	})

	it('enables accounts that can authenticate IMAP', () => {
		expect(Navigation.methods.isDisabled({ canAuthenticateImap: true })).toBe(false)
	})
})
