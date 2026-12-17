/*!
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/**
 * The sensitivity label of the message cannot be assigned, or the label of the forwarded messages
 * cannot be carried over to the forward.
 * The message is translated by the server.
 */
export default class GovernanceLabelError extends Error {
	constructor(message) {
		super(message)
		this.name = GovernanceLabelError.getName()
		this.message = message
	}

	static getName() {
		return 'GovernanceLabelError'
	}
}
