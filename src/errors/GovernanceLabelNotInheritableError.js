/*!
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/**
 * The sensitivity label of the forwarded messages cannot be carried over to the forward.
 * The message is translated by the server.
 */
export default class GovernanceLabelNotInheritableError extends Error {
	constructor(message) {
		super(message)
		this.name = GovernanceLabelNotInheritableError.getName()
		this.message = message
	}

	static getName() {
		return 'GovernanceLabelNotInheritableError'
	}
}
