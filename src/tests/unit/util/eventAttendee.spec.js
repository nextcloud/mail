/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { emailsFromAddressSet } from '../../../util/eventAttendee.ts'

describe('eventAttendee', () => {
	describe('emailsFromAddressSet', () => {
		it('decodes, lower cases and keeps only mailto addresses', () => {
			const emails = emailsFromAddressSet([
				'mailto:alice%2btest@example.com',
				'MAILTO:Alice@Example.com',
				'/remote.php/dav/principals/users/alice/',
			])

			expect(emails).toEqual(['alice+test@example.com', 'alice@example.com'])
		})
	})
})
