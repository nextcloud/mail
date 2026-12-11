/*!
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { loadState } from '@nextcloud/initial-state'

/**
 * @param {number} major the Nextcloud major version
 * @return {boolean}
 */
export function isAtLeastVersion(major) {
	return parseInt(loadState('core', 'config').version.split('.')[0], 10) >= major
}
