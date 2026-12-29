/*!
 * SPDX-FileCopyrightText: 2023 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { Paragraph } from 'ckeditor5'
import PickerPlugin from '../../../ckeditor/smartpicker/PickerPlugin.js'
import VirtualTestEditor from '../../virtualtesteditor.js'

describe('PickerPlugin', () => {
	it('Insert an item and remove trigger symbol', async () => {
		const text = '<p>Hello /</p>'
		const expected = '<p>Hello I am a link</p>'

		const editor = await VirtualTestEditor.create({
			licenseKey: 'GPL',
			initialData: text,
			plugins: [Paragraph, PickerPlugin],
		})

		editor.model.change((writer) => {
			writer.setSelection(editor.model.document.getRoot(), 'end')
		})

		editor.execute(
			'insertItem',
			'I am a link',
			'/',
		)

		expect(editor.getData()).toEqual(expected)
	})

	describe.each([
		['keeps line breaks and blank lines', 'Dear all,\n\nBye', '<p>Hello Dear all,</p><p>&nbsp;</p><p>Bye</p>'],
		['handles CRLF line breaks', 'a\r\nb', '<p>Hello a</p><p>b</p>'],
		['escapes special characters', '<foo@example.test> & co', '<p>Hello &lt;foo@example.test&gt; &amp; co</p>'],
	])('slash trigger', (name, item, expected) => {
		it(name, async () => {
			const editor = await VirtualTestEditor.create({
				licenseKey: 'GPL',
				initialData: '<p>Hello /</p>',
				plugins: [Paragraph, PickerPlugin],
			})
			editor.model.change((writer) => {
				writer.setSelection(editor.model.document.getRoot(), 'end')
			})

			editor.execute('insertItem', item, '/')

			expect(editor.getData()).toEqual(expected)
		})
	})

	it('inserts an emoji on the same line', async () => {
		const editor = await VirtualTestEditor.create({
			licenseKey: 'GPL',
			initialData: '<p>Hello :</p>',
			plugins: [Paragraph, PickerPlugin],
		})
		editor.model.change((writer) => {
			writer.setSelection(editor.model.document.getRoot(), 'end')
		})

		editor.execute('insertItem', '😀', ':')

		expect(editor.getData()).toEqual('<p>Hello 😀</p>')
	})
})
