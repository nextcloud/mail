<!--
  - SPDX-FileCopyrightText: 2021 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<form @submit.prevent="submitForm">
		<NcInputField
			v-model="email.spam"
			:label="spamLabel"
			:disabled="loading"
			type="email" />
		<NcInputField
			v-model="email.ham"
			:label="junkLabel"
			:disabled="loading"
			type="email" />

		<div class="mail-button-row">
			<NcButton
				variant="primary"
				:disabled="loading"
				type="submit">
				{{ t('mail', 'Save') }}
			</NcButton>
			<NcButton
				variant="secondary"
				:disabled="loading"
				@click="resetForm()">
				{{ t('mail', 'Reset') }}
			</NcButton>
		</div>
	</form>
</template>

<script>
import { showError, showSuccess } from '@nextcloud/dialogs'
import { loadState } from '@nextcloud/initial-state'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcInputField from '@nextcloud/vue/components/NcInputField'
import logger from '../../logger.js'
import { deleteAntiSpamEmail, setAntiSpamEmail } from '../../service/SettingsService.js'

const email = loadState('mail', 'antispam_setting', '[]')

export default {
	name: 'AntiSpamSettings',
	components: {
		NcButton,
		NcInputField,
	},

	data() {
		return {
			email,
			loading: false,
		}
	},

	computed: {
		spamLabel() {
			return t('mail', '"Mark as Spam" Email Address')
		},

		junkLabel() {
			return t('mail', '"Mark Not Junk" Email Address')
		},
	},

	methods: {
		async submitForm() {
			this.loading = true

			try {
				await setAntiSpamEmail(this.email)
				logger.info('anti spam email updated')
				showSuccess(t('mail', 'Successfully set up anti spam email addresses'))
			} catch (error) {
				logger.error('Could not save email setting', { error })
				showError(t('mail', 'Error saving anti spam email addresses'))
			} finally {
				this.loading = false
			}
		},

		async resetForm() {
			this.loading = true
			try {
				await deleteAntiSpamEmail()
				logger.info('anti spam email deleted')
				this.email = { spam: '', ham: '' }
				showSuccess(t('mail', 'Successfully deleted anti spam reporting email'))
			} catch (error) {
				logger.error('Could not delete email setting', { error })
				showError(t('mail', 'Error deleting anti spam reporting email'))
			} finally {
				this.loading = false
			}
		},
	},
}
</script>
