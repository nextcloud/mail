<!--
  - SPDX-FileCopyrightText: 2019 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<div :class="{ 'editor-wrapper--bordered': isBordered }" class="editor-wrapper">
		<div ref="toolbarContainer" class="toolbar" />

		<div ref="editableContainer" class="editable" />

		<Ckeditor
			v-if="ready"
			ref="ckeditor"
			:modelValue="modelValue"
			:config="config"
			:editor="editor"
			:disabled="disabled"
			class="editor"
			@input="onEditorInput"
			@ready="onEditorReady" />
	</div>
</template>

<script>
import { Ckeditor } from '@ckeditor/ckeditor5-vue'
import { getLanguage, t } from '@nextcloud/l10n'
import { emojiAddRecent, emojiSearch } from '@nextcloud/vue/functions/emoji'
import {
	Alignment,
	Base64UploadAdapter,
	BlockQuote,
	Bold,
	ClassicEditor,
	DropdownView,
	Essentials,
	FindAndReplace,
	Font,
	GeneralHtmlSupport,
	Heading,
	Image,
	ImageResize,
	ImageStyle,
	ImageToolbar,
	ImageUpload,
	Italic,
	Link,
	List,
	Mention,
	Paragraph,
	RemoveFormat,
	SourceEditing,
	Strikethrough,
	Subscript,
	Superscript,
	Table,
	TableCellProperties,
	TableColumnResize,
	TableProperties,
	TableToolbar,
	Underline,
} from 'ckeditor5'
import { getLinkWithPicker, searchProvider } from '@nextcloud/vue/components/NcRichText'
import TextDirectionPlugin from '../ckeditor/direction/TextDirectionPlugin.js'
import FilesImagePlugin from '../ckeditor/image/FilesImagePlugin.ts'
import ImageDowncastPlugin from '../ckeditor/image/ImageDowncastPlugin.ts'
import MailPlugin from '../ckeditor/mail/MailPlugin.js'
import QuotePlugin from '../ckeditor/quote/QuotePlugin.js'
import SignaturePlugin from '../ckeditor/signature/SignaturePlugin.js'
import PickerPlugin from '../ckeditor/smartpicker/PickerPlugin.js'
import TableDowncastPlugin from '../ckeditor/table/TableDowncastPlugin.ts'
import logger from '../logger.js'
import { autoCompleteByName } from '../service/ContactIntegrationService.js'
import { Text, toPlain } from '../util/text.js'

import 'ckeditor5/ckeditor5.css'

