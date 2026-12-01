/**
 * SPDX-FileCopyrightText: 2022 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { ListEditing, Paragraph, ShiftEnter } from 'ckeditor5'
import MailPlugin from '../../../ckeditor/mail/MailPlugin.js'
import VirtualTestEditor from '../../virtualtesteditor.js'

/**
 * Paste clipboard data into the editor
 *
 * @param {VirtualTestEditor} editor the editor
 * @param {Record<string, string>} data clipboard data by MIME type
 */
function paste(editor, data) {
	editor.editing.view.document.fire('paste', {
		preventDefault: () => {},
		stopPropagation: () => {},
		dataTransfer: {
			getData: (type) => data[type] ?? '',
		},
	})
}

/**
 * Copy the whole editor content
 *
 * @param {VirtualTestEditor} editor the editor
 * @return {Record<string, string>} clipboard data by MIME type
 */
function copyAll(editor) {
	const data = {}
	editor.model.change((writer) => {
		writer.setSelection(editor.model.document.getRoot(), 'in')
	})
	editor.editing.view.document.fire('copy', {
		dataTransfer: {
			setData: (type, value) => {
				data[type] = value
			},
			getData: (type) => data[type] ?? '',
		},
		preventDefault: () => {},
	})
	return data
}

/**
 * @param {...string} lines the content of each paragraph
 * @return {string} the editor data for these paragraphs
 */
function paragraphs(...lines) {
	return lines.map((line) => `<p style="margin:0;">${line || '&nbsp;'}</p>`).join('')
}

