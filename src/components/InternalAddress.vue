<!--
  - SPDX-FileCopyrightText: 2024 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<div>
		<NcListItem
			v-for="domain in sortedDomains"
			:key="domain.address">
			<template #name>
				{{ domain.address }}
			</template>
			<template #icon>
				<IconDomain v-if="domain.type === 'domain'" :size="20" :title="senderType(domain.type)" />
				<IconEmail v-if="domain.type === 'individual'" :size="20" :title="senderType(domain.type)" />
			</template>
			<template #extra-actions>
				<NcActionButton
					:title="t('mail', 'Remove')"
					:aria-label="t('mail', 'Remove')"
					@click="removeInternalAddress(domain)">
					<template #icon>
						<IconDelete :size="20" />
					</template>
				</NcActionButton>
			</template>
		</NcListItem>

		<NcListItem
			v-for="email in sortedEmails"
			:key="email.address">
			<template #name>
				{{ email.address }}
			</template>
			<template #icon>
				<IconDomain v-if="email.type === 'domain'" :size="20" :title="senderType(email.type)" />
				<IconEmail v-if="email.type === 'individual'" :size="20" :title="senderType(email.type)" />
			</template>
			<template #extra-actions>
				<NcActionButton
					:title="t('mail', 'Remove')"
					:aria-label="t('mail', 'Remove')"
					@click="removeInternalAddress(email)">
					<template #icon>
						<IconDelete :size="20" />
					</template>
				</NcActionButton>
			</template>
		</NcListItem>

		<NcButton
			variant="secondary"
			wide
			@click="openDialog = true">
			<template #icon>
				<IconAdd :size="20" />
			</template>
			{{ t('mail', 'Add internal address') }}
		</NcButton>
		<NcDialog
			v-model:open="openDialog"
			:buttons="buttons"
			:name="t('mail', 'Add internal address')"
			:isForm="true"
			:noClose="saving"
			@close="openDialog = false">
			<NcTextField
				ref="addressField"
				v-model="newAddress"
				class="input"
				:label="t('mail', 'Add internal email or domain')"
				:readonly="saving"
				:error="errorMessage !== ''"
				:helperText="errorMessage" />
		</NcDialog>
	</div>
</template>

<script>

import IconCancel from '@mdi/svg/svg/cancel.svg'
import IconCheck from '@mdi/svg/svg/check.svg'
import { showError } from '@nextcloud/dialogs'
import prop from 'lodash/fp/prop.js'
import sortBy from 'lodash/fp/sortBy.js'
import { mapStores } from 'pinia'
import NcActionButton from '@nextcloud/vue/components/NcActionButton'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcListItem from '@nextcloud/vue/components/NcListItem'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import IconDomain from 'vue-material-design-icons/Domain.vue'
import IconEmail from 'vue-material-design-icons/EmailOutline.vue'
import IconAdd from 'vue-material-design-icons/Plus.vue'
import IconDelete from 'vue-material-design-icons/TrashCanOutline.vue'
import logger from '../logger.js'
import useMainStore from '../store/mainStore.js'
import { parseInternalAddress } from '../util/internalAddress.js'

const sortByAddress = sortBy(prop('address'))

export default {
	name: 'InternalAddress',
	components: {
		NcButton,
		NcDialog,
		NcTextField,
		NcActionButton,
		NcListItem,
		IconDomain,
		IconEmail,
		IconDelete,
		IconAdd,
	},

	data() {
		return {
			openDialog: false,
			newAddress: '',
			saving: false,
			errorMessage: '',
		}
	},

	computed: {
		...mapStores(useMainStore),
		buttons() {
			return [
				{
					label: t('mail', 'Cancel'),
					icon: IconCancel,
					disabled: this.saving,
					callback: () => { this.openDialog = false },
				},
				{
					label: t('mail', 'Ok'),
					type: 'submit',
					variant: 'primary',
					icon: IconCheck,
					disabled: this.newEntry.address === '',
					callback: () => this.addInternalAddress(),
				},
			]
		},

		newEntry() {
			return parseInternalAddress(this.newAddress)
		},

		list() {
			return this.mainStore.getInternalAddresses
		},

		sortedDomains() {
			return sortByAddress(this.list.filter((a) => a.type === 'domain'))
		},

		sortedEmails() {
			return sortByAddress(this.list.filter((a) => a.type === 'individual'))
		},
	},

	watch: {
		newAddress() {
			this.errorMessage = ''
		},

		openDialog(open) {
			if (!open) {
				this.newAddress = ''
				this.errorMessage = ''
			}
		},
	},

	mounted() {
		this.mainStore.refreshInternalAddresses()
	},

	methods: {
		async removeInternalAddress(sender) {
			// Remove the item immediately
			try {
				await this.mainStore.removeInternalAddress({ id: sender.id, address: sender.address, type: sender.type })
			} catch (error) {
				logger.error(`Could not remove internal address ${sender.email}`, {
					error,
				})
				showError(t('mail', 'Could not remove internal address {sender}', {
					sender: sender.address,
				}))
			}
		},

		async addInternalAddress() {
			const { address, type } = this.newEntry
			this.errorMessage = ''
			this.saving = true
			try {
				await this.mainStore.addInternalAddress({
					address,
					type,
				})
				this.openDialog = false
			} catch (error) {
				if (error.response?.status === 422) {
					this.errorMessage = t('mail', 'Enter a valid email address or domain')
					await this.$nextTick()
					this.$refs.addressField?.focus()
					return false
				}

				logger.error(`Could not add internal address ${address}`, {
					error,
				})
				showError(t('mail', 'Could not add internal address {address}', {
					address,
				}))
				return false
			} finally {
				this.saving = false
			}
		},

		senderType(type) {
			switch (type) {
				case 'individual':
					return t('mail', 'individual')
				case 'domain':
					return t('mail', 'domain')
			}
			return type
		},
	},
}
</script>
