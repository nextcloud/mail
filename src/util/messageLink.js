/*!
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { generateUrl } from '@nextcloud/router'
import { Base64 } from 'js-base64'

/**
 * Absolute link that opens a message, independent of the mailbox it is in
 *
 * @param {string} messageId The RFC 5322 Message-ID, with or without angle brackets
 * @return {string}
 */
export function getMessageLink(messageId) {
	const trimmedMessageId = messageId.trim().replace(/^<|>$/g, '')
	return window.location.origin + generateUrl('/apps/mail/open/' + Base64.encodeURL(trimmedMessageId))
}
