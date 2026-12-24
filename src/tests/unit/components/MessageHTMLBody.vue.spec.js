/*!
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { enableAutoUnmount, flushPromises, shallowMount } from '@vue/test-utils'
import BlockedContentWarning from '../../../components/BlockedContentWarning.vue'
import MessageHTMLBody from '../../../components/MessageHTMLBody.vue'
import Nextcloud from '../../../mixins/Nextcloud.js'
import { fetchSenderTrust, trustSender } from '../../../service/TrustedSenderService.js'

vi.mock('@iframe-resizer/parent', () => ({ default: vi.fn() }))
vi.mock('@nextcloud/initial-state', () => ({ loadState: vi.fn().mockReturnValue(false) }))
vi.mock('../../../util/languageDetection.ts', () => ({ detectForeignLanguage: vi.fn().mockResolvedValue(null) }))
vi.mock('../../../service/TrustedSenderService.js', () => ({ fetchSenderTrust: vi.fn(), trustSender: vi.fn() }))

describe('MessageHTMLBody', () => {
	enableAutoUnmount(afterEach)

	beforeEach(() => {
		fetchSenderTrust.mockReset().mockResolvedValue(false)
	})

	// Attached, because only an iframe that is part of a document has a
	// `contentDocument` to listen on.
	const mountBody = (props = {}) => shallowMount(MessageHTMLBody, {
		attachTo: document.body,
		global: {
			mixins: [Nextcloud],
		},
		props: {
			url: 'https://cloud.example.com/apps/mail/api/messages/1/html',
			message: {
				databaseId: 1,
				from: [{ email: 'alice@example.com' }],
			},
			...props,
		},
	})

	const keydown = (key, modifiers = { ctrlKey: true }) => new KeyboardEvent('keydown', {
		key,
		code: `Key${key.toUpperCase()}`,
		cancelable: true,
		...modifiers,
	})

	// The frame starts out empty here, because jsdom does not fetch its source
	const loadFrameWithBlockedImage = (view) => {
		const doc = view.vm.getIframeDoc()
		doc.write('<img data-original-src="https://example.com/tracker.gif">')
		doc.close()
		view.vm.onMessageFrameLoad()
	}

	describe('blocked content', () => {
		beforeEach(() => {
			trustSender.mockClear()
		})

		const imageRevealed = (doc) => {
			const image = doc.querySelector('img')
			return image.getAttribute('src') === image.getAttribute('data-original-src')
		}
		const isWarningShown = (view) => view.findComponent(BlockedContentWarning).exists()

		it('warns about images the message would have loaded', async () => {
			const view = mountBody()

			loadFrameWithBlockedImage(view)
			await flushPromises()

			expect(view.findComponent(BlockedContentWarning).exists()).toBe(true)
		})

		it('keeps the warning out of the message body, where it would sit on the message\'s own background', async () => {
			const view = mountBody()

			loadFrameWithBlockedImage(view)
			await flushPromises()

			const body = view.find('.html-message-body__content')
			expect(body.findComponent(BlockedContentWarning).exists()).toBe(false)
		})

		it('reveals the images for this message only', async () => {
			const view = mountBody()
			loadFrameWithBlockedImage(view)
			await flushPromises()

			view.findComponent(BlockedContentWarning).vm.$emit('show')
			await view.vm.$nextTick()

			expect(view.vm.getIframeDoc().querySelector('img').getAttribute('src'))
				.toBe('https://example.com/tracker.gif')
			expect(trustSender).not.toHaveBeenCalled()
			expect(view.findComponent(BlockedContentWarning).exists()).toBe(false)
		})

		it('keeps the aspect ratio of a revealed image with a style of its own', async () => {
			const view = mountBody()
			const doc = view.vm.getIframeDoc()
			doc.write('<img width="768" height="576" data-original-src="https://example.com/a.png" data-original-style="display:block" style="display: none !important;">')
			doc.close()
			vi.spyOn(doc.defaultView, 'getComputedStyle').mockReturnValue({ height: '576px' })
			view.vm.onMessageFrameLoad()
			await flushPromises()

			view.findComponent(BlockedContentWarning).vm.$emit('show')

			const image = doc.querySelector('img')
			expect(image.style.display).toBe('block')
			expect(image.style.aspectRatio).toBe('768 / 576')
			expect(image.style.height).toBe('auto')
		})

		it('keeps a revealed element with a style of its own within the frame width', async () => {
			const view = mountBody()
			const doc = view.vm.getIframeDoc()
			doc.write('<div data-original-style="background: url(https://example.com/a.png)" style="max-width: 100%;"></div>')
			doc.close()
			view.vm.onMessageFrameLoad()
			await flushPromises()

			view.findComponent(BlockedContentWarning).vm.$emit('show')

			const element = doc.querySelector('div')
			expect(element.style.background).toContain('https://example.com/a.png')
			expect(element.style.maxWidth).toBe('100%')
		})

		it('keeps the max-width a revealed element sets for itself', async () => {
			const view = mountBody()
			const doc = view.vm.getIframeDoc()
			doc.write('<div data-original-style="background: url(https://example.com/a.png); max-width: 600px" style="max-width: 100%;"></div>')
			doc.close()
			view.vm.onMessageFrameLoad()
			await flushPromises()

			view.findComponent(BlockedContentWarning).vm.$emit('show')

			expect(doc.querySelector('div').style.maxWidth).toBe('600px')
		})

		it('remembers a sender the reader trusts', async () => {
			const view = mountBody()
			loadFrameWithBlockedImage(view)
			await flushPromises()

			view.findComponent(BlockedContentWarning).vm.$emit('trustSender')
			await view.vm.$nextTick()

			expect(trustSender).toHaveBeenCalledWith('alice@example.com', 'individual', true)
			expect(view.findComponent(BlockedContentWarning).exists()).toBe(false)
		})

		it('remembers a domain the reader trusts', async () => {
			const view = mountBody()
			loadFrameWithBlockedImage(view)
			await flushPromises()

			view.findComponent(BlockedContentWarning).vm.$emit('trustDomain')
			await view.vm.$nextTick()

			expect(trustSender).toHaveBeenCalledWith('example.com', 'domain', true)
			expect(view.findComponent(BlockedContentWarning).exists()).toBe(false)
		})

		it('shows images from every sender when the reader chose so', async () => {
			const view = mountBody({ alwaysShowExternalImages: true })

			loadFrameWithBlockedImage(view)
			await flushPromises()

			expect(view.vm.getIframeDoc().querySelector('img').getAttribute('src'))
				.toBe('https://example.com/tracker.gif')
			expect(fetchSenderTrust).not.toHaveBeenCalled()
			expect(trustSender).not.toHaveBeenCalled()
			expect(view.findComponent(BlockedContentWarning).exists()).toBe(false)
		})

		it('does not ask for a message without blocked content', async () => {
			const view = mountBody()

			view.vm.onMessageFrameLoad()
			await flushPromises()

			expect(fetchSenderTrust).not.toHaveBeenCalled()
			expect(isWarningShown(view)).toBe(false)
		})

		it('shows the images of a trusted sender', async () => {
			fetchSenderTrust.mockResolvedValue(true)
			const view = mountBody()

			loadFrameWithBlockedImage(view)
			await flushPromises()

			expect(fetchSenderTrust).toHaveBeenCalledWith(1)
			expect(imageRevealed(view.vm.getIframeDoc())).toBe(true)
			expect(isWarningShown(view)).toBe(false)
		})

		it('asks again each time the message is opened', async () => {
			fetchSenderTrust.mockResolvedValueOnce(true)
			const opened = mountBody()
			loadFrameWithBlockedImage(opened)
			await flushPromises()

			// A body cached by an older version still has the flag
			const reopened = mountBody({
				message: {
					databaseId: 1,
					from: [{ email: 'alice@example.com' }],
					isSenderTrusted: true,
				},
			})
			loadFrameWithBlockedImage(reopened)
			await flushPromises()

			expect(imageRevealed(opened.vm.getIframeDoc())).toBe(true)
			expect(imageRevealed(reopened.vm.getIframeDoc())).toBe(false)
			expect(isWarningShown(reopened)).toBe(true)
		})

		it('shows the message while the sender is being checked', async () => {
			const { promise, resolve: answer } = Promise.withResolvers()
			fetchSenderTrust.mockReturnValue(promise)
			const view = mountBody()

			loadFrameWithBlockedImage(view)
			await flushPromises()

			expect(view.emitted('load')).toHaveLength(1)
			expect(view.emitted('settled')).toBeUndefined()
			expect(imageRevealed(view.vm.getIframeDoc())).toBe(false)
			expect(isWarningShown(view)).toBe(false)

			answer(true)
			await flushPromises()

			expect(view.emitted('load')).toHaveLength(1)
			expect(view.emitted('settled')).toHaveLength(1)
			expect(imageRevealed(view.vm.getIframeDoc())).toBe(true)
		})

		it('settles a message without blocked content as soon as it is loaded', () => {
			const view = mountBody()

			view.vm.onMessageFrameLoad()

			expect(view.emitted('load')).toHaveLength(1)
			expect(view.emitted('settled')).toHaveLength(1)
		})

		it.each([
			['not trusted', () => Promise.resolve(false)],
			['not checked', () => Promise.reject(new Error('Network Error'))],
		])('keeps the images blocked if the sender was %s', async (_, answer) => {
			fetchSenderTrust.mockImplementation(answer)
			const view = mountBody()

			loadFrameWithBlockedImage(view)
			await flushPromises()

			expect(view.emitted('settled')).toHaveLength(1)
			expect(imageRevealed(view.vm.getIframeDoc())).toBe(false)
			expect(isWarningShown(view)).toBe(true)
		})

		it('does not apply an answer to the message loaded next', async () => {
			const { promise, resolve: answer } = Promise.withResolvers()
			fetchSenderTrust.mockReturnValueOnce(promise)
			const view = mountBody()
			loadFrameWithBlockedImage(view)

			const next = document.implementation.createHTMLDocument()
			next.body.innerHTML = '<img data-original-src="https://example.com/tracker.gif">'
			vi.spyOn(view.vm.$refs.iframe, 'contentDocument', 'get').mockReturnValue(next)
			view.vm.onMessageFrameLoad()
			answer(true)
			await flushPromises()

			expect(imageRevealed(next)).toBe(false)
			expect(isWarningShown(view)).toBe(true)
			expect(view.emitted('settled')).toHaveLength(1)
		})

		it('drops the warning while the sender of the message loaded next is being checked', async () => {
			const view = mountBody()
			loadFrameWithBlockedImage(view)
			await flushPromises()
			fetchSenderTrust.mockReturnValue(new Promise(() => {}))

			loadFrameWithBlockedImage(view)
			await flushPromises()

			expect(isWarningShown(view)).toBe(false)
		})

		it('drops the warning when the frame loads something without blocked content', async () => {
			const view = mountBody()
			loadFrameWithBlockedImage(view)
			await flushPromises()

			view.vm.getIframeDoc().body.innerHTML = ''
			view.vm.onMessageFrameLoad()
			await flushPromises()

			expect(isWarningShown(view)).toBe(false)
		})

		it('does not load images of a message that was closed meanwhile', async () => {
			const { promise, resolve: answer } = Promise.withResolvers()
			fetchSenderTrust.mockReturnValue(promise)
			const view = mountBody()
			loadFrameWithBlockedImage(view)
			const doc = view.vm.getIframeDoc()

			view.unmount()
			answer(true)
			await flushPromises()

			expect(imageRevealed(doc)).toBe(false)
			expect(view.emitted('settled')).toBeUndefined()
		})
	})

	describe('color scheme', () => {
		it('renders the message in light mode, matching the white background behind it', () => {
			const view = mountBody()

			expect(getComputedStyle(view.vm.$refs.iframe).colorScheme).toBe('light')
		})
	})

	describe('iframe sandbox', () => {
		it('allows scripts so the injected resizer can size the frame', () => {
			const view = mountBody()

			const sandbox = view.vm.$refs.iframe.getAttribute('sandbox').split(' ')

			expect(sandbox).toContain('allow-scripts')
			expect(sandbox).toContain('allow-same-origin')
		})
	})

	describe('print shortcut', () => {
		it('takes the shortcut from inside the frame, where the app window cannot see it', () => {
			const view = mountBody()
			view.vm.onMessageFrameLoad()

			const event = keydown('p')
			view.vm.getIframeDoc().dispatchEvent(event)

			expect(view.emitted('printShortcut')).toHaveLength(1)
		})

		it('keeps the browser from printing the page itself', () => {
			const view = mountBody()
			view.vm.onMessageFrameLoad()

			const event = keydown('p')
			view.vm.getIframeDoc().dispatchEvent(event)

			expect(event.defaultPrevented).toBe(true)
		})

		it('leaves every other key in the message alone', () => {
			const view = mountBody()
			view.vm.onMessageFrameLoad()

			const event = keydown('a')
			view.vm.getIframeDoc().dispatchEvent(event)

			expect(view.emitted('printShortcut')).toBeUndefined()
			expect(event.defaultPrevented).toBe(false)
		})

		it('does not take the shortcut twice when the frame loads again', () => {
			const view = mountBody()
			view.vm.onMessageFrameLoad()
			view.vm.onMessageFrameLoad()

			view.vm.getIframeDoc().dispatchEvent(keydown('p'))

			expect(view.emitted('printShortcut')).toHaveLength(1)
		})

		it('stops listening once the message is gone', () => {
			const view = mountBody()
			view.vm.onMessageFrameLoad()
			const doc = view.vm.getIframeDoc()
			view.vm.$refs.iframe.iFrameResizer = { close: vi.fn() }

			view.unmount()
			doc.dispatchEvent(keydown('p'))

			expect(view.emitted('printShortcut')).toBeUndefined()
		})
	})
})
