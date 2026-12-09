/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

export interface GovernanceLabel {
	assignable: boolean
	color: string | null
	description: string | null
	id: string
	name: string
	priority: number
}
