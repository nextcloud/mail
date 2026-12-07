/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { createTestingPinia } from '@pinia/testing'
import { shallowMount } from '@vue/test-utils'
import { setActivePinia } from 'pinia'
import MoveMailboxModal from '../../../components/MoveMailboxModal.vue'
import Nextcloud from '../../../mixins/Nextcloud.js'
import useMainStore from '../../../store/mainStore.js'

describe('MoveMailboxModal', () => {
	let store

	const account = { accountId: 1 }
	const mailboxes = {
		1: { id: 'UHJvamVjdHM=', databaseId: 1, name: 'Projects', displayName: 'Projects', delimiter: '.' },
		2: { id: 'UHJvamVjdHMuQWxwaGE=', databaseId: 2, name: 'Projects.Alpha', displayName: 'Alpha', delimiter: '.' },
		3: { id: 'QXJjaGl2ZQ==', databaseId: 3, name: 'Archive', displayName: 'Archive', delimiter: '.' },
	}

	const mount = (mailbox) => shallowMount(MoveMailboxModal, {
		global: {
			mixins: [Nextcloud],
		},
		props: {
			account,
			mailbox,
		},
	})

	const move = async (view, destMailboxId) => {
		view.vm.destMailboxId = destMailboxId
		await view.vm.onMove()
	}

	beforeEach(() => {
		setActivePinia(createTestingPinia())
		store = useMainStore()
		store.getMailbox = vi.fn().mockImplementation((id) => mailboxes[id])
		store.renameMailbox = vi.fn().mockResolvedValue()
	})

	it('does not rename a top-level folder when no destination is picked', async () => {
		const view = mount(mailboxes[1])

		await move(view, undefined)

		expect(store.renameMailbox).not.toHaveBeenCalled()
		expect(view.vm.moving).toBe(false)
		expect(view.emitted('close')).toHaveLength(1)
	})

	it('does not rename a subfolder moved to its current parent', async () => {
		const view = mount(mailboxes[2])

		await move(view, 1)

		expect(store.renameMailbox).not.toHaveBeenCalled()
		expect(view.vm.moving).toBe(false)
		expect(view.emitted('close')).toHaveLength(1)
	})

	it('moves a folder into another folder', async () => {
		const view = mount(mailboxes[2])

		await move(view, 3)

		expect(store.renameMailbox).toHaveBeenCalledWith({
			account,
			mailbox: mailboxes[2],
			newName: 'Archive.Alpha',
		})
		expect(view.vm.moving).toBe(false)
		expect(view.emitted('close')).toHaveLength(1)
	})

	it('moves a subfolder to the top level', async () => {
		const view = mount(mailboxes[2])

		await move(view, undefined)

		expect(store.renameMailbox).toHaveBeenCalledWith({
			account,
			mailbox: mailboxes[2],
			newName: 'Alpha',
		})
	})

	it('resets the loading state and closes when the move fails', async () => {
		store.renameMailbox = vi.fn().mockRejectedValue(new Error('IMAP error'))
		const view = mount(mailboxes[2])

		await move(view, 3)

		expect(view.vm.moving).toBe(false)
		expect(view.emitted('close')).toHaveLength(1)
	})
})
