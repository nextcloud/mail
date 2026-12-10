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
			key="alias-settings"
			:name="t('mail', 'Aliases')">
			<AliasSettings :account="account" @renamePrimaryAlias="scrollToAccountSettings" />
		</NcAppSettingsSection>
		<NcAppSettingsSection
			id="certificate-settings"
			key="certificate-settings"
			:name="t('mail', 'Alias to S/MIME certificate mapping')">
			<CertificateSettings :account="account" />
		</NcAppSettingsSection>
		<NcAppSettingsSection id="writing-mode" key="writing-mode" :name="t('mail', 'Writing mode')">
			<p class="settings-hint">
				{{ t('mail', 'Preferred writing mode for new messages and replies.') }}
			</p>
			<EditorSettings :account="account" />
		</NcAppSettingsSection>
		<NcAppSettingsSection id="signature" key="signature" :name="t('mail', 'Signature')">
			<p class="settings-hint">
				{{ t('mail', 'A signature is added to the text of new messages and replies.') }}
			</p>
			<SignatureSettings :account="account" />
		</NcAppSettingsSection>
		<NcAppSettingsSection id="default-folders" key="default-folders" :name=" t('mail', 'Default folders')">
			<p class="settings-hint">
				{{
					t('mail', 'The folders to use for drafts, sent messages, deleted messages, archived messages and junk messages.')
				}}
			</p>
			<AccountDefaultsSettings :account="account" />
		</NcAppSettingsSection>
		<NcAppSettingsSection id="trash-retention" key="trash-retention" :name=" t('mail', 'Automatic trash deletion')">
			<p class="settings-hint">
				{{ t('mail', 'Days after which messages in Trash will automatically be deleted:') }}
			</p>
			<TrashRetentionSettings :account="account" />
		</NcAppSettingsSection>
		<NcAppSettingsSection
			v-if="account"
			id="out-of-office-replies"
			key="out-of-office-replies"
			:name="t('mail', 'Autoresponder')">
			<p class="settings-hint">
				{{ t('mail', 'Automated reply to incoming messages. If someone sends you several messages, this automated reply will be sent at most once every 4 days.') }}
			</p>
			<OutOfOfficeForm v-if="account.sieveEnabled" :account="account" />
			<SieveDisabledHint v-else />
		</NcAppSettingsSection>
		<NcAppSettingsSection
			v-if="account && systemVersion >= 33"
			id="calendar-settings"
			key="calendar-settings"
			:name="t('mail', 'Calendar settings')">
			<CalendarSettings :account="account" />
		</NcAppSettingsSection>
		<NcAppSettingsSection
			v-if="account"
			id="classification"
			key="classification"
			:name="t('mail', 'Classification settings')">
			<NcCheckboxRadioSwitch
				id="auto-classification-enabled"
				:modelValue="account.classificationEnabled"
				:disabled="loadingClassificationToggle"
				@update:modelValue="onToggleClassification">
				{{ t('mail', 'Enable mark as important classification') }}
			</NcCheckboxRadioSwitch>
			<NcCheckboxRadioSwitch
				v-if="triageAvailable"
				id="inbox-triage-enabled"
				:modelValue="account.triageEnabled"
				:disabled="loadingTriageToggle"
				@update:modelValue="onToggleTriage">
				{{ t('mail', 'Sort unread messages in the priority inbox with AI') }}
				<template #description>
					{{ t('mail', 'Sender, subject and first lines of unread inbox messages are sent to the configured AI provider.') }}
				</template>
			</NcCheckboxRadioSwitch>
		</NcAppSettingsSection>
		<!-- TRANSLATORS: Settings for searching in a folder -->
		<NcAppSettingsSection id="mailbox_search" key="mailbox_search" :name="t('mail', 'Folder search')">
			<SearchSettings :account="account" />
		</NcAppSettingsSection>
		<NcAppSettingsSection
			v-if="account"
			id="quick-actions-settings"
			key="quick-actions-settings"
			:name="t('mail', 'Quick actions')">
			<Settings :key="account.accountId" ref="quickActions" :account="account" />
		</NcAppSettingsSection>
		<NcAppSettingsSection
			v-if="account"
			id="mail-filters"
			key="mail-filters"
			:name="t('mail', 'Filters')">
			<p class="settings-hint">
				{{ t('mail', 'Rules that are applied to incoming messages, for example to move them into a folder or flag them.') }}
			</p>
			<div v-if="account.sieveEnabled" id="mail-filters">
				<MailFilters :key="account.accountId" ref="mailFilters" :account="account" />
			</div>
			<SieveDisabledHint v-else />
		</NcAppSettingsSection>
		<NcAppSettingsSection
			v-if="showServerSettings"
			id="mail-server"
			key="mail-server"
			ref="mail-server"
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
			key="sieve-settings"
			:name="t('mail', 'Sieve server')">
			<div id="sieve-settings">
				<SieveAccountForm
					:key="account.accountId"
					ref="sieveAccountForm"
					:account="account" />
			</div>
		</NcAppSettingsSection>
		<NcAppSettingsSection
			v-if="account && account.sieveEnabled"
			id="sieve-filter"
			key="sieve-filter"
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
import { loadState } from '@nextcloud/initial-state'
import { mapStores } from 'pinia'
import NcAppSettingsDialog from '@nextcloud/vue/components/NcAppSettingsDialog'
import NcAppSettingsSection from '@nextcloud/vue/components/NcAppSettingsSection'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import AccountDefaultsSettings from '../components/AccountDefaultsSettings.vue'
import AccountForm from '../components/AccountForm.vue'
import AliasSettings from '../components/AliasSettings.vue'
import EditorSettings from '../components/EditorSettings.vue'
import SignatureSettings from '../components/SignatureSettings.vue'
import CalendarSettings from './CalendarSettings.vue'
import CertificateSettings from './CertificateSettings.vue'
import MailFilters from './mailFilter/MailFilters.vue'
import OutOfOfficeForm from './OutOfOfficeForm.vue'
import Settings from './quickActions/Settings.vue'
import SearchSettings from './SearchSettings.vue'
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
		EditorSettings,
		SignatureSettings,
		NcAppSettingsDialog,
		NcAppSettingsSection,
		AccountDefaultsSettings,
		CalendarSettings,
		OutOfOfficeForm,
		CertificateSettings,
		TrashRetentionSettings,
		SearchSettings,
		MailFilters,
		Settings,
		NcCheckboxRadioSwitch,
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
			loadingClassificationToggle: false,
			loadingTriageToggle: false,
			triageAvailable: loadState('mail', 'llm_triage_available', false),
			systemVersion: parseInt(OC.config.version.split('.')[0], 10),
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
	},

	watch: {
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
		if (this.account.sieveEnabled) {
			logger.debug(`Load active sieve script for account ${this.account.accountId}`)
			this.mainStore.fetchActiveSieveScript({
				accountId: this.account.id,
			})
		}
	},

	methods: {
		scrollToAccountSettings() {
			this.$refs.accountForm?.$el.scrollIntoView({
				behavior: 'smooth',
			})
		},

		onClose() {
			this.$emit('close')
		},

		async onToggleClassification(classificationEnabled) {
			this.loadingClassificationToggle = true
			await this.mainStore.patchAccount({ account: this.account, data: { classificationEnabled } })
			this.loadingClassificationToggle = false
		},

		async onToggleTriage(triageEnabled) {
			this.loadingTriageToggle = true
			try {
				await this.mainStore.patchAccount({ account: this.account, data: { triageEnabled } })
			} catch (error) {
				logger.error('could not change inbox triage', { error })
			} finally {
				this.loadingTriageToggle = false
			}
		},
	},
}
</script>

<style lang="scss" scoped>
.settings-hint {
	margin-top: calc(var(--default-grid-baseline) * -3);
	margin-bottom: calc(var(--default-grid-baseline) * 2);
	color: var(--color-text-maxcontrast);
}

.app-settings-section {
	margin-bottom: calc(var(--default-grid-baseline) * 12);
}
</style>
