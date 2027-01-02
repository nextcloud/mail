/*!
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { restoreBlockedImages } from '../../../util/blockedImages.js'

const PROXY = '/index.php/apps/mail/proxy?src='
const PLACEHOLDER = '/apps-shared/mail/img/blocked-image.png'

/**
 * @param {string} src the original address
 * @param {string} [style] the original style attribute
 * @return {string} the image as the server sends it
 */
function blocked(src, style) {
	const originalStyle = style === undefined ? '' : ` data-original-style="${style}"`
	const hidden = style === undefined ? 'display: none !important;' : `${style}; display: none !important;`
	return `<img src="${PLACEHOLDER}" data-original-src="${PROXY}${encodeURIComponent(src)}"${originalStyle} style="${hidden}" alt="logo">`
}

/**
 * @param {string} html a body
 * @return {Element} the body parsed
 */
function parse(html) {
	return new DOMParser().parseFromString(html, 'text/html').body
}

describe('blockedImages', () => {
	describe('restoreBlockedImages', () => {
		it('gives a trusted image its original address and style back', () => {
			const html = `<p>Hi</p>${blocked('https://example.com/logo.png', 'width: 64px')}`

			const img = parse(restoreBlockedImages(html, true)).querySelector('img')

			expect(img.getAttribute('src')).toBe('https://example.com/logo.png')
			expect(img.getAttribute('style')).toBe('width: 64px')
			expect(img.hasAttribute('data-original-src')).toBe(false)
			expect(img.hasAttribute('data-original-style')).toBe(false)
			expect(img.getAttribute('alt')).toBe('logo')
		})

		it('drops the hiding style of a trusted image that had no style', () => {
			const html = blocked('http://example.com/logo.png')

			const img = parse(restoreBlockedImages(html, true)).querySelector('img')

			expect(img.getAttribute('src')).toBe('http://example.com/logo.png')
			expect(img.hasAttribute('style')).toBe(false)
		})

		it('leaves out an image that is not trusted', () => {
			const html = `<p>Hi</p>${blocked('https://example.com/logo.png')}`

			const result = restoreBlockedImages(html, false)

			expect(parse(result).querySelector('img')).toBeNull()
			expect(result).toContain('<p>Hi</p>')
			expect(result).not.toContain('blocked-image.png')
		})

		it.each([
			['javascript:alert(1)'],
			['data:image/png;base64,AAAA'],
			['/relative/logo.png'],
		])('leaves out a trusted image whose original address is %s', (src) => {
			const result = restoreBlockedImages(blocked(src), true)

			expect(parse(result).querySelector('img')).toBeNull()
		})

		it('leaves out a trusted image whose proxy address has no source', () => {
			const html = `<img src="${PLACEHOLDER}" data-original-src="/index.php/apps/mail/proxy" style="display: none !important;">`

			expect(parse(restoreBlockedImages(html, true)).querySelector('img')).toBeNull()
		})

		it('never puts the proxy address in the message', () => {
			const result = restoreBlockedImages(blocked('https://example.com/logo.png'), true)

			expect(result).not.toContain('/apps/mail/proxy')
		})

		it('leaves out a blocked tracking pixel', () => {
			const html = `<p>Hi</p><img src="${PLACEHOLDER}" width="1" height="1" style="display: none !important;">`

			const result = restoreBlockedImages(html, true)

			expect(parse(result).querySelector('img')).toBeNull()
			expect(result).toContain('<p>Hi</p>')
		})

		it('keeps images that were not blocked', () => {
			const html = '<p>Hi <a href="https://example.com">link</a></p><img src="cid:logo@example.com"><img src="data:image/png;base64,AAAA">'

			expect(restoreBlockedImages(html, false)).toBe(html)
			expect(restoreBlockedImages(html, true)).toBe(html)
		})

		it('keeps other images when one is restored', () => {
			const html = `<img src="cid:logo@example.com">${blocked('https://example.com/logo.png')}`

			const images = parse(restoreBlockedImages(html, true)).querySelectorAll('img')

			expect([...images].map((img) => img.getAttribute('src')))
				.toEqual(['cid:logo@example.com', 'https://example.com/logo.png'])
		})
	})
})
