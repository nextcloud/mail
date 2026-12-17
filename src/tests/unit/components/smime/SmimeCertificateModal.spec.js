/*!
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { enableAutoUnmount, flushPromises, shallowMount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import SmimeCertificateModal from '../../../../components/smime/SmimeCertificateModal.vue'
import Nextcloud from '../../../../mixins/Nextcloud.js'
import { fetchAll } from '../../../../service/SmimeCertificateService.js'
import useMainStore from '../../../../store/mainStore.js'

const setNameMock = vi.fn().mockReturnThis()
const setTextMock = vi.fn().mockReturnThis()
const setButtonsMock = vi.fn().mockReturnThis()
const showMock = vi.fn().mockResolvedValue(undefined)

vi.mock('@nextcloud/dialogs', async (importOriginal) => ({
	...await importOriginal(),
	DialogBuilder: vi.fn().mockImplementation(function() {
		return {
			setName: setNameMock,
			setText: setTextMock,
			setButtons: setButtonsMock,
			build: vi.fn(() => ({ show: showMock })),
		}
	}),
}))
vi.mock('../../../../service/SmimeCertificateService.js', () => ({
	fetchAll: vi.fn(),
	deleteCertificate: vi.fn(),
	createCertificate: vi.fn(),
}))

describe('SmimeCertificateModal', () => {
	enableAutoUnmount(afterEach)

	let pinia

	beforeEach(() => {
		pinia = createPinia()
		setActivePinia(pinia)
		useMainStore()
		fetchAll.mockReset()
		setNameMock.mockClear()
		setTextMock.mockClear()
		setButtonsMock.mockClear()
		showMock.mockClear()
		vi.mocked(global.t).mockClear()
	})

	const mountModal = () => shallowMount(SmimeCertificateModal, {
		global: {
			mixins: [Nextcloud],
			plugins: [pinia],
		},
	})

	it('opens the delete dialog for an unreadable certificate', async () => {
		const unreadable = { id: 1, emailAddress: 'broken@example.com', info: null, error: 'Cannot parse certificate' }
		fetchAll.mockResolvedValue([unreadable])

		const view = mountModal()
		await flushPromises()

		await view.vm.deleteCertificate(unreadable)

		expect(global.t).toHaveBeenCalledWith('mail', 'The invalid certificate will be deleted. Messages that require it can no longer be signed or decrypted.')
		expect(showMock).toHaveBeenCalled()
	})

	it('opens the delete dialog for a valid certificate', async () => {
		const valid = {
			id: 2,
			emailAddress: 'valid@example.com',
			info: { commonName: 'Alice', emailAddress: 'valid@example.com', notAfter: 2000000000 },
		}
		fetchAll.mockResolvedValue([valid])

		const view = mountModal()
		await flushPromises()

		await view.vm.deleteCertificate(valid)

		expect(global.t).toHaveBeenCalledWith(
			'mail',
			'The certificate {name} ({email}) will be deleted. Messages that require it can no longer be signed or decrypted.',
			{ name: 'Alice', email: 'valid@example.com' },
		)
		expect(showMock).toHaveBeenCalled()
	})
})
