/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { generateUrl } from '@nextcloud/router'
import escapeHtml from 'escape-html'

/**
 * Link to a saved file in the Files app.
 *
 * @param {number} fileId id of the saved file
 * @param {string} dir folder containing the file
 * @return {string}
 */
export function fileLocationUrl(fileId, dir) {
	return generateUrl('/apps/files/files/{fileId}?dir={dir}&openfile=true', {
		fileId,
		dir,
	})
}

/**
 * Link to a folder in the Files app.
 *
 * @param {string} dir folder to open
 * @return {string}
 */
export function folderLocationUrl(dir) {
	return generateUrl('/apps/files/files?dir={dir}', { dir })
}

/**
 * Build the HTML success message shown after saving attachments to Files.
 *
 * @param {string} savedText translated confirmation text
 * @param {string} goToFilesText translated link text
 * @param {string[]} urls one link per saved location
 * @return {string}
 */
export function buildSavedMessage(savedText, goToFilesText, urls) {
	const links = urls
		.map((url) => `<p><a href="${escapeHtml(url)}" target="_blank" rel="noopener noreferrer"><strong><u>${escapeHtml(goToFilesText)}</u></strong></a></p>`)
		.join('')

	return `<div><p>${escapeHtml(savedText)}</p>${links}</div>`
}
