<!--
  - SPDX-FileCopyrightText: 2022 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<form @submit.prevent="onSubmit">
		<NcInputField
			v-model="clientIdVal"
			:label="t('mail', 'Client ID')"
			:disabled="loading"
			required />
		<NcPasswordField
			v-model="clientSecret"
			:label="t('mail', 'Client secret')"
			:disabled="loading"
			required />

		<div class="mail-button-row">
			<NcButton
				:disabled="!clientIdVal || !clientSecret || clientSecret === PASSWORD_PLACEHOLDER || loading"
				variant="primary"
				type="submit">
				{{ t('mail', 'Save') }}
			</NcButton>
			<NcButton
				:disabled="loading || !linked"
				variant="secondary"
				@click="onUnlink">
				{{ t('mail', 'Unlink') }}
			</NcButton>
		</div>
	</form>
</template>

<script>
import { showError, showSuccess } from '@nextcloud/dialogs'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcInputField from '@nextcloud/vue/components/NcInputField'
import NcPasswordField from '@nextcloud/vue/components/NcPasswordField'
import logger from '../../logger.js'
import { configure, unlink } from '../../service/GoogleIntegrationService.js'

const PASSWORD_PLACEHOLDER = '*****'

export default {
	name: 'GmailAdminOauthSettings',
	components: {
		NcButton,
		NcInputField,
		NcPasswordField,
	},

	props: {
		clientId: {
			type: String,
			default: '',
		},
	},

	data() {
		return {
			loading: false,
			linked: this.clientId !== '',
			clientIdVal: this.clientId,
			clientSecret: this.clientId ? PASSWORD_PLACEHOLDER : '',
			PASSWORD_PLACEHOLDER,
		}
	},

	methods: {
		async onSubmit() {
			this.loading = true
			try {
				await configure(this.clientIdVal, this.clientSecret)
				showSuccess(t('mail', 'Google integration configured'))
				this.linked = true
			} catch (error) {
				logger.error('Could not configure Google integration', { error })
				showError(t('mail', 'Could not configure Google integration'))
			} finally {
				this.loading = false
			}
		},

		async onUnlink() {
			this.loading = true
			try {
				await unlink()
				this.clientIdVal = ''
				this.clientSecret = ''
				showSuccess(t('mail', 'Google integration unlinked'))
				this.linked = false
			} catch (error) {
				logger.error('Could not unlink Google integration', { error })
				showError(t('mail', 'Could not unlink Google integration'))
			} finally {
				this.loading = false
			}
		},
	},
}
</script>
