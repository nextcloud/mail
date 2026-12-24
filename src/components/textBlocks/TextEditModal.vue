<!--
  - SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<NcDialog
		:open="open"
		:name="dialogName"
		size="normal"
		:isForm="true"
		:buttons="buttons"
		contentClasses="gap-container"
		@update:open="$emit('update:open', $event)">
		<div>
			<p v-if="shared">
				{{ localTextBlock.title }}
			</p>
			<NcInputField v-else v-model="localTextBlock.title" :label="t('mail', 'Title of the text block')" />
			<TextEditor
				v-model="localTextBlock.content"
				:isBordered="!shared"
				:html="true"
				:readOnly="shared"
				:placeholder="t('mail', 'Content of the text block')"
				:bus="bus" />
		</div>

		<NcFormGroup
			v-if="!shared"
			:label="t('mail', 'Shares')">
			<NcSelectUsers
				:modelValue="share"
				:placeholder="t('mail', 'Search for users or groups')"
				:labelOutside="true"
				:loading="loading"
				:options="options"
				:getOptionLabel="option => option.displayName"
				@update:modelValue="shareTextBlock"
				@search="asyncFind" />

			<ul>
				<NcListItem
					v-for="user in sortedShares"
					:key="user.shareWith"
					:name="user.displayName"
					:compact="true">
					<template #icon>
						<NcAvatar v-if="user.type === 'group'">
							<template #icon>
								<AccountMultiple :size="32" />
							</template>
						</NcAvatar>
						<NcAvatar v-else
							:user="user.shareWith"
							:displayName="user.displayName"
							:size="32" />
					</template>
					<template #extra-actions>
						<NcButton variant="tertiary-no-background" @click="removeShare(user)">
							<template #icon>
								<IconClose :size="20" />
							</template>
						</NcButton>
					</template>
				</NcListItem>
			</ul>
		</NcFormGroup>
	</NcDialog>
</template>

<script>
import IconCheckSvg from '@mdi/svg/svg/check.svg?raw'
import IconCloseSvg from '@mdi/svg/svg/close.svg?raw'
import { getCurrentUser } from '@nextcloud/auth'
import axios from '@nextcloud/axios'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { generateOcsUrl } from '@nextcloud/router'
import { ShareType } from '@nextcloud/sharing'
import debounce from 'lodash/fp/debounce.js'
import mitt from 'mitt'
import { mapStores } from 'pinia'
import NcAvatar from '@nextcloud/vue/components/NcAvatar'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcFormGroup from '@nextcloud/vue/components/NcFormGroup'
import NcInputField from '@nextcloud/vue/components/NcInputField'
import NcListItem from '@nextcloud/vue/components/NcListItem'
import NcSelectUsers from '@nextcloud/vue/components/NcSelectUsers'
import AccountMultiple from 'vue-material-design-icons/AccountMultiple.vue'
import IconClose from 'vue-material-design-icons/Close.vue'
import TextEditor from '../TextEditor.vue'
import logger from '../../logger.js'
import { shareTextBlock, unshareTextBlock } from '../../service/TextBlockService.js'
import useMainStore from '../../store/mainStore.js'

