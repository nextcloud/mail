/*!
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { copyKey, hiddenCopies } from '../../../util/thread.js'

describe('copyKey', () => {
	const envelope = {
		messageId: '<a@example.test>',
		from: [{ label: 'Alice', email: 'Alice@Example.test' }],
		subject: 'Hello',
		dateInt: 1000,
	}

	it('keys a copy by Message-ID, sender address, subject and date', () => {
		expect(copyKey(envelope)).toBe(copyKey({ ...envelope, from: [{ label: 'Alice', email: 'alice@example.test' }] }))
		expect(copyKey(envelope)).not.toBe(copyKey({ ...envelope, subject: 'Other' }))
		expect(copyKey(envelope)).not.toBe(copyKey({ ...envelope, dateInt: 1001 }))
		expect(copyKey(envelope)).not.toBe(copyKey({ ...envelope, from: [{ email: 'bob@example.test' }] }))
		expect(copyKey(envelope)).not.toBe(copyKey({ ...envelope, messageId: '<b@example.test>' }))
	})

	it('has no key without a Message-ID', () => {
		expect(copyKey({ ...envelope, messageId: undefined })).toBeNull()
		expect(copyKey({ ...envelope, messageId: '' })).toBeNull()
	})
})

describe('hiddenCopies', () => {
	const rankOf = { 10: 0, 11: 0, 30: 1, 31: 2, 40: null }
	const classOf = (envelope) => rankOf[envelope.mailboxId]
	const copy = (databaseId, mailboxId, overrides = {}) => ({
		databaseId,
		mailboxId,
		messageId: '<x@example.test>',
		from: [{ email: 'alice@example.test' }],
		subject: 'F34',
		dateInt: 1,
		...overrides,
	})

	it('hides an All Mail copy when an ordinary copy has the same key', () => {
		const envelopes = [copy(1, 10), copy(2, 30)]

		expect(hiddenCopies(envelopes, classOf)).toEqual([envelopes[1]])
	})

	it('hides a Starred copy when an All Mail copy has the same key', () => {
		const envelopes = [copy(1, 30), copy(2, 31)]

		expect(hiddenCopies(envelopes, classOf)).toEqual([envelopes[1]])
	})

	it('never hides ordinary copies, even with the same key', () => {
		const envelopes = [copy(1, 10), copy(2, 11)]

		expect(hiddenCopies(envelopes, classOf)).toEqual([])
	})

	it('does not hide copies of equal rank', () => {
		const envelopes = [copy(1, 30), copy(2, 30)]

		expect(hiddenCopies(envelopes, classOf)).toEqual([])
	})

	it('never hides a copy in an excluded mailbox and never hides another copy with it', () => {
		const envelopes = [copy(1, 40), copy(2, 30)]

		expect(hiddenCopies(envelopes, classOf)).toEqual([])
	})

	it('does not hide copies with different Message-IDs', () => {
		const envelopes = [copy(1, 10, { messageId: '<a@example.test>' }), copy(2, 30, { messageId: '<b@example.test>' })]

		expect(hiddenCopies(envelopes, classOf)).toEqual([])
	})

	it('keeps envelopes without a Message-ID', () => {
		const envelopes = [copy(1, 10, { messageId: undefined }), copy(2, 30, { messageId: undefined })]

		expect(hiddenCopies(envelopes, classOf)).toEqual([])
	})

	it('returns an empty list for no envelopes', () => {
		expect(hiddenCopies([], classOf)).toEqual([])
	})
})
