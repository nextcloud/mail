<!--
  - SPDX-FileCopyrightText: 2019 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<NcAppSettingsDialog
		id="app-settings-dialog"
		:open="open"
		:showNavigation="true"
		:additionalTrapElements="trapElements"
		:name="t('mail', 'Account settings')"
		@update:open="onClose">
		<NcAppSettingsSection
			id="alias-settings"
			:name="t('mail', 'Aliases')">
			<AliasSettings :account="account" @renamePrimaryAlias="scrollToAccountSettings" />
		</NcAppSettingsSection>

		<NcAppSettingsSection
			id="certificate-settings"
			:name="t('mail', 'Alias to S/MIME certificate mapping')">
			<CertificateSettings :account="account" />
		</NcAppSettingsSection>

		<NcAppSettingsSection
			id="writing-mode"
			:name="t('mail', 'Writing mode')"
			:description="t('mail', 'Preferred writing mode for new messages and replies.')">
			<NcRadioGroup
				:label="t('mail', 'Writing mode')"
				:hideLabel="true"
				:modelValue="account.editorMode"
				@update:modelValue="(value) => onToggleSetting('editorMode', value)">
				<NcRadioGroupButton
					:label="t('mail', 'Plain text')"
					value="plaintext"
					:disabled="loadingToggle.editorMode" />
				<NcRadioGroupButton
					:label="t('mail', 'Rich text')"
					value="richtext"
					:disabled="loadingToggle.editorMode" />
			</NcRadioGroup>
		</NcAppSettingsSection>

		<NcAppSettingsSection
			id="signature"
			:name="t('mail', 'Signature')"
			:description="t('mail', 'A signature is added to the text of new messages and replies.')">
			<SignatureSettings :account="account" />
		</NcAppSettingsSection>

		<NcAppSettingsSection
			id="default-folders"
			:name=" t('mail', 'Default folders')"
			:description="t('mail', 'The folders to use for drafts, sent messages, deleted messages, archived messages and junk messages.')">
			<AccountDefaultsSettings :account="account" />
		</NcAppSettingsSection>

		<NcAppSettingsSection
			id="trash-retention"
			:name=" t('mail', 'Automatic trash deletion')">
			<TrashRetentionSettings :account="account" />
		</NcAppSettingsSection>

		<NcAppSettingsSection
			v-if="account && !account.error"
			id="out-of-office-replies"
			:order="7"
			:name="t('mail', 'Autoresponder')"
			:description="t('mail', 'Automated reply to incoming messages. If someone sends you several messages, this automated reply will be sent at most once every 4 days.')">
			<OutOfOfficeForm v-if="account.sieveEnabled" :account="account" />
			<SieveDisabledHint v-else />
		</NcAppSettingsSection>

		<NcAppSettingsSection
			v-if="account"
			id="calendar-settings"
			:order="8"
			:name="t('mail', 'Calendar settings')">
			<CalendarSettings :account="account" />
		</NcAppSettingsSection>

		<NcAppSettingsSection
			v-if="account"
			id="classification"
			:name="t('mail', 'Classification settings')">
			<NcFormBox>
				<NcFormBoxSwitch
					:label="t('mail', 'Enable mark as important classification')"
					:modelValue="account.classificationEnabled"
					:disabled="loadingToggle.classificationEnabled"
					@update:modelValue="(toggle) => onToggleSetting('classificationEnabled', toggle)" />
			</NcFormBox>
		</NcAppSettingsSection>

		<!-- TRANSLATORS: Settings for searching in a folder -->
		<NcAppSettingsSection
			id="mailbox_search"
			:name="t('mail', 'Folder search')">
			<NcFormBox>
				<NcFormBoxSwitch
					:label="t('mail', 'Enable mail body search')"
					:modelValue="account.searchBody"
					:disabled="loadingToggle.searchBody"
					@update:modelValue="(toggle) => onToggleSetting('searchBody', toggle)" />
			</NcFormBox>
		</NcAppSettingsSection>

		<NcAppSettingsSection
			v-if="account"
			id="quick-actions-settings"
			:name="t('mail', 'Quick actions')">
			<Settings :key="account.accountId" ref="quickActions" :account="account" />
		</NcAppSettingsSection>

		<NcAppSettingsSection
			v-if="account && !account.error"
			id="mail-filters"
			:order="12"
			:name="t('mail', 'Filters')"
			:description="t('mail', 'Rules that are applied to incoming messages, for example to move them into a folder or flag them.')">
			<div v-if="account.sieveEnabled" id="mail-filters">
				<MailFilters :key="account.accountId" ref="mailFilters" :account="account" />
			</div>
			<SieveDisabledHint v-else />
		</NcAppSettingsSection>

		<NcAppSettingsSection
			v-if="showServerSettings"
			id="mail-server"
			:order="13"
			:name="t('mail', 'Mail server')">
			<div id="mail-settings">
				<AccountForm
					:key="account.accountId"
					ref="accountForm"
					:displayName="displayName"
					:email="email"
					:account="account" />
			</div>
		</NcAppSettingsSection>

		<NcAppSettingsSection
			v-if="account && !account.provisioningId"
			id="sieve-settings"
			:name="t('mail', 'Sieve server')">
			<div id="sieve-settings">
				<SieveAccountForm
					:key="account.accountId"
					ref="sieveAccountForm"
					:account="account" />
			</div>
		</NcAppSettingsSection>

		<NcAppSettingsSection
			v-if="canUseSieve"
			id="sieve-filter"
			:name="t('mail', 'Sieve script editor')">
			<div id="sieve-filter">
				<SieveFilterForm
					:key="account.accountId"
					ref="sieveFilterForm"
					:account="account" />
			</div>
		</NcAppSettingsSection>
	</NcAppSettingsDialog>