export default {
	name: 'TextEditModal',
	components: {
		NcSelectUsers,
		NcDialog,
		TextEditor,
		NcButton,
		NcAvatar,
		NcInputField,
		NcFormGroup,
		NcListItem,
		AccountMultiple,
		IconClose,
	},

	props: {
		open: {
			type: Boolean,
			required: true,
		},

		textBlock: {
			type: Object,
			default: null,
		},

		shares: {
			type: Array,
			default: () => [],
		},

		shared: {
			type: Boolean,
			default: false,
		},
	},

	emits: ['update:open', 'update:shares'],

	data() {
		return {
			localTextBlock: { title: '', content: '' },
			localShares: [],
			loading: false,
			saveLoading: false,
			share: null,
			suggestions: [],
			bus: mitt(),
		}
	},

	computed: {
		...mapStores(useMainStore),

		isEditMode() {
			return this.textBlock !== null
		},

		buttons() {
			if (this.shared) {
				return []
			}

			return [
				{
					label: t('mail', 'Cancel'),
					icon: IconCloseSvg,
					variant: 'tertiary',
					disabled: this.saveLoading,
				},
				{
					label: t('mail', 'Ok'),
					icon: IconCheckSvg,
					variant: 'primary',
					disabled: !this.localTextBlock.title || !this.localTextBlock.content || this.saveLoading,
					callback: () => this.saveTextBlock(),
				},
			]
		},

		dialogName() {
			return this.isEditMode ? t('mail', 'Edit text block') : t('mail', 'New text block')
		},

		options() {
			return this.suggestions.filter((suggestion) => this.localShares.find((share) => share.shareWith === suggestion.shareWith) === undefined && suggestion.shareWith !== getCurrentUser().uid)
		},

		sortedShares() {
			return [...this.localShares].sort((a, b) => {
				if (a.type === 'user' && b.type === 'group') {
					return -1
				}
				if (a.type === 'group' && b.type === 'user') {
					return 1
				}
				return 0
			})
		},
	},

	watch: {
		open: {
			immediate: true,
			handler(open) {
				if (open) {
					this.reset()
				}
			},
		},

		shares(shares) {
			if (this.open) {
				this.localShares = [...shares]
			}
		},
	},

	methods: {
		reset() {
			this.localTextBlock = this.isEditMode
				? JSON.parse(JSON.stringify(this.textBlock))
				: { title: '', content: '' }
			this.localShares = [...this.shares]
			this.share = null
		},

		async shareTextBlock(sharee) {
			const share = {
				shareWith: sharee.shareWith,
				type: sharee.shareType === ShareType.User ? 'user' : 'group',
				displayName: sharee.displayName,
			}

			if (!this.isEditMode) {
				this.localShares.push(share)
				return
			}

			try {
				this.share = sharee
				await shareTextBlock(this.textBlock.id, share.shareWith, share.type)
				this.localShares.push(share)
				this.$emit('update:shares', [...this.localShares])
				showSuccess(t('mail', 'Text block shared with {sharee}', { sharee: sharee.shareWith }))
			} catch (error) {
				logger.error('failed to share text block', { error })
				showError(t('mail', 'Failed to share text block with {sharee}', { sharee: sharee.shareWith }))
			} finally {
				this.share = null
			}
		},

		async removeShare(sharee) {
			if (!this.isEditMode) {
				this.localShares = this.localShares.filter((share) => share.shareWith !== sharee.shareWith)
				return
			}

			try {
				await unshareTextBlock(this.textBlock.id, sharee.shareWith)
				this.localShares = this.localShares.filter((share) => share.shareWith !== sharee.shareWith)
				this.$emit('update:shares', [...this.localShares])
				showSuccess(t('mail', 'Share deleted for {name}', { name: sharee.shareWith }))
			} catch (error) {
				logger.error('failed to delete text block share', { error })
				showError(t('mail', 'Failed to delete share with {name}', { name: sharee.shareWith }))
			}
		},

		/**
		 * @return {Promise<boolean>} false to keep the dialog open
		 */
		async saveTextBlock() {
			this.saveLoading = true
			try {
				if (this.isEditMode) {
					await this.mainStore.patchTextBlock(this.localTextBlock)
				} else {
					const { failedShares } = await this.mainStore.createTextBlock({
						title: this.localTextBlock.title,
						content: this.localTextBlock.content,
						shares: this.localShares,
					})
					for (const share of failedShares) {
						showError(t('mail', 'Failed to share text block with {sharee}', { sharee: share.shareWith }))
					}
				}
				return true
			} catch (error) {
				showError(t('mail', 'Failed to save text block'))
				logger.error('Failed to save text block', error)
				return false
			} finally {
				this.saveLoading = false
			}
		},

		async asyncFind(query) {
			await this.debounceGetSuggestions(query.trim())
		},

		/**
		 * Get suggestions
		 *
		 * @param {string} search the search query
		 */
		async getSuggestions(search) {
			this.loading = true

			const shareTypes = [
				ShareType.User,
				ShareType.Group,
			]

			let request
			try {
				request = await axios.get(generateOcsUrl('apps/files_sharing/api/v1/sharees'), {
					params: {
						format: 'json',
						itemType: 'file',
						search,
						shareTypes,
					},
				})
			} catch (error) {
				logger.error('Error fetching suggestions', error)
				return
			}
			const data = request.data.ocs.data
			const exact = request.data.ocs.data.exact
			data.exact = [] // removing exact from general results

			// flatten array of arrays
			const rawExactSuggestions = exact.users.concat(exact.groups)
			const rawSuggestions = data.users.concat(data.groups)
			// remove invalid data and format to user-select layout
			const exactSuggestions = rawExactSuggestions.map((share) => this.formatForMultiselect(share))
			const suggestions = rawSuggestions.map((share) => this.formatForMultiselect(share)).sort((a, b) => a.shareType - b.shareType)

			const allSuggestions = exactSuggestions.concat(suggestions).sort((a, b) => a.shareType - b.shareType)

			// Count occurrences of display names in order to provide a distinguishable description if needed
			const nameCounts = allSuggestions.reduce((nameCounts, result) => {
				if (!result.displayName) {
					return nameCounts
				}
				if (!nameCounts[result.displayName]) {
					nameCounts[result.displayName] = 0
				}
				nameCounts[result.displayName]++
				return nameCounts
			}, {})

			this.suggestions = allSuggestions.map((item) => {
				// Make sure that items with duplicate displayName get the shareWith applied as a description
				if (nameCounts[item.displayName] > 1 && !item.desc) {
					return { ...item, desc: item.shareWithDisplayNameUnique }
				}
				return item
			})

			this.loading = false
			logger.info('suggestions', this.suggestions)
		},

		/**
		 * Get the icon based on the share type
		 *
		 * @param {number} type the share type
		 * @return {string} the icon class
		 */
		shareTypeToIcon(type) {
			switch (type) {
				case ShareType.User:
					return {
						icon: 'icon-user',
						iconTitle: t('files_sharing', 'Guest'),
					}
				case ShareType.Group:
					return {
						icon: 'icon-group',
						iconTitle: t('files_sharing', 'Group'),
					}
				default:
					return {}
			}
		},

		/**
		 * Format shares for the multiselect options
		 *
		 * @param {object} result select entry item
		 * @return {object}
		 */
		formatForMultiselect(result) {
			return {
				shareWith: result.value.shareWith,
				shareType: result.value.shareType,
				user: result.uuid || result.value.shareWith,
				isNoUser: result.value.shareType !== ShareType.User,
				displayName: result.name || result.label,
				shareWithDisplayNameUnique: result.shareWithDisplayNameUnique || '',
				...this.shareTypeToIcon(result.value.shareType),
			}
		},

		/**
		 * Debounce getSuggestions
		 *
		 * @param {...*} args the arguments
		 */
		debounceGetSuggestions: debounce(300, function(...args) {
			this.getSuggestions(...args)
		}),
	},
}
</script>

<style lang="scss">
.gap-container {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline, 4px) * 6);
}
</style>
