<!--
  - SPDX-FileCopyrightText: 2018 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<EnvelopeSkeleton
		ref="component"
		v-draggable-envelope="{
			accountId: data.accountId ? data.accountId : mailbox.accountId,
			mailboxId: data.mailboxId,
			databaseId: data.databaseId,
			draggableLabel,
			selectedEnvelopes,
			isDraggable,
		}"
		class="list-item-style envelope"
		:class="{ seen: !isUnread, draft, selected: selected }"
		:to="link"
		:data-envelope-id="data.databaseId"
		:name="addresses"
		:details="formatted()"
		:oneLine="oneLineLayout"
		:compact="compactMode"
		:isRead="showImportantIconVariant"
		:isImportant="isImportant"
		@click.exact="onClick"
		@click.ctrl.exact.prevent="toggleSelected"
		@click.shift.exact.prevent="onSelectMultiple"
		@delete="onDelete"
		@toggleImportant="onToggleImportant"
		@toggleSeen="onToggleSeen"
		@update:menuOpen="closeMoreAndSnoozeOptions">
		<template #icon>
			<div v-if="!compactMode">
				<Star
					v-if="data.flags.flagged"
					:size="22"
					fillColor="#f9cf3d"
					class="app-content-list-item-star favorite-icon-style"
					:class="{ 'one-line': oneLineLayout, 'favorite-icon-style': !oneLineLayout }"
					:data-starred="data.flags.flagged ? 'true' : 'false'"
					@click.prevent="hasWriteAcl ? onToggleFlagged() : false" />
				<ImportantIcon
					v-if="isImportant"
					fillColor="#00679e"
					:size="20"
					class="app-content-list-item-star icon-important"
					:class="{ 'important-one-line': oneLineLayout, 'icon-important': !oneLineLayout }"
					data-starred="true" />
				<JunkIcon
					v-if="isJunk"
					:size="20"
					class="app-content-list-item-star junk-icon-style"
					:class="{ 'one-line': oneLineLayout, 'junk-icon-style': !oneLineLayout }"
					:data-starred="isJunk ? 'true' : 'false'"
					@click.prevent="hasWriteAcl ? onToggleJunk() : false" />
			</div>
			<div
				class="hovering-status"
				:class="{ 'hover-active': hoveringAvatar && !selected && !compactMode }"
				@mouseenter="hoveringAvatar = true"
				@mouseleave="hoveringAvatar = false">
				<template v-if="compactMode">
					<div
						class="compact-checkbox-wrapper"
						@mousedown.stop.prevent
						@click.stop.prevent
						@click.capture="onCompactCheckboxClick">
						<NcCheckboxRadioSwitch
							type="checkbox"
							class="compact-checkbox"
							:class="{ 'compact-checkbox--active': selected }"
							:modelValue="selected"
							@update:modelValue="toggleSelected" />
					</div>
				</template>

				<template v-else>
					<div
						class="avatar-select-wrapper"
						@click.stop.exact.prevent="toggleSelected"
						@click.shift.exact.prevent="onSelectMultiple">
						<template v-if="hoveringAvatar || selected">
							<CheckIcon
								:size="28"
								class="check-icon"
								:class="{ 'app-content-list-item-avatar-selected': selected }" />
						</template>

						<template v-else>
							<Avatar
								:displayName="addresses"
								:email="avatarEmail"
								:fetchAvatar="data.fetchAvatarFromClient"
								:avatar="data.avatar" />
						</template>
					</div>
				</template>
			</div>
		</template>
		<template #name>
			<div class="envelope__recipient-row">
				<template v-if="compactMode && oneLineLayout">
					<ImportantIcon
						v-if="isImportant"
						fillColor="#00679e"
						:size="20"
						class="recipient-icon important-icon--recipient"
						@click.stop.prevent="hasWriteAcl ? onToggleFlagged() : false" />
					<Star
						v-if="data.flags.flagged"
						fillColor="#f9cf3d"
						:size="20"
						class="recipient-icon favorite-icon--recipient"
						@click.stop.prevent="hasWriteAcl ? onToggleFlagged() : false" />

					<JunkIcon
						v-if="isJunk"
						:size="20"
						class="app-content-list-item-star junk-icon-style junk-icon--recipient"
						:data-starred="isJunk ? 'true' : 'false'"
						@click.stop.prevent="hasWriteAcl ? onToggleJunk() : false" />
				</template>

				<span class="envelope__recipient-text">
					{{ addresses }}
				</span>
				<span
					v-if="accountLabel"
					class="envelope__account-label"
					:class="{ 'envelope__account-label--dot': !accountLabel.text }"
					:title="accountLabel.description">
					<span
						class="envelope__account-label-bg"
						:style="{ backgroundColor: accountLabel.color }" />
					<span
						v-if="accountLabel.text"
						class="envelope__account-label-text"
						:style="{ color: accountLabel.textColor }">
						{{ accountLabel.text }}
					</span>
					<span v-else class="hidden-visually">{{ accountLabel.description }}</span>
				</span>
			</div>
		</template>
		<template #subname>
			<div
				class="line-two"
				:class="{ 'one-line': oneLineLayout }">
				<div class="envelope__subtitle envelope__subtitle--compact-wrapper">
					<Reply
						v-if="data.flags.answered"
						class="seen-icon-style"
						:size="18" />
					<IconAttachment
						v-if="data.flags.hasAttachments === true"
						class="attachment-icon-style"
						:size="18" />
					<div
						v-if="compactMode && !oneLineLayout"
						class="compact-subject-icons">
						<ImportantIcon
							v-if="isImportant"
							fillColor="#00679e"
							:size="20"
							class="icon-important--compact"
							@click.stop.prevent="hasWriteAcl ? onToggleFlagged() : false" />

						<Star
							v-if="data.flags.flagged"
							fillColor="#f9cf3d"
							:size="22"
							class="favorite-icon-style--compact"
							@click.prevent="hasWriteAcl ? onToggleFlagged() : false" />

						<JunkIcon
							v-if="isJunk"
							:size="18"
							class="junk-icon-style--compact"
							@click.prevent="hasWriteAcl ? onToggleJunk() : false" />
					</div>

					<span
						class="envelope__subtitle__subject"
						:class="{ 'one-line': oneLineLayout && !compactMode }"
						dir="auto">
						<span class="envelope__subtitle__subject__text" :class="{ 'one-line': oneLineLayout && !compactMode, draft }" v-html="subjectForSubtitle" />
					</span>
				</div>
				<div
					v-if="!compactMode && (data.encrypted || data.previewText)"
					class="envelope__preview-text"
					:title="data.summary ? data.summary.trim() : null">
					<NcAssistantIcon
						v-if="data.summary"
						:size="15"
						class="envelope__preview-text__icon"
						:title="t('mail', 'This summary was AI-generated')" />
					{{ isEncrypted ? t('mail', 'Encrypted message') : data.summary ? data.summary.trim() : data.previewText.trim() }}
				</div>
			</div>
		</template>
		<template #indicator>
			<!-- Color dot -->
			<IconBullet
				v-if="isUnread"
				:size="20"
				:aria-hidden="false"
				:aria-label="data.flags.seen ? t('mail', 'This thread has unread messages') : t('mail', 'This message is unread')"
				fillColor="var(--color-primary-element)" />
		</template>
		<template #actions>
			<EnvelopePrimaryActions v-if="!moreActionsOpen && !snoozeOptions" id="primary-actions">
				<NcActionButton
					v-if="hasWriteAcl"
					class="action--primary"
					:closeAfterClick="true"
					@click.prevent="onToggleFlagged">
					<template #icon>
						<StarOutline
							v-if="showFavoriteIconVariant"
							:size="24" />
						<Star
							v-else
							:size="24" />
					</template>
					{{
						data.flags.flagged ? t('mail', 'Unfavorite') : t('mail', 'Favorite')
					}}
				</NcActionButton>
				<NcActionButton
					v-if="hasSeenAcl"
					class="action--primary"
					:closeAfterClick="true"
					@click.prevent="onToggleSeen">
					<template #icon>
						<EmailUnread
							v-if="showImportantIconVariant"
							:size="24" />
						<EmailRead
							v-else
							:size="24" />
					</template>
					{{
						isUnread ? t('mail', 'Read') : t('mail', 'Unread')
					}}
				</NcActionButton>
				<NcActionButton
					v-if="hasWriteAcl"
					class="action--primary"
					:closeAfterClick="true"
					@click.prevent="onToggleImportant">
					<template #icon>
						<ImportantIcon v-if="isImportant" :size="24" />
						<ImportantOutlineIcon v-else :size="24" />
					</template>
					{{
						isImportant ? t('mail', 'Unimportant') : t('mail', 'Important')
					}}
				</NcActionButton>
			</EnvelopePrimaryActions>
			<template v-if="!moreActionsOpen && !snoozeOptions && !quickActionMenu">
				<NcActionText>
					<template #icon>
						<ClockOutlineIcon :size="20" />
					</template>
					{{
						messageLongDate
					}}
				</NcActionText>
				<NcActionSeparator />
				<NcActionButton
					v-if="withReply"
					class="action--primary"
					:closeAfterClick="true"
					@click.prevent="onReply('', showFollowUpHeader)">
					<template #icon>
						<ReplyAllIcon
							v-if="hasMultipleRecipients"
							:size="24" />
						<Reply
							v-else
							:size="24" />
					</template>
					{{ replyButtonLabel }}
				</NcActionButton>
				<NcActionButton
					v-if="withReply && hasMultipleRecipients"
					class="action--primary"
					:closeAfterClick="true"
					@click.prevent="onReply('', showFollowUpHeader, true)">
					<template #icon>
						<Reply :size="24" />
					</template>
					{{ t('mail', 'Reply to sender only') }}
				</NcActionButton>
				<NcActionButton :isMenu="true" @click="showQuickActionsMenu">
					<template #icon>
						<IconEmailFast :size="20" />
					</template>
					{{ t('mail', 'Quick actions') }}
				</NcActionButton>
				<NcActionButton
					v-if="hasWriteAcl"
					:closeAfterClick="true"
					@click.prevent="onToggleJunk">
					<template #icon>
						<AlertOctagonIcon :size="20" />
					</template>
					{{
						isJunk ? t('mail', 'Mark not spam') : t('mail', 'Mark as spam')
					}}
				</NcActionButton>
				<NcActionButton
					v-if="hasWriteAcl"
					:closeAfterClick="true"
					@click.prevent="onOpenTagModal">
					<template #icon>
						<TagIcon :size="20" />
					</template>
					{{ t('mail', 'Edit tags') }}
				</NcActionButton>
				<NcActionButton
					v-if="!isSnoozeDisabled && !isSnoozedMailbox"
					:closeAfterClick="false"
					@click="showSnoozeOptions">
					<template #icon>
						<AlarmIcon
							:title="t('mail', 'Snooze')"
							:size="20" />
					</template>
					{{
						t('mail', 'Snooze')
					}}
				</NcActionButton>
				<NcActionButton
					v-if="!isSnoozeDisabled && isSnoozedMailbox"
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
					v-if="hasDeleteAcl"
					:closeAfterClick="true"
					@click.prevent="onOpenMoveModal">
					<template #icon>
						<OpenInNewIcon :size="20" />
					</template>
					{{ layoutMessageViewThreaded ? t('mail', 'Move thread') : t('mail', 'Move message') }}
				</NcActionButton>
				<NcActionButton
					v-if="showArchiveButton && hasArchiveAcl"
					:closeAfterClick="true"
					:disabled="disableArchiveButton"
					@click.prevent="onArchive">
					<template #icon>
						<ArchiveIcon :size="20" />
					</template>
					{{ layoutMessageViewThreaded ? t('mail', 'Archive thread') : t('mail', 'Archive message') }}
				</NcActionButton>
				<NcActionButton
					:closeAfterClick="false"
					@click="showMoreActionOptions">
					<template #icon>
						<DotsHorizontalIcon :size="20" />
					</template>
					{{ t('mail', 'More actions') }}
				</NcActionButton>
			</template>
			<template v-if="snoozeOptions">
				<NcActionButton
					:closeAfterClick="false"
					@click="snoozeOptions = false">
					<template #icon>
						<ChevronLeft :size="20" />
					</template>
					{{
						t('mail', 'Back')
					}}
				</NcActionButton>

				<NcActionSeparator />

				<NcActionButton
					v-for="option in reminderOptions"
					:key="option.key"
					:aria-label="option.ariaLabel"
					closeAfterClick
					@click.stop="onSnooze(option.timestamp)">
					{{ option.label }}
				</NcActionButton>

				<NcActionSeparator />

				<NcActionInput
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
					:aria-label="t('mail', 'Set custom snooze')"
					closeAfterClick
					@click.stop="setCustomSnooze(customSnoozeDateTime)">
					<template #icon>
						<CheckIcon :size="20" />
					</template>
					{{ t('mail', 'Set custom snooze') }}
				</NcActionButton>
			</template>
			<template v-if="moreActionsOpen">
				<NcActionButton
					:closeAfterClick="false"
					@click="moreActionsOpen = false">
					<template #icon>
						<ChevronLeft :size="20" />
					</template>
					{{ t('mail', 'More actions') }}
				</NcActionButton>
				<NcActionButton
					:closeAfterClick="true"
					@click.prevent="onOpenEditAsNew">
					<template #icon>
						<PlusIcon :size="20" />
					</template>
					{{ t('mail', 'Edit as new message') }}
				</NcActionButton>
				<NcActionButton
					:closeAfterClick="true"
					@click.prevent="showEventModal = true">
					<template #icon>
						<IconCreateEvent :size="20" />
					</template>
					{{ t('mail', 'Reply with meeting') }}
				</NcActionButton>
				<NcActionButton
					v-if="tasksEnabled"
					:closeAfterClick="true"
					@click.prevent="showTaskModal = true">
					<template #icon>
						<TaskIcon :size="20" />
					</template>
					{{ t('mail', 'Create task') }}
				</NcActionButton>
				<NcActionLink
					:closeAfterClick="true"
					:href="exportMessageLink">
					<template #icon>
						<DownloadIcon :size="20" />
					</template>
					{{ t('mail', 'Download message') }}
				</NcActionLink>
				<NcActionButton
					class="message-save-to-cloud"
					:disabled="savingToCloud"
					:closeAfterClick="true"
					@click="saveToCloud">
					<template #icon>
						<IconSave :size="20" />
					</template>
					{{ t('mail', 'Save message to Files') }}
				</NcActionButton>
				<NcActionButton
					v-if="hasDeleteAcl"
					:closeAfterClick="true"
					@click.prevent="onDelete">
					<template #icon>
						<DeleteIcon :size="20" />
					</template>
					{{ layoutMessageViewThreaded ? t('mail', 'Delete thread') : t('mail', 'Delete message') }}
				</NcActionButton>
			</template>
			<template v-if="quickActionMenu">
				<NcActionButton
					:closeAfterClick="false"
					@click="closeQuickActionsMenu()">
					<template #icon>
						<ChevronLeft :size="20" />
					</template>
					{{ t('mail', 'Back to all actions') }}
				</NcActionButton>
				<NcActionButton
					v-for="action in filteredQuickActions"
					:key="action.id"
					:closeAfterClick="true"
					@click="executeQuickAction(action)">
					<template #icon>
						<Icon :action="action?.icon" />
					</template>
					{{ action.name }}
				</NcActionButton>
				<NcActionButton :closeAfterClick="true" @click="$emit('open:quickActionsSettings')">
					<template #icon>
						<CogIcon :size="20" />
					</template>
					{{ t('mail', 'Manage quick actions') }}
				</NcActionButton>
			</template>
		</template>
		<template #tags>
			<div
				v-for="tag in tags"
				:key="tag.id"
				class="tag-group">
				<div
					class="tag-group__bg"
					:style="{ 'background-color': tag.color }" />
				<span
					class="tag-group__label"
					:style="{ color: tagTextColor(tag.color, isDarkTheme) }">
					{{ translateTagDisplayName(tag) }}
				</span>
			</div>
			<div v-for="(attachment, idx) in attachments" :key="`attachment-${idx}`">
				<AttachmentTag
					:fileName="attachment.fileName"
					:mimeType="attachment.mime"
					:mimeUrl="attachment.mimeUrl"
					@open="showViewer(fileInfos[idx])" />
			</div>
			<AttachmentTag v-if="remainingAttachements > 0" :remaining="remainingAttachements" />
			<MoveModal
				v-if="showMoveModal"
				:account="account"
				:envelopes="[data]"
				:moveThread="layoutMessageViewThreaded"
				@move="onMove"
				@close="onCloseMoveModal" />
			<EventModal
				v-if="showEventModal"
				:envelope="data"
				@close="showEventModal = false" />
			<TaskModal
				v-if="showTaskModal"
				:envelope="data"
				@close="showTaskModal = false" />
			<TagModal
				v-if="showTagModal"
				:account="account"
				:envelopes="[data]"
				@close="onCloseTagModal" />
		</template>
	</EnvelopeSkeleton>
