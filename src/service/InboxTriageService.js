/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'

/**
 * Fetch the AI-sorted unread inbox messages of all accounts with inbox triage enabled.
 *
 * @return {Promise<{pending: boolean, messages: object[]}>} The classified messages, newest first, and whether more are still being sorted.
 */
export async function fetchInboxTriage() {
	const url = generateUrl('/apps/mail/api/inbox-triage')

	const response = await axios.get(url)
	return response.data.data
}

/**
 * Move a message to another inbox triage group. Later messages from the same sender go there too.
 *
 * @param {number} id The message database id.
 * @param {string} category One of reply, fyi, invoice or newsletter.
 * @return {Promise<void>}
 */
export async function moveInboxTriageMessage(id, category) {
	const url = generateUrl('/apps/mail/api/inbox-triage/{id}', { id })

	await axios.put(url, { category })
}

/**
 * Let AI write a reply to a message and save it as a draft. Nothing is sent.
 *
 * @param {number} id The message database id.
 * @return {Promise<object>} The saved draft.
 */
export async function draftInboxTriageReply(id) {
	const url = generateUrl('/apps/mail/api/inbox-triage/{id}/draft', { id })

	const response = await axios.post(url)
	return response.data.data
}
