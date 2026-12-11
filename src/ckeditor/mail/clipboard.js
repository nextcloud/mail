/*!
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { plainTextToHtml, viewToPlainText } from 'ckeditor5'

const COPIED_LINE_ELEMENTS = ['p', 'div', 'li']
const LIST_INDENT = '  '

/**
 * Convert plain text to HTML with one paragraph per line, the way the
 * composer creates them when typing
 *
 * @param {string} text the plain text
 * @return {string}
 */
export function plainTextToLines(text) {
	return text.split(/\r?\n/)
		.map((line) => `<p>${plainTextToHtml(line)}</p>`)
		.join('')
}

/**
 * @param {import('ckeditor5').ViewNode|import('ckeditor5').ViewDocumentFragment} node the view node
 * @return {string} the text, with a line break for each <br>
 */
function getText(node) {
	if (node.is('$text')) {
		return node.data
	}
	if (node.is('element', 'br')) {
		return '\n'
	}
	return [...node.getChildren()].map(getText).join('')
}

/**
 * @param {import('ckeditor5').ViewNode} node the view node
 * @return {boolean} whether the node has no visible content
 */
function isBlank(node) {
	if (node.is('$text')) {
		return node.data.trim() === ''
	}
	return !node.is('element', 'img') && [...node.getChildren()].every(isBlank)
}

/**
 * @param {import('ckeditor5').ViewNode} node the view node
 * @param {string[]} blockElements names of block elements
 * @return {boolean} whether the node is a block or contains one
 */
function isBlockLevel(node, blockElements) {
	return node.is('element')
		&& (blockElements.includes(node.name) || [...node.getChildren()].some((child) => isBlockLevel(child, blockElements)))
}

/**
 * @param {import('ckeditor5').ViewNode} node the view node
 * @return {import('ckeditor5').ViewNode[]}
 */
function getLeaves(node) {
	if (!node.is('element') || node.isEmpty) {
		return [node]
	}
	return [...node.getChildren()].flatMap(getLeaves)
}

/**
 * Only preformatted text (<pre>, white-space: pre) still has line breaks
 * at this point. Turn them into <br>, as paragraphs collapse them.
 *
 * @param {import('ckeditor5').ViewElement|import('ckeditor5').ViewDocumentFragment} parent the element to process
 * @param {import('ckeditor5').UpcastWriter} writer the writer
 */
function splitPreformattedText(parent, writer) {
	for (const child of [...parent.getChildren()]) {
		if (child.is('element')) {
			splitPreformattedText(child, writer)
		} else if (child.is('$text') && child.data.includes('\n')) {
			const nodes = child.data.split('\n').flatMap((line, index) => [
				...(index > 0 ? [writer.createElement('br')] : []),
				...(line ? [writer.createText(line)] : []),
			])
			const index = parent.getChildIndex(child)
			writer.remove(child)
			writer.insertChild(index, nodes, parent)
		}
	}
}

/**
 * Browsers show no line for a <br> at the end of a block, the composer
 * does. Drop that <br>, and turn <br>s that stand alone between blocks into
 * empty paragraphs.
 *
 * @param {import('ckeditor5').ViewNode[]} run consecutive inline nodes
 * @param {boolean} isBetweenBlocks whether the run has blocks next to it
 * @param {import('ckeditor5').UpcastWriter} writer the writer
 */
function normalizeRun(run, isBetweenBlocks, writer) {
	const leaves = run.flatMap(getLeaves)
	if (isBetweenBlocks && leaves.every((leaf) => leaf.is('element', 'br'))) {
		const parent = run[0].parent
		const index = parent.getChildIndex(run[0])
		run.forEach((node) => writer.remove(node))
		writer.insertChild(index, leaves.map(() => writer.createElement('p')), parent)
	} else if (leaves.at(-1).is('element', 'br')) {
		writer.remove(leaves.at(-1))
	}
}

/**
 * @param {import('ckeditor5').ViewElement|import('ckeditor5').ViewDocumentFragment} parent the element to process
 * @param {import('ckeditor5').UpcastWriter} writer the writer
 * @param {string[]} blockElements names of block elements
 */
function normalizeLineBreaks(parent, writer, blockElements) {
	const children = [...parent.getChildren()]
	const hasBlocks = children.some((child) => isBlockLevel(child, blockElements))
	if (!hasBlocks && !(parent.is('element') && blockElements.includes(parent.name))) {
		return
	}

	let run = []
	for (const child of [...children, null]) {
		if (child && !isBlockLevel(child, blockElements)) {
			run.push(child)
			continue
		}

		if (run.length > 0) {
			normalizeRun(run, hasBlocks, writer)
			run = []
		}
		if (child) {
			normalizeLineBreaks(child, writer, blockElements)
		}
		// The <br> of a <div><br></div> line was dropped as a block filler
		if (child?.is('element', 'div') && child.isEmpty) {
			writer.rename('p', child)
		}
	}
}