</template>

<script>
import { showError, showSuccess, showWarning } from '@nextcloud/dialogs'
import { isRTL, t } from '@nextcloud/l10n'
import moment from '@nextcloud/moment'
import { generateUrl } from '@nextcloud/router'
import { useIsDarkTheme } from '@nextcloud/vue/composables/useIsDarkTheme'
import escapeHtml from 'escape-html'
import { mapState, mapStores } from 'pinia'
import NcActionButton from '@nextcloud/vue/components/NcActionButton'
import NcActionInput from '@nextcloud/vue/components/NcActionInput'
import NcActionLink from '@nextcloud/vue/components/NcActionLink'
import NcActionSeparator from '@nextcloud/vue/components/NcActionSeparator'
import NcActionText from '@nextcloud/vue/components/NcActionText'
import NcAssistantIcon from '@nextcloud/vue/components/NcAssistantIcon'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import AlarmIcon from 'vue-material-design-icons/Alarm.vue'
import AlertOctagonIcon from 'vue-material-design-icons/AlertOctagonOutline.vue'
import ArchiveIcon from 'vue-material-design-icons/ArchiveArrowDownOutline.vue'
import CalendarClock from 'vue-material-design-icons/CalendarClockOutline.vue'
import IconCreateEvent from 'vue-material-design-icons/CalendarOutline.vue'
import CheckIcon from 'vue-material-design-icons/Check.vue'
import IconBullet from 'vue-material-design-icons/CheckboxBlankCircle.vue'
import TaskIcon from 'vue-material-design-icons/CheckboxMarkedCirclePlusOutline.vue'
import ChevronLeft from 'vue-material-design-icons/ChevronLeft.vue'
import ClockOutlineIcon from 'vue-material-design-icons/ClockOutline.vue'
import CogIcon from 'vue-material-design-icons/CogOutline.vue'
import DotsHorizontalIcon from 'vue-material-design-icons/DotsHorizontal.vue'
import IconEmailFast from 'vue-material-design-icons/EmailFastOutline.vue'
import EmailRead from 'vue-material-design-icons/EmailOpenOutline.vue'
import EmailUnread from 'vue-material-design-icons/EmailOutline.vue'
import IconSave from 'vue-material-design-icons/FolderOutline.vue'
import ImportantIcon from 'vue-material-design-icons/LabelVariant.vue'
import ImportantOutlineIcon from 'vue-material-design-icons/LabelVariantOutline.vue'
import OpenInNewIcon from 'vue-material-design-icons/OpenInNew.vue'
import IconAttachment from 'vue-material-design-icons/Paperclip.vue'
import PlusIcon from 'vue-material-design-icons/Plus.vue'
import ReplyAllIcon from 'vue-material-design-icons/ReplyAllOutline.vue'
import Reply from 'vue-material-design-icons/ReplyOutline.vue'
import Star from 'vue-material-design-icons/Star.vue'
import StarOutline from 'vue-material-design-icons/StarOutline.vue'
import TagIcon from 'vue-material-design-icons/TagOutline.vue'
import DeleteIcon from 'vue-material-design-icons/TrashCanOutline.vue'
import DownloadIcon from 'vue-material-design-icons/TrayArrowDown.vue'
import AttachmentTag from './AttachmentTag.vue'
import Avatar from './Avatar.vue'
import EnvelopePrimaryActions from './EnvelopePrimaryActions.vue'
import EnvelopeSkeleton from './EnvelopeSkeleton.vue'
import EventModal from './EventModal.vue'
import JunkIcon from './icons/JunkIcon.vue'
import MoveModal from './MoveModal.vue'
import Icon from './quickActions/Icon.vue'
import TagModal from './TagModal.vue'
import TaskModal from './TaskModal.vue'
import { isPgpText } from '../crypto/pgp.js'
import { DraggableEnvelopeDirective } from '../directives/drag-and-drop/draggable-envelope/index.js'
import { matchError } from '../errors/match.js'
import NoTrashMailboxConfiguredError
	from '../errors/NoTrashMailboxConfiguredError.js'
