/*!
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { UNDO_DELAY } from '../../../store/constants.js'
import useOutboxStore from '../../../store/outboxStore.js'

vi.mock('../../../service/OutboxService.js')

function findUndoButton() {
	return [...document.querySelectorAll('button')].find((button) => button.textContent.trim() === 'Undo')
}

describe('outboxStore undo toast', () => {
	let store

	beforeEach(() => {
		vi.useFakeTimers()
		setActivePinia(createPinia())
		store = useOutboxStore()
		store.messages[7] = { id: 7, sendAt: 1 }
		store.sendMessage = vi.fn().mockResolvedValue(false)
	})

	afterEach(() => {
		vi.useRealTimers()
	})

	it('offers to undo until the message is sent', async () => {
		const sent = store.sendMessageWithUndo({ id: 7 })

		await vi.advanceTimersByTimeAsync(UNDO_DELAY - 1)

		expect(findUndoButton()).toBeDefined()
		expect(store.sendMessage).not.toHaveBeenCalled()

		await vi.advanceTimersByTimeAsync(1)
		await sent

		expect(findUndoButton()).toBeUndefined()
		expect(store.sendMessage).toHaveBeenCalledWith({ id: 7, force: false })
	})
})
