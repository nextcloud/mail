/*!
 * SPDX-FileCopyrightText: 2020 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import { handleHttpAuthErrors } from '../http/sessionExpiryHandler.js'

export const SENDER_TRUST_TIMEOUT = 10 * 1000

export async function trustSender(email, type, trustFlag) {
	const url = generateUrl('/apps/mail/api/trustedsenders/{email}?type={type}', {
		email,
		type,
	})

	if (trustFlag) {
		await axios.put(url)
	} else {
		await axios.delete(url)
	}
}
export async function fetchTrustedSenders() {
	const url = generateUrl('/apps/mail/api/trustedsenders')
	const response = await axios.get(url)
	return response.data.data
}

export async function fetchSenderTrust(messageId) {
	const url = generateUrl('/apps/mail/api/messages/{id}/sender-trust', {
		id: messageId,
	})

	return handleHttpAuthErrors(async () => {
		const response = await axios.get(url, { timeout: SENDER_TRUST_TIMEOUT })
		return response.data.trusted === true
	})
}
