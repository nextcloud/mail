<!--
  - SPDX-FileCopyrightText: 2023 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<NcInputField
		v-model="trashRetentionDays"
		:label="t('mail', 'Days after which messages in Trash will automatically be deleted')"
		type="number"
		min="0"
		:helperText="t('mail', 'Disable trash retention by leaving the field empty or setting it to 0. Only mails deleted after enabling trash retention will be processed.')"
		@update:modelValue="debouncedSave()" />
</template>

<script>
import debounce from 'lodash/fp/debounce.js'
import { mapStores } from 'pinia'
import NcInputField from '@nextcloud/vue/components/NcInputField'
import logger from '../logger.js'
import useMainStore from '../store/mainStore.js'

export default {
	name: 'TrashRetentionSettings',
	components: {
		NcInputField,
	},

	props: {
		account: {
			type: Object,
			required: true,
		},
	},

	data() {
		return {
			trashRetentionDays: this.account.trashRetentionDays ?? 0,
			debouncedSave: debounce(1000, this.save),
		}
	},

	computed: {
		...mapStores(useMainStore),
	},

	methods: {
		async save() {
			try {
				let trashRetentionDays = parseInt(this.trashRetentionDays)
				if (isNaN(trashRetentionDays)) {
					// NaN probably means an empty input field, so we disable retention
					trashRetentionDays = 0
				}

				await this.mainStore.patchAccount({
					account: this.account,
					data: { trashRetentionDays },
				})
			} catch (error) {
				logger.error('failed to update setting', { error })
			}
		},
	},
}
</script>
