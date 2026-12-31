/*!
 * SPDX-FileCopyrightText: 2023 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { flushPromises, shallowMount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { nextTick, reactive } from 'vue'
import Thread from '../../../components/Thread.vue'
import ThreadEnvelope from '../../../components/ThreadEnvelope.vue'
import Nextcloud from '../../../mixins/Nextcloud.js'
import useMainStore from '../../../store/mainStore.js'

vi.mock('@nextcloud/dialogs', async (importOriginal) => ({
	...await importOriginal(),
	showError: vi.fn(),
}))

/**
 * `$refs` is read-only in Vue 3, so the stand-ins for the rendered
 * ThreadEnvelope components go into the instance's refs instead.
 *
 * @param {object} view the mounted thread
 * @param {object[]} envelopeRefs the envelope component stubs
 */
function setEnvelopeRefs(view, envelopeRefs) {
	view.vm.$.refs = { envelopeRefs }
}

describe('Thread', () => {
	let store

	beforeEach(() => {
		setActivePinia(createPinia())

		store = useMainStore()
		store.getEnvelope = vi.fn().mockImplementation((id) => {
			if (id === 200) {
				return {
					accountId: 100,
					threadRootId: '123-456-789',
					mailboxId: 10,
				}
			}
			if (id === 300) {
				return {
					accountId: 200,
					threadRootId: '456-789-123',
					mailboxId: 20,
				}
			}
			if (id === 301) {
				return {
					accountId: 200,
					threadRootId: '456-789-123',
					mailboxId: 22,
				}
			}
			if (id === 302) {
				return {
					accountId: 200,
					threadRootId: '456-789-123',
					mailboxId: 23,
				}
			}
			return undefined
		})

		store.getEnvelopesByThreadRootId = vi.fn().mockImplementation((accountId, threadRootId) => {
			if (threadRootId === '123-456-789') {
				return [
					{
						accountId: 100,
						threadRootId: '123-456-789',
						mailboxId: 10,
						databaseId: 1001,
						from: [],
						to: [],
						cc: [],
					},
					{
						accountId: 100,
						threadRootId: '123-456-789',
						mailboxId: 11,
						databaseId: 1002,
						from: [],
						to: [],
						cc: [],
					},
					{
						accountId: 100,
						threadRootId: '123-456-789',
						mailboxId: 10,
						databaseId: 1003,
						from: [],
						to: [],
						cc: [],
					},
				]
			}
			if (threadRootId === '456-789-123') {
				return [
					{
						accountId: 200,
						threadRootId: '456-789-123',
						mailboxId: 20,
						databaseId: 2001,
						from: [],
						to: [],
						cc: [],
					},
					{
						accountId: 200,
						threadRootId: '456-789-123',
						mailboxId: 21,
						databaseId: 2002,
						from: [],
						to: [],
						cc: [],
					},
					{
						accountId: 200,
						threadRootId: '456-789-123',
						mailboxId: 20,
						databaseId: 2003,
						from: [],
						to: [],
						cc: [],
					},
					{
						accountId: 200,
						threadRootId: '456-789-123',
						mailboxId: 22,
						databaseId: 2004,
						from: [],
						to: [],
						cc: [],
					},
					{
						accountId: 200,
						threadRootId: '456-789-123',
						mailboxId: 23,
						databaseId: 2005,
						from: [],
						to: [],
						cc: [],
					},
				]
			}
			return []
		})

		store.getMailbox = vi.fn().mockImplementation((id) => {
			if (id === 10) {
				return {
					databaseId: 10,
					name: 'INBOX',
					accountId: 100,
					specialRole: 'inbox',
				}
			}
			if (id === 20) {
				return {
					databaseId: 20,
					name: 'INBOX',
					accountId: 200,
					specialRole: 'inbox',
				}
			}
			if (id === 22) {
				return {
					databaseId: 22,
					name: 'Trash',
					accountId: 200,
					specialRole: 'trash',
				}
			}
			if (id === 23) {
				return {
					databaseId: 23,
					name: 'Junk',
					accountId: 200,
					specialRole: 'junk',
				}
			}
			return undefined
		})

		store.getMailboxes = vi.fn().mockImplementation((accountId) => {
			if (accountId === 100) {
				return [
					{
						databaseId: 10,
						name: 'INBOX',
						specialRole: 'inbox',
					},
					{
						databaseId: 11,
						name: 'Test',
						specialRole: '',
					},
				]
			}
			if (accountId === 200) {
				return [
					{
						databaseId: 20,
						name: 'INBOX',
						specialRole: 'inbox',
					},
					{
						databaseId: 21,
						name: 'Test',
						specialRole: '',
					},
					{
						databaseId: 22,
						name: 'Trash',
						specialRole: 'trash',
					},
					{
						databaseId: 23,
						name: 'Junk',
						specialRole: 'junk',
					},
				]
			}
			return []
		})
	})

	it('empty list when envelope not found', () => {
		const view = shallowMount(Thread, {
			global: {
				mixins: [Nextcloud],
				mocks: {
					$route: {
						params: {
							threadId: 100,
						},
					},
				},
			},
		})

		expect(view.vm.thread).toHaveLength(0)
	})

	it('show messages for thread root from inbox and test folder', () => {
		const view = shallowMount(Thread, {
			global: {
				mixins: [Nextcloud],
				mocks: {
					$route: {
						params: {
							threadId: 200,
						},
					},
				},
			},
		})

		expect(view.vm.thread).toHaveLength(3)
	})

	it('show messages for thread root from inbox and test folder, ignore trash', () => {
		const view = shallowMount(Thread, {
			global: {
				mixins: [Nextcloud],
				mocks: {
					$route: {
						params: {
							threadId: 300,
						},
					},
				},
			},
		})

		expect(view.vm.thread).toHaveLength(3)
	})

	it('show messages for thread root only from trash', () => {
		const view = shallowMount(Thread, {
			global: {
				mixins: [Nextcloud],
				mocks: {
					$route: {
						params: {
							threadId: 301,
						},
					},
				},
			},
		})

		const envelopes = view.vm.thread
		expect(envelopes).toHaveLength(1)
		expect(envelopes[0].mailboxId).toBe(22)
	})

	it('show messages for thread root only from junk', () => {
		const view = shallowMount(Thread, {
			global: {
				mixins: [Nextcloud],
				mocks: {
					$route: {
						params: {
							threadId: 302,
						},
					},
				},
			},
		})

		const envelopes = view.vm.thread
		expect(envelopes).toHaveLength(1)
		expect(envelopes[0].mailboxId).toBe(23)
	})

	it('emits close when the close button is clicked', () => {
		const view = shallowMount(Thread, {
			props: {
				closable: true,
			},
			global: {
				mixins: [Nextcloud],
				mocks: {
					$route: {
						params: {
							threadId: 200,
						},
					},
				},
			},
		})

		view.findComponent({ name: 'NcButton' }).vm.$emit('click')

		expect(view.emitted('close')).toHaveLength(1)
	})

	it('hides the close button when not closable', () => {
		const view = shallowMount(Thread, {
			props: {
				closable: false,
			},
			global: {
				mixins: [Nextcloud],
				mocks: {
					$route: {
						params: {
							threadId: 200,
						},
					},
				},
			},
		})

		expect(view.findComponent({ name: 'NcButton' }).exists()).toBe(false)
	})

	describe('printing a message', () => {
		let parent
		let renderedMessages

		const mountThread = () => {
			const view = shallowMount(Thread, {
				global: {
					mixins: [Nextcloud],
					mocks: {
						$route: {
							params: {
								threadId: 200,
							},
						},
					},
				},
			})
			setEnvelopeRefs(view, view.vm.thread.map((envelope) => ({
				envelope,
				$el: document.createElement('div'),
			})))
			return view
		}

		/**
		 * Element of a rendered message component, attached to the document so
		 * that anything below it has a document of its own.
		 *
		 * @return {HTMLElement} the component's element
		 */
		const messageElement = () => {
			const el = document.createElement('div')
			document.body.appendChild(el)
			renderedMessages.push(el)
			return el
		}

		/**
		 * Stand in for a rendered HTML message: a component whose element holds
		 * the message iframe.
		 *
		 * @param {number} databaseId database id of the message's envelope
		 * @param {string} color color the message's stylesheet paints with
		 * @param {string} text the message's body text
		 * @return {object} the envelope component stub
		 */
		const renderedMessage = (databaseId, color, text) => {
			const el = messageElement()

			const iframe = document.createElement('iframe')
			el.appendChild(iframe)
			iframe.contentDocument.open()
			iframe.contentDocument.write(`<html><head><style>p { color: ${color}; }</style></head><body><p>${text}</p></body></html>`)
			iframe.contentDocument.close()

			return { envelope: { databaseId }, $el: el }
		}

		/**
		 * Stand in for a rendered plain text message: a component whose element
		 * holds the message body as light DOM, the way the app renders it.
		 *
		 * @param {number} databaseId database id of the message's envelope
		 * @param {string} text the message's body text
		 * @return {object} the envelope component stub
		 */
		const renderedPlainTextMessage = (databaseId, text) => {
			const el = messageElement()

			const container = document.createElement('div')
			container.id = 'message-container'
			container.textContent = text
			el.appendChild(container)

			return { envelope: { databaseId }, $el: el }
		}

		beforeEach(() => {
			renderedMessages = []
			parent = document.createElement('div')
			document.body.appendChild(parent)
		})

		afterEach(() => {
			parent.remove()
			renderedMessages.forEach((el) => el.remove())
		})

		it('opens a message with its header', () => {
			const view = mountThread()

			view.vm.appendPrintMessage(parent, 0)

			expect(parent.querySelectorAll('.print-message')).toHaveLength(1)
			expect(parent.querySelector('.print-message').firstElementChild.className).toBe('print-message-header')
		})

		it('lists the attachments of the loaded message in its header', () => {
			store.getMessage = vi.fn().mockImplementation((id) => (id === 1001
				? { attachments: [{ fileName: 'contract.pdf' }, { fileName: 'specifications.xlsx' }] }
				: undefined))
			const view = mountThread()

			view.vm.appendPrintMessage(parent, 0)

			expect(store.getMessage).toHaveBeenCalledWith(1001)
			expect(parent.querySelector('.print-message-header').textContent).toContain('Attachments (2): contract.pdf, specifications.xlsx')
		})

		it('gives every message a shadow root of its own so they cannot restyle each other', () => {
			const view = mountThread()
			setEnvelopeRefs(view, [
				renderedMessage(1001, 'red', 'first'),
				renderedMessage(1002, 'blue', 'second'),
				{ envelope: { databaseId: 1003 }, $el: document.createElement('div') },
			])

			view.vm.appendPrintMessage(parent, 0)
			view.vm.appendPrintMessage(parent, 1)

			const hosts = parent.querySelectorAll('.print-message-content')
			expect(hosts).toHaveLength(2)
			expect(hosts[0].shadowRoot.querySelector('p').textContent).toBe('first')
			expect(hosts[0].shadowRoot.querySelector('style').textContent).toContain('red')
			expect(hosts[1].shadowRoot.querySelector('p').textContent).toBe('second')
			expect(hosts[1].shadowRoot.querySelector('style').textContent).toContain('blue')
		})

		it('prints the messages as part of the document, so they follow whatever paper is picked', () => {
			const view = mountThread()
			setEnvelopeRefs(view, [renderedMessage(1001, 'red', 'first')])

			view.vm.appendPrintMessage(parent, 0)

			expect(parent.querySelector('iframe')).toBeNull()
			expect(parent.querySelector('.print-message-content').style.height).toBe('')
		})

		it('keeps the header out of reach of the message styles', () => {
			const view = mountThread()
			setEnvelopeRefs(view, [renderedMessage(1001, 'red', 'first')])

			view.vm.appendPrintMessage(parent, 0)

			const message = parent.querySelector('.print-message')
			expect(message.firstElementChild.className).toBe('print-message-header')
			expect(message.querySelector('.print-message-content').shadowRoot.querySelector('.print-message-header')).toBeNull()
		})

		it('keeps the messages own styles out of the print document', () => {
			const view = mountThread()
			setEnvelopeRefs(view, [renderedMessage(1001, 'red', 'first')])

			view.vm.appendPrintMessage(parent, 0)

			expect(parent.querySelectorAll('style')).toHaveLength(0)
		})

		it('renders a plain text message the same way, so both kinds print alike', () => {
			const view = mountThread()
			setEnvelopeRefs(view, [
				renderedPlainTextMessage(1001, 'plain'),
				renderedMessage(1002, 'blue', 'html'),
			])

			view.vm.appendPrintMessage(parent, 0)
			view.vm.appendPrintMessage(parent, 1)

			const hosts = parent.querySelectorAll('.print-message-content')
			expect(hosts).toHaveLength(2)
			expect(hosts[0].shadowRoot.textContent).toContain('plain')
			expect(hosts[1].shadowRoot.querySelector('p').textContent).toBe('html')
		})

		it('prints the header alone when the message frame belongs to another origin', () => {
			const view = mountThread()
			const el = messageElement()
			const iframe = document.createElement('iframe')
			el.appendChild(iframe)
			Object.defineProperty(iframe, 'contentDocument', { value: null })
			setEnvelopeRefs(view, [
				{ envelope: { databaseId: 1001 }, $el: el },
				renderedMessage(1002, 'blue', 'second'),
			])

			view.vm.appendPrintMessage(parent, 0)
			view.vm.appendPrintMessage(parent, 1)

			const messages = parent.querySelectorAll('.print-message')
			expect(messages).toHaveLength(2)
			expect(messages[0].querySelector('.print-message-header')).not.toBeNull()
			expect(messages[0].querySelector('.print-message-content')).toBeNull()
			expect(messages[1].querySelector('.print-message-content').shadowRoot.querySelector('p').textContent).toBe('second')
		})

		it('pairs a message with its own body, whatever order the refs came in', () => {
			const view = mountThread()
			setEnvelopeRefs(view, [
				renderedMessage(1002, 'blue', 'second'),
				{ envelope: { databaseId: 1003 }, $el: document.createElement('div') },
				renderedMessage(1001, 'red', 'first'),
			])

			view.vm.appendPrintMessage(parent, 0)
			view.vm.appendPrintMessage(parent, 1)

			const hosts = parent.querySelectorAll('.print-message-content')
			expect(hosts[0].shadowRoot.querySelector('p').textContent).toBe('first')
			expect(hosts[1].shadowRoot.querySelector('p').textContent).toBe('second')
		})

		it('prints the messages in thread order, not in the order they were expanded', () => {
			const view = mountThread()
			view.vm.expandedThreads = [1003, 1001]

			expect(view.vm.expandedIndices).toEqual([0, 2])
		})
	})

	describe('print shortcut', () => {
		const mountThread = (printable = true) => {
			const view = shallowMount(Thread, {
				global: {
					mixins: [Nextcloud],
					mocks: {
						$route: reactive({
							params: {
								threadId: 200,
							},
						}),
					},
				},
			})
			setEnvelopeRefs(view, view.vm.thread.map((envelope) => ({
				envelope,
				printable,
				$el: document.createElement('div'),
			})))
			return view
		}

		const printShortcut = () => ({
			code: 'KeyP',
			key: 'p',
			ctrlKey: true,
			metaKey: false,
			preventDefault: vi.fn(),
		})

		it('prints the thread', async () => {
			const view = mountThread()
			const printMessages = vi.spyOn(view.vm, 'printMessages').mockResolvedValue()

			await view.vm.handleKeyDown(printShortcut())

			expect(printMessages).toHaveBeenCalledWith([0, 1, 2])
		})

		it('prints the thread when the shortcut came from inside a message frame', async () => {
			const view = mountThread()
			const printMessages = vi.spyOn(view.vm, 'printMessages').mockResolvedValue()

			await view.vm.printThread()

			expect(printMessages).toHaveBeenCalledWith([0, 1, 2])
		})

		it('expands the collapsed messages so there is something to print of them', async () => {
			const view = mountThread()
			vi.spyOn(view.vm, 'printMessages').mockResolvedValue()

			await view.vm.handleKeyDown(printShortcut())

			expect(view.vm.expandedThreads).toEqual(expect.arrayContaining([1001, 1002, 1003]))
		})

		it('waits for the messages it expanded to be rendered before printing', async () => {
			const view = mountThread(false)
			const printMessages = vi.spyOn(view.vm, 'printMessages').mockResolvedValue()

			const printed = view.vm.printThread()

			await new Promise((resolve) => setTimeout(resolve, 150))
			expect(printMessages).not.toHaveBeenCalled()

			view.vm.$refs.envelopeRefs.forEach((component) => {
				component.printable = true
			})
			await printed
			expect(printMessages).toHaveBeenCalledWith([0, 1, 2])
		})

		it('prints the messages that did render if one of them never does', async () => {
			vi.useFakeTimers()
			const view = mountThread(false)
			const printMessages = vi.spyOn(view.vm, 'printMessages').mockResolvedValue()

			const printed = view.vm.printThread()
			await vi.advanceTimersByTimeAsync(31 * 1000)
			vi.useRealTimers()
			await printed

			expect(printMessages).toHaveBeenCalledExactlyOnceWith([0, 1, 2])
		})

		it('waits until the sender of a message was checked before printing it', async () => {
			const view = mountThread()
			const printMessages = vi.spyOn(view.vm, 'printMessages').mockResolvedValue()
			const [, envelope] = view.vm.$refs.envelopeRefs
			envelope.settling = true

			const printed = view.vm.print(1)

			await new Promise((resolve) => setTimeout(resolve, 150))
			expect(printMessages).not.toHaveBeenCalled()

			envelope.settling = false
			await printed
			expect(printMessages).toHaveBeenCalledExactlyOnceWith([1])
		})

		it('does not wait for other messages to print one', async () => {
			const view = mountThread()
			const printMessages = vi.spyOn(view.vm, 'printMessages').mockResolvedValue()
			view.vm.$refs.envelopeRefs[2].settling = true

			view.vm.print(1)
			await flushPromises()

			expect(printMessages).toHaveBeenCalledExactlyOnceWith([1])
		})

		it.each([
			['a message', (view) => view.vm.print(1)],
			['the thread', (view) => view.vm.printThread()],
		])('does not print %s if another thread was opened meanwhile', async (_, print) => {
			const view = mountThread(false)
			const printMessages = vi.spyOn(view.vm, 'printMessages').mockResolvedValue()
			view.vm.$refs.envelopeRefs[1].settling = true

			const printed = print(view)
			view.vm.$route.params.threadId = 300
			await printed

			expect(printMessages).not.toHaveBeenCalled()
		})

		it.each([
			['prints a message that moved meanwhile', [1003, 1001, 1002], [[[2]]]],
			['does not print a message that is gone', [1001, 1003], []],
		])('%s', async (_, remaining, printed) => {
			const view = mountThread()
			const printMessages = vi.spyOn(view.vm, 'printMessages').mockResolvedValue()
			const [, envelope] = view.vm.$refs.envelopeRefs
			envelope.settling = true
			const printing = view.vm.print(1)

			store.getEnvelopesByThreadRootId = vi.fn().mockReturnValue(remaining.map((databaseId) => ({ databaseId })))
			envelope.settling = false
			await printing

			expect(printMessages.mock.calls).toEqual(printed)
		})

		it('leaves the shortcut alone when it is not the print one', async () => {
			const view = mountThread()
			const printMessages = vi.spyOn(view.vm, 'printMessages').mockResolvedValue()
			const event = { ...printShortcut(), code: 'KeyA', key: 'a' }

			await view.vm.handleKeyDown(event)

			expect(printMessages).not.toHaveBeenCalled()
			expect(event.preventDefault).not.toHaveBeenCalled()
		})

		it('does not stage the thread again while a print is still going on', async () => {
			const view = mountThread()
			const printMessages = vi.spyOn(view.vm, 'printMessages').mockResolvedValue()
			const expandedThreads = [...view.vm.expandedThreads]
			view.vm.isolatedPrint = true

			await view.vm.handleKeyDown(printShortcut())

			expect(printMessages).not.toHaveBeenCalled()
			expect(view.vm.expandedThreads).toEqual(expandedThreads)
		})
	})

	describe('browser print', () => {
		const notice = () => document.getElementById('mail-browser-print-notice')

		const mountThread = () => shallowMount(Thread, {
			global: {
				mixins: [Nextcloud],
				mocks: {
					$route: {
						params: {
							threadId: 200,
						},
					},
				},
			},
		})

		afterEach(() => {
			notice()?.remove()
		})

		it('prints a notice instead of the thread, because the page cannot print it correctly', () => {
			mountThread()

			expect(notice()).not.toBeNull()
			expect(notice().textContent).toContain('not supported')
		})

		it('never copies a message into the app document', () => {
			const view = mountThread()
			setEnvelopeRefs(view, view.vm.thread.map((envelope) => ({
				envelope,
				$el: document.createElement('div'),
			})))

			expect(notice().querySelector('.print-message')).toBeNull()
			expect(document.querySelector('.print-message')).toBeNull()
		})

		it('brings its own stylesheet, which hides the app for print media', () => {
			mountThread()

			const style = notice().querySelector('style').textContent
			expect(style).toContain('@media print')
			expect(style).toContain('body > *:not(#mail-browser-print-notice):not(#mail-print-frame) { display: none !important; }')
		})

		it('is shown for print media only, so it never takes part in the app', () => {
			mountThread()

			const style = notice().querySelector('style').textContent
			expect(style.slice(0, style.indexOf('@media print'))).toContain('#mail-browser-print-notice { display: none; }')
		})

		it('does not put up a second notice', () => {
			mountThread()
			mountThread()

			expect(document.querySelectorAll('#mail-browser-print-notice')).toHaveLength(1)
		})

		it('cleans up the notice when the thread goes away', () => {
			const view = mountThread()

			view.unmount()

			expect(notice()).toBeNull()
		})
	})

	describe('folding the subject away', () => {
		const BAND = 48
		const LINES = 3
		let watched

		beforeEach(() => {
			watched = []
			global.ResizeObserver = class {
				observe(element) {
					watched.push(element)
				}

				unobserve() {}
				disconnect() {}
			}
		})

		// jsdom lays nothing out, so the subject reports the height it is given
		const setSubjectHeight = (view, height) => Object.defineProperty(
			view.vm.$refs.threadSubject,
			'scrollHeight',
			{ value: height, configurable: true },
		)

		const mountThread = () => {
			const view = shallowMount(Thread, {
				global: {
					mixins: [Nextcloud],
					mocks: {
						$route: {
							params: {
								threadId: 200,
							},
						},
					},
				},
			})
			setSubjectHeight(view, BAND * LINES)
			return view
		}

		afterEach(() => {
			document.getElementById('mail-browser-print-notice')?.remove()
		})

		/**
		 * Put the thread at a scroll offset. The marker scrolls with the thread
		 * while the header stays pinned, so the gap between them is the offset.
		 *
		 * @param {object} view the mounted thread
		 * @param {number} scrolled pixels scrolled down from the top
		 */
		const scrollTo = (view, scrolled) => {
			view.vm.$refs.headerSentinel.getBoundingClientRect = () => ({ top: -scrolled, height: BAND })
			view.vm.$refs.threadHeader.getBoundingClientRect = () => ({ top: 0 })
			view.vm.updateHeaderCollapse()
		}

		const header = (view) => view.find('#mail-thread-header')

		it('leaves the subject whole at the top of the thread', () => {
			const view = mountThread()

			scrollTo(view, 0)

			expect(view.vm.headerCollapse).toBe(0)
		})

		it('folds the subject as far as the thread has scrolled', () => {
			const view = mountThread()

			scrollTo(view, BAND / 4)

			expect(view.vm.headerCollapse).toBe(0.25)
		})

		it('stops folding once the subject is down to one line', () => {
			const view = mountThread()

			scrollTo(view, BAND * 5)

			expect(view.vm.headerCollapse).toBe(1)
		})

		it('unfolds again on the way back up', () => {
			const view = mountThread()
			scrollTo(view, BAND)

			scrollTo(view, BAND / 2)

			expect(view.vm.headerCollapse).toBe(0.5)
		})

		it('carries the fold into the header, for the subject to follow', async () => {
			const view = mountThread()

			scrollTo(view, BAND / 2)
			await view.vm.$nextTick()

			expect(header(view).element.style.getPropertyValue('--subject-collapse')).toBe('0.5')
		})

		it('adds the ellipsis only once the subject is one line', async () => {
			const view = mountThread()

			scrollTo(view, BAND / 2)
			await view.vm.$nextTick()
			expect(header(view).classes()).not.toContain('mail-thread-header--stuck')

			scrollTo(view, BAND)
			await view.vm.$nextTick()
			expect(header(view).classes()).toContain('mail-thread-header--stuck')
		})

		it('measures the subject while every line of it is shown', async () => {
			const view = mountThread()

			view.vm.measureSubject()
			await view.vm.$nextTick()

			expect(header(view).element.style.getPropertyValue('--subject-height')).toBe(`${BAND * LINES}px`)
		})

		it('tells the marker how tall the subject is, since it is what sets the pace', async () => {
			const view = mountThread()

			view.vm.measureSubject()
			await view.vm.$nextTick()

			const marker = view.find('.thread-header-sentinel')
			expect(marker.element.style.getPropertyValue('--subject-height')).toBe(`${BAND * LINES}px`)
		})

		it('does not re-measure a subject that is already folding', () => {
			const view = mountThread()
			view.vm.measureSubject()
			scrollTo(view, BAND / 2)

			setSubjectHeight(view, BAND)
			view.vm.measureSubject()

			expect(view.vm.subjectHeight).toBe(`${BAND * LINES}px`)
		})

		it('watches a subject that only shows up once the thread has been fetched', async () => {
			// the thread is still on its way, so the view is a loading screen
			const view = shallowMount(Thread, {
				global: {
					mixins: [Nextcloud],
					mocks: {
						$route: {
							params: {
								threadId: 100,
							},
						},
					},
				},
			})
			expect(view.vm.$refs.threadSubject).toBeUndefined()
			expect(watched).toHaveLength(0)

			view.vm.loading = false
			await view.vm.$nextTick()

			expect(watched).toContain(view.vm.$refs.threadSubject)
		})

		it('follows the scroll from the start, before there is a subject to fold', () => {
			const listening = vi.spyOn(document, 'addEventListener')

			const view = shallowMount(Thread, {
				global: {
					mixins: [Nextcloud],
					mocks: {
						$route: {
							params: {
								threadId: 100,
							},
						},
					},
				},
			})

			expect(listening).toHaveBeenCalledWith('scroll', view.vm.onThreadScroll, { capture: true, passive: true })
			listening.mockRestore()
		})

		it('stops following the scroll once the thread is gone', () => {
			const view = mountThread()
			const removed = vi.spyOn(document, 'removeEventListener')

			view.unmount()

			expect(removed).toHaveBeenCalledWith('scroll', view.vm.onThreadScroll, true)
			removed.mockRestore()
		})
	})
})

