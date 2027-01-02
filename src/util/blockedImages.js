/*!
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/**
 * Get the address of an external image from the proxy url the server put in data-original-src
 *
 * @param {string} proxyUrl the value of data-original-src
 * @return {string|null} the absolute http(s) address, or null
 */
function originalImageUrl(proxyUrl) {
	try {
		const src = new URL(proxyUrl, window.location.origin).searchParams.get('src')
		if (!src) {
			return null
		}
		const url = new URL(src)
		return url.protocol === 'http:' || url.protocol === 'https:' ? url.href : null
	} catch {
		return null
	}
}

/**
 * Undo the blocking of external images in a message loaded into the composer
 *
 * The server replaces each external image with a placeholder and keeps the
 * original in data-original-src. The placeholder must not reach the
 * recipients. If the images may be loaded, they get their original address
 * back, otherwise they are left out.
 *
 * @param {string} html the message body
 * @param {boolean} trusted whether the external images may be loaded
 * @return {string}
 */
export function restoreBlockedImages(html, trusted) {
	if (!html.includes('data-original-src') && !html.includes('blocked-image.png')) {
		return html
	}

	const body = new DOMParser().parseFromString(html, 'text/html').body

	body.querySelectorAll('img[data-original-src]').forEach((image) => {
		const src = trusted ? originalImageUrl(image.getAttribute('data-original-src')) : null
		if (src === null) {
			image.remove()
			return
		}

		image.setAttribute('src', src)
		if (image.hasAttribute('data-original-style')) {
			image.setAttribute('style', image.getAttribute('data-original-style'))
		} else {
			image.removeAttribute('style')
		}
		image.removeAttribute('data-original-src')
		image.removeAttribute('data-original-style')
	})

	// Tracking pixels are blocked without keeping their address
	body.querySelectorAll('img[src$="/blocked-image.png"]').forEach((image) => image.remove())

	return body.innerHTML
}
