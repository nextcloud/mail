/*!
 * SPDX-FileCopyrightText: 2022 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { Paragraph } from 'ckeditor5'
import { vi } from 'vitest'
import QuotePlugin from '../../../ckeditor/quote/QuotePlugin.js'
import { TRIGGER_EDITOR_READY } from '../../../ckeditor/signature/InsertSignatureCommand.js'
import SignaturePlugin from '../../../ckeditor/signature/SignaturePlugin.js'
import { buildReplyBody } from '../../../ReplyBuilder.js'
import { html } from '../../../util/text.js'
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

		it.each([
			['below', false, ['quote', 'paragraph', 'paragraph', 'signature'], [1, 0]],
			['above', true, ['signature', 'quote', 'paragraph', 'paragraph'], [2, 0]],
		])('moves the cursor below the quote of a bottom reply with the signature %s the quote', async (position, signatureAboveQuote, children, path) => {
			const editor = await createEditor(buildReplyBody(html('<p>quoted</p>'), { label: 'Dan', email: 'dan@example.com' }, 1765000000, false).value)

			editor.execute('insertSignature', TRIGGER_EDITOR_READY, '<p>regards</p>', signatureAboveQuote, false)
			editor.execute('moveCursorBelowQuote')

			const root = editor.model.document.getRoot()
			expect(Array.from(root.getChildren(), (child) => child.name)).toEqual(children)
			expect(editor.model.document.selection.getFirstPosition().path).toEqual(path)
		})

		it('moves the cursor in a read-only editor', async () => {
			const editor = await createEditor('<div class="quote"><p>quoted</p></div><p></p>')
			editor.enableReadOnlyMode('test')

			editor.execute('moveCursorBelowQuote')

			expect(editor.model.document.selection.getFirstPosition().path).toEqual([1, 0])
		})
	})
})