/**
 * @param {import('ckeditor5').ViewElement} element a paragraph or div
 * @param {'top'|'bottom'} side the side of the margin
 * @return {boolean} whether the element has a margin on that side
 */
function hasMargin(element, side) {
	let margin = element.getStyle(`margin-${side}`)
	if (margin === undefined && element.hasStyle('margin')) {
		const values = element.getStyle('margin').trim().split(/\s+/)
		margin = side === 'top' ? values[0] : (values[2] ?? values[0])
	}

	const size = parseFloat(margin)
	return Number.isNaN(size) ? element.is('element', 'p') : size > 0
}

/**
 * @param {import('ckeditor5').ViewNode|null} node the view node
 * @param {string[]} blockElements names of block elements
 * @return {boolean} whether the node is a paragraph, or a div used as one
 */
function isParagraph(node, blockElements) {
	return Boolean(node?.is('element', 'p') || node?.is('element', 'div'))
		&& ![...node.getChildren()].some((child) => isBlockLevel(child, blockElements))
}

/**
 * Insert an empty paragraph between paragraphs that are apart because of
 * their margins. Apps like LibreOffice keep the margins in a stylesheet that
 * is not pasted, so lines that are adjacent in the plain text stay adjacent.
 *
 * @param {import('ckeditor5').ViewElement|import('ckeditor5').ViewDocumentFragment} parent the element to process
 * @param {import('ckeditor5').UpcastWriter} writer the writer
 * @param {string[]} blockElements names of block elements
 * @param {Set<string>} adjacentLines pairs of adjacent lines in the plain text
 */
function insertBlankLines(parent, writer, blockElements, adjacentLines) {
	let previous = null
	for (const child of [...parent.getChildren()]) {
		if (!isParagraph(child, blockElements)) {
			if (child.is('element')) {
				insertBlankLines(child, writer, blockElements, adjacentLines)
			}
		} else if (isParagraph(previous, blockElements) && !isBlank(previous) && !isBlank(child)
			&& (hasMargin(previous, 'bottom') || hasMargin(child, 'top'))
			&& !adjacentLines.has(linePair(getText(previous).split('\n').at(-1), getText(child).split('\n')[0]))) {
			writer.insertChild(parent.getChildIndex(child), writer.createElement('p'), parent)
		}
		previous = child
	}
}

/**
 * @param {string} first a line
 * @param {string} second the line after it
 * @return {string}
 */
function linePair(first, second) {
	return `${first.replace(/\s+/g, ' ').trim()}\n${second.replace(/\s+/g, ' ').trim()}`
}

/**
 * Change pasted HTML so that it shows the same lines in the composer, where
 * one paragraph is one line, as it did where it was copied from
 *
 * @param {import('ckeditor5').ViewDocumentFragment} fragment the pasted content
 * @param {import('ckeditor5').UpcastWriter} writer the writer
 * @param {string[]} blockElements names of block elements
 * @param {string} plainText the plain text version of the pasted content
 */
export function normalizePastedLines(fragment, writer, blockElements, plainText) {
	const lines = plainText.split(/\r?\n/)
	const adjacentLines = new Set()
	for (let i = 1; i < lines.length; i++) {
		if (lines[i - 1].trim() && lines[i].trim()) {
			adjacentLines.add(linePair(lines[i - 1], lines[i]))
		}
	}

	splitPreformattedText(fragment, writer)
	normalizeLineBreaks(fragment, writer, blockElements)
	insertBlankLines(fragment, writer, blockElements, adjacentLines)
}

const ROMAN_NUMERALS = [
	[1000, 'm'],
	[900, 'cm'],
	[500, 'd'],
	[400, 'cd'],
	[100, 'c'],
	[90, 'xc'],
	[50, 'l'],
	[40, 'xl'],
	[10, 'x'],
	[9, 'ix'],
	[5, 'v'],
	[4, 'iv'],
	[1, 'i'],
]

const MAX_ROMAN_NUMBER = 3999

/**
 * @param {number} number a number of at least 1
 * @return {string} the number in letters, a to z and then aa, ab, ...
 */
function toLetters(number) {
	let letters = ''
	for (let rest = number - 1; rest >= 0; rest = Math.floor(rest / 26) - 1) {
		letters = String.fromCharCode(97 + (rest % 26)) + letters
	}
	return letters
}

