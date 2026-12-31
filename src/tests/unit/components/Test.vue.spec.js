/*!
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { t } from '@nextcloud/l10n'
import { mount } from '@vue/test-utils'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import Test from '../../../components/mailFilter/Test.vue'
import { MailFilterConditionField, MailFilterConditionOperator } from '../../../models/mailFilter.ts'

describe('Test', () => {
	beforeEach(() => {
		vi.stubGlobal('t', t)
	})

	afterEach(() => {
		vi.unstubAllGlobals()
	})

	it.each([
		[MailFilterConditionOperator.NotIs, 'is not'],
		[MailFilterConditionOperator.NotContains, 'does not contain'],
		[MailFilterConditionOperator.NotMatches, 'does not match'],
	])('shows the negated operator %s as "%s"', (operator, label) => {
		const view = mount(Test, {
			props: {
				test: { id: 1, field: MailFilterConditionField.Subject, operator, values: ['newsletter'] },
			},
		})

		const select = view.findAllComponents(NcSelect).find((select) => select.props('inputLabel') === 'operator')

		expect(select.props('options')).toContain(operator)
		expect(select.text()).toContain(label)
	})
})
