<!--
  - SPDX-FileCopyrightText: 2022 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<form @submit.prevent="onSubmit">
		<NcInputField
			v-model="tenantIdVal"
			:label="t('mail', 'Tenant ID (optional)')"
			:disabled="loading" />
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
import { configure, unlink } from '../../service/MicrosoftIntegrationService.js'

const PASSWORD_PLACEHOLDER = '*****'

export default {
	name: 'MicrosoftAdminOauthSettings',
	components: {
		NcButton,
		NcInputField,
		NcPasswordField,
	},

	props: {
		tenantId: {
			type: String,
			default: '',
		},

		clientId: {
			type: String,
			default: '',
		},
	},

	data() {
		return {
			loading: false,
			linked: this.clientId !== '',
			tenantIdVal: this.tenantId,
			clientIdVal: this.clientId,
			clientSecret: this.clientId ? PASSWORD_PLACEHOLDER : '',
			PASSWORD_PLACEHOLDER,
		}
	},

	methods: {
		async onSubmit() {
			this.loading = true
			try {
				await configure(this.tenantIdVal, this.clientIdVal, this.clientSecret)
				showSuccess(t('mail', 'Microsoft integration configured'))
				this.linked = true
			} catch (error) {
				logger.error('Could not configure Microsoft integration', { error })
				showError(t('mail', 'Could not configure Microsoft integration'))
			} finally {
				this.loading = false
			}
		},

		async onUnlink() {
			this.loading = true
			try {
				await unlink()
				this.tenantIdVal = ''
				this.clientIdVal = ''
				this.clientSecret = ''
				showSuccess(t('mail', 'Microsoft integration unlinked'))
				this.linked = false
			} catch (error) {
				logger.error('Could not unlink Microsoft integration', { error })
				showError(t('mail', 'Could not unlink Microsoft integration'))
			} finally {
				this.loading = false
			}
		},
	},
}
</script>
