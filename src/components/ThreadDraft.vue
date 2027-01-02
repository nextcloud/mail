<!--
  - SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="thread-draft">
		<div class="thread-draft__info">
			<div class="thread-draft__title">
				<PencilOutlineIcon :size="16" />
				<span>{{ t('mail', 'Draft') }}</span>
				<span v-if="recipients" class="thread-draft__recipients">
					{{ t('mail', 'to {recipients}', { recipients }) }}
				</span>
			</div>
			<p v-if="preview" class="thread-draft__preview" dir="auto">
				{{ preview }}
			</p>
		</div>
		<NcButton
			variant="secondary"
			:aria-label="t('mail', 'Edit draft')"
			@click="onEdit">
			<template #icon>
				<PencilOutlineIcon :size="20" />
			</template>
			{{ t('mail', 'Edit draft') }}
		</NcButton>
	</div>
</template>

<script>
import { mapStores } from 'pinia'
import NcButton from '@nextcloud/vue/components/NcButton'
import PencilOutlineIcon from 'vue-material-design-icons/PencilOutline.vue'
import useMainStore from '../store/mainStore.js'

export default {
	name: 'ThreadDraft',
	components: {
		NcButton,
		PencilOutlineIcon,
	},

	props: {
		envelope: {
			type: Object,
			required: true,
		},
	},

	computed: {
		...mapStores(useMainStore),

		recipients() {
			return (this.envelope.to ?? [])
				.map((recipient) => recipient.label || recipient.email)
				.filter(Boolean)
				.join(', ')
		},

		preview() {
			return this.envelope.previewText?.trim() ?? ''
		},
	},

	methods: {
		async onEdit() {
			await this.mainStore.startComposerSession({
				data: {
					...this.envelope,
					draftId: this.envelope.databaseId,
				},
				templateMessageId: this.envelope.databaseId,
			})
		},
	},
}
</script>

<style lang="scss" scoped>
.thread-draft {
	display: flex;
	align-items: center;
	gap: calc(var(--default-grid-baseline) * 2);
	margin: calc(var(--default-grid-baseline) * 2) calc(var(--default-grid-baseline) * 4);
	padding: calc(var(--default-grid-baseline) * 2) calc(var(--default-grid-baseline) * 3);
	border: 1px dashed var(--color-border-dark);
	border-radius: var(--border-radius-large);

	&__info {
		flex: 1 1 auto;
		min-width: 0;
	}

	&__title {
		display: flex;
		align-items: center;
		gap: var(--default-grid-baseline);
		font-weight: bold;
		color: var(--color-error-text);
	}

	&__recipients {
		font-weight: normal;
		color: var(--color-text-maxcontrast);
		overflow: hidden;
		text-overflow: ellipsis;
		white-space: nowrap;
	}

	&__preview {
		margin: 0;
		color: var(--color-text-maxcontrast);
		overflow: hidden;
		text-overflow: ellipsis;
		white-space: nowrap;
	}
}
</style>
