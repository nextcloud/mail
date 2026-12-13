/**
 * SPDX-FileCopyrightText: 2022 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { shallowMount } from '@vue/test-utils'
import { BlockQuoteEditing, FocusTracker, GeneralHtmlSupport, Paragraph } from 'ckeditor5'
import mitt from 'mitt'
import { vi } from 'vitest'
import TextEditor from '../../../components/TextEditor.vue'
import ImageDowncastPlugin from '../../../ckeditor/image/ImageDowncastPlugin.ts'
import MailPlugin from '../../../ckeditor/mail/MailPlugin.js'
import QuotePlugin from '../../../ckeditor/quote/QuotePlugin.js'
import Nextcloud from '../../../mixins/Nextcloud.js'
import { buildReplyBody } from '../../../ReplyBuilder.js'
import { html } from '../../../util/text.js'
import VirtualTestEditor from '../../virtualtesteditor.js'

class UiVirtualTestEditor extends VirtualTestEditor {
	constructor(config) {
		super(config)
		this.ui = { focusTracker: new FocusTracker() }
	}
}

/**
 * @param {Array} plugins editor plugins
 */
async function createHtmlEditor(plugins) {
	const wrapper = shallowMount(TextEditor, {
		global: {
			mixins: [Nextcloud],
			provide: {
				addToFocusTrap: vi.fn(),
			},
		},
		props: {
			modelValue: '',
			html: true,
			bus: mitt(),
		},
	})

	return UiVirtualTestEditor.create({
		licenseKey: 'GPL',
		plugins,
		htmlSupport: wrapper.vm.config.htmlSupport,
	})
}