import logger from '../logger.js'
import AttachmentMixin from '../mixins/AttachmentMixin.js'
import { buildRecipients as buildReplyRecipients } from '../ReplyBuilder.js'
import { saveMessage } from '../service/MessageService.js'
import { FOLLOW_UP_TAG_LABEL } from '../store/constants.js'
import useMainStore from '../store/mainStore.js'
import { mailboxHasRights } from '../util/acl.js'
import { pickFolder } from '../util/filePicker.js'
import { flatRelativeDatetime, groupedRelativeDatetime, messageDateTime } from '../util/relativeDatetime.js'
import { tagTextColor, translateTagDisplayName } from '../util/tag.js'

export default {
	name: 'Envelope',
	components: {
		AttachmentTag,
		AlertOctagonIcon,
		Avatar,
		IconCreateEvent,
		CheckIcon,
		ChevronLeft,
		DeleteIcon,
		ArchiveIcon,
		TaskIcon,
		DotsHorizontalIcon,
		EnvelopePrimaryActions,
		EventModal,
		IconSave,
		ImportantIcon,
		ImportantOutlineIcon,
		TaskModal,
		EnvelopeSkeleton,
		JunkIcon,
		NcActionButton,
		NcCheckboxRadioSwitch,
		MoveModal,
		OpenInNewIcon,
		PlusIcon,
		TagIcon,
		TagModal,
		Star,
		StarOutline,
		EmailRead,
		EmailUnread,
		IconAttachment,
		IconBullet,
		Reply,
		NcActionLink,
		NcActionText,
		DownloadIcon,
		ClockOutlineIcon,
		NcActionSeparator,
		NcActionInput,
		CalendarClock,
		AlarmIcon,
		NcAssistantIcon,
		CogIcon,
		IconEmailFast,
		Icon,
		ReplyAllIcon,
	},

	directives: {
		draggableEnvelope: DraggableEnvelopeDirective,
	},

	mixins: [AttachmentMixin],

	props: {
		withReply: {
			// "Reply" action should only appear in envelopes from the envelope list
			// (Because in thread envelopes, this action is already set as primary button of this menu)
			type: Boolean,
			default: true,
		},

		data: {
			type: Object,
			required: true,
		},

		mailbox: {
			type: Object,
			required: true,
		},

		selectMode: {
			type: Boolean,
			default: false,
		},

		selected: {
			type: Boolean,
			default: false,
		},

		selectedEnvelopes: {
			type: Array,
			required: false,
			default: () => [],
		},

		hasMultipleAccounts: {
			type: Boolean,
			default: false,
		},

		dateGrouped: {
			type: Boolean,
			default: false,
		},
	},

	emits: ['open:quickActionsSettings', 'update:selected', 'selectMultiple', 'delete', 'archive', 'move'],

	data() {
		return {
			isDarkTheme: useIsDarkTheme(),
			showMoveModal: false,
			showEventModal: false,
			showTaskModal: false,
			showTagModal: false,
			moreActionsOpen: false,
			snoozeOptions: false,
			quickActionMenu: false,
			customSnoozeDateTime: new Date(moment().add(2, 'hours').minute(0).second(0).valueOf()),
			overwriteOneLineMobile: false,
			hoveringAvatar: false,
			quickActionLoading: false,
			possibleAttachmentsCount: 0,
			savingToCloud: false,
		}
	},

	computed: {
		...mapStores(useMainStore),
		...mapState(useMainStore, [
			'isSnoozeDisabled',
		]),

		isRTL() {
			return isRTL()
		},

		isJunk() {
			return this.mainStore.isEnvelopeJunk(this.data)
		},

		messageLongDate() {
			return messageDateTime(new Date(this.data.dateInt))
		},

		oneLineLayout() {
			return this.overwriteOneLineMobile ? false : this.mainStore.getPreference('layout-mode', 'vertical-split') === 'no-split'
		},

		layoutMessageViewThreaded() {
			return this.mainStore.getPreference('layout-message-view', 'threaded') === 'threaded'
		},

		compactMode() {
			return this.mainStore.getPreference('compact-mode', 'false') === 'true'
		},

		hasMultipleRecipients() {
			if (!this.account) {
				logger.error('account is undefined', {
					accountId: this.data.accountId,
				})
			}
			const recipients = buildReplyRecipients(this.data, {
				label: this.account.name,
				email: this.account.emailAddress,
			})
			return recipients.to.concat(recipients.cc).length > 1
		},

		draft() {
			return this.data.flags.draft
		},

		account() {
			const accountId = this.data.accountId
			return this.mainStore.getAccount(accountId)
		},

		link() {
			if (this.draft) {
				return undefined
			} else {
				return {
					name: 'message',
					params: {
						mailboxId: this.$route.params.mailboxId,
						filter: this.$route.params.filter ? this.$route.params.filter : undefined,
						threadId: this.data.databaseId,
					},
				}
			}
		},

		accountLabel() {
			if (!this.mailbox.isUnified && !this.mailbox.isPriorityInbox) {
				return null
			}
			const account = this.mainStore.getAccount(this.data.accountId)
			if (!account?.unifiedLabel && !account?.unifiedLabelColor) {
				return null
			}
			const color = account.unifiedLabelColor || 'var(--color-text-maxcontrast)'
			return {
				text: account.unifiedLabel,
				color,
				textColor: account.unifiedLabelColor && this.isDarkTheme ? tagTextColor(account.unifiedLabelColor, true) : color,
				description: t('mail', 'Received in {email}', { email: account.emailAddress }),
			}
		},

		addresses() {
			// Show recipients' label/address in a sent mailbox
			if (this.mailbox.specialRole === 'sent' || this.account.sentMailboxId === this.mailbox.databaseId) {
				const recipients = [this.data.to, this.data.cc].flat().map(function(recipient) {
					return recipient.label ? recipient.label : recipient.email
				})
				return recipients.length > 0 ? recipients.join(', ') : t('mail', 'Blind copy recipients only')
			}
			// Show sender label/address in other mailbox types
			return this.data.from[0]?.label ?? this.data.from[0]?.email ?? '?'
		},

		avatarEmail() {
			// Show first recipients' avatar in a sent mailbox (or undefined when sent to Bcc only)
			if (this.mailbox.specialRole === 'sent') {
				const recipients = [this.data.to, this.data.cc].flat().map(function(recipient) {
					return recipient.email
				})
				return recipients.length > 0 ? recipients[0] : ''
			}

			// Show sender avatar in other mailbox types
			if (this.data.from.length > 0) {
				return this.data.from[0].email
			} else {
				return ''
			}
		},

		showArchiveButton() {
			return this.account.archiveMailboxId !== null
		},

		disableArchiveButton() {
			return this.account.archiveMailboxId !== null
				&& this.account.archiveMailboxId === this.mailbox.databaseId
		},

		showFavoriteIconVariant() {
			return !this.data.flags.flagged
		},

		showImportantIconVariant() {
			return !this.isUnread
		},

		isUnread() {
			return this.mainStore.isEnvelopeUnread(this.data)
		},

		isEncrypted() {
			return this.data.encrypted // S/MIME
				|| (this.data.previewText && isPgpText(this.data.previewText)) // PGP/Mailvelope
		},

		isImportant() {
			return this.mainStore
				.getEnvelopeTags(this.data.databaseId)
				.some((tag) => tag.imapLabel === '$label1')
		},

		tags() {
			let tags = this.mainStore.getEnvelopeExposedTags(this.data.databaseId)

			// Don't show follow-up tag in unified mailbox as it has its own section at the top
			if (this.mailbox.isUnified) {
				tags = tags.filter((tag) => tag.imapLabel !== FOLLOW_UP_TAG_LABEL)
			}

			return tags
		},

		attachments() {
			return this.data.attachments.filter((e) => e.fileName && e.fileName.length > 0).slice(0, this.possibleAttachmentsCount)
		},

		remainingAttachements() {
			return this.data.attachments.length - this.attachments.length
		},

		draggableLabel() {
			let label = this.data.subject
			const sender = this.data.from[0]?.label ?? this.data.from[0]?.email
			if (sender) {
				label += ` (${sender})`
			}
			return label
		},

		isDraggable() {
			return mailboxHasRights(this.mailbox, 'te')
		},

		/**
		 * Subject of envelope or "No Subject".
		 *
		 * @return {string}
		 */
		subjectForSubtitle() {
			const subject = this.data.subject || this.t('mail', 'No subject')
			if (this.draft) {
				return this.t('mail', '{markup-start}Draft:{markup-end} {subject}', {
					'markup-start': '<em>',
					'markup-end': '</em>',
					subject: escapeHtml(subject),
				}, {
					escape: false,
				})
			}
			return escapeHtml(subject)
		},

		storeActions() {
			return this.mainStore.getQuickActions()
		},

		/**
		 * Link to download the whole message (.eml).
		 *
		 * @return {string}
		 */
		exportMessageLink() {
			return generateUrl('/apps/mail/api/messages/{id}/export', {
				id: this.data.databaseId,
			})
		},

		hasSeenAcl() {
			return mailboxHasRights(this.mailbox, 's')
		},

		hasArchiveAcl() {
			const hasDeleteSourceAcl = () => {
				return mailboxHasRights(this.mailbox, 'te')
			}
			const hasCreateDestinationAcl = () => {
				return mailboxHasRights(this.archiveMailbox, 'i')
			}
			return hasDeleteSourceAcl() && hasCreateDestinationAcl()
		},

		hasDeleteAcl() {
			return mailboxHasRights(this.mailbox, 'te')
		},

		hasWriteAcl() {
			return mailboxHasRights(this.mailbox, 'w')
		},

		archiveMailbox() {
			return this.mainStore.getMailbox(this.account.archiveMailboxId)
		},

		tasksEnabled() {
			return this.mainStore.getTaskCalendarsForCurrentUser.length > 0
		},

		isSnoozedMailbox() {
			return this.mailbox.databaseId === this.account.snoozeMailboxId
		},

		reminderOptions() {
			const currentDateTime = moment()

			// Same day 18:00 PM (hidden if after 17:00 PM now)
			const laterTodayTime = (currentDateTime.hour() < 17)
				? moment().hour(18)
				: null

			// Tomorrow 08:00 AM
			const tomorrowTime = moment().add(1, 'days').hour(8)

			// Saturday 08:00 AM (hidden if Friday, Saturday or Sunday now)
			const thisWeekendTime = (currentDateTime.day() > 0 && currentDateTime.day() < 5)
				? moment().day(6).hour(8)
				: null

			// Next Monday 08:00 AM (hidden if Sunday now)
			const nextWeekTime = (currentDateTime.day() !== 0)
				? moment().add(1, 'weeks').day(1).hour(8)
				: null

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

		filteredQuickActions() {
			const filteredQuickActions = []
			const quickActions = this.mainStore.getQuickActions().filter((action) => action.accountId === this.data.accountId)
			for (const action of quickActions) {
				const check = action.actionSteps.every((step) => {
					if (['markAsSpam', 'applyTag', 'removeTags', 'markAsImportant', 'markAsFavorite'].includes(step.name) && !this.hasWriteAcl) {
						return false
					}
					if (['markAsRead', 'markAsUnread'].includes(step.name) && !this.hasSeenAcl) {
						return false
					}
					if (['moveThread', 'deleteThread'].includes(step.name) && !this.hasDeleteAcl) {
						return false
					}
					return true
				})
				if (check) {
					filteredQuickActions.push({
						...action,
					})
				}
			}
			return filteredQuickActions
		},

		showFollowUpHeader() {
			const tags = this.mainStore.getEnvelopeTags(this.data.databaseId)
			return tags.some((tag) => tag.imapLabel === FOLLOW_UP_TAG_LABEL)
		},

		replyButtonLabel() {
			if (this.showFollowUpHeader) {
				return t('mail', 'Follow up')
			}

			if (this.hasMultipleRecipients) {
				return t('mail', 'Reply all')
			}

			return t('mail', 'Reply')
		},
	},

	watch: {
		compactMode(enabled) {
			if (enabled) {
				this.hoveringAvatar = false
			}
		},
	},

	mounted() {
		this.onWindowResize()
		window.addEventListener('resize', this.onWindowResize)
	},

	beforeUnmount() {
		window.removeEventListener('resize', this.onWindowResize)
	},

	methods: {
		tagTextColor,
		translateTagDisplayName,
		setSelected(value) {
			if (this.selected !== value) {
				this.$emit('update:selected', value)
			}
		},

		formatted() {
			const date = new Date(this.data.dateInt * 1000)
			return this.dateGrouped ? groupedRelativeDatetime(date) : flatRelativeDatetime(date)
		},

		countPossibleAttachements() {
			const container = this.$refs.component?.$el?.querySelector('.list-item-content')
			if (!container) {
				return 0 // or a default value
			}
			const tagsWidth = Array.from(container.querySelectorAll('.tag-group') ?? [])
				.reduce((total, tag) => total + tag.clientWidth, 0)
			const detailsWidth = container.querySelector('.list-item-content__inner__details')?.clientWidth ?? 0
			const availableWidth = (container.clientWidth ?? 0) - detailsWidth - tagsWidth - 30 // 30px for the extra (+n) indicator

			const attachmentSize = 140 + 4 // min-width + gap
			this.possibleAttachmentsCount = Math.min(3, Math.floor(availableWidth / attachmentSize))
		},

		async executeQuickAction(action) {
			this.closeQuickActionsMenu()
			this.quickActionLoading = true
			try {
				for (const step of action.actionSteps) {
					switch (step.name) {
						case 'markAsSpam':
							if (this.layoutMessageViewThreaded) {
								await this.onMarkThreadAsSpam()
							} else if (!this.mainStore.isEnvelopeJunk(this.data)) {
								await this.onToggleJunk()
							}
							break
						case 'applyTag':
							if (step?.tagId) {
								await this.setTag(step.tagId)
							} else {
							// usually happens when the tag was deleted in the meantime
								showWarning(t('mail', 'Could not apply tag, configured tag not found'))
							}
							break
						case 'removeTags':
							await this.removeTags()
							break
						case 'markAsImportant':
							if (!this.isImportant) {
								if (this.layoutMessageViewThreaded) {
									this.onToggleImportantThread()
								} else {
									this.onToggleImportant()
								}
							}
							break
						case 'markAsFavorite':
							if (!this.data.flags.flagged) {
								if (this.layoutMessageViewThreaded) {
									this.onToggleFlaggedThread()
								} else {
									this.onToggleFlagged()
								}
							}
							break
						case 'markAsRead':
							await this.mainStore.setThreadSeen({ envelope: this.data, seen: true })
							break
						case 'markAsUnread':
							await this.mainStore.setThreadSeen({ envelope: this.data, seen: false })
							break
						case 'moveThread':
							if (step.mailboxId) {
								await this.moveThread(step.mailboxId)
							} else {
							// usually happens when the mailbox was deleted in the meantime
								showWarning(t('mail', 'Could not move thread, destination mailbox not found'))
							}
							break
						case 'deleteThread':
							this.onDelete()
							break
						default:
							logger.warn(`Unknown quick action step type: ${step.type}`)
					}
				}
			} catch (error) {
				logger.error('Could not execute quick action', error)
				showError(t('mail', 'Could not execute quick action'))
				this.quickActionLoading = false
				return
			}
			showSuccess(t('mail', 'Quick action executed'))
			this.quickActionLoading = false
		},

		async setTag(tagId) {
			const tag = this.mainStore.getTag(tagId)
			const threadEnvelopes = this.layoutMessageViewThreaded
				? this.mainStore.getEnvelopesByThreadRootId(this.data.accountId, this.data.threadRootId)
				: [this.data]
			if (!tag) {
				showWarning(t('mail', 'Could not apply tag, configured tag not found'))
				return
			}
			for (const envelope of threadEnvelopes) {
				await this.mainStore.addEnvelopeTag({ envelope, imapLabel: tag.imapLabel })
			}
		},

		async removeTags() {
			const threadEnvelopes = this.layoutMessageViewThreaded
				? this.mainStore.getEnvelopesByThreadRootId(this.data.accountId, this.data.threadRootId)
				: [this.data]
			for (const envelope of threadEnvelopes) {
				const tags = this.mainStore.getEnvelopeExposedTags(envelope.databaseId)
				for (const tag of tags) {
					if (tag.imapLabel !== FOLLOW_UP_TAG_LABEL) {
						await this.mainStore.removeEnvelopeTag({ envelope, imapLabel: tag.imapLabel })
					}
				}
			}
		},

		unselect() {
			if (this.selected) {
				this.$emit('update:selected', false)
			}
		},

		toggleSelected() {
			this.$emit('update:selected', !this.selected)
		},

		async onClick(event) {
			if (!event.ctrlKey && this.draft && !event.defaultPrevented) {
				await this.mainStore.startComposerSession({
					data: {
						...this.data,
						draftId: this.data.databaseId,
					},
					templateMessageId: this.data.databaseId,
				})
			}
		},

		onSelectMultiple() {
			this.$emit('selectMultiple')
		},

		onCompactCheckboxClick(event) {
			if (!event.shiftKey) {
				return
			}

			event.stopPropagation()
			event.preventDefault()
			this.onSelectMultiple()
		},

		onToggleImportant() {
			this.mainStore.toggleEnvelopeImportant(this.data)
		},

		onToggleImportantThread() {
			const threadEnvelopes = this.layoutMessageViewThreaded
				? this.mainStore.getEnvelopesByThreadRootId(this.data.accountId, this.data.threadRootId)
				: [this.data]
			threadEnvelopes.forEach((envelope) => {
				this.mainStore.toggleEnvelopeImportant(envelope)
			})
		},

		onToggleFlagged() {
			this.mainStore.toggleEnvelopeFlagged(this.data)
		},

		onToggleFlaggedThread() {
			const threadEnvelopes = this.layoutMessageViewThreaded
				? this.mainStore.getEnvelopesByThreadRootId(this.data.accountId, this.data.threadRootId)
				: [this.data]
			threadEnvelopes.forEach((envelope) => {
				this.mainStore.toggleEnvelopeFlagged(envelope)
			})
		},

		async onToggleSeen() {
			await this.mainStore.setThreadSeen({ envelope: this.data })
		},

		async onMarkThreadAsSpam() {
			const threadEnvelopes = this.layoutMessageViewThreaded
				? this.mainStore.getEnvelopesByThreadRootId(this.data.accountId, this.data.threadRootId)
				: [this.data]
			threadEnvelopes.forEach(async (envelope) => {
				if (this.mainStore.isEnvelopeJunk(envelope)) {
					return
				}

				const removeEnvelope = await this.mainStore.moveEnvelopeToJunk(envelope)

				if (this.isImportant) {
					await this.mainStore.toggleEnvelopeImportant(envelope)
				}

				if (!envelope.flags.seen) {
					await this.mainStore.toggleEnvelopeSeen({ envelope })
				}

				/**
				 * moveEnvelopeToJunk returns true if the envelope should be moved to a different mailbox.
				 *
				 * Our backend (MessageMapper.move) implemented move as copy and delete.
				 * The message is copied to another mailbox and gets a new UID; the message in the current folder is deleted.
				 *
				 * Trigger the delete event here to open the next envelope and remove the current envelope from the list.
				 * The delete event bubbles up to Mailbox.onDelete to the actual implementation.
				 *
				 * In Mailbox.onDelete, fetchNextEnvelopes requires the current envelope to find the next envelope.
				 * Therefore, it must run before removing the envelope.
				 */

				if (removeEnvelope) {
					this.$emit('delete', envelope)
				}

				await this.mainStore.toggleEnvelopeJunk({
					envelope,
					removeEnvelope,
				})
			})
		},

		async onToggleJunk() {
			const removeEnvelope = await this.mainStore.moveEnvelopeToJunk(this.data)

			if (this.isImportant) {
				await this.mainStore.toggleEnvelopeImportant(this.data)
			}

			if (!this.data.flags.seen) {
				await this.mainStore.toggleEnvelopeSeen({ envelope: this.data })
			}

			/**
			 * moveEnvelopeToJunk returns true if the envelope should be moved to a different mailbox.
			 *
			 * Our backend (MessageMapper.move) implemented move as copy and delete.
			 * The message is copied to another mailbox and gets a new UID; the message in the current folder is deleted.
			 *
			 * Trigger the delete event here to open the next envelope and remove the current envelope from the list.
			 * The delete event bubbles up to Mailbox.onDelete to the actual implementation.
			 *
			 * In Mailbox.onDelete, fetchNextEnvelopes requires the current envelope to find the next envelope.
			 * Therefore, it must run before removing the envelope.
			 */

			if (removeEnvelope) {
				await this.$emit('delete', this.data.databaseId)
			}

			await this.mainStore.toggleEnvelopeJunk({
				envelope: this.data,
				removeEnvelope,
			})
		},

		async onDelete() {
			// Remove from selection first
			this.setSelected(false)
			// Delete
			this.$emit('delete', this.data.databaseId)

			try {
				if (this.layoutMessageViewThreaded) {
					await this.mainStore.deleteThread({
						envelope: this.data,
					})
				} else {
					await this.mainStore.deleteMessage({
						id: this.data.databaseId,
					})
				}
			} catch (error) {
				showError(await matchError(error, {
					[NoTrashMailboxConfiguredError.getName()]() {
						return t('mail', 'No trash folder configured')
					},
					default(error) {
						logger.error('could not delete message', error)
						return t('mail', 'Could not delete message')
					},
				}))
			}
		},

		showMoreActionOptions() {
			this.snoozeOptions = false
			this.moreActionsOpen = true
		},

		showSnoozeOptions() {
			this.snoozeOptions = true
			this.moreActionsOpen = false
		},

		closeMoreAndSnoozeOptions() {
			this.snoozeOptions = false
			this.moreActionsOpen = false
		},

		showQuickActionsMenu() {
			this.snoozeOptions = false
			this.moreActionsOpen = false
			this.quickActionMenu = true
		},

		closeQuickActionsMenu() {
			this.quickActionMenu = false
		},

		async onArchive() {
			// Remove from selection first
			this.setSelected(false)
			// Archive
			this.$emit('archive', this.data.databaseId)

			try {
				if (this.layoutMessageViewThreaded) {
					await this.mainStore.moveThread({
						envelope: this.data,
						destMailboxId: this.account.archiveMailboxId,
					})
				} else {
					await this.mainStore.moveMessage({
						id: this.data.databaseId,
						destMailboxId: this.account.archiveMailboxId,
					})
				}
			} catch (error) {
				logger.error('could not archive message', error)
				showError(t('mail', 'Could not archive message'))
			}
		},

		async onSnooze(timestamp) {
			// Remove from selection first
			this.setSelected(false)

			if (!this.account.snoozeMailboxId) {
				await this.mainStore.createAndSetSnoozeMailbox(this.account)
			}

			try {
				if (this.layoutMessageViewThreaded) {
					await this.mainStore.snoozeThread({
						envelope: this.data,
						unixTimestamp: timestamp / 1000,
						destMailboxId: this.account.snoozeMailboxId,
					})
				} else {
					await this.mainStore.snoozeMessage({
						id: this.data.databaseId,
						unixTimestamp: timestamp / 1000,
						destMailboxId: this.account.snoozeMailboxId,
					})
				}
				showSuccess(t('mail', 'Thread was snoozed'))
			} catch (error) {
				logger.error('could not snooze thread', error)
				showError(t('mail', 'Could not snooze thread'))
			}
		},

		async onUnSnooze() {
			// Remove from selection first
			this.setSelected(false)

			try {
				if (this.layoutMessageViewThreaded) {
					await this.mainStore.unSnoozeThread({
						envelope: this.data,
					})
				} else {
					await this.mainStore.unSnoozeMessage({
						id: this.data.databaseId,
					})
				}
				showSuccess(t('mail', 'Thread was unsnoozed'))
			} catch (error) {
				logger.error('Could not unsnooze thread', error)
				showError(t('mail', 'Could not unsnooze thread'))
			}
		},

		async onOpenEditAsNew() {
			await this.mainStore.startComposerSession({
				templateMessageId: this.data.databaseId,
				data: this.data,
			})
		},

		onOpenMoveModal() {
			this.showMoveModal = true
		},

		onOpenEventModal() {
			this.showEventModal = true
		},

		onMove(envelopeIds) {
			this.$emit('move', envelopeIds)
		},

		async moveThread(destMailboxId) {
			// Emit before the move so the parent can navigate to the adjacent
			// message while the envelope is still in the list
			this.$emit('move', [this.data.databaseId])
			if (this.layoutMessageViewThreaded) {
				await this.mainStore.moveThread({
					envelope: this.data,
					destMailboxId,
				})
			} else {
				await this.mainStore.moveMessage({
					id: this.data.databaseId,
					destMailboxId,
				})
			}
		},

		onCloseMoveModal() {
			this.showMoveModal = false
		},

		onOpenTagModal() {
			this.showTagModal = true
		},

		onCloseTagModal() {
			this.showTagModal = false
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
			const id = this.data.databaseId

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

		getTimestamp(momentObject) {
			return momentObject?.minute(0).second(0).millisecond(0).valueOf() || null
		},

		setCustomSnoozeDateTime(event) {
			this.customSnoozeDateTime = new Date(event.target.value)
		},

		setCustomSnooze() {
			this.onSnooze(this.customSnoozeDateTime.valueOf())
		},

		onWindowResize() {
			const widthOutput = window.innerWidth

			if (widthOutput <= 700) {
				this.overwriteOneLineMobile = true
			} else {
				this.overwriteOneLineMobile = false
			}
			this.countPossibleAttachements()
		},

		onReply(body = '', followUp = false, replySenderOnly = false) {
			this.mainStore.startComposerSession({
				reply: {
					mode: (this.hasMultipleRecipients && !replySenderOnly) ? 'replyAll' : 'reply',
					data: this.data,
					smartReply: body,
					followUp,
				},
			})
		},
	},
}
</script>

<style lang="scss" scoped>
.envelope {
	&__subtitle {
		display: flex;
		overflow: hidden;
		text-overflow: ellipsis;
		white-space: nowrap;
		align-items: center;
		&__subject {
			flex: 1;
			overflow: hidden;
			text-overflow: ellipsis;
			white-space: nowrap;
			line-height: var(--default-line-height);
			&__text {
				&.draft {
					line-height: 130%;
					/* deep because there is no data attribute for the em rendered from JS output */
					:deep(em) {
						font-style: italic;
					}
				}
			}
		}
		&--compact-wrapper {
			display: flex;
			align-items: center;
		}
	}
	&__preview-text {
		color: var(--color-text-maxcontrast);
		overflow: hidden;
		font-weight: initial;
		max-height: calc(var(--default-font-size) * var(--default-line-height) * 2);

		/* Weird CSS hacks to make text ellipsize without white-space: nowrap */
		display: -webkit-box;
		-webkit-line-clamp: 2;
		-webkit-box-orient: vertical;

		&__icon {
			display: inline;
		}
	}

	&__recipient-row {
		display: flex;
		align-items: center;
		min-width: 0;
	}

	&__recipient-text {
		min-width: 0;
		overflow: hidden;
		text-overflow: ellipsis;
		white-space: nowrap;
	}
}

.list-item {
	&__wrapper {
		&--active {
			div:not(.compact-checkbox-wrapper, .compact-checkbox-wrapper *),
			:deep(.list-item-content__inner__details__details) {
				color: var(--color-primary-element-text) !important;
			}
		}

		&:deep() {
			list-style: none;
		}
	}
}

.icon-important {
	:deep(path) {
		fill: var(--color-primary);
		stroke: var(--color-main-background);
		stroke-width: 2;
	}
	.list-item:hover &,
	.list-item:focus & {
		:deep(path) {
			stroke: var(--color-background-dark);
		}
	}

	// In message list, but not the one in the action menu
	&.app-content-list-item-star {
		background-image: none;
		inset-inline-start: 1px;
		top: 8px;
		opacity: 1;
	}
}

.important-one-line.app-content-list-item-star:deep() {
	top: 4px !important;
	inset-inline-start: 2px;
}

.list-item-style:not(.seen) {
	font-weight: bold;
}

.junk-icon-style {
	opacity: .2;
	display: flex;
	top: 32px;
	inset-inline-start: 32px;
	background-size: 16px;
	height: 20px;
	width: 20px;
	margin: 0;
	padding: 0;
	position: absolute;
	z-index: 2;
	&:hover {
		opacity: .1;
	}
}

.one-line.junk-icon-style {
	top: 36px;
}

:deep(.action--primary) {
	.material-design-icon {
		margin-bottom: -14px;
	}
}

.tag-group {
	display: inline-block;
	border-radius: var(--border-radius-pill);
	position: relative;
	margin-inline-end: 1px;
	overflow: hidden;
	text-overflow: ellipsis;

	&__label {
		margin: 0 7px;
		position: relative;
		z-index: 2;
		font-size: calc(var(--default-font-size) * 0.8);
		font-weight: bold;
		padding-inline: 2px;
		white-space: nowrap;
	}

	&__bg {
		position: absolute;
		width: 100%;
		height: 100%;
		top: 0;
		inset-inline-start: 0;
		opacity: 15%;
	}
}

.icon-important.app-content-list-item-star:deep() {
	position: absolute;
	top: 3px;
	z-index: 1;
	stroke: var(--color-main-background);
	stroke-width: 2;
}

.app-content-list-item-star.favorite-icon-style {
	display: inline-block;
	position: absolute;
	top: 3px;
	inset-inline-start: 30px;
	cursor: pointer;
	stroke: var(--color-main-background);
	stroke-width: 2;
	z-index: 1;
	&:hover {
		opacity: .4;
	}
}

.one-line.favorite-icon-style {
	top: 3px;
	inset-inline-start: 31px;
}

.seen-icon-style,
.attachment-icon-style  {
	opacity: .6;
	display: inline-flex;
	align-items: center;
	margin-inline-end: 5px;
}

:deep(.list-item__anchor) {
	margin-top: 6px;
	margin-bottom: 6px;
}

.line-two.one-line {
	display: flex;
	overflow: hidden;
	align-items: center;
	text-overflow: ellipsis;
	white-space: nowrap;
}

.envelope__subtitle__subject.one-line {
	display: flex;
	align-items: center;
	height: calc(var(--default-font-size) * var(--default-line-height));
}

.envelope__subtitle__subject__text.one-line {
	max-width: 300px;
	display: inline-block;
	text-overflow: ellipsis;
	overflow: hidden;
}

.app-content-list-item-avatar-selected {
	background-color: var(--color-primary-element);
	color: var(--color-primary-element-text);
	border-radius: 32px;
	&:hover {
		background-color: var(--color-primary-element);
		color: var(--color-primary-element-text);
		border-radius: 32px;
	}
}

.hover-active {
	&:hover {
		color: var(--color-primary-hover);
		background-color: var(--color-primary-light-hover);
		border-radius: 32px;
	}
}

.hovering-status {
	height: calc(var(--default-grid-baseline) * 10);
	width: calc(var(--default-grid-baseline) * 10);
	display: flex;
	align-items: center;
	justify-content: center;
}

.avatar-select-wrapper {
	display: flex;
	align-items: center;
	justify-content: center;
}

.check-icon {
	border-radius: 32px;
	width: calc(var(--default-grid-baseline) * 10);
	height: calc(var(--default-grid-baseline) * 10);
	display: flex;
	align-items: center;
	justify-content: center;
}

.list-item--compact {
	.envelope__subtitle__subject {
		margin-inline-start: 0;
		flex: 1;
		min-width: 0;
	}

	.envelope__subtitle {
		display: flex;
		align-items: center;
		padding-inline-start: 0;
	}
}

.compact-subject-icons {
	display: flex;
	align-items: center;
	flex-shrink: 0;
}

.recipient-icon {
	flex: 0 0 auto;
	margin-inline-end: 6px;
}

// Same look as the tags of a message
.envelope__account-label {
	position: relative;
	flex: 0 1 auto;
	min-width: calc(var(--default-clickable-area) * 1.5);
	margin-inline-start: calc(var(--default-grid-baseline) * 2);
	border-radius: var(--border-radius-pill);
	overflow: hidden;
	line-height: normal;

	&--dot {
		flex: none;
		min-width: 0;
		width: calc(var(--default-grid-baseline) * 2);
		height: calc(var(--default-grid-baseline) * 2);
	}
}

.envelope__account-label-bg {
	position: absolute;
	inset: 0;
	opacity: 15%;

	.envelope__account-label--dot & {
		opacity: 100%;
	}
}

.envelope__account-label-text {
	position: relative;
	display: block;
	overflow: hidden;
	padding-inline: calc(var(--default-grid-baseline) * 2);
	font-size: calc(var(--default-font-size) * 0.8);
	font-weight: bold;
	text-overflow: ellipsis;
	white-space: nowrap;
}

.list-item__wrapper--active :deep(.compact-checkbox .checkbox-radio-switch__content) {
	background-color: var(--color-primary-element-text) !important;
	color: var(--color-primary-element) !important;
}
</style>
