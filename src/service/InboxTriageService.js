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