describe('TextEditor', () => {
	it('shallow mounts', async () => {
		const wrapper = shallowMount(TextEditor, {
			global: {
				mixins: [Nextcloud],
			},
			props: {
				modelValue: 'bonjour',
				bus: mitt(),
			},
		})
	})

	it('does not support additional html elements in plain text mode', async () => {
		const wrapper = shallowMount(TextEditor, {
			global: {
				mixins: [Nextcloud],
			},
			props: {
				modelValue: 'bonjour',
				bus: mitt(),
			},
		})

		expect(wrapper.vm.config.plugins).not.toContain(GeneralHtmlSupport)
	})

	it('supports additional html elements in html mode', async () => {
		const wrapper = shallowMount(TextEditor, {
			global: {
				mixins: [Nextcloud],
				provide: {
					addToFocusTrap: vi.fn(),
				},
			},
			props: {
				modelValue: 'bonjour',
				html: true,
				bus: mitt(),
			},
		})

		expect(wrapper.vm.config.plugins).toContain(GeneralHtmlSupport)
		expect(wrapper.vm.config.htmlSupport.allow.some((rule) => rule.name === 'img')).toBe(true)
	})

	it('keeps the layout attributes and styles of tables in html mode', async () => {
		const editor = await createHtmlEditor([Paragraph, GeneralHtmlSupport])
		editor.setData('<table cellspacing="0" cellpadding="0" width="500" onclick="alert(1)"><tbody><tr>'
			+ '<td valign="top" width="350" style="border-left:2px solid #004c97;padding-left:10px;">Jane Doe</td>'
			+ '</tr></tbody></table>')
		const data = editor.getData()

		expect(data).toContain('cellspacing="0"')
		expect(data).toContain('cellpadding="0"')
		expect(data).toContain('width="500"')
		expect(data).toContain('valign="top"')
		expect(data).toContain('width="350"')
		expect(data).toContain('border-left:2px solid #004c97')
		expect(data).toContain('padding-left:10px')
		expect(data).not.toContain('onclick')

		await editor.destroy()
	})

	it('keeps only layout styles of tables in html mode', async () => {
		const editor = await createHtmlEditor([Paragraph, GeneralHtmlSupport])
		editor.setData('<table style="width:500px;border-collapse:collapse;position:fixed;top:0;left:0;z-index:9999;'
			+ 'background:url(https://tracker.example/t.png);"><tbody><tr>'
			+ '<td style="vertical-align:top;text-align:left;background-color:#eeeeee;color:#333333;border:1px solid #cccccc;'
			+ 'padding:4px;font-family:Arial;font-size:12px;font-weight:bold;font-style:italic;line-height:1.5;'
			+ 'background-image:url(https://tracker.example/b.png);">Jane Doe</td>'
			+ '</tr></tbody></table>')
		const data = editor.getData()

		expect(data).toContain('width:500px')
		expect(data).toContain('border-collapse:collapse')
		expect(data).toContain('vertical-align:top')
		expect(data).toContain('text-align:left')
		expect(data).toContain('background-color:#eeeeee')
		expect(data).toContain('color:#333333')
		expect(data).toContain('border:1px solid #cccccc')
		expect(data).toContain('padding:4px')
		expect(data).toContain('font-family:Arial')
		expect(data).toContain('font-size:12px')
		expect(data).toContain('font-weight:bold')
		expect(data).toContain('font-style:italic')
		expect(data).toContain('line-height:1.5')
		expect(data).not.toContain('position')
		expect(data).not.toContain('top:0')
		expect(data).not.toContain('left:0')
		expect(data).not.toContain('z-index')
		expect(data).not.toContain('background:')
		expect(data).not.toContain('background-image')
		expect(data).not.toContain('url(')

		await editor.destroy()
	})

	it('drops positioning and background images of tables in a reply quote', async () => {
		const editor = await createHtmlEditor([Paragraph, BlockQuoteEditing, QuotePlugin, GeneralHtmlSupport])
		const reply = buildReplyBody(html('<table style="width:500px;position:fixed;z-index:9999;"><tbody><tr>'
			+ '<td style="padding:4px;background:url(https://tracker.example/t.png);'
			+ 'background-image:url(https://tracker.example/b.png);">Jane Doe</td>'
			+ '</tr></tbody></table>'))
		editor.setData(reply.value)
		const data = editor.getData()

		expect(data).toContain('<blockquote>')
		expect(data).toContain('width:500px')
		expect(data).toContain('padding:4px')
		expect(data).not.toContain('position')
		expect(data).not.toContain('z-index')
		expect(data).not.toContain('background')
		expect(data).not.toContain('url(')

		await editor.destroy()
	})

	it('aligns and resizes images in html mode', async () => {
		const wrapper = shallowMount(TextEditor, {
			global: {
				mixins: [Nextcloud],
				provide: {
					addToFocusTrap: vi.fn(),
				},
			},
			props: {
				modelValue: 'bonjour',
				html: true,
				bus: mitt(),
			},
		})

		expect(wrapper.vm.config.plugins).toContain(ImageDowncastPlugin)
		expect(wrapper.vm.config.image.resizeUnit).toBe('px')
		expect(wrapper.vm.config.image.toolbar).toContain('imageStyle:alignCenter')
	})

	it('throw when editor not ready', async () => {
		const wrapper = shallowMount(TextEditor, {
			global: {
				mixins: [Nextcloud],
			},
			props: {
				modelValue: 'bonjour',
				bus: mitt(),
			},
		})

		const error = new Error('Impossible to execute a command before editor is ready.')
		expect(() => wrapper.vm.editorExecute('insertSignature', {}))
			.toThrowError(error)
	})

	it('emit event on input', async () => {
		const wrapper = shallowMount(TextEditor, {
			global: {
				mixins: [Nextcloud],
			},
			props: {
				modelValue: 'bonjour',
				bus: mitt(),
			},
		})

		wrapper.vm.onEditorInput('bonjour bonjour')

		expect(wrapper.emitted('update:modelValue')[0]).toEqual(['bonjour bonjour'])
	})

	it('emit event on ready', async () => {
		const wrapper = shallowMount(TextEditor, {
			global: {
				mixins: [Nextcloud],
			},
			props: {
				modelValue: 'bonjour',
				bus: mitt(),
			},
		})

		// Mock DOM refs
		wrapper.vm.$refs.toolbarContainer = document.createElement('div')
		wrapper.vm.$refs.editableContainer = document.createElement('div')

		const editor = await VirtualTestEditor.create({
			licenseKey: 'GPL',
			initialData: '<p>bonjour bonjour</p>',
			plugins: [Paragraph],
		})

		editor.ui = {
			view: {
				toolbar: {

					element: document.createElement('div'),
					items: [],
				},
				editable: { element: document.createElement('div') },
			},
		}

		wrapper.vm.onEditorReady(editor)

		expect(wrapper.emitted().ready[0]).toBeTruthy()
	})
	it('register conversion to add margin: 0px to every <p> element', async () => {
		const wrapper = shallowMount(TextEditor, {
			global: {
				mixins: [Nextcloud],
			},
			props: {
				modelValue: '',
				bus: mitt(),
			},
		})

		// Mock DOM refs
		wrapper.vm.$refs.toolbarContainer = document.createElement('div')
		wrapper.vm.$refs.editableContainer = document.createElement('div')

		const editor = await VirtualTestEditor.create({
			licenseKey: 'GPL',
			initialData: '<p>bonjour bonjour</p>',
			plugins: [Paragraph, MailPlugin],
		})

		editor.ui = {
			view: {
				toolbar: {
					element: document.createElement('div'),
					items: [],
				},
				editable: { element: document.createElement('div') },
			},
		}

		wrapper.vm.onEditorReady(editor)

		expect(wrapper.emitted().ready[0]).toBeTruthy()
		expect(wrapper.emitted().ready[0][0].getData())
			.toEqual('<p style="margin:0;">bonjour bonjour</p>')
	})

	it('emits updated data while editing source', async () => {
		vi.useFakeTimers()

		const wrapper = shallowMount(TextEditor, {
			global: {
				mixins: [Nextcloud],
				provide: {
					addToFocusTrap: vi.fn(),
				},
			},
			props: {
				modelValue: '<p>bonjour</p>',
				html: true,
				bus: mitt(),
			},
		})

		const textarea = document.createElement('textarea')
		const updateEditorData = vi.fn()
		const sourceEditingPlugin = {
			updateEditorData,
			on: vi.fn(),
			off: vi.fn(),
		}
		const editor = {
			locale: {
				uiLanguageDirection: 'ltr',
			},
			ui: {
				view: {
					toolbar: {
						element: document.createElement('div'),
						items: [],
					},
					editable: { element: document.createElement('div') },
				},
				getEditableElement: vi.fn((name) => name === 'sourceEditing:main' ? textarea : null),
			},
			commands: {
				get: vi.fn(() => null),
			},
			plugins: {
				has: vi.fn((pluginName) => pluginName === 'SourceEditing'),
				get: vi.fn(() => sourceEditingPlugin),
			},
			keystrokes: {
				set: vi.fn(),
			},
			editing: {
				view: {
					focus: vi.fn(),
				},
			},
		}

		wrapper.vm.$refs.toolbarContainer = document.createElement('div')
		wrapper.vm.$refs.editableContainer = { appendChild: vi.fn() }

		wrapper.vm.onEditorReady(editor)

		const sourceEditingModeHandler = sourceEditingPlugin.on.mock.calls.find(([evt]) => evt === 'change:isSourceEditingMode')[1]

		sourceEditingModeHandler(null, 'isSourceEditingMode', true)
		textarea.dispatchEvent(new Event('input'))

		await vi.runAllTimersAsync()

		// updateEditorData() calls editor.data.set() → model change:data → Vue wrapper emits @input.
		// We assert the handoff to CKEditor's pipeline here; the Vue wrapper propagation is tested
		// by @ckeditor/ckeditor5-vue's own suite.
		expect(updateEditorData).toHaveBeenCalledTimes(1)

		vi.useRealTimers()
	})
})