describe('Thread with a message stored in several mailboxes', () => {
	const listA = 11
	const sent = 12
	const inbox = 10
	const allMail = 30
	const starred = 31
	const configuredTrash = 40
	const configuredJunk = 41

	let store

	/**
	 * Replace the store's envelopes with one thread.
	 *
	 * @param {object[]} envelopes the envelopes of the thread
	 */
	const seed = (envelopes) => {
		store.envelopes = Object.fromEntries(envelopes.map((envelope) => [envelope.databaseId, {
			accountId: 100,
			threadRootId: 'root',
			seen: true,
			flags: {},
			tags: [],
			to: [],
			cc: [],
			subject: 'F34',
			from: [{ label: 'Alice', email: 'alice@static.test' }],
			dateInt: 1,
			...envelope,
		}]))
	}

	const copy = (databaseId, mailboxId, overrides = {}) => ({
		databaseId,
		mailboxId,
		messageId: '<x@static.test>',
		...overrides,
	})

	const reply = (databaseId, mailboxId) => copy(databaseId, mailboxId, {
		messageId: `<reply-${databaseId}@static.test>`,
		dateInt: 3,
	})

	const mailbox = (databaseId, name, specialRole = '', specialUse = []) => ({
		databaseId,
		accountId: 100,
		name,
		specialRole,
		specialUse,
		envelopeLists: {},
		mailboxes: [],
		unread: 0,
	})

	const mountThread = (route) => shallowMount(Thread, {
		global: {
			mixins: [Nextcloud],
			mocks: {
				$route: route,
			},
		},
	})

	const shownIds = (view) => view.vm.thread.map((envelope) => envelope.databaseId)

	beforeEach(() => {
		setActivePinia(createPinia())

		store = useMainStore()
		store.fetchThread = vi.fn().mockResolvedValue([])
		store.mailboxes = {
			[inbox]: mailbox(inbox, 'INBOX', 'inbox', ['inbox']),
			[listA]: mailbox(listA, 'List A'),
			[sent]: mailbox(sent, 'Sent', 'sent', ['sent']),
			[allMail]: mailbox(allMail, 'All Mail', 'all', ['all']),
			[starred]: mailbox(starred, 'Starred', 'flagged', ['flagged']),
			[configuredTrash]: mailbox(configuredTrash, 'Bin'),
			[configuredJunk]: mailbox(configuredJunk, 'Spam'),
		}
		store.accountsUnmapped[100] = {
			id: 100,
			mailboxes: [inbox, listA, sent, allMail, starred, configuredTrash, configuredJunk],
			trashMailboxId: configuredTrash,
			junkMailboxId: configuredJunk,
		}
		store.accountsUnmapped[0] = {
			id: 0,
			mailboxes: [],
		}
	})

	it('hides the All Mail copy of a message that is in INBOX, with the same headers', () => {
		seed([copy(201, inbox, { dateInt: 1 }), copy(202, allMail, { dateInt: 1 }), reply(200, inbox)])

		const view = mountThread({ params: { threadId: 201 } })

		expect(shownIds(view)).toEqual([201, 200])
	})

	it('keeps an archived All Mail copy that has another sender', () => {
		seed([
			copy(201, inbox, { dateInt: 1 }),
			copy(202, allMail, { dateInt: 1 }),
			copy(203, allMail, { dateInt: 1, from: [{ label: 'Carol', email: 'carol@static.test' }] }),
		])

		const view = mountThread({ params: { threadId: 201 } })

		expect(shownIds(view)).toEqual([201, 203])
	})

	it('keeps an All Mail copy that has another subject', () => {
		seed([copy(201, inbox, { dateInt: 1 }), copy(202, allMail, { dateInt: 1, subject: 'Other' })])

		const view = mountThread({ params: { threadId: 201 } })

		expect(shownIds(view)).toEqual([201, 202])
	})

	it('keeps an All Mail copy that has another date', () => {
		seed([copy(201, inbox, { dateInt: 1 }), copy(202, allMail, { dateInt: 2 })])

		const view = mountThread({ params: { threadId: 201 } })

		expect(shownIds(view)).toEqual([201, 202])
	})

	it('keeps a forged copy in INBOX and the genuine copy in All Mail', () => {
		seed([
			copy(201, inbox, { dateInt: 1, from: [{ email: 'bob@static.test' }] }),
			copy(202, allMail, { dateInt: 1 }),
		])

		const view = mountThread({ params: { threadId: 201 } })

		expect(shownIds(view)).toEqual([201, 202])
	})

	it('keeps copies without a Message-ID', () => {
		seed([copy(201, inbox, { messageId: undefined }), copy(202, allMail, { messageId: undefined }), reply(200, inbox)])

		const view = mountThread({ params: { threadId: 201 } })

		expect(shownIds(view)).toEqual([201, 202, 200])
	})

	it('keeps two All Mail copies of the same key when no ordinary copy exists', () => {
		seed([copy(202, allMail), copy(203, allMail), reply(200, inbox)])

		const view = mountThread({ params: { threadId: 200 } })

		expect(shownIds(view)).toEqual([202, 203, 200])
	})

	it('keeps both copies when the trash folder has no special use', () => {
		seed([copy(201, configuredTrash), copy(202, allMail), reply(200, inbox)])

		const view = mountThread({ params: { threadId: 200 } })

		expect(shownIds(view)).toEqual([201, 202, 200])
	})

	it('keeps both copies when the junk folder has no special use', () => {
		seed([copy(201, configuredJunk), copy(202, allMail), reply(200, inbox)])

		const view = mountThread({ params: { threadId: 200 } })

		expect(shownIds(view)).toEqual([201, 202, 200])
	})

	it('shows a message archived and starred once, as its All Mail copy', () => {
		seed([copy(202, starred), copy(203, allMail), reply(200, inbox)])

		const view = mountThread({ params: { threadId: 200 } })

		expect(shownIds(view)).toEqual([203, 200])
	})

	it('shows every copy as on main when opened from All Mail', () => {
		seed([
			copy(201, inbox, { dateInt: 1 }),
			copy(202, starred, { dateInt: 1 }),
			copy(203, allMail, { dateInt: 1 }),
			copy(204, sent, { messageId: '<r@static.test>', dateInt: 2 }),
			copy(205, allMail, { messageId: '<r@static.test>', dateInt: 2 }),
		])

		const view = mountThread({ params: { threadId: 203 } })

		expect(shownIds(view)).toEqual([201, 202, 203, 204, 205])
	})

	it('shows every copy as on main when opened from Starred', () => {
		seed([
			copy(201, inbox, { dateInt: 1 }),
			copy(202, starred, { dateInt: 1 }),
			copy(203, allMail, { dateInt: 1 }),
			copy(204, sent, { messageId: '<r@static.test>', dateInt: 2 }),
			copy(205, allMail, { messageId: '<r@static.test>', dateInt: 2 }),
		])

		const view = mountThread({ params: { threadId: 202 } })

		expect(shownIds(view)).toEqual([201, 202, 203, 204, 205])
	})

	it('shows one copy of a message in INBOX, Starred and All Mail when opened from INBOX', () => {
		seed([copy(201, inbox), copy(202, starred), copy(203, allMail)])

		const view = mountThread({ params: { threadId: 201 } })

		expect(shownIds(view)).toEqual([201])
	})

	it('shows the All Mail copy once the INBOX copy it was hidden behind is deleted', async () => {
		seed([reply(200, inbox), copy(201, inbox, { dateInt: 1 }), copy(202, allMail, { dateInt: 1 })])
		const view = mountThread({ params: { threadId: 200 } })
		expect(shownIds(view)).toEqual([201, 200])

		view.findAllComponents(ThreadEnvelope).find((envelope) => envelope.props('envelope').databaseId === 201).vm.$emit('delete')
		store.removeEnvelopeMutation({ id: 201 })
		await nextTick()

		expect(shownIds(view)).toEqual([202, 200])
	})

	it('shows the All Mail copy after the INBOX copy is marked as spam and moved to junk', async () => {
		const junkRole = 42
		store.mailboxes[junkRole] = mailbox(junkRole, 'Junk', 'junk', ['junk'])
		store.accountsUnmapped[100].mailboxes.push(junkRole)
		seed([reply(200, inbox), copy(201, inbox, { dateInt: 1 }), copy(202, allMail, { dateInt: 1 })])
		const view = mountThread({ params: { threadId: 200 } })
		expect(shownIds(view)).toEqual([201, 200])

		view.findAllComponents(ThreadEnvelope).find((envelope) => envelope.props('envelope').databaseId === 201).vm.$emit('delete')
		store.removeEnvelopeMutation({ id: 201 })
		store.envelopes[203] = { ...copy(203, junkRole, { dateInt: 1 }), accountId: 100, threadRootId: 'root', seen: true, flags: {}, tags: [], to: [], cc: [], subject: 'F34', from: [{ email: 'alice@static.test' }] }
		await nextTick()

		expect(shownIds(view)).toEqual([202, 200])
	})

	it('emits no delete when a copy is archived, and leaves the other copies in place', async () => {
		seed([reply(200, inbox), copy(201, inbox, { dateInt: 1 }), copy(202, allMail, { dateInt: 1 })])
		const view = mountThread({ params: { threadId: 200 } })

		view.findAllComponents(ThreadEnvelope).find((envelope) => envelope.props('envelope').databaseId === 201).vm.$emit('archive')
		store.removeEnvelopeMutation({ id: 201 })
		await nextTick()

		expect(view.emitted('delete')).toBeUndefined()
		expect(shownIds(view)).toEqual([202, 200])
	})

	it('renders only the copies the collapse keeps', () => {
		seed([reply(200, inbox), copy(201, inbox, { dateInt: 1 }), copy(202, allMail, { dateInt: 1 })])
		const view = mountThread({ params: { threadId: 200 } })

		expect(view.findAllComponents(ThreadEnvelope).map((envelope) => envelope.props('envelope').databaseId)).toEqual([201, 200])
	})

	it('does not hide the visible All Mail copy when the copy in the configured trash is deleted', async () => {
		seed([reply(200, inbox), copy(201, configuredTrash, { dateInt: 1 }), copy(202, allMail, { dateInt: 1 })])
		const view = mountThread({ params: { threadId: 200 } })
		expect(shownIds(view)).toEqual([201, 202, 200])

		view.findAllComponents(ThreadEnvelope).find((envelope) => envelope.props('envelope').databaseId === 201).vm.$emit('delete')
		store.removeEnvelopeMutation({ id: 201 })
		await nextTick()

		expect(shownIds(view)).toEqual([202, 200])
	})

	it('keeps the other visible All Mail copy when one of two is deleted', async () => {
		seed([reply(200, inbox), copy(202, allMail, { dateInt: 1 }), copy(203, allMail, { dateInt: 1 })])
		const view = mountThread({ params: { threadId: 200 } })
		expect(shownIds(view)).toEqual([202, 203, 200])

		view.findAllComponents(ThreadEnvelope).find((envelope) => envelope.props('envelope').databaseId === 202).vm.$emit('delete')
		store.removeEnvelopeMutation({ id: 202 })
		await nextTick()

		expect(shownIds(view)).toEqual([203, 200])
	})

	it('keeps the message visible after a label copy is deleted and the INBOX copy is archived', async () => {
		seed([
			reply(200, inbox),
			copy(201, inbox, { dateInt: 1 }),
			copy(202, allMail, { dateInt: 1 }),
			copy(204, listA, { dateInt: 1 }),
		])
		const view = mountThread({ params: { threadId: 200 } })
		expect(shownIds(view)).toEqual([201, 204, 200])

		view.findAllComponents(ThreadEnvelope).find((envelope) => envelope.props('envelope').databaseId === 204).vm.$emit('delete')
		store.removeEnvelopeMutation({ id: 204 })
		await nextTick()
		expect(shownIds(view)).toEqual([201, 200])

		store.removeEnvelopeMutation({ id: 201 })
		await nextTick()

		expect(shownIds(view)).toEqual([202, 200])
	})

	it('excludes a second trash folder that has the trash special role from hiding', () => {
		const secondTrash = 46
		store.mailboxes[45] = mailbox(45, 'Old trash', 'trash', ['trash'])
		store.mailboxes[secondTrash] = mailbox(secondTrash, 'Trash 2', 'trash', ['trash'])
		store.accountsUnmapped[100].mailboxes = [45, secondTrash, ...store.accountsUnmapped[100].mailboxes]
		seed([reply(200, inbox), copy(201, secondTrash, { dateInt: 1 }), copy(202, allMail, { dateInt: 1 })])

		const view = mountThread({ params: { threadId: 200 } })

		expect(shownIds(view)).toEqual([201, 202, 200])
	})

	it('excludes a second junk folder that has the junk special role from hiding', () => {
		const firstJunk = 47
		const secondJunk = 48
		store.mailboxes[firstJunk] = mailbox(firstJunk, 'Junk', 'junk', ['junk'])
		store.mailboxes[secondJunk] = mailbox(secondJunk, 'Spam', 'junk', ['junk'])
		store.accountsUnmapped[100].mailboxes = [firstJunk, secondJunk, ...store.accountsUnmapped[100].mailboxes]
		store.accountsUnmapped[100].junkMailboxId = firstJunk
		seed([reply(200, inbox), copy(201, secondJunk, { dateInt: 1 }), copy(202, allMail, { dateInt: 1 })])

		const view = mountThread({ params: { threadId: 200 } })

		expect(shownIds(view)).toEqual([201, 202, 200])
	})

	it('collapses a copy opened from an ordinary folder other than INBOX', () => {
		seed([copy(201, inbox, { dateInt: 1 }), copy(202, allMail, { dateInt: 1 }), copy(205, listA, { dateInt: 1 })])

		const view = mountThread({ params: { threadId: 205 } })

		expect(shownIds(view)).toEqual([201, 205])
	})
})
