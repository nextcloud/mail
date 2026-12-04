<!--
  - SPDX-FileCopyrightText: 2018 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<div class="new-message-attachments">
		<div
			v-if="hasNextLine"
			class="new-message-attachments--counter"
			:class="{ 'new-message-attachments--counter--with-errors': hasAttachmentErrors }"
			@click="isToggle = !isToggle">
			<span>
				{{ n('mail', '{count} attachment', '{count} attachments', attachments.length, { count: attachments.length }) }} ({{ formatBytes(totalSizeOfUpload()) }})
			</span>
			<ChevronUp v-if="isToggle" :size="20" />
			<ChevronDown v-if="!isToggle" :size="20" />
		</div>
		<ul
			class="new-message-attachments--list"
			:class="{
				hide: isToggle,
				active: !isToggle && hasNextLine,
			}">
			<ComposerAttachment
				v-for="attachment in attachments"
				ref="attachments"
				:key="attachment.id"
				:attachment="attachment"
				:uploading="uploading"
				@onDeleteAttachment="onDelete(attachment)"
				@preview="onPreviewAttachment" />
		</ul>

		<input
			ref="localAttachments"
			type="file"
			multiple
			style="display: none;"
			@change="onLocalAttachmentSelected">
	</div>
</template>

<script>
import { getRequestToken } from '@nextcloud/auth'
import { getFilePickerBuilder, showError, showWarning } from '@nextcloud/dialogs'
import { formatFileSize } from '@nextcloud/files'
import { n, t } from '@nextcloud/l10n'
import map from 'lodash/fp/map.js'
import prop from 'lodash/fp/prop.js'
import sumBy from 'lodash/fp/sumBy.js'
import trimStart from 'lodash/fp/trimCharsStart.js'
import { reactive } from 'vue'
import ChevronDown from 'vue-material-design-icons/ChevronDown.vue'
import ChevronUp from 'vue-material-design-icons/ChevronUp.vue'
import ComposerAttachment from './ComposerAttachment.vue'
import logger from '../logger.js'
import { uploadLocalAttachment } from '../service/AttachmentService.js'
import { getFileData, getFileDavUrl } from '../service/FileService.js'
import { shareFile } from '../service/FileSharingService.js'

const mimes = [
	'image/gif',
	'image/jpeg',
	'image/pjpeg',
	'image/png',
	'image/webp',
]

