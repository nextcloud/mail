/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/**
 * @param {object} envelope the envelope
 * @return {string|null} the Message-ID, sender, subject and date of the envelope, or null without a Message-ID
 */
export function copyKey(envelope) {
	if (!envelope.messageId) {
		return null
	}
	return JSON.stringify([
		envelope.messageId,
		(envelope.from?.[0]?.email ?? '').toLowerCase(),
		envelope.subject ?? '',
		envelope.dateInt,
	])
}

/**
 * Find duplicate copies of a message in lower-ranked mailboxes (such as copies
 * in other folders, \All, or \Flagged) that a copy in a better-ranked mailbox
 * of the thread already shows. Copies of equal rank never hide each other.
 *
 * @param {object[]} envelopes the thread envelopes
 * @param {(envelope: object) => number|null} rankOf rank of the envelope's mailbox, lower is better, null is never hidden
 * @return {object[]} the envelopes to hide
 */
export function hiddenCopies(envelopes, rankOf) {
	const ranked = envelopes
		.map((envelope) => ({ envelope, key: copyKey(envelope), rank: rankOf(envelope) }))
		.filter(({ key, rank }) => key !== null && rank !== null)

	const bestRank = new Map()
	for (const { key, rank } of ranked) {
		if (!bestRank.has(key) || rank < bestRank.get(key)) {
			bestRank.set(key, rank)
		}
	}

	return ranked
		.filter(({ key, rank }) => bestRank.get(key) < rank)
		.map(({ envelope }) => envelope)
}
