/**
 * SPDX-FileCopyrightText: 2022 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import CKEditor from '@ckeditor/ckeditor5-vue2'
import { createLocalVue, mount, shallowMount } from '@vue/test-utils'
import { GeneralHtmlSupport, Paragraph } from 'ckeditor5'
import mitt from 'mitt'
import { beforeEach, vi } from 'vitest'
import TextEditor from '../../../components/TextEditor.vue'
import ImageDowncastPlugin from '../../../ckeditor/image/ImageDowncastPlugin.ts'
import MailPlugin from '../../../ckeditor/mail/MailPlugin.js'
import Nextcloud from '../../../mixins/Nextcloud.js'
import VirtualTestEditor from '../../virtualtesteditor.js'

const localVue = createLocalVue()

localVue.mixin(Nextcloud)

const flushPromises = () => new Promise((resolve) => setTimeout(resolve))

describe('TextEditor', () => {
	it('shallow mounts', async () => {
		const wrapper = shallowMount(TextEditor, {
			localVue,
			propsData: {
				value: 'bonjour',
				bus: mitt(),
			},
		})
	})

	it('does not support additional html elements in plain text mode', async () => {
		const wrapper = shallowMount(TextEditor, {
			localVue,
			propsData: {
				value: 'bonjour',
				bus: mitt(),
			},
		})

		expect(wrapper.vm.config.plugins).not.toContain(GeneralHtmlSupport)
	})

	it('supports additional html elements in html mode', async () => {
		const wrapper = shallowMount(TextEditor, {
			localVue,
			provide: {
				addToFocusTrap: vi.fn(),
			},
			propsData: {
				value: 'bonjour',
				html: true,
				bus: mitt(),
			},
		})

		expect(wrapper.vm.config.plugins).toContain(GeneralHtmlSupport)
		expect(wrapper.vm.config.htmlSupport.allow.some((rule) => rule.name === 'img')).toBe(true)
	})

	it('aligns and resizes images in html mode', async () => {
		const wrapper = shallowMount(TextEditor, {
			localVue,
			provide: {
				addToFocusTrap: vi.fn(),
			},
			propsData: {
				value: 'bonjour',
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
			localVue,
			propsData: {
				value: 'bonjour',
				bus: mitt(),
			},
		})

		const error = new Error('Impossible to execute a command before editor is ready.')
		expect(() => wrapper.vm.editorExecute('insertSignature', {}))
			.toThrowError(error)
	})

	it('emit event on input', async () => {
		const wrapper = shallowMount(TextEditor, {
			localVue,
			propsData: {
				value: 'bonjour',
				bus: mitt(),
			},
		})

		wrapper.vm.onEditorInput('bonjour bonjour')

		expect(wrapper.emitted().input[0]).toBeTruthy()
		expect(wrapper.emitted().input[0]).toEqual(['bonjour bonjour'])
	})

	it('emit event on ready', async () => {
		const wrapper = shallowMount(TextEditor, {
			localVue,
			propsData: {
				value: 'bonjour',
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
			localVue,
			propsData: {
				value: '',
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
		const wrapper = shallowMount(TextEditor, {
			localVue,
			provide: {
				addToFocusTrap: vi.fn(),
			},
			propsData: {
				value: '<p>bonjour</p>',
				html: true,
				bus: mitt(),
			},
		})
		await flushPromises()
		vi.useFakeTimers()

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
			data: {
				get: vi.fn(() => '<p>bonjour</p>'),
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
					document: {
						on: vi.fn(),
					},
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
		// by @ckeditor/ckeditor5-vue2's own suite.
		expect(updateEditorData).toHaveBeenCalledTimes(1)

		vi.useRealTimers()
	})

	describe('emitting the latest text', () => {
		let wrapper
		let editor
		let keystrokes

		beforeEach(async () => {
			wrapper = shallowMount(TextEditor, {
				localVue,
				propsData: {
					value: '<p>bonjour</p>',
					bus: mitt(),
				},
			})
			wrapper.vm.$refs.toolbarContainer = document.createElement('div')
			wrapper.vm.$refs.editableContainer = document.createElement('div')
			wrapper.vm.$refs.ckeditor = {}

			editor = await VirtualTestEditor.create({
				licenseKey: 'GPL',
				initialData: '<p>bonjour</p>',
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
			keystrokes = {}
			vi.spyOn(editor.keystrokes, 'set').mockImplementation((key, handler) => {
				keystrokes[key] = handler
			})
			wrapper.vm.onEditorReady(editor)
			editor.data.set('<p>bonjour bonjour</p>')
		})

		it('keeps the wrapper from setting the initial text back into the editor', () => {
			expect(wrapper.vm.$refs.ckeditor.$_lastEditorData).toBe('<p>bonjour</p>')
		})

		it('emits the text when the editor loses focus', () => {
			editor.editing.view.document.fire('blur', {})

			expect(wrapper.emitted('input')).toEqual([['<p>bonjour bonjour</p>']])
			expect(wrapper.vm.$refs.ckeditor.$_lastEditorData).toBe('<p>bonjour bonjour</p>')
		})

		it('emits the text before asking to save', () => {
			keystrokes['Ctrl+S']({ preventDefault: vi.fn(), stopPropagation: vi.fn() })

			expect(wrapper.emitted('input')).toEqual([['<p>bonjour bonjour</p>']])
			expect(Object.keys(wrapper.emitted())).toEqual(expect.arrayContaining(['input', 'save']))
			expect(wrapper.emitted('save')).toHaveLength(1)
		})

		it('emits the text before asking to send', () => {
			keystrokes['Ctrl+Enter']({})

			expect(wrapper.emitted('input')).toEqual([['<p>bonjour bonjour</p>']])
			expect(wrapper.emitted('submit')).toHaveLength(1)
		})
	})

	it('does not reset the Ckeditor wrapper with text it was told about', async () => {
		class ElementEditor extends VirtualTestEditor {
			static create(element, config) {
				return super.create(config)
			}
		}
		const view = mount(CKEditor.component, {
			propsData: {
				editor: ElementEditor,
				value: '<p>bonjour</p>',
				config: { licenseKey: 'GPL', plugins: [Paragraph] },
			},
		})
		await flushPromises()
		const editor = view.vm.$_instance
		const setData = vi.spyOn(editor.data, 'set')

		view.vm.$_lastEditorData = '<p>bonjour bonjour</p>'
		await view.setProps({ value: '<p>bonjour bonjour</p>' })

		expect(setData).not.toHaveBeenCalled()

		await view.setProps({ value: '<p>au revoir</p>' })

		expect(setData).toHaveBeenCalledWith('<p>au revoir</p>')
	})
})