export default {
	name: 'TextEditor',
	components: {
		Ckeditor,
	},

	inject: {
		addToFocusTrap: { default: () => {} },
	},

	props: {
		modelValue: {
			type: String,
			required: true,
		},

		html: {
			type: Boolean,
			default: false,
		},

		placeholder: {
			type: String,
			default: '',
		},

		focus: {
			type: Boolean,
			default: false,
		},

		bus: {
			type: Object,
			required: true,
		},

		disabled: {
			type: Boolean,
			default: false,
		},

		textBlocks: {
			type: Array,
			default: () => [],
		},

		isBordered: {
			type: Boolean,
			default: false,
		},

		readOnly: {
			type: Boolean,
			default: false,
		},
	},

	emits: ['mention', 'submit', 'save', 'ready', 'update:modelValue'],

	data() {
		const colorConfig = {
			colors: [
				{
					color: '#000000',
					label: t('mail', 'Black'),
				},
				{
					color: '#4d4d4d',
					label: t('mail', 'Dim grey'),
				},
				{
					color: '#999999',
					label: t('mail', 'Grey'),
				},
				{
					color: '#e6e6e6',
					label: t('mail', 'Light grey'),
				},
				{
					color: '#ffffff',
					label: t('mail', 'White'),
					hasBorder: true,
				},
				{
					color: '#e64c4c',
					label: t('mail', 'Red'),
				},
				{
					color: '#e6994c',
					label: t('mail', 'Orange'),
				},
				{
					color: '#e6e64c',
					label: t('mail', 'Yellow'),
				},
				{
					color: '#99e64c',
					label: t('mail', 'Light green'),
				},
				{
					color: '#4ce64c',
					label: t('mail', 'Green'),
				},
				{
					color: '#4ce699',
					label: t('mail', 'Aquamarine'),
				},
				{
					color: '#4ce6e6',
					label: t('mail', 'Turquoise'),
				},
				{
					color: '#4c99e6',
					label: t('mail', 'Light blue'),
				},
				{
					color: '#4c4ce6',
					label: t('mail', 'Blue'),
				},
				{
					color: '#994ce6',
					label: t('mail', 'Purple'),
				},
			],

			colorPicker: {
				format: 'hex',
			},
		}

		const plugins = [
			Essentials,
			Paragraph,
			MailPlugin,
			SignaturePlugin,
			QuotePlugin,
			PickerPlugin,
			Mention,
			FindAndReplace,
		]
		const toolbar = ['undo', 'redo']

		if (this.html) {
			plugins.push(...[
				GeneralHtmlSupport,
				Heading,
				Alignment,
				Bold,
				Italic,
				Underline,
				Strikethrough,
				Subscript,
				Superscript,
				BlockQuote,
				List,
				Link,
				Image,
				ImageUpload,
				ImageResize,
				ImageStyle,
				ImageToolbar,
				FilesImagePlugin,
				ImageDowncastPlugin,
				Font,
				RemoveFormat,
				Base64UploadAdapter,
				SourceEditing,
				Table,
				TableColumnResize,
				TableToolbar,
				TableProperties,
				TableCellProperties,
				TableDowncastPlugin,
				TextDirectionPlugin,
			])
			toolbar.unshift(...[
				'heading',
				'fontFamily',
				'fontSize',
				'bold',
				'italic',
				'underline',
				'strikethrough',
				'fontColor',
				'subscript',
				'superscript',
				'fontBackgroundColor',
				'insertImage',
				'insertTable',
				'alignment',
				'textDirection:ltr',
				'textDirection:rtl',
				'bulletedList',
				'numberedList',
				'blockquote',
				'link',
				'removeFormat',
				'findAndReplace',
				'sourceEditing',
			])
		}

		// Defaults for tables have to be coherent with the ones expected by
		// TableDowncastPlugin
		const tableStyle = TableDowncastPlugin.defaultTableProps
		const tableStyleProps = {
			borderStyle: tableStyle['border-style'],
			borderWidth: tableStyle['border-width'],
			borderColor: tableStyle['border-color'],
		}

		return {
			linkTribute: null,
			emojiTribute: null,
			contactMentionQuery: null,
			textSmiles: [],
			sourceEditingInputHandler: null,
			sourceEditingModeHandler: null,
			sourceEditingDebounceTimer: null,
			ready: false,
			editor: ClassicEditor,
			config: {
				licenseKey: 'GPL',
				placeholder: this.placeholder,
				plugins,
				toolbar,
				language: 'en',
				image: {
					// A percentage would be relative to the recipient's unknown viewport.
					resizeUnit: 'px',
					styles: {
						options: ['alignBlockLeft', 'alignCenter', 'alignBlockRight'],
					},

					toolbar: [
						'imageStyle:alignBlockLeft',
						'imageStyle:alignCenter',
						'imageStyle:alignBlockRight',
					],
				},

				mention: {
					feeds: [
						{
							marker: ':',
							feed: this.getEmoji,
							itemRenderer: this.customEmojiRenderer,
						},
						{
							marker: '/',
							feed: this.getLink,
							itemRenderer: this.customLinkRenderer,
						},
						{
							marker: '@',
							feed: this.getContact,
							itemRenderer: (value) => this.customRenderer(value, 'contact'),
						},
						{
							marker: '!',
							feed: this.getTextBlock,
							itemRenderer: this.customRenderer,
						},
					],
				},

				htmlSupport: {
					allow: [
						'table',
						'tbody',
						'td',
						'tfoot',
						'th',
						'thead',
						'tr',
						'figure',
						{
							name: 'a',
							attributes: ['title', 'name', 'id'],
							classes: true,
							styles: true,
						},
						{
							name: 'img',
							attributes: ['src', 'alt', 'title', 'width', 'height', 'data-cid', 'loading'],
							styles: true,
						},
					],
				},

				table: {
					contentToolbar: [
						'tableColumn',
						'tableRow',
						'tableProperties',
						'tableCellProperties',
					],

					tableProperties: {
						defaultProperties: tableStyleProps,
					},

					tableCellProperties: {
						defaultProperties: tableStyleProps,
					},
				},

				// Preserve arbitrary font sizes/families on inserted or pasted
				// HTML (e.g. app-generated signatures). Without supportAllValues
				// the Font plugins drop any value not in their preset list, so
				// raw-HTML signatures lose font-size/font-family on send.
				// NOTE: supportAllValues is incompatible with the default *named*
				// presets ('tiny'/'big'/…) — it requires numeric options, or
				// CKEditor throws at init and the editor fails to mount.
				fontSize: {
					options: [9, 10, 11, 12, 13, 14, 16, 18, 24, 'default'],
					supportAllValues: true,
				},

				fontFamily: {
					supportAllValues: true,
				},

				fontColor: colorConfig,

				fontBackgroundColor: colorConfig,
			},
		}
	},

	beforeMount() {
		this.loadEditorTranslations(getLanguage())
	},

	beforeUnmount() {
		this.bus.off('append-to-body-at-cursor', this.appendToBodyAtCursor)
		this.bus.off('insert-text-block', this.insertTextBlock)
		this.unregisterSourceEditingInputListener()

		if (this.editorInstance?.plugins.has('SourceEditing') && this.sourceEditingModeHandler) {
			this.editorInstance.plugins.get('SourceEditing').off('change:isSourceEditingMode', this.sourceEditingModeHandler)
		}
	},

	methods: {
		registerSourceEditingInputListener() {
			const textarea = this.editorInstance.ui.getEditableElement('sourceEditing:main')

			if (!textarea || this.sourceEditingInputHandler) {
				return
			}

			this.sourceEditingInputHandler = () => {
				clearTimeout(this.sourceEditingDebounceTimer)
				this.sourceEditingDebounceTimer = setTimeout(() => {
					this.editorInstance.plugins.get('SourceEditing').updateEditorData()
				}, 300)
			}

			textarea.addEventListener('input', this.sourceEditingInputHandler)
		},

		unregisterSourceEditingInputListener() {
			clearTimeout(this.sourceEditingDebounceTimer)
			this.sourceEditingDebounceTimer = null

			if (!this.sourceEditingInputHandler) {
				return
			}

			const textarea = this.editorInstance?.ui.getEditableElement('sourceEditing:main')
			textarea?.removeEventListener('input', this.sourceEditingInputHandler)
			this.sourceEditingInputHandler = null
		},

		getLink(text) {
			const results = searchProvider(text)
			if (results.length === 1 && !results[0].title.toLowerCase().includes(text.toLowerCase())) {
				return []
			}
			return results
		},

		getEmoji(text) {
			// Disable the emoji picker if a [space] is the first character after the colon ':'
			if (text[0] === ' ') {
				return []
			}
			const emojiResults = emojiSearch(text)
			if (this.textSmiles.includes(':' + text)) {
				emojiResults.unshift(':' + text)
			}
			return emojiResults
		},

		async getContact(text) {
			if (text.length === 0) {
				return []
			}
			this.contactMentionQuery = text
			let contactResults
			try {
				contactResults = await autoCompleteByName(text)
				contactResults = contactResults.filter((result) => result.email?.filter((email) => email.length > 0))
			} catch (error) {
				logger.error('could not fetch contacts to mention', { error })
				return []
			}
			return contactResults
		},

		getTextBlock(text) {
			if (text.length === 0) {
				return []
			}
			return this.textBlocks.filter((textBlock) => textBlock.title.toLowerCase().includes(text.toLowerCase()))
		},

		customEmojiRenderer(item) {
			const itemElement = document.createElement('span')

			itemElement.classList.add('custom-item')
			itemElement.id = `mention-list-item-id-${item.colons}`
			itemElement.textContent = `${item.native} `
			const usernameElement = document.createElement('span')

			usernameElement.classList.add('custom-item-username')
			usernameElement.textContent = item.colons

			itemElement.appendChild(usernameElement)

			return itemElement
		},

		customLinkRenderer(item) {
			const itemElement = document.createElement('span')
			itemElement.classList.add('link-container')

			const icon = document.createElement('img')
			icon.classList.add('link-icon')
			icon.src = `${item.icon_url} `

			const usernameElement = document.createElement('span')

			usernameElement.classList.add('link-title')
			usernameElement.textContent = `${item.title} `
			itemElement.appendChild(icon)
			itemElement.appendChild(usernameElement)

			return itemElement
		},

		customRenderer(item, type) {
			const itemElement = document.createElement('span')

			itemElement.classList.add('custom-item')
			itemElement.id = `mention-list-item-id-${item.id}`
			const usernameElement = document.createElement('p')
			const label = type === 'contact' ? item.label : item.title
			usernameElement.classList.add('custom-item-username')
			usernameElement.textContent = label

			itemElement.appendChild(usernameElement)

			return itemElement
		},

		overrideDropdownPositionsToNorth(editor, toolbarView) {
			const {
				south,
				north,
				southEast,
				southWest,
				northEast,
				northWest,
				southMiddleEast,
				southMiddleWest,
				northMiddleEast,
				northMiddleWest,
			} = DropdownView.defaultPanelPositions

			let panelPositions

			if (editor.locale.uiLanguageDirection !== 'rtl') {
				panelPositions = [
					northEast,
					northWest,
					northMiddleEast,
					northMiddleWest,
					north,
					southEast,
					southWest,
					southMiddleEast,
					southMiddleWest,
					south,
				]
			} else {
				panelPositions = [
					northWest,
					northEast,
					northMiddleWest,
					northMiddleEast,
					north,
					southWest,
					southEast,
					southMiddleWest,
					southMiddleEast,
					south,
				]
			}

			for (const item of toolbarView.items) {
				if (!(item instanceof DropdownView)) {
					continue
				}

				item.on('change:isOpen', () => {
					if (!item.isOpen) {
						return
					}

					item.panelView.position = DropdownView._getOptimalPosition({
						element: item.panelView.element,
						target: item.buttonView.element,
						fitInViewport: true,
						positions: panelPositions,
					}).name
				})
			}
		},

		overrideTooltipPositions(toolbarView) {
			for (const item of toolbarView.items) {
				if (item.buttonView) {
					item.buttonView.tooltipPosition = 'n'
				} else if (item.tooltipPosition) {
					item.tooltipPosition = 'n'
				}
			}
		},

		async loadEditorTranslations(language) {
			// CKEditor uses lowercase locale codes (e.g. "de-ch" instead of "de-CH")
			const ckeditorLanguage = language.toLowerCase()

			if (ckeditorLanguage === 'en') {
				// The default, nothing to fetch
				this.showEditor('en')
				return
			}

			// Try exact match first (e.g. "de-ch"), then language only (e.g. "de"), then fall back to "en"
			const candidates = [ckeditorLanguage]
			if (ckeditorLanguage.includes('-')) {
				candidates.push(ckeditorLanguage.split('-')[0])
			}

			for (const candidate of candidates) {
				try {
					logger.debug(`loading "${candidate}" translations for CKEditor`)

					/* eslint-disable @stylistic/comma-dangle */
					const { default: coreTranslations } = await import(
						/* webpackMode: "lazy" */
						/* webpackExclude: /\.umd\.js$/ */
						`../../node_modules/ckeditor5/dist/translations/${candidate}.js`
					)
					/* eslint-enable @stylistic/comma-dangle */

					if (!coreTranslations) {
						throw new Error(`CKEditor translations for "${candidate}" have no default export`)
					}

					this.showEditor(candidate, [coreTranslations])
					return
				} catch (error) {
					logger.debug(`no CKEditor translations for "${candidate}"`, { error })
				}
			}

			logger.info(`no CKEditor translations found for "${language}", falling back to English`)
			this.showEditor('en')
		},

		showEditor(language, translations) {
			logger.debug(`using "${language}" as CKEditor language`)
			if (translations) {
				this.config.translations = translations
			}
			this.config.language = language

			this.ready = true
		},

		/**
		 * @param {module:core/editor/editor~Editor} editor editor the editor instance
		 */
		onEditorReady(editor) {
			logger.debug('TextEditor is ready', { editor })

			// https://ckeditor.com/docs/ckeditor5/latest/examples/builds-custom/bottom-toolbar-editor.html
			this.$refs.toolbarContainer.appendChild(editor.ui.view.toolbar.element)
			this.$refs.editableContainer.appendChild(editor.ui.view.editable.element)
			if (this.readOnly) {
				editor.ui.view.toolbar.element.style.display = 'none'
				editor.enableReadOnlyMode('text-block')
			}
			if (editor.ui) {
				this.overrideDropdownPositionsToNorth(editor, editor.ui.view.toolbar)
				this.overrideTooltipPositions(editor.ui.view.toolbar)
			}
			editor.commands.get('mention')?.on('execute', (event, data) => {
				event.stop()
				const eventData = data[0]
				const item = eventData.mention
				if (eventData.marker === ':') {
					emojiAddRecent(item)
					this.editorInstance.execute('insertItem', item.native, ':')
				}
				if (eventData.marker === '/') {
					getLinkWithPicker(item.id)
						.then((link) => {
							this.editorInstance.execute('insertItem', link, '/')
							this.editorInstance.editing.view.focus()
						})
						.catch((error) => {
							logger.debug('Smart picker promise rejected', { error })
						})
				}
				if (eventData.marker === '@') {
					const lookback = this.contactMentionQuery?.length ? this.contactMentionQuery.length + '@'.length : 5
					this.editorInstance.execute('insertItem', { email: item.email[0], label: item.label }, '@', lookback)
					this.emitLatestData(editor)
					this.$emit('mention', { email: item.email[0], label: item.label })
				}
				if (eventData.marker === '!') {
					this.insertTextBlock(item, false)
				}
			}, { priority: 'high' })

			if (editor.plugins.has('SourceEditing')) {
				this.sourceEditingModeHandler = (_event, _name, isSourceEditingMode) => {
					if (isSourceEditingMode) {
						this.registerSourceEditingInputListener()
						return
					}

					this.unregisterSourceEditingInputListener()
				}

				editor.plugins.get('SourceEditing').on('change:isSourceEditingMode', this.sourceEditingModeHandler)
			}

			editor.keystrokes.set('Ctrl+Enter', (event) => {
				logger.debug('Detected Ctrl+Enter/Cmd+Enter', event)
				this.emitLatestData(editor)
				this.$emit('submit', editor)
			})

			editor.keystrokes.set('Ctrl+S', (event) => {
				event.preventDefault()
				event.stopPropagation()
				logger.debug('Detected Ctrl+S/Cmd+S', event)
				this.emitLatestData(editor)
				this.$emit('save', editor)
			})

			// Clicking a button blurs the editor before its click handler reads the model
			editor.editing.view.document.on('blur', () => this.emitLatestData(editor))

			this.editorInstance = editor

			if (this.focus) {
				logger.debug('focusing TextEditor')
				editor.editing.view.focus()
			}

			if (this.html) {
				this.addToFocusTrap('.ck-body-wrapper')

				editor.keystrokes.set('Ctrl+Alt+1', (event, cancel) => {
					editor.execute('heading', { value: 'heading1' })
					cancel()
				})

				editor.keystrokes.set('Ctrl+Alt+2', (event, cancel) => {
					editor.execute('heading', { value: 'heading2' })
					cancel()
				})

				editor.keystrokes.set('Ctrl+Alt+3', (event, cancel) => {
					editor.execute('heading', { value: 'heading3' })
					cancel()
				})
			}

			this.bus.on('append-to-body-at-cursor', this.appendToBodyAtCursor)
			this.bus.on('insert-text-block', this.insertTextBlock)
			// Keeps the wrapper from setting the initial text back into the editor, which resets the cursor
			this.$refs.ckeditor.lastEditorData = editor.data.get()
			this.$emit('ready', editor)
		},

		/**
		 * Emit the current text without waiting for the debounced input event of the Ckeditor wrapper.
		 *
		 * @param {object} editor the CKEditor instance
		 */
		emitLatestData(editor) {
			const text = editor.data.get()
			if (this.$refs.ckeditor) {
				// Keeps the wrapper from setting the emitted text back into the editor
				this.$refs.ckeditor.lastEditorData = text
			}
			this.onEditorInput(text)
		},

		onEditorInput(text) {
			if (text !== this.modelValue) {
				logger.debug(`TextEditor input changed to <${text}>`)
				this.$emit('update:modelValue', text)
			}
		},

		appendToBodyAtCursor(toAppend) {
			// https://ckeditor.com/docs/ckeditor5/latest/builds/guides/faq.html#where-are-the-editorinserthtml-and-editorinserttext-methods-how-to-insert-some-content
			const viewFragment = this.editorInstance.data.processor.toView(toAppend)
			const modelFragment = this.editorInstance.data.toModel(viewFragment)
			this.editorInstance.model.insertContent(modelFragment)
		},

		editorExecute(commandName, ...args) {
			if (this.editorInstance) {
				this.editorInstance.execute(commandName, ...args)
			} else {
				throw new Error('Impossible to execute a command before editor is ready.')
			}
		},

		insertTextBlock(textBlock, addTriggrer = true) {
			if (addTriggrer) {
				this.appendToBodyAtCursor('!')
			}
			let content = textBlock.content
			if (!this.html) {
				const text = new Text('html', content)
				content = toPlain(text).value
			}
			this.editorInstance.execute('insertItem', { content, isHtml: this.html }, '!')
		},
	},
}
</script>

