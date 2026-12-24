<!--
  - SPDX-FileCopyrightText: 2022 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<li
		class="composer-attachment"
		:class="{ 'composer-attachment--with-error': attachment.error }">
		<component
			:is="canPreview ? 'NcButton' : 'div'"
			:variant="canPreview ? 'tertiary-no-background' : undefined"
			:wide="canPreview ? true : undefined"
			:aria-label="canPreview ? t('mail', 'Preview attachment {fileName}', { fileName: attachment.displayName ?? attachment.fileName }) : undefined"
			class="composer-attachment__main"
			:class="{ 'composer-attachment__preview': canPreview }"
			v-on="canPreview ? { click: onPreview } : {}">
			<div class="attachment-preview">
				<img
					:src="previewSrc"
					class="attachment-preview-image">
				<span v-if="attachment.type === 'cloud'" class="cloud-attachment-icon">
					<Cloud :size="20" />
				</span>
				<span v-else-if="attachment.type === 'message'">
					<EmailArrowRightIcon />
				</span>
			</div>
			<div class="attachment-inner">
				<span class="new-message-attachment-name">
					{{ attachment.displayName ? attachment.displayName : attachment.fileName }}
				</span>
				<span v-if="!attachment.finished" class="attachments-upload-progress">
					<span class="attachments-upload-progress--bar" :style="&quot;width:&quot; + attachment.percent + &quot;%&quot;" />
				</span>
				<span v-else-if="attachment.sizeString" class="new-message-attachment-size">
					{{ attachment.sizeString }}
				</span>
			</div>
		</component>
		<button
			class="composer-attachment__remove"
			:aria-label="t('mail', 'Remove attachment {fileName}', { fileName: attachment.displayName ?? attachment.fileName })"
			@click.stop="onDelete(attachment)">
			<Close :size="20" />
		</button>
	</li>
</template>

<script>
import { generateUrl } from '@nextcloud/router'
import NcButton from '@nextcloud/vue/components/NcButton'
import Close from 'vue-material-design-icons/Close.vue'
import Cloud from 'vue-material-design-icons/CloudOutline.vue'
import EmailArrowRightIcon from 'vue-material-design-icons/EmailArrowRightOutline.vue'

export default {
	name: 'ComposerAttachment',
	components: {
		Close,
		Cloud,
		EmailArrowRightIcon,
		NcButton,
	},

	props: {
		attachment: {
			type: Object,
			required: true,
		},

		uploading: {
			type: Boolean,
			default: false,
		},

		canPreview: {
			type: Boolean,
			default: false,
		},
	},

	emits: ['onDeleteAttachment', 'preview'],

	data() {
		return {
			progress: 0,
			sizeString: '',
			finished: false,
		}
	},

	computed: {
		previewSrc() {
			if (this.attachment.imageBlobURL) {
				return this.attachment.imageBlobURL
			}

			// attachment from cloud
			if (this.attachment.type === 'cloud' && this.attachment.hasPreview && this.attachment.id > 0) {
				return generateUrl(`/core/preview?fileId=${this.attachment.id}&x=100&y=100&a=0`)
			}

			return OC.MimeType.getIconUrl(this.attachment.fileType)
		},

		extension() {
			return this.attachment.fileName.split('.').pop()
		},
	},

	methods: {
		onDelete(attachment) {
			this.$emit('onDeleteAttachment', attachment)
		},

		onPreview() {
			this.$emit('preview', this.attachment)
		},
	},
}
</script>

<style lang="scss" scoped>

.composer-attachment {
	width: calc(50% - 20px);
    box-sizing: border-box;
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    margin: 10px;
    flex-wrap: wrap;

	&--with-error {
		color:red;
		opacity: 0.5;
	}

	&__main {
		display: flex;
		flex: 1 1 auto;
		flex-wrap: wrap;
		align-items: flex-start;
		justify-content: flex-start;
		min-width: 0;
		min-height: 0;
		padding: 0;
		margin: 0;
		background: transparent;
		border: none;
		color: inherit;
		font: inherit;
		text-align: start;

		// NcButton wraps the slot in a styled text span; reset it so the
		// attachment keeps its own row layout.
		:deep(.button-vue__wrapper),
		:deep(.button-vue__text) {
			display: flex;
			flex: 1 1 auto;
			flex-wrap: wrap;
			align-items: flex-start;
			justify-content: flex-start;
			width: 100%;
			min-width: 0;
			padding: 0;
			margin: 0;
			overflow: visible;
			white-space: normal;
			font: inherit;
		}
	}

	&__preview {
		cursor: pointer;
	}

	.cloud-attachment-icon {
		position:absolute;
		z-index: 2;
		inset-inline-end: 2px;
		top: 2px;
		color: rgba(0, 0, 0, 1);
	}

	.attachment-preview {
		display: inline-flex;
		flex-wrap: wrap;
		width: 50px;
		height:50px;
		overflow: hidden;
		border-radius: 3px;
		align-items: center;
		justify-content: center;
		position: relative;

		img {
			display: block;
			min-width: 50px;
			min-height: 50px;
			max-width: 72px;
			max-height: 72px;
			position: absolute;
		}

		span {
			color: rgba(0,0,0,0.3);
			font-size: 13px;
			text-transform: uppercase;
			font-weight: bold;
		}

	}

	&__remove {
		padding: 0;
		background: transparent;
		border: none;
		margin: 6px -2px 0 0;
	}
}

.attachments-upload-progress {
	display: block;
	height: 5px;
	width: 100%;
	position: relative;
	border-radius: 5px;
	background: var(--color-background-dark);
	margin-top: 7px;

	.attachments-upload-progress--bar {
		height: 5px;
		background: var(--color-primary-element-light);
		position: absolute;
		z-index: 1;
		inset-inline-start: 0;
		border-radius: 5px;
	}
}

.attachment-inner {
	display: flex;
	flex: 1 1 auto;
	flex-wrap: wrap;
	min-width: 0;
	position: relative;
}

/* attachment filenames */
.new-message-attachment-name {
	text-overflow: ellipsis;
	overflow: hidden;
	white-space:nowrap;
	margin-bottom: 3px;
}

.new-message-attachment-size {
	color: #6a6a6a;
	width: 100%;
}
</style>
