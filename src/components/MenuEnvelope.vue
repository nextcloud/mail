<!--
  - SPDX-FileCopyrightText: 2021-2026 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<!-- Standard Actions menu for Envelopes -->
<template>
	<NcActions :inline="inline">
		<slot />
		<template v-if="!localMoreActionsOpen && !snoozeActionsOpen">
			<NcActionButton
				v-if="hasWriteAcl"
				key="important"
				class="action--primary"
				:closeAfterClick="true"
				@click.prevent="onToggleImportant">
				<template #icon>
					<ImportantIcon v-if="isImportant" :size="20" />
					<ImportantOutlineIcon v-else :size="20" />
				</template>
				{{
					isImportant ? t('mail', 'Unimportant') : t('mail', 'Important')
				}}
			</NcActionButton>
			<NcActionButton
				key="forward"
				:closeAfterClick="true"
				@click="onForward">
				<template #icon>
					<ShareIcon
						:title="t('mail', 'Forward')"
						:size="20" />
				</template>
				{{ t('mail', 'Forward') }}
			</NcActionButton>
			<NcActionButton
				key="copy-link"
				:closeAfterClick="false"
				:description="t('mail', 'Only for message recipients')"
				@click.prevent="onCopyMessageLink">
				<template #icon>
					<CheckIcon
						v-if="copied"
						:size="20" />
					<ContentCopyIcon
						v-else
						:title="t('mail', 'Copy direct link')"
						:size="20" />
				</template>
				{{ copied ? t('mail', 'Link copied') : t('mail', 'Copy direct link') }}
			</NcActionButton>
			<NcActionButton
				v-if="hasWriteAcl"
				key="junk"
				:closeAfterClick="true"
				@click.prevent="onToggleJunk">
				<template #icon>
					<AlertOctagonIcon
						:title="isJunk ? t('mail', 'Mark not spam') : t('mail', 'Mark as spam')"
						:size="20" />
				</template>
				{{
					isJunk ? t('mail', 'Mark not spam') : t('mail', 'Mark as spam')
				}}
			</NcActionButton>
			<NcActionButton
				v-if="hasWriteAcl"
				key="tags"
				:closeAfterClick="true"
				@click.prevent="$emit('openTagModal')">
				<template #icon>
					<TagIcon
						:title="t('mail', 'Edit tags')"
						:size="20" />
				</template>
				{{ t('mail', 'Edit tags') }}
			</NcActionButton>
			<NcActionButton
				v-if="hasDeleteAcl"
				key="move"
				:closeAfterClick="true"
				@click.prevent="$emit('openMoveModal')">
				<template #icon>
					<OpenInNewIcon
						:title="t('mail', 'Move message')"
						:size="20" />
				</template>
				{{ t('mail', 'Move message') }}
			</NcActionButton>
			<NcActionButton
				v-if="!isSnoozeDisabled && !isSnoozedMailbox"
				key="snooze"
				:closeAfterClick="false"
				@click="snoozeActionsOpen = true">
				<template #icon>
					<AlarmIcon
						:title="t('mail', 'Snooze')"
						:size="20" />
				</template>
				{{ t('mail', 'Snooze') }}
			</NcActionButton>
			<NcActionButton
				v-if="!isSnoozeDisabled && isSnoozedMailbox"
				key="unsnooze"
				:closeAfterClick="true"
				@click="onUnSnooze">
				<template #icon>
					<AlarmIcon
						:title="t('mail', 'Unsnooze')"
						:size="20" />
				</template>
				{{ t('mail', 'Unsnooze') }}
			</NcActionButton>
			<NcActionButton
				v-if="isTranslationEnabled ?? false"
				key="translate"
				:closeAfterClick="true"
				@click.prevent="$emit('openTranslationModal')">
				<template #icon>
					<TranslationIcon
						:title="t('mail', 'Translate')"
						:size="20" />
				</template>
				{{ t('mail', 'Translate') }}
			</NcActionButton>
			<NcActionButton
				key="more"
				:closeAfterClick="false"
				@click="localMoreActionsOpen = true">
				<template #icon>
					<DotsHorizontalIcon
						:title="t('mail', 'More actions')"
						:size="20" />
				</template>
				{{ t('mail', 'More actions') }}
			</NcActionButton>
		</template>
		<template v-if="localMoreActionsOpen">
			<NcActionButton
				key="back"
				:closeAfterClick="false"
				@click="localMoreActionsOpen = false">
				<template #icon>
					<ChevronLeft :size="20" />
				</template>
				{{ t('mail', 'More actions') }}
			</NcActionButton>
			<NcActionButton
				key="forward-attachment"
				:closeAfterClick="true"
				@click.prevent="forwardSelectedAsAttachment">
				<template #icon>
					<ShareIcon
						:title="t('mail', 'Forward message as attachment')"
						:size="20" />
				</template>
				{{ t('mail', 'Forward message as attachment') }}
			</NcActionButton>
			<NcActionButton
				key="edit-as-new"
				:closeAfterClick="true"
				@click="onOpenEditAsNew">
				<template #icon>
					<PlusIcon
						:title="t('mail', 'Edit as new message')"
						:size="20" />
				</template>
				{{ t('mail', 'Edit as new message') }}
			</NcActionButton>
			<NcActionButton
				key="reply-meeting"
				:closeAfterClick="true"
				@click.prevent="$emit('openEventModal')">
				<template #icon>
					<CalendarBlankIcon
						:title="t('mail', 'Reply with meeting')"
						:size="20" />
				</template>
				{{ t('mail', 'Reply with meeting') }}
			</NcActionButton>
			<NcActionButton
				v-if="tasksEnabled"
				key="create-task"
				:closeAfterClick="true"
				@click.prevent="$emit('openTaskModal')">
				<template #icon>
					<TaskIcon
						:title="t('mail', 'Create task')"
						:size="20" />
				</template>
				{{ t('mail', 'Create task') }}
			</NcActionButton>
			<NcActionButton
				v-if="withShowSource"
				key="view-source"
				:closeAfterClick="true"
				@click.prevent="$emit('showSourceModal')">
				<template #icon>
					<InformationIcon
						:title="t('mail', 'View source')"
						:size="20" />
				</template>
				{{ t('mail', 'View source') }}
			</NcActionButton>
			<NcActionButton
				key="print"
				:closeAfterClick="true"
				@click="onPrint">
				<template #icon>
					<PrinterIcon :size="20" />
				</template>
				{{ t('mail', 'Print message') }}
			</NcActionButton>
			<NcActionLink
				key="download"
				:closeAfterClick="true"
				:href="exportMessageLink">
				<template #icon>
					<DownloadIcon :size="20" />
				</template>
				{{ t('mail', 'Download message') }}
			</NcActionLink>
			<NcActionButton
				key="save-to-files"
				class="message-save-to-cloud"
				:disabled="savingToCloud"
				:closeAfterClick="true"
				@click="saveToCloud">
				<template #icon>
					<IconSave v-if="!savingToCloud" :size="20" />
					<NcLoadingIcon v-else-if="savingToCloud" :size="20" />
				</template>
				{{ t('mail', 'Save message to Files') }}
			</NcActionButton>
			<NcActionButton
				v-if="isSieveEnabled"
				key="create-filter"
				:closeAfterClick="true"
				@click.prevent="$emit('openMailFilterFromEnvelope')">
				<template #icon>
					<FilterIcon
						:title="t('mail', 'Create mail filter')"
						:size="20" />
				</template>
				{{ t('mail', 'Create mail filter') }}
			</NcActionButton>
			<NcActionLink
				v-if="debug"
				key="download-thread"
				:download="threadingFileName"
				:href="threadingFile"
				:closeAfterClick="true">
				<template #icon>
					<DownloadIcon
						:title="t('mail', 'Download thread data for debugging')"
						:size="20" />
				</template>
				{{ t('mail', 'Download thread data for debugging') }}
			</NcActionLink>
		</template>
		<template v-if="snoozeActionsOpen">
			<NcActionButton
				key="snooze-back"
				:closeAfterClick="false"
				@click="snoozeActionsOpen = false">
				<template #icon>
					<ChevronLeft :size="20" />
				</template>
				{{
					t('mail', 'Back')
				}}
			</NcActionButton>

			<NcActionButton
				v-for="option in reminderOptions"
				:key="option.key"
				:aria-label="option.ariaLabel"
				closeAfterClick
				@click.stop="onSnooze(option.timestamp)">
				{{ option.label }}
			</NcActionButton>

			<NcActionSeparator key="snooze-separator" />

			<NcActionInput
				key="snooze-date"
				type="datetime-local"
				isNativePicker
				:modelValue="customSnoozeDateTime"
				:min="new Date()"
				@change="setCustomSnoozeDateTime">
				<template #icon>
					<CalendarClock :size="20" />
				</template>
			</NcActionInput>

			<NcActionButton
				key="snooze-custom"
				:aria-label="t('spreed', 'Set custom snooze')"
				closeAfterClick
				@click.stop="setCustomSnooze(customSnoozeDateTime)">
				<template #icon>
					<CheckIcon :size="20" />
				</template>
				{{ t('spreed', 'Set custom snooze') }}
			</NcActionButton>
		</template>
	</NcActions>
