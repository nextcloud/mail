<!--
  - SPDX-FileCopyrightText: 2025 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div>
		<NcListItem :active="picked" @click="handleListItemClick">
			<template #name>
				{{ textBlock.title }}
			</template>
			<template #subname>
				{{ textBlock.preview }}
			</template>
			<template v-if="!shared" #extra-actions>
				<AccountMultiple
					v-if="shares.length > 0"
					:title="t('mail', 'Shared')"
					:size="20" />
				<NcActionButton :title="t('mail', 'Edit {title}', { title: textBlock.title })" @click="editModalOpen = true">
					<template #icon>
						<IconPencil :size="20" />
					</template>
				</NcActionButton>
				<NcActionButton
					v-if="!isViewMode"
					icon="icon-delete"
					:title="t('mail', 'Delete {title}', { title: textBlock.title })"
					@click="deleteDialogOpen = true" />
			</template>
		</NcListItem>
		<NcDialog
			v-model:open="deleteDialogOpen"
			:name="t('mail', 'Delete text block?')"
			:message="t('mail', 'The text block {title} will be permanently deleted.', { title: textBlock.title })"
			:buttons="deleteButtons" />
		<TextEditModal
			v-model:open="editModalOpen"
			v-model:shares="shares"
			:textBlock="textBlock"
			:shared="shared" />
	</div>
</template>

<script>
import { showError, showSuccess } from '@nextcloud/dialogs'
import { mapStores } from 'pinia'
import NcActionButton from '@nextcloud/vue/components/NcActionButton'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcListItem from '@nextcloud/vue/components/NcListItem'
import AccountMultiple from 'vue-material-design-icons/AccountMultiple.vue'
import IconPencil from 'vue-material-design-icons/PencilOutline.vue'
import TextEditModal from './TextEditModal.vue'
import logger from '../../logger.js'
import { getShares } from '../../service/TextBlockService.js'
import useMainStore from '../../store/mainStore.js'

export default {
	name: 'ListItem',
	components: {
		NcActionButton,
		NcDialog,
		TextEditModal,
		AccountMultiple,
		IconPencil,
		NcListItem,
	},

	props: {
		textBlock: {
			type: Object,
			required: true,
		},

		shared: {
			type: Boolean,
			default: false,
		},

		isViewMode: {
			type: Boolean,
			default: false,
		},

		picked: {
			type: Boolean,
			default: false,
		},
	},

	emits: ['click'],

	data() {
		return {
			shares: [],
			editModalOpen: false,
			deleteDialogOpen: false,
		}
	},

	computed: {
		...mapStores(useMainStore),

		deleteButtons() {
			return [
				{
					label: t('mail', 'Cancel'),
					variant: 'tertiary',
				},
				{
					label: t('mail', 'Delete'),
					variant: 'error',
					callback: async () => { await this.deleteTextBlock() },
				},
			]
		},
	},

	async mounted() {
		if (!this.shared && !this.isViewMode) {
			this.shares = await getShares(this.textBlock.id)
		}
	},

	methods: {
		async deleteTextBlock() {
			await this.mainStore.deleteTextBlock({ id: this.textBlock.id }).then(() => {
				showSuccess(t('mail', 'Text block deleted'))
			}).catch((error) => {
				logger.error('failed to delete text block', { error })
				showError(t('mail', 'Failed to delete text block'))
			})
		},

		handleListItemClick() {
			if (!this.isViewMode) {
				this.editModalOpen = true
				return
			}
			this.$emit('click', this.textBlock)
		},
	},
}
</script>
