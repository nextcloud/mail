<!--
  - SPDX-FileCopyrightText: 2018 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<div class="attachment" :class="{ 'message-attachment--can-preview': canPreview }">
		<div class="mail-attachment-img--wrapper" @click="$emit('open', $event)">
			<img
				v-if="isImage"
				class="mail-attached-image"
				:src="url">
			<img v-else class="attachment-icon" :src="mimeUrl">
		</div>
		<div class="mail-attached--content" @click="$emit('open', $event)">
			<span
				class="attachment-name"
				:title="label">{{ name }}
			</span>
			<span class="attachment-size">{{ humanReadable(size) }}</span>
		</div>
		<NcActions :boundariesElement="boundariesElement">
			<template v-if="!showCalendarPopover">
				<NcActionButton
					v-if="isCalendarEvent"
					class="attachment-import calendar"
					@click.stop="openCalendarPopover">
					<template #icon>
						<IconAdd :size="20" />
					</template>
					{{ t('mail', 'Import into calendar') }}
				</NcActionButton>
				<NcActionButton
					class="attachment-download"
					:closeAfterClick="true"
					@click="download">
					<template #icon>
						<IconDownload :size="20" />
					</template>
					{{ t('mail', 'Download attachment') }}
				</NcActionButton>
				<NcActionButton
					class="attachment-save-to-cloud"
					:disabled="savingToCloud"
					:closeAfterClick="true"
					@click="saveToCloud">
					<template #icon>
						<IconSave v-if="!savingToCloud" :size="20" />
						<NcLoadingIcon v-else-if="savingToCloud" :size="20" />
					</template>
					{{ t('mail', 'Save to Files') }}
				</NcActionButton>
			</template>
			<template v-else>
				<NcActionButton @click="closeCalendarPopover">
					<template #icon>
						<IconArrow :size="20" />
					</template>
					{{ t('mail', 'Go back') }}
				</NcActionButton>
				<NcActionButton
					v-for="entry in calendarMenuEntries"
					:key="entry.text"
					@click="entry.action">
					{{ entry.text }}
				</NcActionButton>
				<NcActionText v-if="calendarMenuEntries.length === 0">
					{{ t('mail', 'None of your calendars can store events') }}
				</NcActionText>
			</template>
		</NcActions>
	</div>
</template>

<script>

