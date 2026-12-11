/**
 * SPDX-FileCopyrightText: 2018 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import Axios from '@nextcloud/axios'
import { generateUrl, getBaseUrl } from '@nextcloud/router'
import memoize from 'lodash/fp/memoize.js'

export function fetchAvatarUrl(email) {
	if (email === null) {
		return Promise.resolve(undefined)
	}

	const url = generateUrl('/apps/mail/api/avatars/url/{email}', {
		email,
	})

	return Axios.get(url, { adapter: 'fetch', fetchOptions: { priority: 'low' } })
		.then((res) => {
			if (res.status === 204) {
				return undefined
			}

			if (res.data.isExternal) {
				// Make it an absolute URL because the user bubble component doesn't work with relative URLs
				return generateUrl('/apps/mail/api/avatars/image/{email}', {
					email,
				}, { baseURL: getBaseUrl() })
			}

			return res.data.url
		})
}

export const fetchAvatarUrlMemoized = memoize(fetchAvatarUrl)
