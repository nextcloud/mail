/*!
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import DOMPurify from 'dompurify'

const purifier = DOMPurify(window)

const KEPT_LINK_SCHEMES = ['notes']
const keptLinkPattern = new RegExp(`^(?:${KEPT_LINK_SCHEMES.join('|')}):`, 'i')

// Keeps the links with these schemes that the server-side sanitizer lets through
purifier.addHook('uponSanitizeAttribute', (node, data) => {
	if (node.nodeName === 'A' && data.attrName === 'href' && keptLinkPattern.test(data.attrValue)) {
		data.forceKeepAttr = true
	}
})

/**
 * Sanitize the HTML of a message that is loaded into the composer
 *
 * @param {string} html the message body
 * @return {string}
 */
export function sanitizeQuotedHtml(html) {
	return purifier.sanitize(html, {
		FORBID_TAGS: ['style'],
	})
}
