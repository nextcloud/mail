/*!
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { mount } from '@vue/test-utils'
import { nextTick } from 'vue'
import infiniteScroll from '../../../directives/infinite-scroll.js'

const SCROLL_HEIGHT = 1000
const CLIENT_HEIGHT = 500
const DISTANCE = 300

describe('infinite-scroll directive', () => {
	let wrapper
	let onScroll

	beforeEach(() => {
		onScroll = vi.fn()
	})

	afterEach(() => {
		wrapper?.unmount()
	})

	async function mountList(attributes, remaining = SCROLL_HEIGHT) {
		wrapper = mount({
			directives: { infiniteScroll },
			methods: { onScroll },
			template: `<div v-infinite-scroll="onScroll" style="overflow-y: auto" ${attributes} />`,
		}, { attachTo: document.body })
		const element = wrapper.element
		Object.defineProperty(element, 'scrollHeight', { value: SCROLL_HEIGHT })
		Object.defineProperty(element, 'clientHeight', { value: CLIENT_HEIGHT })
		element.scrollTop = SCROLL_HEIGHT - CLIENT_HEIGHT - remaining
		await nextTick()
		return element
	}

	function scrollTo(element, remaining) {
		element.scrollTop = SCROLL_HEIGHT - CLIENT_HEIGHT - remaining
		element.dispatchEvent(new Event('scroll'))
	}

	it('triggers within the distance given as a camelCase attribute', async () => {
		const element = await mountList(`:infiniteScrollDistance="${DISTANCE}" infiniteScrollImmediateCheck="false"`)

		scrollTo(element, DISTANCE - 50)

		expect(onScroll).toHaveBeenCalledTimes(1)
	})

	it('does not trigger outside of the distance', async () => {
		const element = await mountList(`:infiniteScrollDistance="${DISTANCE}" infiniteScrollImmediateCheck="false"`)

		scrollTo(element, DISTANCE + 50)

		expect(onScroll).not.toHaveBeenCalled()
	})

	it('does not check immediately when the immediate check is disabled', async () => {
		await mountList('infiniteScrollImmediateCheck="false"', 0)

		expect(onScroll).not.toHaveBeenCalled()
	})

	it('checks immediately by default', async () => {
		await mountList(`:infiniteScrollDistance="${DISTANCE}"`, DISTANCE - 50)

		expect(onScroll).toHaveBeenCalled()
	})
})
