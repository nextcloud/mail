/**
 * SPDX-FileCopyrightText: 2022 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { Paragraph } from 'ckeditor5'
import { vi } from 'vitest'
import QuotePlugin from '../../../ckeditor/quote/QuotePlugin.js'
import SignaturePlugin from '../../../ckeditor/signature/SignaturePlugin.js'
import VirtualTestEditor from '../../virtualtesteditor.js'

describe('QuotePlugin', () => {
	it('Keep quote wrapper with QuotePlugin', async () => {
		const text = '<div class="quote"><p>bonjour bonjour</p></div>'
		const expected = '<div class="quote"><p>bonjour bonjour</p></div>'

		const editor = await VirtualTestEditor.create({
			licenseKey: 'GPL',
			initialData: text,
			plugins: [Paragraph, QuotePlugin],
		})

		expect(editor.getData()).toEqual(expected)
	})

	it('Remove quote wrapper without QuotePlugin', async () => {
		const text = '<div class="quote"><p>bonjour bonjour</p></div>'
		const expected = '<p>bonjour bonjour</p>'

		const editor = await VirtualTestEditor.create({
			licenseKey: 'GPL',
			initialData: text,
			plugins: [Paragraph],
		})

		expect(editor.getData()).toEqual(expected)
	})

	it('Editor contains a <quote> element', async () => {
		const text = '<div class="quote"><p>bonjour bonjour</p></div>'

		const editor = await VirtualTestEditor.create({
			licenseKey: 'GPL',
			initialData: text,
			plugins: [Paragraph, QuotePlugin],
		})

		const range = editor.model.createRangeIn(editor.model.document.getRoot())

		let hasQuoteElement = false

		for (const value of range.getWalker({ shallow: true })) {
			if (value.item.is('element')) {
				if (value.item.name === 'quote') {
					hasQuoteElement = true
				}
			}
		}

		expect(hasQuoteElement).toBeTruthy()
	})

	describe('moving the cursor below the quote', () => {
		async function createEditor(initialData) {
			const editor = await VirtualTestEditor.create({
				licenseKey: 'GPL',
				initialData,
				plugins: [Paragraph, QuotePlugin, SignaturePlugin],
			})
			vi.spyOn(editor.editing.view, 'scrollToTheSelection').mockImplementation(() => {})

			return editor
		}

		it.each([
			['the quote', '<div class="quote"><p>quoted</p></div><p></p><p></p>', [1, 0]],
			['the last quote', '<div class="quote"><p>one</p></div><div class="quote"><p>two</p></div><p></p>', [2, 0]],
		])('moves the cursor to the line below %s', async (quote, initialData, path) => {
			const editor = await createEditor(initialData)

			editor.execute('moveCursorBelowQuote')

			expect(editor.model.document.selection.getFirstPosition().path).toEqual(path)
			expect(editor.editing.view.scrollToTheSelection).toHaveBeenCalledOnce()
		})

		it.each([
			['when no line follows the quote', '<p>reply</p><div class="quote"><p>quoted</p></div>'],
			['without a quote', '<p>first</p><p>second</p>'],
			['when the signature follows the quote', '<p>reply</p><div class="quote"><p>quoted</p></div><div class="signature"><p>regards</p></div>'],
		])('leaves the cursor %s', async (situation, initialData) => {
			const editor = await createEditor(initialData)

			editor.execute('moveCursorBelowQuote')

			expect(editor.model.document.selection.getFirstPosition().path).toEqual([0, 0])
			expect(editor.editing.view.scrollToTheSelection).not.toHaveBeenCalled()
		})

		it('moves the cursor in a read-only editor', async () => {
			const editor = await createEditor('<div class="quote"><p>quoted</p></div><p></p>')
			editor.enableReadOnlyMode('test')

			editor.execute('moveCursorBelowQuote')

			expect(editor.model.document.selection.getFirstPosition().path).toEqual([1, 0])
		})
	})
})