/**
 * @param {number} number a number from 1 to MAX_ROMAN_NUMBER
 * @return {string} the number in lowercase roman numerals
 */
function toRoman(number) {
	let roman = ''
	let rest = number
	for (const [value, numeral] of ROMAN_NUMERALS) {
		while (rest >= value) {
			roman += numeral
			rest -= value
		}
	}
	return roman
}

const NUMBER_FORMATS = new Map([
	['a', (number) => (number >= 1 ? toLetters(number) : undefined)],
	['A', (number) => (number >= 1 ? toLetters(number).toUpperCase() : undefined)],
	['i', (number) => (number >= 1 && number <= MAX_ROMAN_NUMBER ? toRoman(number) : undefined)],
	['I', (number) => (number >= 1 && number <= MAX_ROMAN_NUMBER ? toRoman(number).toUpperCase() : undefined)],
])

/**
 * @param {number} number the number of the item
 * @param {string|undefined} type the type attribute of the list
 * @return {string} the number in the list's style, decimal if the style cannot show it
 */
function formatNumber(number, type) {
	return NUMBER_FORMATS.get(type)?.(number) ?? String(number)
}

/**
 * @param {string|undefined} value the start or value attribute
 * @return {number|undefined} the number, or undefined if it is not a safe integer
 */
function parseListNumber(value) {
	const number = parseInt(value, 10)
	return Number.isSafeInteger(number) ? number : undefined
}

/**
 * @param {import('ckeditor5').ViewNode} node the node
 * @return {boolean} whether the node is a list
 */
function isList(node) {
	return node.is('element', 'ul') || node.is('element', 'ol') || node.is('element', 'menu')
}

/**
 * @param {import('ckeditor5').ViewNode} node the node
 * @return {boolean} whether the node is text with visible characters
 */
function isTextWithContent(node) {
	return node.is('$text') && node.data.trim() !== ''
}

/**
 * @param {import('ckeditor5').ViewElement} node a list item
 * @yields {import('ckeditor5').ViewNode} the text and checkbox nodes of the item, without nested lists
 */
function* ownLeaves(node) {
	for (const child of node.getChildren()) {
		if (child.is('$text')) {
			yield child
		} else if (child.is('element') && !isList(child)) {
			yield* ownLeaves(child)
		}
	}
}

/**
 * @param {import('ckeditor5').ViewElement} item a list item
 * @return {boolean} whether the item has text outside nested lists
 */
function hasText(item) {
	return [...ownLeaves(item)].some(isTextWithContent)
}

const PRESERVING_WHITE_SPACE = ['pre', 'pre-wrap', 'break-spaces']

/**
 * @param {import('ckeditor5').ViewNode} node the node
 * @return {boolean} whether the node is in a block that keeps its spaces
 */
function isPreformatted(node) {
	for (let parent = node.parent; parent; parent = parent.parent) {
		if (parent.is('element') && (parent.name === 'pre' || PRESERVING_WHITE_SPACE.includes(parent.getStyle('white-space')))) {
			return true
		}
	}
	return false
}

/**
 * Put the marker in front of the first text of a list item, dropping the
 * checkboxes and blank text before it. Leading spaces are removed, except
 * in preformatted blocks.
 *
 * @param {import('ckeditor5').ViewElement} item a list item with text
 * @param {import('ckeditor5').UpcastWriter} writer the writer
 * @param {string} marker the text to put in front of the item
 */
function insertListMarker(item, writer, marker) {
	const leaves = [...ownLeaves(item)]
	const text = leaves.find((leaf) => leaf.is('$text') && (isPreformatted(leaf) || isTextWithContent(leaf)))
	for (const leaf of leaves) {
		if (leaf === text) {
			break
		}
		writer.remove(leaf)
	}

	const parent = text.parent
	const index = parent.getChildIndex(text)
	const content = isPreformatted(text) ? text.data : text.data.trimStart()
	writer.remove(text)
	writer.insertChild(index, writer.createText(marker + content), parent)
}

/**
 * Mark the items of a container. Items without text get no marker, and
 * their nested lists are nested under the item before them.
 *
 * @param {import('ckeditor5').ViewElement|import('ckeditor5').ViewDocumentFragment} parent the element to process
 * @param {import('ckeditor5').UpcastWriter} writer the writer
 * @param {number} depth the depth of the items directly in parent
 * @param {import('ckeditor5').ViewElement|null} list the ul, ol or menu of parent, if parent is one
 */