<style lang="scss" scoped>
.editor-wrapper {
	display: flex;
	flex-direction: column-reverse;
	height: 100%;

	.toolbar {
		position: sticky;
		bottom: 0;
		z-index: 10;
	}

	.editable {
		flex-grow: 1;
		overflow-y: auto;
	}
}

.editor-wrapper--bordered{
	--border-offset: calc(var(--border-width-input-focused, 2px) - var(--border-width-input, 2px));
	margin-top: var(--default-grid-baseline);
	border: var(--border-width-input, 2px) solid var(--color-border-maxcontrast);
	border-radius:var(--border-radius-large);
	height: 200px;
	// to align with the text input in the text block modal
	padding: 9px;

	:deep(.ck.ck-editor__editable_inline) {
		padding:0 !important;
	}
	&:focus {
		padding: calc(9px - var(--border-offset));
		border-color: var(--color-main-text);
		border-width: var(--border-width-input-focused, 2px);
	}
	&:hover {
		padding: calc(9px - var(--border-offset));
		border-color: var(--color-main-text);
		border-width: var(--border-width-input-focused, 2px);
	}
}

:deep(a) {
	color: #07d;
}

:deep(p) {
	cursor: text;
	margin: 0 !important;
}

/* CKEditor centres unstyled block images, ImageDowncast sends them left aligned. */
:deep(.ck-content .image:not([class*='image-style'])) {
	margin-inline: 0 auto;
}
</style>

