/*!
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import TaskModal from '../../../components/TaskModal.vue'

describe('TaskModal', () => {
	it('creates the task with the app version in the PRODID', async () => {
		const createVObject = vi.fn()

		await TaskModal.methods.createTask.call({}, {
			summary: 'Task',
			calendar: { dav: { createVObject } },
		})

		expect(createVObject).toHaveBeenCalledWith(expect.stringContaining('PRODID:-//Nextcloud Mail v0.0.1-dev.0'))
	})
})
