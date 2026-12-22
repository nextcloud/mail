/*!
 * SPDX-FileCopyrightText: 2021 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

export default class CouldNotConnectError extends Error {
	constructor(message, { reason } = {}) {
		super(message)
		this.name = CouldNotConnectError.getName()
		this.reason = reason
	}

	static getName() {
		return 'CouldNotConnectError'
	}
}
