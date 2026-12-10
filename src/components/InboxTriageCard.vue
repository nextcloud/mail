<!--
  - SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<section
		v-if="visible"
		class="inbox-triage"
		aria-labelledby="inbox-triage-title">
		<div class="inbox-triage__header">
			<NcAssistantIcon class="inbox-triage__icon" :size="20" />
			<div class="inbox-triage__heading">
				<h2 id="inbox-triage-title" class="inbox-triage__title">
					{{ greeting }}
				</h2>
				<p class="inbox-triage__subtitle">
					<NcLoadingIcon v-if="pending" :size="16" />
					{{ subtitle }}
				</p>
			</div>
			<NcButton
				variant="tertiary"
				size="small"
				:aria-label="t('mail', 'Hide inbox overview for today')"
				:title="t('mail', 'Hide inbox overview for today')"
				@click="dismiss">
				<template #icon>
					<IconClose :size="20" />
				</template>
			</NcButton>
		</div>
		<ul class="inbox-triage__groups">
			<li v-for="group in groups" :key="group.category" class="inbox-triage__group">
				<NcButton
					variant="tertiary"
					alignment="start"
					wide
					:aria-expanded="isExpanded(group.category) ? 'true' : 'false'"
					:aria-controls="`inbox-triage-${group.category}`"
					@click="toggle(group.category)">
					<template #icon>
						<IconChevronDown v-if="isExpanded(group.category)" :size="20" />
						<IconChevronRight v-else :size="20" />
					</template>
					{{ group.label }}
					<span class="inbox-triage__count">{{ group.messages.length }}</span>
				</NcButton>
				<ul
					v-show="isExpanded(group.category)"
					:id="`inbox-triage-${group.category}`"
					class="inbox-triage__messages">
					<li
						v-for="message in group.messages"
						:key="message.databaseId"
						class="inbox-triage__row">
						<div class="inbox-triage__entry">
							<router-link class="inbox-triage__message" :to="messageRoute(message)">
								<span class="inbox-triage__sender">{{ senderName(message) }}</span>
								<span class="inbox-triage__subject">{{ message.subject || t('mail', 'No subject') }}</span>
							</router-link>
							<NcButton
								v-if="group.category === 'reply' && !reviewed.includes(message.databaseId)"
								class="inbox-triage__draft"
								variant="tertiary"
								size="small"
								:disabled="drafting.includes(message.databaseId)"
								@click="onDraft(message)">
								<template #icon>
									<NcLoadingIcon v-if="drafting.includes(message.databaseId)" :size="16" />
									<NcAssistantIcon v-else :size="16" />
								</template>
								{{ draftLabel(message) }}
							</NcButton>
						</div>
						<NcActions
							class="inbox-triage__move"
							variant="tertiary"
							:disabled="moving.includes(message.databaseId)"
							:aria-label="t('mail', 'Move {subject} to another group', { subject: message.subject }, undefined, { escape: false })">
							<template #icon>
								<IconSwapHorizontal :size="20" />
							</template>
							<NcActionCaption :name="t('mail', 'Move to')" />
							<NcActionButton
								v-for="target in categories.filter((c) => c.category !== group.category)"
								:key="target.category"
								closeAfterClick
								@click="move(message, target.category)">
								{{ target.label }}
							</NcActionButton>
						</NcActions>
					</li>
				</ul>
			</li>
		</ul>
	</section>
</template>

<script>
import { getCurrentUser } from '@nextcloud/auth'
import { showError } from '@nextcloud/dialogs'
import { loadState } from '@nextcloud/initial-state'
import { n, t } from '@nextcloud/l10n'
import { mapStores } from 'pinia'
import NcActionButton from '@nextcloud/vue/components/NcActionButton'
import NcActionCaption from '@nextcloud/vue/components/NcActionCaption'
import NcActions from '@nextcloud/vue/components/NcActions'
import NcAssistantIcon from '@nextcloud/vue/components/NcAssistantIcon'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import IconChevronDown from 'vue-material-design-icons/ChevronDown.vue'
import IconChevronRight from 'vue-material-design-icons/ChevronRight.vue'
import IconClose from 'vue-material-design-icons/Close.vue'
import IconSwapHorizontal from 'vue-material-design-icons/SwapHorizontal.vue'
import logger from '../logger.js'
import { draftInboxTriageReply, fetchInboxTriage, moveInboxTriageMessage } from '../service/InboxTriageService.js'
import useMainStore from '../store/mainStore.js'

