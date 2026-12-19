/*!
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { showError, showSuccess } from '@nextcloud/dialogs'
import { shallowMount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import OidcReauthDialog from '../../../components/OidcReauthDialog.vue'
import useMainStore from '../../../store/mainStore.js'

vi.mock('@nextcloud/dialogs', async (importOriginal) => ({
	...await importOriginal(),
	showError: vi.fn(),
	showSuccess: vi.fn(),
}))

vi.mock('../../../service/OauthStateService.js', () => ({
	generateOauthState: vi.fn().mockResolvedValue('state'),
}))

describe('OidcReauthDialog', () => {
	let store
	let view

	beforeEach(() => {
		vi.clearAllMocks()
		setActivePinia(createPinia())
		store = useMainStore()
		store.addAccountMutation({ id: 13, emailAddress: 'tom@tom.turbo', oauthNeedsReauth: true })

		view = shallowMount(OidcReauthDialog)
		view.vm.oidcProviders = [{ emailDomain: 'tom.turbo', authorizeUrl: 'https://idp.tom.turbo/authorize?state=_state_' }]
	})

	afterEach(() => {
		vi.restoreAllMocks()
	})

	it('reports a blocked authorization pop-up', async () => {
		vi.spyOn(window, 'open').mockReturnValue(null)

		await view.vm.reconnect()

		expect(window.open).toHaveBeenCalledTimes(1)
		expect(showError).toHaveBeenCalledWith('Authorization pop-up blocked. Allow pop-ups for this site and try again.')
		expect(showSuccess).not.toHaveBeenCalled()
		expect(store.getAccount(13).oauthNeedsReauth).toBe(true)
	})
})
