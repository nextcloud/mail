/*!
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { GovernanceLabel } from '../models/governanceLabel.ts'

import { loadState } from '@nextcloud/initial-state'

let labelsByAccount: Record<number, GovernanceLabel[]> | undefined

/**
 * Sensitivity labels that may be assigned to a new mail sent from the account, empty when governance is not available.
 *
 * These are the labels of the account owner, also for a delegate: a delegate can label a mail exactly like
 * the owner, but not with labels only the delegate may use.
 *
 * @param accountId the account the mail is sent from
 */
export function getGovernanceLabels(accountId: number): GovernanceLabel[] {
	labelsByAccount ??= loadState('mail', 'governance-labels', {})
	return labelsByAccount[accountId] ?? []
}
