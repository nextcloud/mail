/*!
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { ClassicEditor, Paragraph, Table, TableCellProperties, TableColumnResize, TableProperties, Undo } from 'ckeditor5'
import TableDowncastPlugin from '../../../../ckeditor/table/TableDowncastPlugin.ts'

// The editor UI observes the size of its toolbar, which jsdom does not provide.
window.ResizeObserver = class {
	observe() {}
	unobserve() {}
	disconnect() {}
}

const DEFAULT_BORDER = {
	borderStyle: 'solid',
	borderWidth: '1px',
	borderColor: '#000',
}

/**
 * Get the data of an editor initialised with the given content.
 *
 * @param {string} initialData content to load into the editor
 * @param {Function} [edit] changes to apply to the editor before reading its data
 * @return {Promise<string>} the editor's data output
 */
async function downcast(initialData, edit = () => {}) {
	const element = document.createElement('div')
	document.body.appendChild(element)

	const editor = await ClassicEditor.create(element, {
		licenseKey: 'GPL',
		initialData,
		plugins: [Paragraph, Undo, Table, TableColumnResize, TableProperties, TableCellProperties, TableDowncastPlugin],
		table: {
			tableProperties: { defaultProperties: DEFAULT_BORDER },
			tableCellProperties: { defaultProperties: DEFAULT_BORDER },
		},
	})

	edit(editor)
	const data = editor.data.get()
	await editor.destroy()
	element.remove()

	return data
}

/**
 * A one cell table wrapped in a figure, as written for a table inserted in the editor.
 *
 * @param {object} options the table options
 * @param {string} [options.figureClass] extra class on the figure
 * @param {string} [options.figureStyle] style of the figure
 * @param {string} [options.tableStyle] style of the table
 * @param {string} [options.cellStyle] style of the cell
 * @return {string} the figure markup
 */
function table({ figureClass = '', figureStyle = '', tableStyle = '', cellStyle = '' } = {}) {
	return `<figure class="table nc-mail-table-local ${figureClass}" style="${figureStyle}">`
		+ `<table style="${tableStyle}"><tbody><tr><td style="${cellStyle}">cell</td></tr></tbody></table>`
		+ '</figure>'
}

/**
 * The value of the style attribute of the first element with the given tag.
 *
 * @param {string} data the editor's data output
 * @param {string} tag the tag name to look for
 * @return {string} the style attribute
 */
function styleOf(data, tag) {
	const container = document.createElement('div')
	container.innerHTML = data

	return container.querySelector(tag).getAttribute('style')
}