</template>

<script>
import { showError, showSuccess } from '@nextcloud/dialogs'
import moment from '@nextcloud/moment'
import { generateUrl } from '@nextcloud/router'
import { Base64 } from 'js-base64'
import { mapState, mapStores } from 'pinia'
import NcActionButton from '@nextcloud/vue/components/NcActionButton'
import NcActionInput from '@nextcloud/vue/components/NcActionInput'
import NcActionLink from '@nextcloud/vue/components/NcActionLink'
import NcActions from '@nextcloud/vue/components/NcActions'
import NcActionSeparator from '@nextcloud/vue/components/NcActionSeparator'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import AlarmIcon from 'vue-material-design-icons/Alarm.vue'
import AlertOctagonIcon from 'vue-material-design-icons/AlertOctagonOutline.vue'
import CalendarBlankIcon from 'vue-material-design-icons/CalendarBlankOutline.vue'
import CalendarClock from 'vue-material-design-icons/CalendarClockOutline.vue'
import CheckIcon from 'vue-material-design-icons/Check.vue'
import TaskIcon from 'vue-material-design-icons/CheckboxMarkedCirclePlusOutline.vue'
import ChevronLeft from 'vue-material-design-icons/ChevronLeft.vue'
import ContentCopyIcon from 'vue-material-design-icons/ContentCopy.vue'
import DotsHorizontalIcon from 'vue-material-design-icons/DotsHorizontal.vue'
import FilterIcon from 'vue-material-design-icons/FilterOutline.vue'
import IconSave from 'vue-material-design-icons/FolderOutline.vue'
import InformationIcon from 'vue-material-design-icons/InformationOutline.vue'
import ImportantIcon from 'vue-material-design-icons/LabelVariant.vue'
import ImportantOutlineIcon from 'vue-material-design-icons/LabelVariantOutline.vue'
import OpenInNewIcon from 'vue-material-design-icons/OpenInNew.vue'
import PlusIcon from 'vue-material-design-icons/Plus.vue'
import PrinterIcon from 'vue-material-design-icons/PrinterOutline.vue'
import ShareIcon from 'vue-material-design-icons/ShareOutline.vue'
import TagIcon from 'vue-material-design-icons/TagOutline.vue'
import TranslationIcon from 'vue-material-design-icons/Translate.vue'
import DownloadIcon from 'vue-material-design-icons/TrayArrowDown.vue'
import logger from '../logger.js'
import { buildRecipients as buildReplyRecipients } from '../ReplyBuilder.js'
import { saveMessage } from '../service/MessageService.js'
import useMainStore from '../store/mainStore.js'
import { mailboxHasRights } from '../util/acl.js'
import { pickFolder } from '../util/filePicker.js'

