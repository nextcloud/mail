/*!
 * SPDX-FileCopyrightText: 2025 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { randomId } from '../util/randomId.js'

export enum MailFilterOperator {
	All = 'allof',
	Always = 'true',
	Any = 'anyof',
}

export enum MailFilterConditionField {
	From = 'from',
	Subject = 'subject',
	To = 'to',
}

export enum MailFilterConditionOperator {
	Contains = 'contains',
	Is = 'is',
	Matches = 'matches',
	NotContains = 'not_contains',
	NotIs = 'not_is',
	NotMatches = 'not_matches',
}

export enum MailFilterActions {
	AddSystemFlag = 'addsystemflag',
	FileInto = 'fileinto',
	Redirect = 'redirect',
	Stop = 'stop',
}

export enum MailFilterSystemFlag {
	Answered = '\\Answered',
	Deleted = '\\Deleted',
	Draft = '\\Draft',
	Flagged = '\\Flagged',
	Seen = '\\Seen',
}

export class MailFilterCondition {
	public id: number
	public field: MailFilterConditionField
	public operator: MailFilterConditionOperator
	public values: string[]

	constructor() {
		this.id = randomId()
	}

	hasValues(): boolean {
		return this.values.length > 0
	}
}

interface MailFilterAction {
	id: number
	type: string
}

export class MailFilterActionAddflag implements MailFilterAction {
	public id: number
	public type: string
	public flag: string

	constructor() {
		this.id = randomId()
		this.type = 'addflag'
	}
}

export class MailFilterActionMailbox implements MailFilterAction {
	public id: number
	public type: string
	public mailbox: string

	constructor() {
		this.id = randomId()
		this.type = MailFilterActions.FileInto
	}
}

export class MailFilterActionStop implements MailFilterAction {
	public id: number
	public type: string
	constructor() {
		this.id = randomId()
		this.type = 'stop'
	}
}

export class MailFilterActionRedirect implements MailFilterAction {
	public id: number
	public type: string
	public recipient: string

	constructor() {
		this.id = randomId()
		this.type = 'redirect'
	}
}

export class MailFilter {
	public id: number
	public name: string
	public enable: boolean = false
	public operator: MailFilterOperator
	public tests: MailFilterCondition[]
	public actions: MailFilterAction[]
	public priority: number = 0

	constructor() {
		this.id = randomId()
	}
}