import { showError, showSuccess } from '@nextcloud/dialogs'
import { formatFileSize } from '@nextcloud/files'
import { t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import escapeHtml from 'escape-html'
import { mapStores } from 'pinia'
import NcActionButton from '@nextcloud/vue/components/NcActionButton'
import NcActions from '@nextcloud/vue/components/NcActions'
import NcActionText from '@nextcloud/vue/components/NcActionText'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import IconArrow from 'vue-material-design-icons/ArrowLeft.vue'
import IconSave from 'vue-material-design-icons/FolderOutline.vue'
import IconAdd from 'vue-material-design-icons/Plus.vue'
import IconDownload from 'vue-material-design-icons/TrayArrowDown.vue'
import Logger from '../logger.js'
import { downloadAttachment, saveAttachmentToFiles } from '../service/AttachmentService.js'
import { importCalendarEvent } from '../service/DAVService.js'
import useMainStore from '../store/mainStore.js'
import { pickFolder } from '../util/filePicker.js'

/**
 * RFC 4791 section 5.3.2.1, answered by Nextcloud 33.0.7, 34.0.2 and later.
 * Older servers fail without it and keep the generic error.
 *
 * @param {Error} error the error of the failed PUT
 * @return {boolean}
 */
function isUidConflict(error) {
	const response = error?.response
	return response?.status === 409
		&& typeof response.data === 'string'
		&& response.data.includes('no-uid-conflict')
}

export default {
	name: 'MessageAttachment',
	components: {
		NcActions,
		NcActionButton,
		NcActionText,
		IconAdd,
		IconArrow,
		NcLoadingIcon,
		IconSave,
		IconDownload,
	},

	props: {
		id: {
			type: String,
			required: true,
		},

		messageId: {
			type: Number,
			required: true,
		},

		fileName: {
			type: String,
			default: t('mail', 'Unnamed'),
			required: false,
		},

		url: {
			type: String,
			required: true,
		},

		size: {
			type: Number,
			required: true,
		},

		mime: {
			type: String,
			required: true,
		},

		mimeUrl: {
			type: String,
			required: true,
		},

		isImage: {
			type: Boolean,
			default: false,
		},

		isCalendarEvent: {
			type: Boolean,
			default: false,
		},

		canPreview: {
			type: Boolean,
			default: false,
		},
	},

	emits: ['open'],

	data() {
		return {
			savingToCloud: false,
			showCalendarPopover: false,
		}
	},

	computed: {
		...mapStores(useMainStore),

		name() {
			if (this.mime === 'message/rfc822') {
				return t('mail', 'Embedded message')
			}
			return this.fileName
		},

		label() {
			if (this.mime === 'message/rfc822') {
				return t('mail', 'Embedded message') + ' (' + formatFileSize(this.size) + ')'
			}
			return this.fileName + ' (' + formatFileSize(this.size) + ')'
		},

		calendarMenuEntries() {
			return this.mainStore.getEventCalendarsForCurrentUser.map((cal) => {
				return {
					text: cal.displayname,
					action: this.importCalendar(cal),
				}
			})
		},

		boundariesElement() {
			return document.querySelector('#content-vue')
		},
	},

	mounted() {
		document.addEventListener('click', this.handleClickOutside)
	},

	beforeUnmount() {
		document.removeEventListener('click', this.handleClickOutside)
	},

	methods: {
		handleClickOutside(event) {
			if (!this.showCalendarPopover) {
				return
			}

			if (this.$el && !this.$el.contains(event.target)) {
				this.closeCalendarPopover()
			}
		},

		humanReadable(size) {
			return formatFileSize(size)
		},

		async saveToCloud() {
			let path
			try {
				path = await pickFolder(t('mail', 'Choose a folder to store the attachment in'))
			} catch (error) {
				Logger.debug('file picker closed without picking a folder', { error })
				return
			}

			this.savingToCloud = true
			try {
				const saved = await saveAttachmentToFiles(this.messageId, this.id, path)
				Logger.info('saved')

				const savedText = t('mail', 'Attachment saved to Files')
				const savedFiles = Array.isArray(saved) ? saved.filter((file) => file?.fileId !== null && file?.fileId !== undefined) : []
				if (savedFiles.length === 0) {
					showSuccess(savedText)
					return
				}

				const goToFilesText = t('mail', 'Go to Files')
				const links = savedFiles.map((file) => {
					const fileLocationUrl = generateUrl('/apps/files/files/{fileId}?dir={dir}&openfile=true', {
						fileId: file.fileId,
						dir: file.path,
					})
					return `<p><a href="${escapeHtml(fileLocationUrl)}" target="_blank" rel="noopener noreferrer"><strong><u>${escapeHtml(goToFilesText)}</u></strong></a></p>`
				})

				showSuccess(`<div><p>${escapeHtml(savedText)}</p>${links.join('')}</div>`, {
					isHTML: true,
				})
			} catch (e) {
				Logger.error('not saved', { error: e })
				showError(t('mail', 'Attachment could not be saved'))
			} finally {
				this.savingToCloud = false
			}
		},

		download() {
			window.location = this.url
		},

		openCalendarPopover() {
			this.showCalendarPopover = true
		},

		closeCalendarPopover() {
			this.showCalendarPopover = false
		},

		importCalendar(calendar) {
			return async () => {
				try {
					const data = await downloadAttachment(this.url)
					await importCalendarEvent(calendar.url, data)
					showSuccess(t('mail', 'calendar imported'))
				} catch (error) {
					Logger.error('Could not import event', { error })
					if (isUidConflict(error)) {
						showError(t('mail', 'This event is already in the calendar {calendar}', { calendar: calendar.displayname }))
					} else {
						showError(t('mail', 'Could not create event'))
					}
				} finally {
					this.showCalendarPopover = false
				}
			}
		},
	},
}
</script>

<style lang="scss" scoped>
@use '../../css/variables.scss';

@media screen and (max-width: #{variables.$breakpoint-mobile}) {
	.attachment{
		width: 100% !important;
	}
}

@media screen and (min-width: 1025px) and (max-width: 1500px) {
	.attachment{
		width: calc(50% - 4px)!important;
	}
}

.attachment {
	height: auto;
    display: inline-flex;
    flex-wrap: wrap;
    justify-content: space-between;
	width: calc(33.3334% - 4px);
    margin: 2px;
	padding: 5px;
    position: relative;
    align-items: center;
	flex-grow: 1;

	&:hover {
		border-radius: 6px;
	}
}

.attachment:hover,
.attachment span:hover {
	background-color: var(--color-background-hover);

	&.message-attachment--can-preview * {
		cursor: pointer;
	}
}

.mail-attachment-img--wrapper {
	height: 44px;
	width: 44px;
	overflow: hidden;
	display:flex;
	justify-content: center;
	position: relative;
	border-radius: 6px;

	img {
		transition: 0.3s;
		opacity: 1;
		width: 44px;
		height: 44px;
	}

	.mail-attached-image {
		width: 100px;
	}
}

.mail-attached--content {
	width: calc(100% - 100px);
	display: flex;
    flex-direction: column;
}

.mail-attached-image {
	display: block;
	max-width: 100%;
	border-radius: var(--border-radius);
}

.mail-attached-image:hover {
	opacity: 0.8;
}

.attachment-name {
	display: inline-block;
	width: 100%;
	white-space: nowrap;
	overflow: hidden;
	text-overflow: ellipsis;
	vertical-align: middle;
}

/* show attachment size less prominent */
.attachment-size {
	-ms-filter: 'progid:DXImageTransform.Microsoft.Alpha(Opacity=50)';
	opacity: 0.5;
	font-size: 12px;
	line-height: 14px;
}

.attachment-icon {
	vertical-align: middle;
	text-align: start;
	margin-bottom: 20px;
}

.action-item {
	transition: 0.4s;
}
</style>
