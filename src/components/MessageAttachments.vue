<!--
  - SPDX-FileCopyrightText: 2018 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<div v-if="attachments.length > 0" class="mail-message-attachments" :class="hasNextLine ? 'has-next-line' : ''">
		<div class="mail-message-attachments--wrapper" :class="(hasNextLine === true && isToggled === true) ? 'hide' : ''">
			<div class="attachments">
				<MessageAttachment
					v-for="(attachment, idx) in attachments"
					:id="attachment.id"
					ref="attachments"
					:key="attachment.id"
					:messageId="envelope.databaseId"
					:fileName="attachment.fileName"
					:size="attachment.size"
					:url="attachment.downloadUrl"
					:isImage="attachment.isImage"
					:isCalendarEvent="attachment.isCalendarEvent"
					:mime="attachment.mime"
					:mimeUrl="attachment.mimeUrl"
					:canPreview="downloadAllowed && canPreview(fileInfos[idx])"
					:downloadRestricted="!downloadAllowed"
					@open="downloadAllowed && showViewer(fileInfos[idx])" />
			</div>
		</div>

		<NcButton
			v-if="hasNextLine"
			variant="tertiary"
			size="small"
			:disabled="savingToCloud"
			class="attachment-button"
			@click="isToggled = !isToggled">
			<template #icon>
				<ChevronDown v-if="isToggled" />
				<ChevronUp v-if="!isToggled" />
			</template>
			<span v-if="isToggled">
				{{ n('mail', 'View {count} more attachment', 'View {count} more attachments', (attachments.length - visible), { count: attachments.length - visible }) }}
			</span>
			<span v-else>
				{{ t('mail', 'View fewer attachments') }}
			</span>
		</NcButton>

		<p v-if="moreThanOne && downloadAllowed" class="attachments-button-wrapper">
			<NcButton
				variant="tertiary"
				size="small"
				:disabled="savingToCloud"
				class="attachment-button"
				@click="saveAll">
				<template #icon>
					<CloudDownload v-if="!savingToCloud" />
					<NcLoadingIcon v-else class="spin" />
				</template>
				{{ t('mail', 'Save all to Files') }}
			</NcButton>

			<NcButton
				variant="tertiary"
				size="small"
				class="attachment-button"
				@click="downloadZip">
				<template #icon>
					<Download />
				</template>
				{{ t('mail', 'Download Zip') }}
			</NcButton>
		</p>
	</div>
</template>

<script>
import { showError, showSuccess } from '@nextcloud/dialogs'
import { generateUrl } from '@nextcloud/router'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import ChevronDown from 'vue-material-design-icons/ChevronDown.vue'
import ChevronUp from 'vue-material-design-icons/ChevronUp.vue'
import CloudDownload from 'vue-material-design-icons/CloudDownloadOutline.vue'
import Download from 'vue-material-design-icons/TrayArrowDown.vue'
import MessageAttachment from './MessageAttachment.vue'
import Logger from '../logger.js'
import AttachmentMixin from '../mixins/AttachmentMixin.js'
import { saveAttachmentsToFiles } from '../service/AttachmentService.js'
import { pickFolder } from '../util/filePicker.js'
import { buildSavedMessage, folderLocationUrl } from '../util/savedAttachmentMessage.js'

export default {
	name: 'MessageAttachments',
	components: {
		NcButton,
		MessageAttachment,
		NcLoadingIcon,
		Download,
		CloudDownload,
		ChevronDown,
		ChevronUp,
	},

	mixins: [AttachmentMixin],
	props: {
		envelope: {
			required: true,
			type: Object,
		},

		attachments: {
			type: Array,
			required: true,
		},
	},

	data() {
		return {
			visible: 0,
			savingToCloud: false,
			showPreview: false,
			attachmentImageURL: '',
			hasNextLine: false,
			isToggled: false,
		}
	},

	computed: {

		moreThanOne() {
			return this.attachments.length > 1
		},

		downloadAllowed() {
			return this.envelope.downloadAllowed !== false
		},

		zipUrl() {
			return generateUrl('/apps/mail/api/messages/{id}/attachments', {
				id: this.envelope.databaseId,
			})
		},
	},

	mounted() {
		let prevTop = null
		this.visible = 0
		this.$nextTick(function() {
			if (this.$refs.attachments) {
				this.$refs.attachments.some((attachment, i) => {
					const top = attachment.$el.getBoundingClientRect().top
					if (prevTop !== null && prevTop !== top) {
						this.isToggled = true
						this.hasNextLine = true
						return true
					} else {
						prevTop = top
						this.visible++
					}
					return false
				})
			}
		})
	},

	methods: {

		async saveAll() {
			let path
			try {
				path = await pickFolder(t('mail', 'Choose a folder to store the attachments in'))
			} catch (error) {
				Logger.debug('file picker closed without picking a folder', { error })
				return
			}

			this.savingToCloud = true
			const id = this.envelope.databaseId

			try {
				const saved = await saveAttachmentsToFiles(id, path)
				Logger.info('saved')

				const savedText = t('mail', 'Attachments saved to Files')
				const savedFiles = Array.isArray(saved) ? saved.filter((file) => file?.fileId !== null && file?.fileId !== undefined) : []
				if (savedFiles.length === 0) {
					showSuccess(savedText)
					return
				}

				showSuccess(buildSavedMessage(savedText, t('mail', 'Go to Files'), [folderLocationUrl(savedFiles[0].path ?? path)]), {
					isHTML: true,
				})
			} catch (error) {
				Logger.error('not saved', error)
				showError(t('mail', 'Error while saving attachments'))
			} finally {
				this.savingToCloud = false
			}
		},

		downloadZip() {
			window.location = this.zipUrl
		},
	},
}
</script>

<style lang="scss" scoped>
@use '../../css/variables.scss';

.attachments {
	width: 100%;
    box-sizing: border-box;
    position: relative;
    display: flex;
    flex-wrap: wrap;
    margin: 10px 0;
}

/* show icon + text for Download all button
		as well as when there is only one attachment */
.attachments-button-wrapper {
	text-align: center;
	display: flex;
	align-items: center;
}

.attachment-button {
	color: var(--color-text-maxcontrast);
}

@keyframes spin {
  0% {
    transform: rotate(0deg);
  }
  50% {
    transform: rotate(180deg);
  }
  100% {
    transform: rotate(360deg);
  }
}

.spin {
  animation: spin 1s linear infinite;
}

.mail-message-attachments {
	display:flex;
	flex-wrap: wrap;
	padding: 10px 12px 10px 46px;
	margin-top: 4px;
	margin-bottom: 0;
	position: sticky;
	bottom: -2px;
	background: var(--color-main-background);

	@media (max-width: #{variables.$breakpoint-mobile}) {
        padding: 10px 12px 10px 12px;
		flex-direction: column;
    }
}

.mail-message-attachments--wrapper {
	display:flex;
	width:100%;
	height:auto;
	overflow-y: auto;
	overflow-x: hidden;
	max-height: 60vh;
}

.mail-message-attachments--wrapper.hide {
	display:flex;
	overflow: clip;
	max-height: 70px;
}
</style>
