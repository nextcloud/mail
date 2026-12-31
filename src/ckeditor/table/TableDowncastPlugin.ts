/*!
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { ViewDocumentFragment, ViewElement } from 'ckeditor5'

import { InsertTableCommand, Plugin, Table, UpcastWriter } from 'ckeditor5'

const ALIGNMENTS: Record<string, Record<string, string>> = {
	'table-style-align-center': { 'margin-left': 'auto', 'margin-right': 'auto' },
	'table-style-block-align-right': { 'margin-left': 'auto', 'margin-right': '0' },
	'table-style-block-align-left': { 'margin-left': '0', 'margin-right': 'auto' },
	'table-style-align-right': { float: 'right', 'margin-left': 'auto', 'margin-right': '0' },
	'table-style-align-left': { float: 'left', 'margin-left': '0', 'margin-right': 'auto' },
}

const LOCAL_TABLE_ATTRIBUTE = 'ncLocalTableTracker'

const LOCAL_TABLE_CLASS = 'nc-mail-table-local'

class LocalInsertTableCommand extends InsertTableCommand {
	override execute(options: Parameters<InsertTableCommand['execute']>[0] = {}): void {
		const { model } = this.editor

		model.change((writer) => {
			super.execute(options)

			const table = model.document.selection.getFirstPosition()?.findAncestor('table')
			if (table) {
				writer.setAttribute(LOCAL_TABLE_ATTRIBUTE, true, table)
			}
		})
	}
}

export default class TableDowncastPlugin extends Plugin {
	static get requires() {
		return [Table] as const
	}

	static get pluginName() {
		return 'TableDowncast' as const
	}

	static get defaultTableProps(): Record<string, string> {
		return {
			'border-style': 'solid',
			'border-width': '1px',
			'border-color': '#000',
		}
	}

	static get defaultCellProps(): Record<string, string> {
		return {
			padding: '6px',
			'vertical-align': 'middle',
			'text-align': 'start',
		}
	}

	init(): void {
		const { editor } = this

		editor.model.schema.extend('table', { allowAttributes: [LOCAL_TABLE_ATTRIBUTE] })

		// The class keeps the marker when a draft is reopened
		editor.conversion.for('upcast').attributeToAttribute({
			view: { name: 'figure', key: 'class', value: LOCAL_TABLE_CLASS },
			model: { key: LOCAL_TABLE_ATTRIBUTE, value: true },
		})
		editor.conversion.for('downcast').attributeToAttribute({
			model: { name: 'table', key: LOCAL_TABLE_ATTRIBUTE },
			view: { key: 'class', value: LOCAL_TABLE_CLASS },
		})

		this._customInsertTable()

		editor.data.on('toView', (event) => {
			const fragment = event.return as ViewDocumentFragment
			const writer = new UpcastWriter(fragment.document)

			for (const { item } of writer.createRangeIn(fragment)) {
				const isLocalTableFigure = item.is('element', 'figure') && item.hasClass('table') && item.hasClass(LOCAL_TABLE_CLASS)
				if (isLocalTableFigure) {
					this._inlineAlignment(writer, item)
				}
			}
		}, { priority: 'low' })
	}

	_customInsertTable(): void {
		const { commands } = this.editor

		// The CKEditor "insertTable" is replaced with a custom one, to track
		// tables inserted by the editor itself (and not previously present in
		// the body of the message, e.g. while replying to an existing email
		// containing other tables) and apply modifications only on those
		commands.get('insertTable')?.destroy()
		commands.add('insertTable', new LocalInsertTableCommand(this.editor))
	}

	_inlineAlignment(writer: UpcastWriter, figure: ViewElement): void {
		const className = Object.keys(ALIGNMENTS).find((candidate) => figure.hasClass(candidate))
			?? 'table-style-align-center'
		const alignment = ALIGNMENTS[className]

		writer.setStyle(alignment, figure)

		const table = [...figure.getChildren()].find((child): child is ViewElement => child.is('element', 'table'))
		if (!table) {
			return
		}

		// The following code is meant to inline a style as much similar to the
		// one seen in the WYSIWYG editor.
		// When an expected CSS attribute is missing, a default is hard-coded in
		// the resulting HTML

		writer.setStyle({
			'border-collapse': 'collapse',
			'border-spacing': '0',
		}, table)

		if (!alignment.float) {
			writer.setStyle({
				'margin-left': alignment['margin-left'],
				'margin-right': alignment['margin-right'],
			}, table)
		}

		// User's width is (eventually) set to the parent <figure>.
		// If the CSS attribute has been set, the table spreads for all
		// available width. Otherwise, it fallbacks to his natural width
		if (figure.hasStyle('width')) {
			writer.setStyle({
				width: '100%',
			}, table)
		}

		this._enforceAttributes(writer, table, TableDowncastPlugin.defaultTableProps)

		const cellProps = { ...TableDowncastPlugin.defaultCellProps, ...TableDowncastPlugin.defaultTableProps }
		for (const { item } of writer.createRangeIn(table)) {
			if ((!item.is('element', 'td') && !item.is('element', 'th')) || item.findAncestor('table') !== table) {
				continue
			}

			this._enforceAttributes(writer, item, cellProps)
		}
	}

	_enforceAttributes(writer: UpcastWriter, element: ViewElement, defaults: Record<string, string>): void {
		for (const [name, value] of Object.entries(defaults)) {
			if (!element.hasStyle(name)) {
				writer.setStyle({
					[name]: value,
				}, element)
			}
		}
	}
}
