/*!
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { showError } from '@nextcloud/dialogs'
import { ShareType } from '@nextcloud/sharing'
import { createTestingPinia } from '@pinia/testing'
import { shallowMount } from '@vue/test-utils'
import { setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import TextEditModal from '../../../../components/textBlocks/TextEditModal.vue'
import Nextcloud from '../../../../mixins/Nextcloud.js'
import { shareTextBlock, unshareTextBlock } from '../../../../service/TextBlockService.js'
import useMainStore from '../../../../store/mainStore.js'

vi.mock('@nextcloud/auth', () => ({
	getCurrentUser: () => ({ uid: 'admin' }),
}))
vi.mock('@nextcloud/dialogs', async (importOriginal) => ({
	...await importOriginal(),
	showError: vi.fn(),
	showSuccess: vi.fn(),
}))
vi.mock('../../../../service/TextBlockService.js', () => ({
	shareTextBlock: vi.fn().mockResolvedValue(),
	unshareTextBlock: vi.fn().mockResolvedValue(),
}))

const alice = { shareWith: 'alice', shareType: ShareType.User, displayName: 'Alice' }
const staff = { shareWith: 'staff', shareType: ShareType.Group, displayName: 'Staff' }

describe('TextEditModal', () => {
	let store

	beforeEach(() => {
		vi.clearAllMocks()
		setActivePinia(createTestingPinia())
		store = useMainStore()
	})

	const clickOk = (view) => view.vm.buttons.find((button) => button.variant === 'primary').callback()

	const mountModal = (props = {}) => shallowMount(TextEditModal, {
		global: {
			mixins: [Nextcloud],
		},
		props: {
			open: true,
			...props,
		},
	})

	it('disables saving until title and content are set', () => {
		const view = mountModal()
		const isOkDisabled = () => view.vm.buttons.find((button) => button.variant === 'primary').disabled

		expect(isOkDisabled()).toBe(true)

		view.vm.localTextBlock = { title: 'Greeting', content: '' }

		expect(isOkDisabled()).toBe(true)

		view.vm.localTextBlock = { title: 'Greeting', content: 'Hello' }

		expect(isOkDisabled()).toBe(false)
	})

	describe('creation mode', () => {
		it('passes the picked shares to the creation of the text block', async () => {
			store.createTextBlock = vi.fn().mockResolvedValue({ textBlock: { id: 42 }, failedShares: [] })
			const view = mountModal()
			view.vm.localTextBlock = { title: 'Greeting', content: 'Hello' }

			await view.vm.shareTextBlock(alice)
			await view.vm.shareTextBlock(staff)

			expect(shareTextBlock).not.toHaveBeenCalled()

			const result = await clickOk(view)

			expect(store.createTextBlock).toHaveBeenCalledWith({
				title: 'Greeting',
				content: 'Hello',
				shares: [
					{ shareWith: 'alice', type: 'user', displayName: 'Alice' },
					{ shareWith: 'staff', type: 'group', displayName: 'Staff' },
				],
			})
			expect(result).not.toBe(false)
		})

		it('does not share a sharee removed before saving', async () => {
			store.createTextBlock = vi.fn().mockResolvedValue({ textBlock: { id: 42 }, failedShares: [] })
			const view = mountModal()
			view.vm.localTextBlock = { title: 'Greeting', content: 'Hello' }
			await view.vm.shareTextBlock(alice)
			await view.vm.shareTextBlock(staff)

			await view.vm.removeShare({ shareWith: 'alice' })
			await clickOk(view)

			expect(unshareTextBlock).not.toHaveBeenCalled()
			expect(store.createTextBlock).toHaveBeenCalledWith(expect.objectContaining({
				shares: [{ shareWith: 'staff', type: 'group', displayName: 'Staff' }],
			}))
		})

		it('reports the shares that failed and closes', async () => {
			store.createTextBlock = vi.fn().mockResolvedValue({
				textBlock: { id: 42 },
				failedShares: [{ shareWith: 'alice', type: 'user', displayName: 'Alice' }],
			})
			const view = mountModal()
			view.vm.localTextBlock = { title: 'Greeting', content: 'Hello' }
			await view.vm.shareTextBlock(alice)
			await view.vm.shareTextBlock(staff)

			const result = await clickOk(view)

			expect(showError).toHaveBeenCalledTimes(1)
			expect(result).not.toBe(false)
		})

		it('keeps the dialog open when creation fails', async () => {
			store.createTextBlock = vi.fn().mockRejectedValue(new Error('Server error'))
			const view = mountModal()
			view.vm.localTextBlock = { title: 'Greeting', content: 'Hello' }

			const result = await clickOk(view)

			expect(result).toBe(false)
			expect(view.vm.saveLoading).toBe(false)
		})

		it('clears the fields when reopened', async () => {
			const view = mountModal({ open: false })
			await view.setProps({ open: true })
			view.vm.localTextBlock = { title: 'Draft', content: 'Text' }
			await view.vm.shareTextBlock(alice)

			await view.setProps({ open: false })
			await view.setProps({ open: true })

			expect(view.vm.localTextBlock).toEqual({ title: '', content: '' })
			expect(view.vm.localShares).toEqual([])
		})
	})

	describe('edit mode', () => {
		const textBlock = { id: 1, title: 'Greeting', content: 'Hello' }

		it('starts with the data of the text block', () => {
			const view = mountModal({ textBlock, shares: [{ shareWith: 'bob', type: 'user', displayName: 'Bob' }] })

			expect(view.vm.localTextBlock).toEqual(textBlock)
			expect(view.vm.localShares).toEqual([{ shareWith: 'bob', type: 'user', displayName: 'Bob' }])
		})

		it('shows the shares loaded after the dialog was opened', async () => {
			const view = mountModal({ textBlock, shares: [] })
			view.vm.suggestions = [{ shareWith: 'alice', shareType: ShareType.User, displayName: 'Alice' }]

			await view.setProps({ shares: [{ shareWith: 'alice', type: 'user', displayName: 'Alice' }] })

			expect(view.vm.localShares).toEqual([{ shareWith: 'alice', type: 'user', displayName: 'Alice' }])
			expect(view.vm.options).toEqual([])
		})

		it('shares immediately', async () => {
			const view = mountModal({ textBlock })

			await view.vm.shareTextBlock(alice)

			expect(shareTextBlock).toHaveBeenCalledWith(1, 'alice', 'user')
			expect(view.emitted('update:shares')).toEqual([[[{ shareWith: 'alice', type: 'user', displayName: 'Alice' }]]])
		})

		it('unshares immediately', async () => {
			const view = mountModal({ textBlock, shares: [{ shareWith: 'bob', type: 'user', displayName: 'Bob' }] })

			await view.vm.removeShare({ shareWith: 'bob' })

			expect(unshareTextBlock).toHaveBeenCalledWith(1, 'bob')
			expect(view.emitted('update:shares')).toEqual([[[]]])
		})

		it('closes the dialog after saving', async () => {
			store.patchTextBlock = vi.fn().mockResolvedValue()
			const view = mountModal({ textBlock })
			view.vm.localTextBlock.content = 'Hi'

			const result = await clickOk(view)

			expect(store.patchTextBlock).toHaveBeenCalledWith({ id: 1, title: 'Greeting', content: 'Hi' })
			expect(store.createTextBlock).not.toHaveBeenCalled()
			expect(result).not.toBe(false)
			expect(view.vm.saveLoading).toBe(false)
		})
	})
})