function markChildren(parent, writer, depth, list = null) {
	const ordered = list?.is('element', 'ol') ?? false
	const reversed = ordered && list.getAttribute('reversed') !== undefined
	const itemCount = [...parent.getChildren()].filter((child) => child.is('element', 'li')).length
	let number = list ? (parseListNumber(list.getAttribute('start')) ?? (reversed ? itemCount : 1)) : 1
	const step = reversed ? -1 : 1
	let previousItem = false

	for (const child of [...parent.getChildren()]) {
		if (!child.is('element')) {
			continue
		}
		if (child.is('element', 'li')) {
			number = parseListNumber(child.getAttribute('value')) ?? number
			if (hasText(child)) {
				const marker = ordered ? `${formatNumber(number, list.getAttribute('type'))}. ` : '- '
				insertListMarker(child, writer, LIST_INDENT.repeat(depth) + marker)
				markChildren(child, writer, depth + 1)
			} else {
				markChildren(child, writer, previousItem ? depth + 1 : depth)
			}
			number += step
			previousItem = true
		} else if (isList(child)) {
			markChildren(child, writer, previousItem ? depth + 1 : depth, child)
			previousItem = false
		} else {
			markChildren(child, writer, depth)
			previousItem = false
		}
	}
}

/**
 * Write the markers of pasted lists as text, for editors without list
 * support.
 *
 * @param {import('ckeditor5').ViewDocumentFragment} fragment the pasted content
 * @param {import('ckeditor5').UpcastWriter} writer the writer
 */
export function addListMarkers(fragment, writer) {
	markChildren(fragment, writer, 0)
}

/**
 * @param {import('ckeditor5').ViewNode} node the node
 * @return {import('ckeditor5').ViewElement[]} the list items with text in the node, nested ones included
 */
function listItemsWithText(node) {
	return [...node.getChildren()].flatMap((child) => {
		if (!child.is('element')) {
			return []
		}
		return [...(child.is('element', 'li') && hasText(child) ? [child] : []), ...listItemsWithText(child)]
	})
}

/**
 * @param {import('ckeditor5').ViewNode} node the node
 * @return {string} the text of the node
 */
function visibleText(node) {
	if (node.is('$text')) {
		return node.data
	}
	return [...node.getChildren()].map(visibleText).join('')
}

/**
 * A fragment that is one list item and nothing else is pasted inline, into
 * the line it is pasted into, so it gets no marker.
 *
 * @param {import('ckeditor5').ViewDocumentFragment} fragment the pasted content
 * @return {boolean} whether the content is a single list item
 */
export function isSingleListItem(fragment) {
	const items = listItemsWithText(fragment)
	return items.length === 1 && visibleText(fragment) === visibleText(items[0])
}

/**
 * Get the blank lines CKEditor's viewToPlainText puts before a node
 * (copied from @ckeditor/ckeditor5-clipboard), except that paragraphs and
 * list items are on consecutive lines, as the composer shows them
 *
 * @param {import('ckeditor5').ViewNode} node the node
 * @param {import('ckeditor5').ViewNode|null} previous the node before it
 * @return {string}
 */
function newLinePadding(node, previous) {
	if (!previous) {
		return ''
	}
	if (COPIED_LINE_ELEMENTS.includes(node.name) && COPIED_LINE_ELEMENTS.includes(previous.name)) {
		return '\n'
	}
	const lists = ['ol', 'ul']
	if (lists.includes(node.name) && lists.includes(previous.name)) {
		return '\n\n'
	}
	if (!node.is('containerElement') && !previous.is('containerElement')) {
		return ''
	}
	if (node.name === 'figcaption' || previous.name === 'figcaption') {
		return '\n'
	}
	if ((node.is('element') && node.getCustomProperty('dataPipeline:transparentRendering'))
		|| (previous.is('element') && previous.getCustomProperty('dataPipeline:transparentRendering'))) {
		return ''
	}
	return '\n\n'
}

/**
 * Convert copied content to plain text with the lines the composer shows:
 * like CKEditor's viewToPlainText, but without a blank line between every
 * two paragraphs
 *
 * @param {import('ckeditor5').ViewDomConverter} converter the DOM converter, for raw elements
 * @param {import('ckeditor5').ViewNode|import('ckeditor5').ViewDocumentFragment} item the content to convert
 * @return {string}
 */
export function toPlainText(converter, item) {
	const hasOwnChildren = item.is('documentFragment')
		|| (item.is('element') && !item.is('rawElement') && !item.is('element', 'br') && !item.is('element', 'img'))
	if (!hasOwnChildren) {
		return viewToPlainText(converter, item)
	}

	let text = ''
	let previous = null
	for (const child of item.getChildren()) {
		text += newLinePadding(child, previous) + toPlainText(converter, child)
		previous = child
	}
	return text
}
