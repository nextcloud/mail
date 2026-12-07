/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { Command } from 'ckeditor5'

export default class MoveCursorBelowQuoteCommand extends Command {
	constructor(editor) {
		super(editor)

		this.affectsData = false
	}

	execute() {
		const editor = this.editor
		const lineBelowQuote = Array.from(editor.model.document.getRoot().getChildren())
			.findLast((child) => child.is('element', 'quote'))
			?.nextSibling
		if (!lineBelowQuote?.is('element', 'paragraph')) {
			return
		}

		editor.model.change((writer) => {
			writer.setSelection(lineBelowQuote, 0)
		})
		editor.editing.view.scrollToTheSelection()
	}
}
