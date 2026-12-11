/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

export interface AssignedGovernanceLabel {
	color: string | null
	description: string | null
	id: string
	name: string
}

export interface GovernanceLabel extends AssignedGovernanceLabel {
	priority: number
	reasonRequired: boolean
}