describe('MailPlugin', () => {
	let editor

	beforeEach(async () => {
		editor = await VirtualTestEditor.create({
			licenseKey: 'GPL',
			plugins: [Paragraph, ShiftEnter, ListEditing, MailPlugin],
		})
		// There is no DOM to scroll to the pasted content
		editor.editing.view.scrollToTheSelection = () => {}
	})

	it('Add margin:0 to paragraph', async () => {
		editor.setData('<p>bonjour bonjour</p>')

		expect(editor.getData()).toEqual('<p style="margin:0;">bonjour bonjour</p>')
	})

	describe('pasting plain text', () => {
		it('pastes one paragraph per line', () => {
			paste(editor, { 'text/plain': 'Testing testing\nThis is second line\n\nHere is another paragraph\n\n\nAnd another paragraph' })

			expect(editor.getData()).toEqual(paragraphs('Testing testing', 'This is second line', '', 'Here is another paragraph', '', '', 'And another paragraph'))
		})

		it('handles Windows line endings', () => {
			paste(editor, { 'text/plain': 'One\r\n\r\nTwo' })

			expect(editor.getData()).toEqual(paragraphs('One', '', 'Two'))
		})

		it('keeps text without line breaks in the current paragraph', () => {
			editor.setData('<p>ab</p>')
			editor.model.change((writer) => {
				writer.setSelection(editor.model.document.getRoot().getChild(0), 1)
			})

			paste(editor, { 'text/plain': 'x' })

			expect(editor.getData()).toEqual(paragraphs('axb'))
		})

		it('splits the current paragraph like pressing Enter', () => {
			editor.setData('<p>ab</p>')
			editor.model.change((writer) => {
				writer.setSelection(editor.model.document.getRoot().getChild(0), 1)
			})

			paste(editor, { 'text/plain': 'x\n\ny' })

			expect(editor.getData()).toEqual(paragraphs('ax', '', 'yb'))
		})
	})

	describe('pasting HTML', () => {
		it('adds a blank line between paragraphs with margins', () => {
			paste(editor, { 'text/html': '<p>Lorem ipsum</p>\n<p>Dolor sit amet</p>', 'text/plain': 'Lorem ipsum\n\nDolor sit amet' })

			expect(editor.getData()).toEqual(paragraphs('Lorem ipsum', '', 'Dolor sit amet'))
		})

		it('finds paragraphs nested in other elements', () => {
			paste(editor, { 'text/html': '<div><p>Lorem ipsum</p><p>Dolor sit amet</p></div>' })

			expect(editor.getData()).toEqual(paragraphs('Lorem ipsum', '', 'Dolor sit amet'))
		})

		it.each([
			'<p style="margin:0;">Line one</p><p style="margin:0;">Line two</p>',
			'<p style="margin-top:0pt;margin-bottom:0pt;">Line one</p><p style="margin-top:0pt;margin-bottom:0pt;">Line two</p>',
			'<p style="margin:0 0 0 1em;">Line one</p><p style="margin:0px;">Line two</p>',
			'<div>Line one</div><div>Line two</div>',
		])('does not add a blank line between lines without space between them: %s', (html) => {
			paste(editor, { 'text/html': html })

			expect(editor.getData()).toEqual(paragraphs('Line one', 'Line two'))
		})

		it('adds a blank line when only one side has no margin', () => {
			paste(editor, { 'text/html': '<p style="margin-bottom:0;">Line one</p><p>Line two</p>' })

			expect(editor.getData()).toEqual(paragraphs('Line one', '', 'Line two'))
		})

		it('does not add a blank line between lines that are adjacent in the plain text', () => {
			paste(editor, {
				'text/html': '<p style="margin-bottom: 0in">One</p><p style="margin-bottom: 0in">Two</p><p style="margin-bottom: 0in"><br></p><p style="margin-bottom: 0in">Three</p>',
				'text/plain': 'One\nTwo\n\nThree',
			})

			expect(editor.getData()).toEqual(paragraphs('One', 'Two', '', 'Three'))
		})

		it('turns line breaks between blocks into blank lines', () => {
			paste(editor, { 'text/html': '<b><p style="margin:0pt;">One</p><br><p style="margin:0pt;">Two</p><br><br><p style="margin:0pt;">Three</p></b>' })

			expect(editor.getData()).toEqual(paragraphs('One', '', 'Two', '', '', 'Three'))
		})

		it('keeps divs with only a line break as blank lines', () => {
			paste(editor, { 'text/html': '<div dir="ltr">Hi,<div><br></div><div>first line</div><div><br></div><div><br></div><div>Bye</div></div>' })

			expect(editor.getData()).toEqual(paragraphs('Hi,', '', 'first line', '', '', 'Bye'))
		})

		it('drops a line break at the end of a paragraph', () => {
			paste(editor, { 'text/html': '<div>Line one<br>Line two<br><br>Line four<br></div><div>Next</div>' })

			expect(editor.getData()).toEqual(paragraphs('Line one<br>Line two<br><br>Line four', 'Next'))
		})

		it('keeps the lines of preformatted text', () => {
			paste(editor, { 'text/html': '<pre>line one\nline two\n\nline four\n</pre>' })

			expect(editor.getData()).toEqual(paragraphs('line one<br>line two<br><br>line four'))
		})

		it('does not change content copied from the composer', () => {
			editor.setData('<p>Best regards,</p><p>Jan</p><p>&nbsp;</p><p>PS<br>&nbsp;</p>')
			const copied = editor.getData()
			editor.setData('')

			paste(editor, { 'text/html': copied })

			expect(editor.getData()).toEqual(copied)
		})
	})

	it('keeps lists when pasting HTML into an editor with list support', () => {
		paste(editor, { 'text/html': '<ul><li>One</li><li>Two</li></ul>', 'text/plain': 'One\nTwo' })

		expect(editor.getData()).toContain('<ul><li')
		expect(editor.getData()).not.toContain('- One')
	})

	describe('pasting lists into an editor without list support', () => {
		let plainEditor

		beforeEach(async () => {
			plainEditor = await VirtualTestEditor.create({
				licenseKey: 'GPL',
				plugins: [Paragraph, ShiftEnter, MailPlugin],
			})
			plainEditor.editing.view.scrollToTheSelection = () => {}
		})

		it('marks the items of a list from HTML copied from a text editor', () => {
			paste(plainEditor, {
				'text/html': '<p>Test</p><ul><li><p>LIst</p></li><li><p>item</p></li></ul><p>Hello</p>',
				'text/plain': 'Test\n\n- LIst\n- item\n\nHello',
			})

			expect(plainEditor.getData()).toEqual(paragraphs('Test', '- LIst', '- item', 'Hello'))
		})

		it('marks the items of an unordered list', () => {
			paste(plainEditor, { 'text/html': '<ul><li>One</li><li>Two</li></ul>' })

			expect(plainEditor.getData()).toEqual(paragraphs('- One', '- Two'))
		})

		it('numbers the items of an ordered list', () => {
			paste(plainEditor, { 'text/html': '<ol><li>One</li><li>Two</li></ol>' })

			expect(plainEditor.getData()).toEqual(paragraphs('1. One', '2. Two'))
		})

		it('numbers the items of an ordered list from its start attribute', () => {
			paste(plainEditor, { 'text/html': '<ol start="3"><li>One</li><li>Two</li></ol>' })

			expect(plainEditor.getData()).toEqual(paragraphs('3. One', '4. Two'))
		})

		it('numbers the items from 1 if the start attribute is not a number', () => {
			paste(plainEditor, { 'text/html': '<ol start="x"><li>One</li><li>Two</li></ol>' })

			expect(plainEditor.getData()).toEqual(paragraphs('1. One', '2. Two'))
		})

		it('indents nested lists', () => {
			paste(plainEditor, { 'text/html': '<ul><li>A<ul><li>B</li></ul></li><li>C</li></ul>' })

			expect(plainEditor.getData()).toEqual(paragraphs('- A', '&nbsp; - B', '- C'))
		})

		it('marks lists inside other blocks', () => {
			paste(plainEditor, { 'text/html': '<blockquote><ol><li>X</li><li>Y</li></ol></blockquote>' })

			expect(plainEditor.getData()).toEqual(paragraphs('1. X', '2. Y'))
		})

		it('pastes a single list item inline', () => {
			plainEditor.setData('<p>Hello world</p>')
			plainEditor.model.change((writer) => {
				writer.setSelection(plainEditor.model.document.getRoot().getChild(0), 6)
			})

			paste(plainEditor, { 'text/html': '<ul><li>One</li></ul>' })

			expect(plainEditor.getData()).toEqual(paragraphs('Hello Oneworld'))
		})

		it('does not add a blank line inside a list item between lines that are adjacent in the plain text', () => {
			paste(plainEditor, {
				'text/html': '<ul><li><p style="margin-bottom: 0in">One</p><p style="margin-bottom: 0in">Two</p></li><li>Three</li></ul>',
				'text/plain': 'One\nTwo\nThree',
			})

			expect(plainEditor.getData()).toEqual(paragraphs('- One', 'Two', '- Three'))
		})

		it('marks bare list items', () => {
			paste(plainEditor, { 'text/html': '<li>A</li><li>B</li>' })

			expect(plainEditor.getData()).toEqual(paragraphs('- A', '- B'))
		})

		it.each([
			['a list after a bare item', '<li>A</li><ul><li>B</li></ul><li>C</li>'],
			['a list directly inside a list', '<ul><li>A</li><ul><li>B</li></ul><li>C</li></ul>'],
		])('nests %s', (_, html) => {
			paste(plainEditor, { 'text/html': html })

			expect(plainEditor.getData()).toEqual(paragraphs('- A', '&nbsp; - B', '- C'))
		})

		it('indents items of a list nested twice', () => {
			paste(plainEditor, { 'text/html': '<ul><li>A<ul><li>B<ul><li>C</li></ul></li></ul></li></ul>' })

			expect(plainEditor.getData()).toEqual(paragraphs('- A', '&nbsp; - B', '&nbsp; &nbsp; - C'))
		})

		it('numbers items from their value attribute', () => {
			paste(plainEditor, { 'text/html': '<ol><li>a</li><li value="5">b</li><li>c</li></ol>' })

			expect(plainEditor.getData()).toEqual(paragraphs('1. a', '5. b', '6. c'))
		})

		it('counts down in a reversed list', () => {
			paste(plainEditor, { 'text/html': '<ol reversed><li>a</li><li>b</li><li>c</li></ol>' })

			expect(plainEditor.getData()).toEqual(paragraphs('3. a', '2. b', '1. c'))
		})

		it('counts down from the start attribute in a reversed list', () => {
			paste(plainEditor, { 'text/html': '<ol reversed start="5"><li>a</li><li>b</li></ol>' })

			expect(plainEditor.getData()).toEqual(paragraphs('5. a', '4. b'))
		})

		it.each([
			['a', 'a. x', 'b. y'],
			['A', 'A. x', 'B. y'],
		])('numbers with letters for type %s', (type, first, second) => {
			paste(plainEditor, { 'text/html': `<ol type="${type}"><li>x</li><li>y</li></ol>` })

			expect(plainEditor.getData()).toEqual(paragraphs(first, second))
		})

		it.each([
			['i', 'i. a', 'ii. b', 'iii. c', 'iv. d'],
			['I', 'I. a', 'II. b', 'III. c', 'IV. d'],
		])('numbers with roman numerals for type %s', (type, ...lines) => {
			paste(plainEditor, { 'text/html': `<ol type="${type}"><li>a</li><li>b</li><li>c</li><li>d</li></ol>` })

			expect(plainEditor.getData()).toEqual(paragraphs(...lines))
		})

		it.each([
			['Text', '<ul><li><input type="checkbox"> <span>todo</span></li><li><input type="checkbox"> <span>done</span></li></ul>'],
			['Tiptap', '<ul data-type="taskList"><li><label><input type="checkbox"><span></span></label><div><p>todo</p></div></li><li><label><input type="checkbox"><span></span></label><div><p>done</p></div></li></ul>'],
			['label', '<ul><li><label><input type="checkbox"> todo</label></li><li><label><input type="checkbox"> done</label></li></ul>'],
		])('puts the marker in front of the text of task list items, as in %s', (_, html) => {
			paste(plainEditor, { 'text/html': html })

			expect(plainEditor.getData()).toEqual(paragraphs('- todo', '- done'))
		})

		it('does not mark an empty list item', () => {
			paste(plainEditor, { 'text/html': '<ul><li><p><br></p></li><li>A</li><li>B</li></ul>' })

			expect(plainEditor.getData()).toEqual(paragraphs('', '- A', '- B'))
		})

		it.each([
			['a lone list item', '<li>One</li>'],
			['a list with one item', '<ul><li>One</li></ul>'],
			['a list with one item and whitespace around it', '<ul>\n  <li>One</li>\n</ul> '],
		])('pastes %s inline', (_, html) => {
			plainEditor.setData('<p>Hello world</p>')
			plainEditor.model.change((writer) => {
				writer.setSelection(plainEditor.model.document.getRoot().getChild(0), 6)
			})

			paste(plainEditor, { 'text/html': html })

			expect(plainEditor.getData()).toEqual(paragraphs('Hello Oneworld'))
		})

		it('pastes a list item with an empty item inline as main does', () => {
			plainEditor.setData('<p>Hello world</p>')
			plainEditor.model.change((writer) => {
				writer.setSelection(plainEditor.model.document.getRoot().getChild(0), 6)
			})

			paste(plainEditor, { 'text/html': '<ul><li><p>One</p></li><li><p><br></p></li></ul>' })

			expect(plainEditor.getData()).toEqual(paragraphs('Hello One', 'world'))
		})

		it('marks the items of a list whose first item contains a nested list', () => {
			paste(plainEditor, { 'text/html': '<ul><li>One<ul><li>Two</li></ul></li></ul>' })

			expect(plainEditor.getData()).toEqual(paragraphs('- One', '&nbsp; - Two'))
		})

		it('marks a single list item in a longer paste', () => {
			paste(plainEditor, { 'text/html': '<h2>TODO</h2><ul><li>One</li></ul>' })

			expect(plainEditor.getData()).toEqual(paragraphs('TODO', '- One'))
		})

		it('marks the items of a nested list copied from inside a list', () => {
			paste(plainEditor, { 'text/html': '<ul><li><ul><li>B</li><li>C</li></ul></li></ul>' })

			expect(plainEditor.getData()).toEqual(paragraphs('- B', '- C'))
		})

		it('nests the lists of an item without text under the item before it', () => {
			paste(plainEditor, { 'text/html': '<ul><li>A</li><li style="list-style-type:none"><ul><li>B</li><li>B2</li></ul></li><li>C</li></ul>' })

			expect(plainEditor.getData()).toEqual(paragraphs('- A', '&nbsp; - B', '&nbsp; - B2', '- C'))
		})

		it('counts items without text in numbering', () => {
			paste(plainEditor, { 'text/html': '<ol><li>Open</li><li><br></li><li>Save</li></ol>' })

			expect(plainEditor.getData()).toEqual(paragraphs('1. Open', '3. Save'))
		})

		it('marks a nested menu item once', () => {
			paste(plainEditor, { 'text/html': '<li><menu><li>B</li></menu></li><li>C</li>' })

			expect(plainEditor.getData()).toEqual(paragraphs('- B', '- C'))
		})

		it.each(['div', 'article'])('pastes a single item of a list in a %s inline', (wrapper) => {
			plainEditor.setData('<p>Hello world</p>')
			plainEditor.model.change((writer) => {
				writer.setSelection(plainEditor.model.document.getRoot().getChild(0), 6)
			})

			paste(plainEditor, { 'text/html': `<${wrapper}><ul><li><p>One</p></li><li><p><br></p></li></ul></${wrapper}>` })

			expect(plainEditor.getData()).toEqual(paragraphs('Hello One', 'world'))
		})

		it.each(['pre', 'pre-wrap', 'break-spaces'])('keeps the indentation of the first line of a white-space %s block', (whiteSpace) => {
			paste(plainEditor, { 'text/html': `<ul><li><div style="white-space: ${whiteSpace}">  indented\n  x</div></li><li>two</li></ul>` })

			expect(plainEditor.getData()).toEqual('<p style="margin:0;">- &nbsp; indented<br>&nbsp; x</p><p style="margin:0;">- two</p>')
		})

		it('keeps the indentation of the first line of syntax-highlighted code', () => {
			paste(plainEditor, { 'text/html': '<ul><li><pre><code>  <span>return</span> x;</code></pre></li><li>two</li></ul>' })

			expect(plainEditor.getData()).toEqual('<p style="margin:0;">- &nbsp; return x;</p><p style="margin:0;">- two</p>')
		})

		it('keeps the indentation of a code block in a list item', () => {
			paste(plainEditor, { 'text/html': '<ul><li><pre>  indented\n  x</pre></li><li>two</li></ul>' })

			expect(plainEditor.getData()).toEqual('<p style="margin:0;">- &nbsp; indented<br>&nbsp; x</p><p style="margin:0;">- two</p>')
		})

		it('writes a large start attribute of a roman list in decimal', () => {
			paste(plainEditor, { 'text/html': '<ol type="i" start="100000000000"><li>a</li><li>b</li></ol>' })

			expect(plainEditor.getData()).toEqual(paragraphs('100000000000. a', '100000000001. b'))
		})

		it('falls back to the default start when it is not a safe integer', () => {
			paste(plainEditor, { 'text/html': '<ol start="9007199254740993"><li>a</li><li>b</li></ol>' })

			expect(plainEditor.getData()).toEqual(paragraphs('1. a', '2. b'))
		})

		it('keeps a large decimal start attribute', () => {
			paste(plainEditor, { 'text/html': '<ol start="2147483647"><li>a</li><li>b</li></ol>' })

			expect(plainEditor.getData()).toEqual(paragraphs('2147483647. a', '2147483648. b'))
		})

		it('keeps decimal start attributes above the roman limit and negative ones', () => {
			paste(plainEditor, { 'text/html': '<ol start="5000"><li>a</li><li>b</li></ol>' })
			expect(plainEditor.getData()).toEqual(paragraphs('5000. a', '5001. b'))
		})

		it('keeps a negative start attribute', () => {
			paste(plainEditor, { 'text/html': '<ol start="-1"><li>a</li><li>b</li></ol>' })

			expect(plainEditor.getData()).toEqual(paragraphs('-1. a', '0. b'))
		})

		it('writes decimal numbers after the last roman numeral', () => {
			paste(plainEditor, { 'text/html': '<ol type="i" start="3998"><li>a</li><li>b</li><li>c</li></ol>' })

			expect(plainEditor.getData()).toEqual(paragraphs('mmmcmxcviii. a', 'mmmcmxcix. b', '4000. c'))
		})

		it('numbers with letters after z', () => {
			paste(plainEditor, { 'text/html': '<ol type="a" start="26"><li>x</li><li>y</li><li>z</li></ol>' })

			expect(plainEditor.getData()).toEqual(paragraphs('z. x', 'aa. y', 'ab. z'))
		})

		it('numbers with roman numerals from 5 on', () => {
			paste(plainEditor, { 'text/html': '<ol type="i"><li>a</li><li>b</li><li>c</li><li>d</li><li>e</li><li>f</li><li>g</li><li>h</li><li>i</li></ol>' })

			expect(plainEditor.getData()).toEqual(paragraphs('i. a', 'ii. b', 'iii. c', 'iv. d', 'v. e', 'vi. f', 'vii. g', 'viii. h', 'ix. i'))
		})

		it('writes zero as decimal', () => {
			paste(plainEditor, { 'text/html': '<ol type="a" start="0"><li>x</li><li>y</li></ol>' })

			expect(plainEditor.getData()).toEqual(paragraphs('0. x', 'a. y'))
		})

		it('nests a list inside a bare item', () => {
			paste(plainEditor, { 'text/html': '<li>A<ul><li>B</li></ul></li><li>C</li>' })

			expect(plainEditor.getData()).toEqual(paragraphs('- A', '&nbsp; - B', '- C'))
		})

		it('does not nest a list after another list', () => {
			paste(plainEditor, { 'text/html': '<li>A</li><ul><li>B</li></ul><ul><li>C</li></ul>' })

			expect(plainEditor.getData()).toEqual(paragraphs('- A', '&nbsp; - B', '- C'))
		})

		it('does not nest a list after a paragraph that follows a bare item', () => {
			paste(plainEditor, { 'text/html': '<li>A</li><p>x</p><ul><li>B</li></ul>' })

			expect(plainEditor.getData()).toEqual(paragraphs('- A', 'x', '- B'))
		})

		it('does not change paragraphs without a list', () => {
			paste(plainEditor, { 'text/html': '<p>a</p>' })

			expect(plainEditor.getData()).toEqual(paragraphs('a'))
		})
	})

	describe('copying', () => {
		it('copies paragraphs and list items as consecutive lines', () => {
			editor.setData('<p>Best regards,</p><p>Jan</p><p>&nbsp;</p><p>Line one<br>Line two</p><ul><li>One</li><li>Two</li></ul><p>After</p>')

			const data = copyAll(editor)

			expect(data['text/plain']).toEqual('Best regards,\nJan\n\nLine one\nLine two\n\nOne\nTwo\n\nAfter')
			expect(data['text/html']).toContain('<p style="margin:0;">Jan</p>')
		})

		it('pastes copied plain text back as it was', () => {
			editor.setData(paragraphs('Best regards,', 'Jan', '', '', 'PS'))
			const html = editor.getData()
			const { 'text/plain': text } = copyAll(editor)

			editor.setData('')
			paste(editor, { 'text/plain': text })

			expect(editor.getData()).toEqual(html)
		})
	})
})
