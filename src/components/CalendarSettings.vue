<!--
  - SPDX-FileCopyrightText: 2025 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<div>
		<NcFormBox>
			<NcFormBoxSwitch
				:label="t('mail', 'Automatically create tentative appointments in calendar')"
				:modelValue="account.imipCreate"
				:disabled="saving"
				@update:modelValue="onToggleImipCreate" />
		</NcFormBox>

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
import NcFormBox from '@nextcloud/vue/components/NcFormBox'
import NcFormBoxSwitch from '@nextcloud/vue/components/NcFormBoxSwitch'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import logger from '../logger.js'
import useMainStore from '../store/mainStore.js'
import { emailsFromAddressSet } from '../util/eventAttendee.ts'

export default {
	name: 'CalendarSettings',
	components: {
		NcButton,
		NcFormBox,
		NcFormBoxSwitch,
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

			this.saving = true

			try {
				await this.mainStore.patchAccount({
					account: this.account,
					data: {
						imipCreate: val,
					},
				})
				logger.info(`Automatic calendar appointment creation ${val ? 'enabled' : 'disabled'}`)
			} catch (error) {
				logger.error(`could not ${val ? 'enable' : 'disable'} automatic calendar appointment creation`, { error })
				throw error
			} finally {
				this.saving = false
			}
		},
	},
}
</script>
