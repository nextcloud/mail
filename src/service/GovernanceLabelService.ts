/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { GovernanceLabel } from '../models/governanceLabel.ts'

import axios from '@nextcloud/axios'
import { loadState } from '@nextcloud/initial-state'
import { generateUrl } from '@nextcloud/router'

/**
 * Fetch the sensitivity labels the current user may assign to a new mail.
 */
export async function fetchGovernanceLabels(): Promise<GovernanceLabel[]> {
	const url = generateUrl('/apps/mail/api/governance/labels')

	const response = await axios.get(url)
	return response.data.data
}

let labelsPromise: Promise<GovernanceLabel[]> | null = null

/**
 * Fetch the assignable labels once and cache them for the session.
 * Resolves to an empty list when the governance app is not available.
 */
export function getGovernanceLabels(): Promise<GovernanceLabel[]> {
	if (!loadState('mail', 'governance-labels-available', false)) {
		return Promise.resolve([])
	}

	if (labelsPromise === null) {
		labelsPromise = fetchGovernanceLabels()
	}
	return labelsPromise
}
