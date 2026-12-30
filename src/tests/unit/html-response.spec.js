/*!
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import '../../html-response.js'

vi.mock('@iframe-resizer/child', () => ({}))

describe('html-response', () => {
	afterEach(() => {
		document.body.innerHTML = ''
	})

	it.each(['documentElement', 'body'])('keeps the light color scheme when the message declares its own on %s', (element) => {
		document.body.innerHTML = '<style>:root, body { color-scheme: light dark; }</style>'

		expect(getComputedStyle(document[element]).colorScheme).toBe('light')
	})
})