const POLL_INTERVAL = 10 * 1000
const MAX_POLLS = 30
const DISMISSED_KEY = 'mail-inbox-triage-dismissed'

/**
 * @return {string} Today's date in local time
 */
function today() {
	const now = new Date()
	return `${now.getFullYear()}-${now.getMonth() + 1}-${now.getDate()}`
}

export default {
	name: 'InboxTriageCard',
	components: {
		NcActionButton,
		NcActionCaption,
		NcActions,
		NcAssistantIcon,
		NcButton,
		NcLoadingIcon,
		IconChevronDown,
		IconChevronRight,
		IconClose,
		IconSwapHorizontal,
	},

	data() {
		return {
			available: loadState('mail', 'llm_triage_available', false),
			dismissed: window.localStorage.getItem(DISMISSED_KEY) === today(),
			pending: false,
			messages: [],
			expanded: ['reply'],
			moving: [],
			drafting: [],
			drafts: {},
			reviewed: [],
			polls: 0,
			pollTimeout: undefined,
		}
	},

	computed: {
		...mapStores(useMainStore),

		enabled() {
			return this.available
				&& !this.dismissed
				&& this.mainStore.getAccounts.some((account) => account.triageEnabled)
		},

		unreadMessages() {
			return this.messages.filter((message) => !this.mainStore.getEnvelope(message.databaseId)?.flags.seen)
		},

		visible() {
			return this.enabled && (this.pending || this.unreadMessages.length > 0)
		},

		categories() {
			return [
				{ category: 'reply', label: t('mail', 'Needs a reply') },
				{ category: 'fyi', label: t('mail', 'FYI') },
				{ category: 'invoice', label: t('mail', 'Invoices') },
				{ category: 'newsletter', label: t('mail', 'Newsletters') },
			]
		},

		groups() {
			return this.categories.map((group) => ({
				...group,
				messages: this.unreadMessages.filter((message) => message.triageCategory === group.category),
			})).filter((group) => group.messages.length > 0)
		},

		greeting() {
			const name = getCurrentUser()?.displayName.split(' ')[0] ?? ''
			const hour = new Date().getHours()
			if (hour < 12) {
				return t('mail', 'Good morning, {name}', { name }, undefined, { escape: false })
			}
			if (hour < 18) {
				return t('mail', 'Good afternoon, {name}', { name }, undefined, { escape: false })
			}
			return t('mail', 'Good evening, {name}', { name }, undefined, { escape: false })
		},

		subtitle() {
			if (this.unreadMessages.length === 0) {
				return t('mail', 'Sorting your unread messages …')
			}
			return n('mail', '{count} unread message sorted by AI', '{count} unread messages sorted by AI', this.unreadMessages.length, { count: this.unreadMessages.length })
		},
	},

	async mounted() {
		if (this.enabled) {
			await this.fetch()
		}
	},

	beforeUnmount() {
		clearTimeout(this.pollTimeout)
	},

	methods: {
		async fetch() {
			try {
				const { pending, messages } = await fetchInboxTriage()
				this.pending = pending
				this.messages = messages
			} catch (error) {
				logger.error('Could not load the inbox triage', { error })
				this.pending = false
				return
			}
			if (this.pending && this.polls < MAX_POLLS) {
				this.polls++
				this.pollTimeout = setTimeout(() => this.fetch(), POLL_INTERVAL)
			}
		},

		isExpanded(category) {
			return this.expanded.includes(category)
		},

		toggle(category) {
			this.expanded = this.isExpanded(category)
				? this.expanded.filter((c) => c !== category)
				: [...this.expanded, category]
		},

		async move(message, category) {
			const previous = message.triageCategory
			this.moving.push(message.databaseId)
			message.triageCategory = category
			try {
				await moveInboxTriageMessage(message.databaseId, category)
			} catch (error) {
				logger.error('Could not move the message to another inbox triage group', { error })
				message.triageCategory = previous
				showError(t('mail', 'Could not move the message to another group'))
			} finally {
				this.moving = this.moving.filter((id) => id !== message.databaseId)
			}
		},

		draftLabel(message) {
			if (this.drafting.includes(message.databaseId)) {
				return t('mail', 'Writing draft …')
			}
			if (this.drafts[message.databaseId]) {
				return t('mail', 'Draft ready – Review')
			}
			return t('mail', 'Draft a reply')
		},

		async onDraft(message) {
			const draft = this.drafts[message.databaseId]
			if (draft) {
				// The composer takes over the draft and moves it to the drafts mailbox when closed
				this.reviewed.push(message.databaseId)
				await this.mainStore.startComposerSession({ data: { ...draft } })
				return
			}
			this.drafting.push(message.databaseId)
			try {
				this.drafts[message.databaseId] = await draftInboxTriageReply(message.databaseId)
			} catch (error) {
				logger.error('Could not draft a reply with AI', { error })
				showError(t('mail', 'Could not draft a reply'))
			} finally {
				this.drafting = this.drafting.filter((id) => id !== message.databaseId)
			}
		},

		dismiss() {
			window.localStorage.setItem(DISMISSED_KEY, today())
			this.dismissed = true
			clearTimeout(this.pollTimeout)
		},

		senderName(message) {
			const sender = message.from[0]
			return sender?.label || sender?.email || ''
		},

		messageRoute(message) {
			return {
				name: 'message',
				params: {
					mailboxId: this.$route.params.mailboxId,
					threadId: message.databaseId,
				},
			}
		},
	},
}
</script>

