/*!
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import TaskModal from '../../../components/TaskModal.vue'

vi.mock('@nextcloud/dialogs')

describe('TaskModal', () => {
	it('creates the task with the app version in the PRODID', async () => {
		const createVObject = vi.fn()

		await TaskModal.methods.createTask.call({}, {
			summary: 'Task',
			calendar: { dav: { createVObject } },
		})

		expect(createVObject).toHaveBeenCalledWith(expect.stringContaining('PRODID:-//Nextcloud Mail v0.0.1-dev.0'))
	})

	it('writes the message link as the URL of the task', async () => {
		const createVObject = vi.fn()

		await TaskModal.methods.createTask.call({}, {
			summary: 'Task',
			url: 'https://cloud.example.com/apps/mail/open/abc',
			calendar: { dav: { createVObject } },
		})

		expect(createVObject).toHaveBeenCalledWith(expect.stringContaining('URL:https://cloud.example.com/apps/mail/open/abc'))
	})

	const save = async ({ owner, messageId }) => {
		const createTask = vi.fn()

		await TaskModal.methods.onSave.call({
			createTask,
			onClose: vi.fn(),
			selectedCalendar: { owner },
			mainStore: { getCurrentUserPrincipal: { url: '/principals/users/alice/' } },
			envelope: { messageId },
		})

		return createTask.mock.calls[0][0]
	}

	it('links the message when the calendar is owned by the user', async () => {
		const taskData = await save({ owner: '/principals/users/alice/', messageId: '<abc@example.com>' })

		expect(taskData.url).toContain('/apps/mail/open/YWJjQGV4YW1wbGUuY29t')
	})

	it.each([
		['the calendar is shared by someone else', '/principals/users/bob/', '<abc@example.com>'],
		['the message has no Message-ID', '/principals/users/alice/', undefined],
	])('does not link the message when %s', async (_, owner, messageId) => {
		const taskData = await save({ owner, messageId })

		expect(taskData.url).toBeUndefined()
	})
})