</template>

<script>
import { mapStores } from 'pinia'
import NcAppSettingsDialog from '@nextcloud/vue/components/NcAppSettingsDialog'
import NcAppSettingsSection from '@nextcloud/vue/components/NcAppSettingsSection'
import NcFormBox from '@nextcloud/vue/components/NcFormBox'
import NcFormBoxSwitch from '@nextcloud/vue/components/NcFormBoxSwitch'
import NcRadioGroup from '@nextcloud/vue/components/NcRadioGroup'
import NcRadioGroupButton from '@nextcloud/vue/components/NcRadioGroupButton'
import AccountDefaultsSettings from '../components/AccountDefaultsSettings.vue'
import AccountForm from '../components/AccountForm.vue'
import AliasSettings from '../components/AliasSettings.vue'
import SignatureSettings from '../components/SignatureSettings.vue'
import CalendarSettings from './CalendarSettings.vue'
import CertificateSettings from './CertificateSettings.vue'
import MailFilters from './mailFilter/MailFilters.vue'
import OutOfOfficeForm from './OutOfOfficeForm.vue'
import Settings from './quickActions/Settings.vue'
import SieveAccountForm from './SieveAccountForm.vue'
import SieveDisabledHint from './SieveDisabledHint.vue'
import SieveFilterForm from './SieveFilterForm.vue'
import TrashRetentionSettings from './TrashRetentionSettings.vue'
import logger from '../logger.js'
import useMainStore from '../store/mainStore.js'
import { hasServerSettings } from '../util/account.js'

export default {
	name: 'AccountSettings',
	components: {
		SieveAccountForm,
		SieveDisabledHint,
		SieveFilterForm,
		AccountForm,
		AliasSettings,
		SignatureSettings,
		NcAppSettingsDialog,
		NcAppSettingsSection,
		NcFormBox,
		NcFormBoxSwitch,
		NcRadioGroup,
		NcRadioGroupButton,
		AccountDefaultsSettings,
		CalendarSettings,
		OutOfOfficeForm,
		CertificateSettings,
		TrashRetentionSettings,
		MailFilters,
		Settings,
	},

	provide() {
		return {
			addToFocusTrap: (trapElement) => this.trapElements.push(trapElement),
		}
	},

	props: {
		account: {
			required: true,
			type: Object,
		},

		open: {
			type: Boolean,
			default: false,
		},

		scrollToSection: {
			type: String,
			default: undefined,
		},
	},

	emits: ['close'],

	data() {
		return {
			trapElements: [],
			loadingToggle: {
				editorMode: false,
				classificationEnabled: false,
				searchBody: false,
			},
		}
	},

	computed: {
		...mapStores(useMainStore),
		showServerSettings() {
			return !!this.account && hasServerSettings(this.account)
		},

		displayName() {
			return this.account.name
		},

		email() {
			return this.account.emailAddress
		},

		canUseSieve() {
			return this.account.sieveEnabled && !this.account.error
		},
	},

	watch: {
		'account.error': function() {
			if (!this.canUseSieve) {
				return
			}

			this.loadActiveSieveScript()
		},

		scrollToSection: {
			immediate: true,
			handler(newState) {
				this.$nextTick(() => {
					this.$refs[newState]?.$el?.scrollIntoView({
						behavior: 'smooth',
						block: 'start',
					})
				})
			},
		},
	},

	mounted() {
		if (this.canUseSieve) {
			this.loadActiveSieveScript()
		}
	},

	methods: {
		loadActiveSieveScript() {
			logger.debug(`Load active sieve script for account ${this.account.accountId}`)
			this.mainStore.fetchActiveSieveScript({
				accountId: this.account.id,
			})
		},

		scrollToAccountSettings() {
			this.$refs.accountForm?.$el.scrollIntoView({
				behavior: 'smooth',
			})
		},

		onClose() {
			this.$emit('close')
		},

		async onToggleSetting(setting, newValue) {
			try {
				this.loadingToggle[setting] = true
				await this.mainStore.patchAccount({ account: this.account, data: { [setting]: newValue } })
			} catch (error) {
				logger.error('failed to update setting', { error })
			} finally {
				this.loadingToggle[setting] = false
			}
		},
	},
}
</script>