<style lang="scss">
// CKEditor moves its toolbar and editable into .editor-wrapper but renders balloons,
// tooltips and dialogs into its own .ck-body-wrapper on <body>, out of reach of the scope id.
// :where() keeps the specificity these overrides were tuned against.
:where(.editor-wrapper, .ck-body-wrapper) {
	--ck-toolbar-dropdown-max-width: calc(
		var(--mail-composer-width, 600px) -
		calc(var(--ck-spacing-large) * 4)
	);

	--ck-color-text: var(--color-main-text);
	--ck-spacing-gap-compact: 0;
	--ck-button-background: var(--color-primary-element);
	--ck-color-button-action-background: var(--color-primary-element);
	--ck-color-button-action-hover-background: var(--color-primary-element-hover);
	--ck-color-button-default-hover-background: var(--color-background-hover);
	--ck-color-button-default-active-background: var(--color-background-dark);

	.ck .ck-reset {
		background: var(--color-main-background);
	}

	// Default ckeditor value of padding-inline-start, to overwrite the global styling from server
	.ck-content ul, .ck-content ol {
		padding-inline-start: 40px;
	}

	.ck-read-only {
		color: var(--color-main-text) !important;
		background-color: var(--color-main-background) !important;
		opacity: 1 !important;
		font-size: 100% !important;
	}

	.ck-list__item {
		.ck-off {
			background:var(--color-main-background) !important;
		}
		.ck-on {
			background:var(--color-primary-element-light) !important;
		}
	}

	.custom-item-username {
		color: var(--color-main-text) !important;
	}

	.link-title {
		color: var(--color-main-text) !important;
		margin-inline-start: var(--default-grid-baseline) !important;
	}

	.custom-item {
		width : 100% !important;
		border-radius : 8px !important;
		padding : 4px 8px !important;
		display :block;
		background:var(--color-main-background)!important;
	}

	.custom-item:hover {
		background:var(--color-primary-element-light)!important;
	}

	.link-container{
		border-radius :8px !important;
		padding :4px 8px !important;
		display : block;
		width : 100% !important;
		background:var(--color-main-background)!important;
		img.link-icon {
			width: 16px;
			height: 16px;
		}
	}

	.link-container:hover {
		background:var(--color-primary-element-light)!important;
	}

	.ck.ck-toolbar {
		border-radius: var(--border-radius-large) !important;
		background: var(--color-main-background) !important;
		color: var(--color-main-text) !important;
		border: 1px solid var(--color-border) !important;

		.ck.ck-toolbar__separator {
			background: var(--color-border);
		}

		> .ck-toolbar__items > * {
			margin-inline-end: 0 !important;
		}
	}

	.ck-rounded-corners .ck.ck-dropdown__panel, .ck.ck-dropdown__panel.ck-rounded-corners {
		border-radius: var(--border-radius-large) !important;
		overflow: visible;
	}

	.ck.ck-button:not([role="radio"]):not([role="menuitemradio"]) {
		border-radius: var(--border-radius-element) !important;
	}

	.ck.ck-input {
		border-radius: var(--border-radius-element) !important;
	}

	.ck.ck-input-color {
		gap: var(--default-grid-baseline);

		.ck-dropdown {
			.ck-input-color__button {
				margin: 0;
				height: 100%;
				border: 1px solid var(--ck-color-base-border) !important;
			}
		}
	}

	.ck-powered-by-balloon {
		display: none !important;
	}

	.ck.ck-editor__editable.ck-focused:not(.ck-editor__nested-editable) {
		border: none;
		box-shadow: none;
		width: 99%;
		height: 97%;
	}

	.ck.ck-button, a.ck.ck-button {
		font-size: small;
		font-weight: normal;
	}

	.ck-source-editing-area {
		height: 97%;
		overflow: scroll;
	}

	.ck-source-editing-area textarea {
		border: 0;
	}

	.ck.ck-editor__editable_inline {
		width: 99%;
		height: 97%;
		border: 0;
	}

	// We need the paragraph field a bit smaller so it doesn't break the toolbar for signature
	.ck.ck-dropdown.ck-heading-dropdown .ck-dropdown__button .ck-button__label {
		width: 6em;
	}

	.ck.ck-editor__top .ck-sticky-panel .ck-sticky-panel__content {
		border: none;
	}

	// Style of popovers (and their contents)
	.ck.ck-balloon-panel_visible {
		border-radius: calc(var(--border-radius-large) + 1px) !important;
		background: var(--color-main-background) !important;
		color: var(--color-main-text);
		box-shadow: 0 2px 8px rgba(0,0,0,0.15);

		.ck-button {
			height: var(--default-clickable-area);
		}

		.ck.ck-toolbar {
			padding: 0 !important;

			.ck-toolbar__items {
				> .ck-button, .ck-dropdown {
					border-radius: 0 !important;

					&:first-child {
						border-start-start-radius: var(--border-radius-element) !important;
						border-end-start-radius: var(--border-radius-element) !important;
					}
					&:last-child {
						border-start-end-radius: var(--border-radius-element) !important;
						border-end-end-radius: var(--border-radius-element) !important;
					}
					&.ck-on {
						background:var(--color-primary-element) !important;
						color: var(--color-primary-element-text) !important;
					}
				}
			}
		}
	}

	.ck.ck-tooltip__text{
		color: var(--color-main-text) !important;
	}

	.ck.ck-toolbar .ck-button {
		color: var(--color-main-text) !important;
	}

	.ck.ck-toolbar .ck-button:hover,
	.ck.ck-toolbar .ck-button.ck-on,
	.ck.ck-toolbar .ck-button:focus {
		background: var(--color-primary-element-light) !important;
		color: var(--color-main-text) !important;
	}

	.ck.ck-toolbar .ck-button .ck-button__label {
		color: var(--color-main-text) !important;
	}

	.ck.ck-dropdown__panel .ck.ck-list {
		border-radius: var(--border-radius-large);
	}

	.ck-dropdown__panel.ck-dropdown__panel-visible {
		border-radius: var(--border-radius-large) !important;
	}

	// Needs to be set to flex, bececause else it breaks the toolbar - it is shown in 2 lines instead of 1
	.ck.ck-splitbutton.ck-dropdown__button{
		display: flex;
	}

	.ck.ck-input.ck-input-text{
		background: var(--color-main-background);
		color: var(--color-main-text);
		cursor: text;
	}

	.ck.ck-labeled-field-view__input-wrapper .ck.ck-label {
		background: var(--color-main-background) !important;
		color: var(--color-main-text) !important;
	}

	.ck.ck-button.ck-splitbutton__action {
		margin: 0;
	}

	.ck.ck-splitbutton.ck-dropdown__button:hover .ck-button,
	.ck.ck-splitbutton.ck-dropdown__button:hover .ck-splitbutton__action,
	.ck.ck-splitbutton.ck-dropdown__button:hover .ck-splitbutton__arrow {
		background: var(--color-primary-element-light) !important;
		color: var(--color-main-text) !important;
	}

	.ck.ck-splitbutton .ck-button:focus,
	.ck.ck-splitbutton .ck-button:focus-visible,
	.ck.ck-splitbutton .ck-button:active,
	.ck.ck-splitbutton .ck-button.ck-on {
		background: var(--color-primary-element-light) !important;
		color: var(--color-main-text) !important;
		outline: none !important;
	}

	.ck.ck-splitbutton.ck-splitbutton_open .ck-button,
	.ck.ck-splitbutton.ck-splitbutton_open .ck-splitbutton__action,
	.ck.ck-splitbutton.ck-splitbutton_open .ck-splitbutton__arrow {
		background: var(--color-primary-element-light) !important;
		color: var(--color-main-text) !important;
	}

	.ck-insert-table-dropdown__grid {
		.ck.ck-insert-table-dropdown-grid-box {
			margin: var(--ck-insert-table-dropdown-box-margin) !important;
		}
	}
}

/*
Overwrite the default z-index for CKEditor
https://github.com/ckeditor/ckeditor5/issues/1142
 */
:root {
	--ck-z-default: 10000;
	--ck-balloon-border-width:  0;
}
</style>