export default {
	name: 'ComposerAttachments',
	components: {
		ComposerAttachment,
		ChevronDown,
		ChevronUp,
	},

	props: {
		modelValue: {
			type: Array,
			required: true,
		},

		bus: {
			type: Object,
			required: true,
		},

		uploadSizeLimit: {
			type: Number,
			default: 0,
		},

		accountId: {
			type: Number,
			default: null,
		},
	},

	emits: ['update:modelValue', 'update:blocksSending', 'update:sharingLinks', 'onDeleteAttachment'],

	data() {
		return {
			uploading: false,
			sharingLinks: false,
			uploads: {},
			// this need if we want to pass in value only corrected uploaded files
			attachments: [],
			isToggle: false,
			hasNextLine: false,
		}
	},

	computed: {
		hasAttachmentErrors() {
			return this.attachments.some((attachment) => attachment.error)
		},

		blocksSending() {
			return this.attachments.some((attachment) => attachment.uploading || attachment.error)
		},

		uploadProgress() {
			let uploaded = 0
			let total = 0
			for (const id in this.uploads) {
				uploaded += this.uploads[id].uploaded
				total += this.uploads[id].total
			}
			return ((uploaded / total) * 100).toFixed(1)
		},

		total() {
			let total = 0
			for (const id in this.uploads) {
				total += this.uploads[id].total
			}
			return total
		},

		previewableFilesInfos() {
			return this.attachments
				.filter((attachment) => {
					const mime = attachment?.mime || attachment?.fileType
					return mime
						&& (
							mime.startsWith('image/')
							|| mime.startsWith('video/')
							|| mime.startsWith('audio/')
							|| mime === 'application/pdf'
						)
				})
				.map((attachment) => ({
					filename: attachment?.previewBlobUrl || attachment?.davSource,
					source: attachment?.previewBlobUrl || attachment?.davSource,
					basename: attachment?.fileName,
					mime: attachment?.mime || attachment?.fileType,
					etag: attachment?.etag || 'fixme',
					hasPreview: attachment?.hasPreview || false,
				}))
		},
	},

	watch: {
		attachments: {
			deep: true,
			handler() {
				this.$nextTick(function() {
					let prevTop = null
					this.$refs.attachments.some((attachment, i) => {
						const top = attachment.$el.getBoundingClientRect().top
						if (prevTop !== null && prevTop !== top) {
							if (!this.hasNextLine) {
								this.isToggle = true
								this.hasNextLine = true
							}
							return true
						} else {
							prevTop = top
							if (this.$refs.attachments.length === i + 1) {
								this.hasNextLine = false
								this.isToggle = false
								return true
							}
						}
						return false
					})
				})
			},
		},

		blocksSending(value) {
			this.$emit('update:blocksSending', value)
		},

		sharingLinks(value) {
			this.$emit('update:sharingLinks', value)
		},
	},

	created() {
		this.bus.on('on-add-local-attachment', this.onAddLocalAttachment)
		this.bus.on('on-add-cloud-attachment', this.openAttachementPicker)
		this.bus.on('on-add-message-as-attachment', this.onAddMessageAsAttachment)
		this.bus.on('on-add-local-files', this.addLocalFiles)
		this.modelValue.map((attachment) => {
			this.attachments.push({
				id: attachment.id,
				fileName: attachment.fileName,
				displayName: trimStart('/', attachment.fileName),
				total: attachment.size,
				finished: true,
				sizeString: this.formatBytes(attachment.size),
				imageBlobURL: attachment.isImage ? attachment.downloadUrl : attachment.mimeUrl,
				type: attachment.type,
			})
			return attachment
		})
	},

	methods: {
		filterAttachements(node) {
			const downloadShareAttribute = node.attributes['share-attributes'] ? JSON.parse(node.attributes['share-attributes'])?.find((shareAttribute) => shareAttribute.key === 'download') : undefined
			const downloadPermissions = downloadShareAttribute !== undefined ? downloadShareAttribute.value : true
			return (node.permissions & OC.PERMISSION_READ) && downloadPermissions
		},

		async openAttachementPicker() {
			const picker = getFilePickerBuilder(t('mail', 'Choose a file'))
				.setMultiSelect(true)
				.setFilter(this.filterAttachements)
				.addButton({
					label: t('mail', 'Add as attachment'),
					variant: 'primary',
					callback: this.onAddCloudAttachment,
				})
				.addButton({
					label: t('mail', 'Add as share link'),
					variant: 'primary',
					callback: this.onAddCloudAttachmentLink,
				})
				.build()

			try {
				await picker.pickNodes()
			} catch (error) {
				logger.debug('file picker closed without picking a file', { error })
			}
		},

		onAddLocalAttachment() {
			this.$refs.localAttachments.click()
		},

		emitNewAttachments(attachments) {
			this.$emit('update:modelValue', this.modelValue.concat(attachments))
		},

		totalSizeOfUpload() {
			return Object.values(this.modelValue).reduce((acc, upload) => {
				if (!upload.type === 'local') {
					// Ignore link shares
					return acc
				}

				return acc + upload.size
			}, 0)
		},

		onLocalAttachmentSelected(e) {
			return this.addLocalFiles(Array.from(e.target.files))
		},

		async addLocalFiles(files) {
			this.uploading = true
			// BUG - if choose again - progress lost/ move to complete()
			this.uploads = {}

			const toUpload = sumBy(prop('size'), Object.values(files))
			const newTotal = toUpload + this.totalSizeOfUpload()
			logger.debug('checking upload size limit', {
				existingUploads: this.totalSizeOfUpload(),
				toUpload,
				limit: this.uploadSizeLimit,
				newTotal,
			})
			if (this.uploadSizeLimit && newTotal > this.uploadSizeLimit) {
				this.showAttachmentFileSizeWarning(files.length)
				this.uploading = false
				return
			}

			const progress = (id) => (prog, uploaded) => {
				this.uploads[id].uploaded = uploaded
				this.attachments.map((item, i) => {
					if (item.displayName === id) {
						this.attachments[i].progress = uploaded
						this.changeProgress(item, uploaded)
					}
					return item
				})
			}
			// TODO bug: cancel axios on close or delete attachment
			const promises = map(async (file) => {
				const controller = new AbortController()
				const attachment = reactive({
					fileName: file.name,
					fileType: file.type,
					imageBlobURL: this.generatePreview(file),
					previewBlobUrl: this.generatePreviewBlobUrl(file),
					displayName: trimStart('/', file.name),
					progress: null,
					percent: 0,
					total: file.size,
					finished: false,
					error: false,
					uploading: true,
					hasPreview: false,
					type: 'local',
					controller,
				})
				this.attachments.push(attachment)

				this.uploads[file.name] = {
					total: file.size,
					uploaded: 0,
				}
				try {
					const { id } = await uploadLocalAttachment(file, this.accountId, progress(file.name), controller)
					logger.info('local attachment uploaded', { file, id })

					attachment.id = id

					this.emitNewAttachments([{
						fileName: file.name,
						displayName: trimStart('/', file.name),
						id,
						size: file.size,
						type: 'local',
					}])
				} catch (error) {
					if (controller.signal.aborted) {
						return
					}
					logger.error('Could not upload file', { file, error })
					attachment.error = true
					showError(t('mail', 'Could not upload {fileName}', { fileName: file.name }))
				} finally {
					attachment.uploading = false
				}
			}, files)

			await Promise.all(promises)
			this.uploading = false
		},

		async onAddCloudAttachment(nodes) {
			try {
				const paths = nodes.map((node) => node.path)
				this.cloudAttachement = false
				// maybe fiiled front with placeholder loader...?
				const filesFromCloud = await Promise.all(paths.map(getFileData))

				const sum = filesFromCloud.reduce((sum, item) => {
					return sum + item.size
				}, 0)

				const newTotal = sum + this.totalSizeOfUpload()

				if (this.uploadSizeLimit && newTotal > this.uploadSizeLimit) {
					this.showAttachmentFileSizeWarning(paths.length)

					return
				}

				this.emitNewAttachments(paths.map((name, i) => {
					const _cloudFile = {
						fileName: name,
						displayName: trimStart('/', name),
						type: 'cloud',
						size: filesFromCloud[i].size,

					}

					const _toAttachmentData = {
						finished: true,
						imageBlobURL: this.generatePreview(_cloudFile),
						total: filesFromCloud[i].size,
						sizeString: this.formatBytes(filesFromCloud[i].size),
						hasPreview: filesFromCloud[i]['has-preview'],
						// don't know, may be it will be conflict if cloud & local has equal IDs?
						id: filesFromCloud[i].fileid,
						uploaded: 0,
						mime: filesFromCloud[i].getcontenttype,
						etag: filesFromCloud[i].getetag,
						davSource: getFileDavUrl(name),

					}

					this.attachments.push(Object.assign(_toAttachmentData, _cloudFile))

					return _cloudFile
				}))
			} catch (error) {
				logger.error('could not choose a file as attachment', { error })
			}
		},

		async onAddCloudAttachmentLink(nodes) {
			this.sharingLinks = true
			try {
				const links = []
				for (const node of nodes) {
					try {
						const url = await shareFile(node.path, getRequestToken())
						links.push(`<a href="${url}">${url}</a>`)
					} catch (error) {
						logger.error('could not share a file as attachment link', { error })
					}
				}

				if (links.length > 0) {
					this.appendToBodyAtCursor(links.join('<br>'))
				}
			} finally {
				this.sharingLinks = false
			}
		},

		/**
		 * Add a forwarded message as an attachment
		 *
		 * @param {object} data Payload
		 * @param {number} data.id Database id of the message to forward as an attachment
		 * @param {string} data.fileName File name of the attachment
		 */
		onAddMessageAsAttachment({ id, fileName }) {
			const attachment = {
				type: 'message',
				id,
				fileName,
			}
			this.attachments.push({
				...attachment,
				finished: true,
			})
			this.emitNewAttachments([attachment])
		},

		showAttachmentFileSizeWarning(num) {
			showWarning(n(
				'mail',
				'The attachment exceed the allowed attachments size of {size}. Please share the file via link instead.',
				'The attachments exceed the allowed attachments size of {size}. Please share the files via link instead.',
				num,
				{
					size: formatFileSize(this.uploadSizeLimit),
				},
			))
		},

		onDelete(attachment) {
			// If the attachment is still uploading, abort the upload
			if (!attachment.finished && attachment.controller) {
				attachment.controller.abort()
			}

			if (attachment.previewBlobUrl) {
				URL.revokeObjectURL(attachment.previewBlobUrl)
			}

			const val = {
				fileName: attachment.fileName,
				displayName: attachment.displayName,
				id: attachment.id,
				size: attachment.total,
				type: attachment.type,
			}

			this.attachments = this.attachments.filter((a) => a !== attachment)

			this.$emit(
				'update:modelValue',
				this.modelValue.filter((a) => {
					if (val.type === 'cloud') {
						return a.fileName !== val.fileName
					} else {
						return a.id !== val.id
					}
				}),
			)

			const updatedUploads = Object.keys(this.uploads)
				.filter((fileName) => fileName !== attachment.fileName)
				.reduce((acc, fileName) => {
					acc[fileName] = this.uploads[fileName]
					return acc
				}, {})

			this.uploads = updatedUploads

			this.$emit('onDeleteAttachment', attachment)
		},

		appendToBodyAtCursor(toAppend) {
			this.bus.emit('append-to-body-at-cursor', toAppend)
		},

		formatBytes(bytes, decimals = 2) {
			if (bytes === 0) {
				return '0 B'
			}
			const k = 1024
			const dm = decimals < 0 ? 0 : decimals
			const sizes = ['B', 'KB', 'MB', 'GB', 'TB', 'PB', 'EB', 'ZB', 'YB']
			const i = Math.floor(Math.log(bytes) / Math.log(k))
			return parseFloat((bytes / Math.pow(k, i)).toFixed(dm)) + ' ' + sizes[i]
		},

		changeProgress(item, progress) {
			this.attachments.map((attachment, i) => {
				if (item.fileName === attachment.fileName) {
					if (!attachment.finished) {
						const _progress = progress <= attachment.total ? progress : attachment.total
						attachment.progress = _progress
						attachment.sizeString = this.formatBytes(_progress)
						attachment.percent = ((_progress / attachment.total) * 100).toFixed(1)
						if (item.total <= _progress) {
							attachment.finished = true
						}
					}
				}
				return attachment
			})
		},

		generatePreview(file) {
			if (this.isImage(file)) {
				return URL.createObjectURL(file)
			} else {
				return false
			}
		},

		generatePreviewBlobUrl(file) {
			return this.isPreviewable(file)
				? URL.createObjectURL(file)
				: null
		},

		isPreviewable(file) {
			return file.type.startsWith('image/')
				|| file.type.startsWith('video/')
				|| file.type.startsWith('audio/')
				|| file.type === 'application/pdf'
		},

		isImage(file) {
			return file.type && mimes.indexOf(file.type) !== -1
		},

		onPreviewAttachment(attachment) {
			if (!attachment.finished) {
				return
			}

			const isCloudPreviewable = attachment?.type === 'cloud' && attachment?.hasPreview && attachment?.davSource
			const isLocalPreviewable = attachment?.type !== 'cloud' && attachment?.previewBlobUrl

			if (!isCloudPreviewable && !isLocalPreviewable) {
				return
			}

			if (!OCA.Viewer) {
				return
			}

			const fileInfo = {
				filename: attachment?.previewBlobUrl || attachment?.davSource,
				source: attachment?.previewBlobUrl || attachment?.davSource,
				basename: attachment?.fileName,
				mime: attachment?.mime || attachment?.fileType,
				etag: attachment?.etag || 'fixme',
				hasPreview: attachment?.hasPreview || false,
			}

			OCA.Viewer.open({
				fileInfo,
				list: this.previewableFilesInfos,
			})
		},

	},
}
</script>

<style scoped lang="scss">

.new-message-attachments {
	&--counter {
		color: var(--color-text-maxcontrast);
		padding: 10px 20px;
		cursor:pointer;
		display:flex;
		align-items: center;

		&--with-errors {
			color:red;
		}
	}

	&--list {
		display: flex;
		flex-wrap: wrap;
		// 2 and a half attachment height
		overflow: auto;
		transition: max-height 0.5s cubic-bezier(0, 1, 0, 1);
		padding: 0 10px;

		&.hide {
			overflow: hidden;
			max-height:0;
			transition: max-height 0.5s cubic-bezier(0, 1, 0, 1);
		}

		&.active {
			overflow: auto;
			max-height: 287px;
		}
	}
}
</style>