describe('TableDowncastPlugin', () => {
	it('default table inline formatting', async () => {
		const data = await downcast(table())

		expect(styleOf(data, 'figure')).toContain('margin-left:auto;margin-right:auto;')
		expect(styleOf(data, 'table')).toContain('margin-left:auto;margin-right:auto;')
		expect(styleOf(data, 'table')).toContain('border-collapse:collapse;')
		expect(styleOf(data, 'table')).toContain('border-spacing:0;')
		expect(styleOf(data, 'table')).toContain('border:1px solid #000;')
		expect(styleOf(data, 'td')).toContain('border:1px solid #000;')
		expect(styleOf(data, 'td')).toContain('padding:6px;')
		expect(styleOf(data, 'td')).toContain('text-align:start;')
		expect(styleOf(data, 'td')).toContain('vertical-align:middle;')
	})

	it('styles a table inserted with the table command', async () => {
		const data = await downcast('<p>text</p>', (editor) => {
			editor.execute('insertTable', { rows: 1, columns: 1 })
		})

		expect(data).toContain('nc-mail-table-local')
		expect(styleOf(data, 'table')).toContain('border-collapse:collapse;')
		expect(styleOf(data, 'td')).toContain('padding:6px;')
	})

	it('undoes the insertion of a table in a single step', async () => {
		const data = await downcast('<p>text</p>', (editor) => {
			editor.execute('insertTable', { rows: 1, columns: 1 })
			editor.execute('undo')
		})

		expect(data).toBe('<p>text</p>')
	})

	it('leaves a table not inserted in the editor untouched', async () => {
		const data = await downcast('<figure class="table"><table><tbody><tr><td>cell</td></tr></tbody></table></figure>')

		expect(data).not.toContain('nc-mail-table-local')
		expect(data).not.toContain('style=')
	})

	it('leaves a bare table untouched', async () => {
		const data = await downcast('<table><tbody><tr><td>cell</td></tr></tbody></table>')

		expect(data).not.toContain('nc-mail-table-local')
		expect(data).not.toContain('style=')
	})

	it('inlines the styles of a right aligned table', async () => {
		const data = await downcast(table({ figureClass: 'table-style-block-align-right' }))

		expect(data).toContain('table-style-block-align-right')
		expect(styleOf(data, 'figure')).toContain('margin-left:auto;margin-right:0;')
		expect(styleOf(data, 'table')).toContain('margin-left:auto;margin-right:0;')
	})

	it('floats a table wrapped by text on the right', async () => {
		const data = await downcast(table({ figureClass: 'table-style-align-right' }))

		expect(styleOf(data, 'figure')).toContain('float:right;')
		expect(styleOf(data, 'figure')).toContain('margin-left:auto;margin-right:0;')
		expect(styleOf(data, 'table')).not.toContain('margin')
	})

	it('floats a table wrapped by text on the left', async () => {
		const data = await downcast(table({ figureClass: 'table-style-align-left' }))

		expect(styleOf(data, 'figure')).toContain('float:left;')
		expect(styleOf(data, 'figure')).toContain('margin-left:0;margin-right:auto;')
		expect(styleOf(data, 'table')).not.toContain('margin')
	})

	it('stretches the table over a resized figure', async () => {
		const data = await downcast(table({ figureStyle: 'width:50%;' }))

		expect(styleOf(data, 'figure')).toContain('width:50%;')
		expect(styleOf(data, 'table')).toContain('width:100%;')
	})

	it('styles header cells like data cells', async () => {
		const data = await downcast('<figure class="table nc-mail-table-local"><table><tbody><tr><th>head</th></tr></tbody></table></figure>')

		expect(styleOf(data, 'th')).toContain('border:1px solid #000;')
		expect(styleOf(data, 'th')).toContain('padding:6px;')
	})

	it('keeps the border the user set on the table', async () => {
		const data = await downcast(table({ tableStyle: 'border:2px dashed #f00;' }))

		expect(styleOf(data, 'table')).toContain('border:2px dashed #f00;')
		expect(styleOf(data, 'table')).not.toContain('#000')
	})

	it('keeps the properties the user set on a cell', async () => {
		const data = await downcast(table({ cellStyle: 'border:3px dotted #0f0;padding:10px;vertical-align:top;text-align:right;' }))

		expect(styleOf(data, 'td')).toBe('border:3px dotted #0f0;padding:10px;text-align:right;vertical-align:top;')
	})

	it('only fills in the cell properties the user did not set', async () => {
		const data = await downcast(table({ cellStyle: 'padding:10px;' }))

		expect(styleOf(data, 'td')).toContain('padding:10px;')
		expect(styleOf(data, 'td')).toContain('border:1px solid #000;')
		expect(styleOf(data, 'td')).toContain('vertical-align:middle;')
	})

	it('keeps styling an inserted table when the message is reopened', async () => {
		const sent = await downcast('<p>text</p>', (editor) => {
			editor.execute('insertTable', { rows: 1, columns: 1 })
		})
		const resent = await downcast(sent)

		expect(resent).toBe(sent)
	})

	it('keeps the styles when the message is reopened and sent again', async () => {
		const sent = await downcast(table({ figureClass: 'table-style-block-align-right', figureStyle: 'width:50%;' }))
		const resent = await downcast(sent)

		expect(resent).toBe(sent)
	})
})
