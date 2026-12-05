/**
 * SPDX-FileCopyrightText: 2017 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import {
	buildForwardSubject,
	buildRecipients,
	buildReplyBody,
	buildReplySubject,
	prepareOriginalBody,
} from '../../ReplyBuilder.js'
import { html, plain } from '../../util/text.js'

describe('ReplyBuilder', () => {
	it('creates a reply body without any sender', () => {
		const body = plain('Newsletter\nhello\ncheers')

		const replyBodyTop = buildReplyBody(body)
		const replyBodyBottom = buildReplyBody(body, undefined, undefined, false)

		expect(replyBodyTop).toEqual(html('<p></p><p></p><div class="quote"><br>&gt; Newsletter<br>&gt; hello<br>&gt; cheers</div>'))
		expect(replyBodyBottom).toEqual(html('<div class="quote"><br>&gt; Newsletter<br>&gt; hello<br>&gt; cheers</div><p></p><p></p>'))
	})

	it('escapes the sender in plain-text and HTML replies', () => {
		const from = {
			label: 'Attacker <img src=x>',
			email: 'evil@example.com',
		}

		for (const body of [plain('hello'), html('<p>hello</p>')]) {
			const reply = buildReplyBody(body, from, 1541426237)

			expect(reply.value).toContain('&lt;img src=x&gt;')
			expect(reply.value).not.toContain('<img')
		}
	})

	it('does not escape the already escaped body of a plain-text message again', () => {
		// This is how the backend returns "a < b & c"
		const body = plain('a &lt; b &amp; c')

		const reply = buildReplyBody(prepareOriginalBody(body, true), undefined)

		expect(reply.value).toContain('a &lt; b &amp; c')
		expect(reply.value).not.toContain('&amp;lt;')
	})

	it('escapes the text converted from an HTML message in the plain text editor', () => {
		const body = html('<p>&lt;img src=x onerror=alert(1)&gt; &amp; more</p>')

		const reply = buildReplyBody(prepareOriginalBody(body, true), undefined)

		expect(reply.value).toContain('&gt; &lt;img src=x onerror=alert(1)&gt; &amp; more')
		expect(reply.value).not.toContain('<img')
	})

	it('quotes an HTML message as it is in the HTML editor', () => {
		const body = html('<p>hello <b>world</b></p>')

		const reply = buildReplyBody(prepareOriginalBody(body, false), undefined)

		expect(reply.value).toContain('<blockquote><p>hello <b>world</b></p></blockquote>')
	})

	it('creates a reply body', () => {
		const body = plain('Newsletter\nhello')

		const replyBodyTop = buildReplyBody(
			body,
			{
				label: 'Test User',
				email: 'test@user.ru',
			},
			1541426237,
		)
		const replyBodyBottom = buildReplyBody(
			body,
			{
				label: 'Test User',
				email: 'test@user.ru',
			},
			1541426237,
			false,
		)

		expect(replyBodyTop.value.startsWith(html('<p></p><p></p><div class="quote">"Test User" test@user.ru – November 5, 2018 ').value)).toEqual(true)
		expect(replyBodyBottom.value.endsWith(html('<p></p><p></p>').value)).toEqual(true)
	})

	let envelope

	beforeEach(function() {
		envelope = {}
	})

	const createAddress = (addr) => {
		return {
			label: addr,
			email: addr,
		}
	}

	const assertSameAddressList = (l1, l2) => {
		const rawL1 = l1.map((a) => a.email)
		const rawL2 = l2.map((a) => a.email)
		rawL1.sort()
		rawL2.sort()
		expect(rawL1).toEqual(rawL2)
	}

	// b -> a to a -as b
	it('handles a one-on-one reply', () => {
		const a = createAddress('a@domain.tld')
		const b = createAddress('b@domain.tld')
		envelope.from = [b]
		envelope.to = [a]
		envelope.cc = []

		const reply = buildRecipients(envelope, a)

		assertSameAddressList(reply.from, [a])
		assertSameAddressList(reply.to, [b])
		assertSameAddressList(reply.cc, [])
	})

	it('uses From when Reply-To is empty', () => {
		const a = createAddress('a@domain.tld')
		const b = createAddress('b@domain.tld')
		envelope.from = [b]
		envelope.to = [a]
		envelope.cc = []

		const reply = buildRecipients(envelope, a, [])

		assertSameAddressList(reply.from, [a])
		assertSameAddressList(reply.to, [b])
		assertSameAddressList(reply.cc, [])
	})

	it('handles simple group reply', () => {
		const a = createAddress('a@domain.tld')
		const b = createAddress('b@domain.tld')
		const c = createAddress('c@domain.tld')
		envelope.from = [a]
		envelope.to = [b, c]
		envelope.cc = []

		const reply = buildRecipients(envelope, b)

		assertSameAddressList(reply.from, [b])
		assertSameAddressList(reply.to, [a, c])
		assertSameAddressList(reply.cc, [])
	})

	it('handles group reply with CC', () => {
		const a = createAddress('a@domain.tld')
		const b = createAddress('b@domain.tld')
		const c = createAddress('c@domain.tld')
		const d = createAddress('d@domain.tld')
		envelope.from = [a]
		envelope.to = [b, c]
		envelope.cc = [d]

		const reply = buildRecipients(envelope, b)

		assertSameAddressList(reply.from, [b])
		assertSameAddressList(reply.to, [a, c])
		assertSameAddressList(reply.cc, [d])
	})

	it('handles group reply of CC address', () => {
		const a = createAddress('a@domain.tld')
		const b = createAddress('b@domain.tld')
		const c = createAddress('c@domain.tld')
		const d = createAddress('d@domain.tld')
		envelope.from = [a]
		envelope.to = [b, c]
		envelope.cc = [d]

		const reply = buildRecipients(envelope, d)

		assertSameAddressList(reply.from, [d])
		assertSameAddressList(reply.to, [a, b, c])
		assertSameAddressList(reply.cc, [])
	})

	it('handles group reply of CC address with many CCs', () => {
		const a = createAddress('a@domain.tld')
		const b = createAddress('b@domain.tld')
		const c = createAddress('c@domain.tld')
		const d = createAddress('d@domain.tld')
		const e = createAddress('e@domain.tld')
		envelope.from = [a]
		envelope.to = [b, c]
		envelope.cc = [d, e]

		const reply = buildRecipients(envelope, e)

		assertSameAddressList(reply.from, [e])
		assertSameAddressList(reply.to, [a, b, c])
		assertSameAddressList(reply.cc, [d])
	})

	it('handles reply of message where the recipient is in the CC', () => {
		const ali = createAddress('ali@domain.tld')
		const bob = createAddress('bob@domain.tld')
		const me = createAddress('c@domain.tld')
		const dani = createAddress('d@domain.tld')

		envelope.from = [ali]
		envelope.to = [bob]
		envelope.cc = [me, dani]

		const reply = buildRecipients(envelope, me)

		assertSameAddressList(reply.from, [me])
		assertSameAddressList(reply.to, [ali, bob])
		assertSameAddressList(reply.cc, [dani])
	})

	it("handles jan's reply to nina's message to a mailing list", () => {
		const nina = createAddress('nina@nc.com')
		const list = createAddress('list@nc.com')
		const jan = createAddress('jan@nc.com')

		envelope.from = [nina]
		envelope.to = [list]
		envelope.cc = []

		const reply = buildRecipients(envelope, jan)

		assertSameAddressList(reply.from, [jan])
		assertSameAddressList(reply.to, [nina, list])
		assertSameAddressList(reply.cc, [])
	})

	it('removes original sender for recipients list when same as replier (self-sent email)', () => {
		const a = createAddress('a@domain.tld')
		const b = createAddress('b@domain.tld')
		envelope.from = [a]
		envelope.to = [a, b]
		envelope.cc = []

		const reply = buildRecipients(envelope, a)

		assertSameAddressList(reply.from, [a])
		assertSameAddressList(reply.to, [b])
		assertSameAddressList(reply.cc, [])
	})

	it('removes original sender for recipients list when same as replier (self-sent email) with many CC', () => {
		const a = createAddress('a@domain.tld')
		const b = createAddress('b@domain.tld')
		const c = createAddress('c@domain.tld')
		const d = createAddress('d@domain.tld')
		const e = createAddress('e@domain.tld')
		envelope.from = [a]
		envelope.to = [b, c]
		envelope.cc = [a, d, e]

		const reply = buildRecipients(envelope, a)

		assertSameAddressList(reply.from, [a])
		assertSameAddressList(reply.to, [b, c])
		assertSameAddressList(reply.cc, [d, e])
	})

	it('pure self-sent email', () => {
		const a = createAddress('a@domain.tld')
		envelope.from = [a]
		envelope.to = [a]
		envelope.cc = []

		const reply = buildRecipients(envelope, a)

		assertSameAddressList(reply.from, [a])
		assertSameAddressList(reply.to, [a])
		assertSameAddressList(reply.cc, [])
	})

	it('adds re: to a reply subject', () => {
		const orig = 'Hello'

		const replySubject = buildReplySubject(orig)

		expect(replySubject).toEqual('Re: Hello')
	})

	it("does not stack subject re:'s", () => {
		const orig = 'Re: Hello'

		const replySubject = buildReplySubject(orig)

		expect(replySubject).toEqual('Re: Hello')
	})

	it.each([
		'AW: Hallo',
		'رد: مرحبا',
		'回复：你好',
	])('does not add another reply prefix to %s', (orig) => {
		const replySubject = buildReplySubject(orig)

		expect(replySubject).toEqual(orig)
	})

	it('adds a reply prefix to an Arabic forward', () => {
		const replySubject = buildReplySubject('إعادة توجيه: مرحبا')

		expect(replySubject).toEqual('Re: إعادة توجيه: مرحبا')
	})

	it('adds fwd: to a forward subject', () => {
		const forwardSubject = buildForwardSubject('Hello')

		expect(forwardSubject).toEqual('Fwd: Hello')
	})

	it.each([
		'WG: Hallo',
		'ΠΡΘ: Γεια',
		'转发：你好',
	])('does not add another forward prefix to %s', (orig) => {
		const forwardSubject = buildForwardSubject(orig)

		expect(forwardSubject).toEqual(orig)
	})

	it('adds a forward prefix to an Arabic reply', () => {
		const forwardSubject = buildForwardSubject('رد: مرحبا')

		expect(forwardSubject).toEqual('Fwd: رد: مرحبا')
	})
})