<style lang="scss" scoped>
.inbox-triage {
	margin: calc(var(--default-grid-baseline) * 2);
	padding: calc(var(--default-grid-baseline) * 2);
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-container);
	background-color: var(--color-main-background);

	&__header {
		display: flex;
		align-items: flex-start;
		gap: calc(var(--default-grid-baseline) * 2);
		padding-inline-start: var(--default-grid-baseline);
	}

	&__icon {
		flex-shrink: 0;
		margin-top: 2px;
	}

	&__heading {
		flex: 1 1 auto;
		min-width: 0;
	}

	&__title {
		margin: 0;
		font-size: var(--default-font-size);
		font-weight: bold;
		line-height: 1.5;
	}

	&__subtitle {
		display: flex;
		align-items: center;
		gap: var(--default-grid-baseline);
		color: var(--color-text-maxcontrast);
		font-size: var(--font-size-small);
	}

	&__groups {
		margin-top: var(--default-grid-baseline);
	}

	&__count {
		margin-inline-start: calc(var(--default-grid-baseline) * 2);
		color: var(--color-text-maxcontrast);
		font-weight: normal;
	}

	&__messages {
		padding-inline-start: calc(var(--default-clickable-area) - var(--default-grid-baseline));
		margin-bottom: var(--default-grid-baseline);
	}

	&__row {
		display: flex;
		align-items: center;
	}

	@media (hover: hover) {
		&__row:not(:hover, :focus-within) &__move:not(.action-item--open) {
			opacity: 0;
		}
	}

	&__entry {
		flex: 1 1 auto;
		min-width: 0;
	}

	&__draft {
		margin-inline-start: var(--default-grid-baseline);
	}

	&__message {
		display: flex;
		flex-direction: column;
		padding: var(--default-grid-baseline) calc(var(--default-grid-baseline) * 2);
		border-radius: var(--border-radius-element);
		line-height: 1.4;

		&:hover,
		&:focus-visible {
			background-color: var(--color-background-hover);
		}

		&:focus-visible {
			outline: 2px solid var(--color-main-text);
			outline-offset: -2px;
		}
	}

	&__sender,
	&__subject {
		overflow: hidden;
		white-space: nowrap;
		text-overflow: ellipsis;
	}

	&__subject {
		color: var(--color-text-maxcontrast);
	}
}
</style>