export default {
	name: 'MenuEnvelope',
	components: {
		NcActionButton,
		NcActionInput,
		NcActionLink,
		NcActionSeparator,
		NcActions,
		NcLoadingIcon,
		CalendarClock,
		AlertOctagonIcon,
		CalendarBlankIcon,
		ChevronLeft,
		CheckIcon,
		DotsHorizontalIcon,
		TranslationIcon,
		DownloadIcon,
		IconSave,
		InformationIcon,
		OpenInNewIcon,
		PlusIcon,
		ShareIcon,
		TagIcon,
		ImportantIcon,
		ImportantOutlineIcon,
		TaskIcon,
		AlarmIcon,
		PrinterIcon,
		FilterIcon,
		ContentCopyIcon,
	},

	props: {
		envelope: {
			// The envelope on which this menu will act
			type: Object,
			required: true,
		},

		mailbox: {
			// Required for checking ACLs
			type: Object,
			required: true,
		},

		moreActionsOpen: {
			type: Boolean,
			required: false,
		},

		inline: {
			type: Number,
			default: 0,
		},

		withSelect: {
			// "Select" action should only appear in envelopes from the envelope list
			type: Boolean,
			default: true,
		},

		withShowSource: {
			// "Show source" action should only appear in thread envelopes
			type: Boolean,
			default: true,
		},

		isTranslationAvailable: {
			type: Boolean,
			required: false,
			default: false,
		},
	},

	emits: [
		'openTagModal',
		'openMoveModal',
		'openTranslationModal',
		'openEventModal',
		'openTaskModal',
		'showSourceModal',
		'openMailFilterFromEnvelope',
		'update:moreActionsOpen',
		'unselect',
		'delete',
		'update:selected',
		'print',
	],

	data() {
		return {
			debug: window?.OC?.debug || false,
			localMoreActionsOpen: false,
			snoozeActionsOpen: false,
			forwardMessages: this.envelope.databaseId,
			customSnoozeDateTime: new Date(moment().add(2, 'hours').minute(0).second(0).valueOf()),
			copied: false,
			copyResetTimer: null,
			savingToCloud: false,
		}
	},

	computed: {
		...mapStores(useMainStore),
		...mapState(useMainStore, [
			'isSnoozeDisabled',
			'isTranslationEnabled',
		]),

		account() {
			const accountId = this.envelope.accountId ?? this.mailbox.accountId
			return this.mainStore.getAccount(accountId)
		},

		isJunk() {
			return this.mainStore.isEnvelopeJunk(this.envelope)
		},

		isSieveEnabled() {
			return this.account?.sieveEnabled === true
		},

		hasMultipleRecipients() {
			if (!this.account) {
				logger.error('account is undefined', {
					accountId: this.envelope.accountId,
				})
			}
			const recipients = buildReplyRecipients(this.envelope, {
				label: this.account.name,
				email: this.account.emailAddress,
			})
			return recipients.to.concat(recipients.cc).length > 1
		},

		threadingFile() {
			return `data:text/plain;base64,${Base64.encode(JSON.stringify({
				subject: this.envelope.subject,
				messageId: this.envelope.messageId,
				inReplyTo: this.envelope.inReplyTo,
				references: this.envelope.references,
				threadRootId: this.envelope.threadRootId,
			}, null, 2))}`
		},

		threadingFileName() {
			return `${this.envelope.databaseId}.json`
		},

		showFavoriteIconVariant() {
			return this.envelope.flags.flagged
		},

		showImportantIconVariant() {
			return this.envelope.flags.seen
		},

		isImportant() {
			return this.mainStore
				.getEnvelopeTags(this.envelope.databaseId)
				.some((tag) => tag.imapLabel === '$label1')
		},

		/**
		 * Link to download the whole message (.eml).
		 *
		 * @return {string}
		 */
		exportMessageLink() {
			return generateUrl('/apps/mail/api/messages/{id}/export', {
				id: this.envelope.databaseId,
			})
		},

		hasWriteAcl() {
			return mailboxHasRights(this.mailbox, 'w')
		},

		hasDeleteAcl() {
			return mailboxHasRights(this.mailbox, 'te')
		},

		tasksEnabled() {
			return this.mainStore.getTaskCalendarsForCurrentUser.length > 0
		},

		isSnoozedMailbox() {
			return this.mailbox.databaseId === this.account.snoozeMailboxId
		},

		reminderOptions() {
			const currentDateTime = moment()

			// Same day 18:00 PM (or hidden)
			const laterTodayTime = (currentDateTime.hour() < 18)
				? moment().hour(18)
				: null

			// Tomorrow 08:00 AM
			const tomorrowTime = moment().add(1, 'days').hour(8)

			// Saturday 08:00 AM (or hidden)
			const thisWeekendTime = (currentDateTime.day() !== 6 && currentDateTime.day() !== 0)
				? moment().day(6).hour(8)
				: null

			// Next Monday 08:00 AM
			const nextWeekTime = moment().add(1, 'weeks').day(1).hour(8)

			return [
				{
					key: 'laterToday',
					timestamp: this.getTimestamp(laterTodayTime),
					label: t('spreed', 'Later today – {timeLocale}', { timeLocale: laterTodayTime?.format('LT') }),
					ariaLabel: t('spreed', 'Set reminder for later today'),
				},
				{
					key: 'tomorrow',
					timestamp: this.getTimestamp(tomorrowTime),
					label: t('spreed', 'Tomorrow – {timeLocale}', { timeLocale: tomorrowTime?.format('ddd LT') }),
					ariaLabel: t('spreed', 'Set reminder for tomorrow'),
				},
				{
					key: 'thisWeekend',
					timestamp: this.getTimestamp(thisWeekendTime),
					label: t('spreed', 'This weekend – {timeLocale}', { timeLocale: thisWeekendTime?.format('ddd LT') }),
					ariaLabel: t('spreed', 'Set reminder for this weekend'),
				},
				{
					key: 'nextWeek',
					timestamp: this.getTimestamp(nextWeekTime),
					label: t('spreed', 'Next week – {timeLocale}', { timeLocale: nextWeekTime?.format('ddd LT') }),
					ariaLabel: t('spreed', 'Set reminder for next week'),
				},
			].filter((option) => option.timestamp !== null)
		},
	},

	watch: {
		localMoreActionsOpen(value) {
			this.$emit('update:moreActionsOpen', value)
		},
	},

	methods: {
		onForward() {
			this.mainStore.startComposerSession({
				reply: {
					mode: 'forward',
					data: this.envelope,
				},
			})
		},

		async onSnooze(timestamp) {
			// Remove from selection first
			if (this.withSelect) {
				this.$emit('unselect')
			}

			logger.info(`snoozing message ${this.envelope.databaseId}`)

			if (!this.account.snoozeMailboxId) {
				await this.mainStore.createAndSetSnoozeMailbox(this.account)
			}

			try {
				await this.mainStore.snoozeMessage({
					id: this.envelope.databaseId,
					unixTimestamp: timestamp / 1000,
					destMailboxId: this.account.snoozeMailboxId,
				})
				showSuccess(t('mail', 'Message was snoozed'))
			} catch (error) {
				logger.error('Could not snooze message', error)
				showError(t('mail', 'Could not snooze message'))
			}
		},

		async onUnSnooze() {
			// Remove from selection first
			if (this.withSelect) {
				this.$emit('unselect')
			}

			logger.info(`unSnoozing message ${this.envelope.databaseId}`)

			try {
				await this.mainStore.unSnoozeMessage({
					id: this.envelope.databaseId,
				})
				showSuccess(t('mail', 'Message was unsnoozed'))
			} catch (error) {
				logger.error('Could not unsnooze message', error)
				showError(t('mail', 'Could not unsnooze message'))
			}
		},

		onToggleFlagged() {
			this.mainStore.toggleEnvelopeFlagged(this.envelope)
		},

		onToggleImportant() {
			this.mainStore.toggleEnvelopeImportant(this.envelope)
		},

		onToggleSeen() {
			this.mainStore.toggleEnvelopeSeen({ envelope: this.envelope })
		},

		async onToggleJunk() {
			const removeEnvelope = await this.mainStore.moveEnvelopeToJunk(this.envelope)

			/**
			 * moveEnvelopeToJunk returns true if the envelope should be moved to a different mailbox.
			 *
			 * Our backend (MessageMapper.move) implemented move as copy and delete.
			 * The message is copied to another mailbox and gets a new UID; the message in the current folder is deleted.
			 *
			 * Trigger the delete event here to open the next envelope and remove the current envelope from the list.
			 * The delete event bubbles up to MailboxThread.deleteMessage and is forwarded to Mailbox.onDelete to the actual implementation.
			 *
			 * In Mailbox.onDelete, fetchNextEnvelopes requires the current envelope to find the next envelope.
			 * Therefore, it must run before removing the envelope.
			 */

			if (removeEnvelope) {
				await this.$emit('delete', this.envelope.databaseId)
			}

			await this.mainStore.toggleEnvelopeJunk({
				envelope: this.envelope,
				removeEnvelope,
			})
		},

		toggleSelected() {
			this.$emit('update:selected')
		},

		async forwardSelectedAsAttachment() {
			await this.mainStore.startComposerSession({
				forwardedMessages: [this.envelope.databaseId],
			})
		},

		onReply(onlySender = false) {
			this.mainStore.startComposerSession({
				reply: {
					mode: onlySender ? 'reply' : 'replyAll',
					data: this.envelope,
				},
			})
		},

		async onOpenEditAsNew() {
			await this.mainStore.startComposerSession({
				templateMessageId: this.envelope.databaseId,
				data: this.envelope,
			})
		},

		getTimestamp(momentObject) {
			return momentObject?.minute(0).second(0).millisecond(0).valueOf() || null
		},

		setCustomSnoozeDateTime(event) {
			this.customSnoozeDateTime = new Date(event.target.value)
		},

		setCustomSnooze() {
			this.onSnooze(this.customSnoozeDateTime.valueOf())
		},

		onPrint() {
			this.$emit('print')
		},

		async onCopyMessageLink() {
			if (this.copyResetTimer) {
				clearTimeout(this.copyResetTimer)
			}

			if (!this.envelope || typeof this.envelope.messageId !== 'string' || !this.envelope.messageId.trim()) {
				showError(t('mail', 'Could not generate direct link: Message ID is missing'))
				return
			}

			const trimmedMessageId = this.envelope.messageId.trim().replace(/^<|>$/g, '')
			const url = window.location.origin + generateUrl('/apps/mail/open/' + Base64.encodeURL(trimmedMessageId))

			try {
				await navigator.clipboard.writeText(url)
				this.copied = true
				showSuccess(t('mail', 'Direct link copied to clipboard'))
			} catch (error) {
				// Fallback for cases where clipboard API is not available (e.g. non-HTTPS localhost)
				// or permission is denied. This exactly matches Nextcloud's useCopy composable behavior.
				window.prompt(t('mail', 'Copy direct link'), url)
			} finally {
				this.copyResetTimer = setTimeout(() => {
					this.copied = false
					this.localMoreActionsOpen = false
				}, 2000)
			}
		},

		async saveToCloud() {
			let path
			try {
				path = await pickFolder(t('mail', 'Choose a folder to store the message in'))
			} catch (error) {
				logger.debug('file picker closed without picking a folder', { error })
				return
			}

			this.savingToCloud = true
			const id = this.envelope.databaseId

			try {
				await saveMessage(id, path)
				logger.info('saved')
				showSuccess(t('mail', 'Message saved to Files'))
			} catch (e) {
				logger.error('not saved', { error: e })
				showError(t('mail', 'Message could not be saved'))
			} finally {
				this.savingToCloud = false
			}
		},
	},
}
</script>
