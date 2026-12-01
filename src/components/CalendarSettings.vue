<!--
  - SPDX-FileCopyrightText: 2025 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<div>
		<NcCheckboxRadioSwitch
			id="imip-create"
			:modelValue="imipCreate"
			:disabled="saving"
			@update:modelValue="onToggleImipCreate">
			{{ t('mail', 'Automatically create tentative appointments in calendar') }}
		</NcCheckboxRadioSwitch>
		<NcNoteCard v-if="unknownAddresses.length > 0" type="warning">
			<p>{{ t('mail', 'Your calendar does not recognize invitations sent to: {addresses}. Add each address to your personal settings and verify it.', { addresses: unknownAddresses.join(', ') }) }}</p>
			<NcButton variant="secondary" :href="personalSettingsUrl">
				{{ t('mail', 'Open personal settings') }}
			</NcButton>
		</NcNoteCard>
	</div>
</template>

<script>
import { generateUrl } from '@nextcloud/router'
import { mapStores } from 'pinia'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import Logger from '../logger.js'
import useMainStore from '../store/mainStore.js'
import { emailsFromAddressSet } from '../util/eventAttendee.js'

export default {
	name: 'CalendarSettings',
	components: {
		NcButton,
		NcCheckboxRadioSwitch,
		NcNoteCard,
	},

	props: {
		account: {
			type: Object,
			required: true,
		},
	},

	data() {
		return {
			imipCreate: this.account.imipCreate,
			saving: false,
			personalSettingsUrl: generateUrl('/settings/user'),
		}
	},

	computed: {
		...mapStores(useMainStore),

		unknownAddresses() {
			const addressSet = this.mainStore.getCurrentUserPrincipal?.calendarUserAddressSet
			if (!addressSet) {
				return []
			}

			const known = emailsFromAddressSet(addressSet)
			const addresses = [this.account.emailAddress, ...(this.account.aliases ?? []).map(({ alias }) => alias)]
			return addresses.filter((address) => !known.includes(address.toLowerCase()))
		},
	},

	methods: {
		async onToggleImipCreate(val) {
			if (this.saving) {
				return
			}

			const oldVal = this.imipCreate
			this.imipCreate = val
			this.saving = true

			try {
				await this.mainStore.patchAccount({
					account: this.account,
					data: {
						imipCreate: val,
					},
				})
				Logger.info(`Automatic calendar appointment creation ${val ? 'enabled' : 'disabled'}`)
			} catch (error) {
				Logger.error(`could not ${val ? 'enable' : 'disable'} automatic calendar appointment creation`, { error })
				this.imipCreate = oldVal
				throw error
			} finally {
				this.saving = false
			}
		},
	},
}
</script>
