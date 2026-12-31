<!--
  - SPDX-FileCopyrightText: 2018 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="app-settings">
		<NcAppSettingsDialog
			id="app-settings-dialog"
			v-model:open="showSettings"
			:name="t('mail', 'Mail settings')"
			:showNavigation="true"
			:additionalTrapElements="trapElements">
			<NcAppSettingsSection id="general" :name="t('mail', 'General')">
				<NcButton
					v-if="canRegisterProtocolHandler"
					variant="secondary"
					:aria-label="t('mail', 'Set as default mail app')"
					wide
					@click="registerProtocolHandler">
					{{ t('mail', 'Set as default mail app') }}
				</NcButton>
				<NcNoteCard
					v-else
					type="warning"
					:text="protocolHandlerUnavailableReason" />

				<NcFormGroup :label="t('mail', 'Account settings')">
					<NcFormBox>
						<NcFormBoxButton
							v-for="account in accountsWithEmail"
							:key="account.id"
							:aria-label="t('mail', 'Account settings')"
							@click="openAccountSettings(account.id)">
							<template #icon>
								<IconArrow :size="20" />
							</template>
							{{ account.emailAddress }}
						</NcFormBoxButton>
						<NcFormBoxButton
							v-for="account in delegatedAccounts"
							:key="account.id"
							:aria-label="t('mail', 'Account settings')"
							@click="openAccountSettings(account.id)">
							<template #icon>
								<IconArrow :size="20" />
							</template>
							{{ t('mail', '{email} (delegated)', { email: account.emailAddress }) }}
						</NcFormBoxButton>
						<NcButton
							v-if="allowNewMailAccounts"
							variant="secondary"
							:aria-label="t('mail', 'Add mail account')"
							wide
							@click="openAddMailAccount">
							<template #icon>
								<IconAdd :size="20" />
							</template>
							{{ t('mail', 'Add mail account') }}
						</NcButton>
					</NcFormBox>
				</NcFormGroup>
			</NcAppSettingsSection>

			<NcAppSettingsSection id="appearance" :name="t('mail', 'Appearance')">
				<NcFormBox>
					<NcFormBoxSwitch
						v-model="layoutMessageView"
						:label="t('mail', 'Show all messages in thread')"
						:disabled="hasLoadingState('layout-message-view')"
						:description="t('mail', 'When off, only the selected message will be shown')" />
				</NcFormBox>
				<NcFormBox>
					<NcFormBoxSwitch
						v-model="sortFavorites"
						:label="t('mail', 'Sort favorites up')"
						:disabled="hasLoadingState('sort-favorites')"
						:description="t('mail', 'When on, favorite messages will be sorted to the top of folders')" />
				</NcFormBox>
				<NcFormBox>
					<NcFormBoxSwitch
						v-model="showPriorityInbox"
						:label="t('mail', 'Show priority inbox')"
						:disabled="hasLoadingState('priority-inbox')"
						:description="t('mail', 'When off, the priority inbox is not shown in the navigation. Follow-up reminders are only shown there, so they are hidden too.')" />
				</NcFormBox>
				<NcRadioGroup v-model="layoutMode" :label="t('mail', 'Layout')">
					<NcRadioGroupButton :label="t('mail', 'Vertical split')" value="vertical-split" :disabled="hasLoadingState('layout-mode')">
						<template #icon>
							<VerticalSplit :size="20" />
						</template>
					</NcRadioGroupButton>
					<NcRadioGroupButton :label="t('mail', 'Horizontal split')" value="horizontal-split" :disabled="hasLoadingState('layout-mode')">
						<template #icon>
							<HorizontalSplit :size="20" />
						</template>
					</NcRadioGroupButton>
					<NcRadioGroupButton :label="t('mail', 'List')" value="no-split" :disabled="hasLoadingState('layout-mode')">
						<template #icon>
							<CompactMode :size="20" />
						</template>
					</NcRadioGroupButton>
				</NcRadioGroup>

				<NcFormBox>
					<NcFormBoxSwitch
						v-model="compactMode"
						:label="t('mail', 'Use compact mode')"
						:disabled="hasLoadingState('compact-mode')" />
				</NcFormBox>

				<NcRadioGroup :modelValue="sortOrder" :label="t('mail', 'Sorting')" @update:modelValue="onSortByDate">
					<NcRadioGroupButton :label="t('mail', 'Newest first')" value="newest" :disabled="hasLoadingState('sort-order')" />
					<NcRadioGroupButton :label="t('mail', 'Oldest first')" value="oldest" :disabled="hasLoadingState('sort-order')" />
				</NcRadioGroup>

				<NcRadioGroup :modelValue="threadOrder" :label="t('mail', 'Thread message order')" @update:modelValue="onThreadOrderChange">
					<NcRadioGroupButton :label="t('mail', 'Oldest first')" value="oldest" :disabled="hasLoadingState('thread-order')" />
					<NcRadioGroupButton :label="t('mail', 'Newest first')" value="newest" :disabled="hasLoadingState('thread-order')" />
				</NcRadioGroup>

				<NcDialog
					v-model:open="textBlockDialogOpen"
					:name="t('mail', 'New text block')"
					:isForm="true"
					:additionalTrapElements="trapElements"
					size="normal">
					<NcInputField v-model="localTextBlock.title" :label="t('mail', 'Title of the text block')" />
					<TextEditor
						v-model="localTextBlock.content"
						:isBordered="true"
						:html="true"
						:placeholder="t('mail', 'Content of the text block')"
						:bus="bus" />
					<div class="text-block-buttons">
						<NcButton
							variant="tertiary"
							class="text-block-buttons__button"
							@click="closeTextBlockDialog">
							<template #icon>
								<IconClose :size="20" />
							</template>
							{{ t('mail', 'Cancel') }}
						</NcButton>
						<NcButton
							variant="primary"
							class="text-block-buttons__button"
							:disabled="!localTextBlock.title || !localTextBlock.content"
							@click="newTextBlock">
							<template #icon>
								<IconCheck :size="20" />
							</template>
							{{ t('mail', 'Ok') }}
						</NcButton>
					</div>
				</NcDialog>
			</NcAppSettingsSection>

			<NcAppSettingsSection id="messages" :name="t('mail', 'Messages')">
				<NcFormBox>
					<NcFormBoxSwitch
						v-model="useExternalAvatars"
						:disabled="hasLoadingState('external-avatars')">
						{{ t('mail', 'Avatars from Gravatar and favicons') }}
					</NcFormBoxSwitch>

					<NcFormBoxSwitch
						v-model="searchPriorityBody"
						:disabled="hasLoadingState('search-priority-body')">
						{{ prioritySettingsText }}
					</NcFormBoxSwitch>
				</NcFormBox>

				<NcRadioGroup :modelValue="autoMarkAsRead" :label="t('mail', 'Mark messages as read')" @update:modelValue="onToggleAutoMarkAsRead">
					<NcRadioGroupButton :label="t('mail', 'Immediately')" value="0" :disabled="hasLoadingState('auto-mark-as-read')" />
					<NcRadioGroupButton :label="n('mail', 'After %n second', 'After %n seconds', 3)" value="3000" :disabled="hasLoadingState('auto-mark-as-read')" />
					<NcRadioGroupButton :label="n('mail', 'After %n second', 'After %n seconds', 30)" value="30000" :disabled="hasLoadingState('auto-mark-as-read')" />
					<NcRadioGroupButton :label="t('mail', 'Manually')" value="-1" :disabled="hasLoadingState('auto-mark-as-read')" />
				</NcRadioGroup>

				<NcRadioGroup :modelValue="useBottomReplies" :label="t('mail', 'Reply position')" @update:modelValue="onToggleButtonReplies">
					<NcRadioGroupButton :label="t('mail', 'Top')" :value="false" :disabled="hasLoadingState('reply-mode')" />
					<NcRadioGroupButton :label="t('mail', 'Bottom')" :value="true" :disabled="hasLoadingState('reply-mode')" />
				</NcRadioGroup>

				<NcFormGroup
					:label="t('mail', 'Text blocks')"
					:description="t('mail', 'Reusable pieces of text that can be inserted in messages')">
					<List
						:textBlocks="getMyTextBlocks()" />
					<NcButton variant="secondary" wide @click="() => textBlockDialogOpen = true">
						<template #icon>
							<IconAdd :size="20" />
						</template>
						{{ t('mail', 'New text block') }}
					</NcButton>
					<template v-if="getSharedTextBlocks().length > 0">
						<h6 class="text-blocks-shared-heading">
							{{ t('mail', 'Shared with me') }}
						</h6>
						<List
							:textBlocks="getSharedTextBlocks()"
							:shared="true" />
					</template>
				</NcFormGroup>
			</NcAppSettingsSection>

			<NcAppSettingsSection id="privacy" :name="t('mail', 'Privacy')">
				<NcFormBoxSwitch
					v-model="useDataCollection"
					:label="t('mail', 'Data collection')"
					:description="t('mail', 'Allow the app to collect and process data locally to adapt to your preferences')" />

				<NcFormBoxSwitch
					v-model="useAlwaysShowExternalImages"
					:disabled="hasLoadingState('always-show-external-images')"
					:label="t('mail', 'Always show images')"
					:description="t('mail', 'Load remote images in all messages without asking. Senders can then track when you open their messages.')" />

				<NcFormGroup v-if="!useAlwaysShowExternalImages" :label="t('mail', 'Always show images from')">
					<TrustedSenders />
				</NcFormGroup>
			</NcAppSettingsSection>

			<NcAppSettingsSection id="security" :name="t('mail', 'Security')">
				<NcFormBoxSwitch
					v-model="useInternalAddresses"
					:disabled="hasLoadingState('internal-addresses')"
					:label="internalAddressText"
					:description="t('mail', 'Manage your internal addresses and domains to ensure recognized contacts stay unmarked')" />
				<InternalAddress />

				<NcFormGroup :label="t('mail', 'S/MIME')">
					<NcButton
						class="app-settings-button"
						variant="secondary"
						:aria-label="t('mail', 'Manage certificates')"
						wide
						@click.prevent.stop="displaySmimeCertificateModal = true">
						<template #icon>
							<IconMedal :size="20" />
						</template>
						{{ t('mail', 'Manage certificates') }}
					</NcButton>
					<SmimeCertificateModal
						v-if="displaySmimeCertificateModal"
						@close="displaySmimeCertificateModal = false" />
				</NcFormGroup>

				<NcFormGroup :label="t('mail', 'Mailvelope')">
					<NcNoteCard v-if="mailvelopeIsAvailable" type="success">
						{{ t('mail', 'Mailvelope is enabled for the current domain.') }}
					</NcNoteCard>

					<NcFormBox v-else>
						<NcFormBoxButton
							href="https://www.mailvelope.com/"
							target="_blank"
							:label="t('mail', 'Step 1')"
							:description="t('mail', 'Install the browser extension')"
							invertedAccent />
						<NcFormBoxButton
							:label="t('mail', 'Step 2')"
							:description="t('mail', 'Enable for the current domain')"
							invertedAccent
							@click="mailvelopeAuthorizeDomain">
							<template #icon>
								<IconDomain :size="20" />
							</template>
						</NcFormBoxButton>
					</NcFormBox>
				</NcFormGroup>
			</NcAppSettingsSection>

			<NcAppSettingsSection v-if="followUpFeatureAvailable" id="autotagging-settings" :name="t('mail', 'Assistance features')">
				<NcFormBox>
					<NcFormBoxSwitch
						v-model="useFollowUpReminders"
						:disabled="hasLoadingState('follow-up-reminders')">
						{{ followUpReminderText }}
					</NcFormBoxSwitch>
				</NcFormBox>
			</NcAppSettingsSection>

			<NcAppSettingsSection v-if="contextChatFeatureAvailable" id="context-chat-settings" :name="t('mail', 'Context Chat integration')">
				<NcFormBox>
					<NcFormBoxSwitch
						v-model="useContextChat"
						:disabled="hasLoadingState('index-context-chat')">
						{{ contextChatText }}
					</NcFormBoxSwitch>
				</NcFormBox>
			</NcAppSettingsSection>

			<NcAppSettingsShortcutsSection>
				<NcHotkeyList>
					<NcHotkey :label="t('mail', 'Compose new message')" hotkey="C" />
					<NcHotkey :label="t('mail', 'Newer message')" hotkey="ArrowLeft" />
					<NcHotkey :label="t('mail', 'Older message')" hotkey="ArrowRight" />
					<NcHotkey :label="t('mail', 'Toggle star')" hotkey="S" />
					<NcHotkey :label="t('mail', 'Toggle unread')" hotkey="U" />
					<NcHotkey :label="t('mail', 'Archive')" hotkey="A" />
					<NcHotkey :label="t('mail', 'Delete')" hotkey="Delete" />
					<NcHotkey :label="t('mail', 'Search')" hotkey="Control F" />
					<NcHotkey :label="t('mail', 'Send')" hotkey="Control Enter" />
					<NcHotkey :label="t('mail', 'Save draft')" hotkey="Control S" />
					<NcHotkey :label="t('mail', 'Refresh')" hotkey="R" />
					<NcHotkey :label="t('mail', 'Heading1')" hotkey="Control Alt 1" />
					<NcHotkey :label="t('mail', 'Heading2')" hotkey="Control Alt 2" />
					<NcHotkey :label="t('mail', 'Heading3')" hotkey="Control Alt 3" />
				</NcHotkeyList>
			</NcAppSettingsShortcutsSection>

			<NcAppSettingsSection id="about-settings" :name="t('mail', 'About')">
				<NcFormGroup
					:label="t('mail', 'Acknowledgements')"
					:description="t('mail', 'This application includes CKEditor, an open-source editor. Copyright © CKEditor contributors. Licensed under GPLv2.')" />
			</NcAppSettingsSection>
		</NcAppSettingsDialog>
	</div>
</template>

<script>
import { showError } from '@nextcloud/dialogs'
import { generateUrl } from '@nextcloud/router'
import mitt from 'mitt'
import { mapState, mapStores } from 'pinia'
import NcAppSettingsDialog from '@nextcloud/vue/components/NcAppSettingsDialog'
import NcAppSettingsSection from '@nextcloud/vue/components/NcAppSettingsSection'
import NcAppSettingsShortcutsSection from '@nextcloud/vue/components/NcAppSettingsShortcutsSection'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcFormBox from '@nextcloud/vue/components/NcFormBox'
import NcFormBoxButton from '@nextcloud/vue/components/NcFormBoxButton'
import NcFormBoxSwitch from '@nextcloud/vue/components/NcFormBoxSwitch'
import NcFormGroup from '@nextcloud/vue/components/NcFormGroup'
import NcHotkey from '@nextcloud/vue/components/NcHotkey'
import NcHotkeyList from '@nextcloud/vue/components/NcHotkeyList'
import NcInputField from '@nextcloud/vue/components/NcInputField'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcRadioGroup from '@nextcloud/vue/components/NcRadioGroup'
import NcRadioGroupButton from '@nextcloud/vue/components/NcRadioGroupButton'
import IconArrow from 'vue-material-design-icons/ArrowRight.vue'
import IconCheck from 'vue-material-design-icons/Check.vue'
import IconClose from 'vue-material-design-icons/Close.vue'
import HorizontalSplit from 'vue-material-design-icons/DockBottom.vue'
import VerticalSplit from 'vue-material-design-icons/DockLeft.vue'
import IconDomain from 'vue-material-design-icons/Domain.vue'
import CompactMode from 'vue-material-design-icons/ListBoxOutline.vue'
import IconMedal from 'vue-material-design-icons/MedalOutline.vue'
import IconAdd from 'vue-material-design-icons/Plus.vue'
import InternalAddress from './InternalAddress.vue'
import SmimeCertificateModal from './smime/SmimeCertificateModal.vue'
import List from './textBlocks/List.vue'
import TextEditor from './TextEditor.vue'
import TrustedSenders from './TrustedSenders.vue'
import Logger from '../logger.js'
import { PRIORITY_INBOX_ID } from '../store/constants.js'
import useMainStore from '../store/mainStore.js'

export default {
	name: 'AppSettingsMenu',
	components: {
		TrustedSenders,
		InternalAddress,
		NcButton,
		IconAdd,
		IconMedal,
		IconClose,
		IconCheck,
		SmimeCertificateModal,
		NcAppSettingsDialog,
		NcAppSettingsSection,
		NcAppSettingsShortcutsSection,
		NcRadioGroup,
		NcRadioGroupButton,
		CompactMode,
		VerticalSplit,
		HorizontalSplit,
		List,
		NcDialog,
		NcInputField,
		TextEditor,
		NcFormBox,
		NcFormBoxButton,
		NcFormBoxSwitch,
		NcFormGroup,
		IconDomain,
		NcNoteCard,
		NcHotkeyList,
		NcHotkey,
		IconArrow,
	},

	provide() {
		return {
			addToFocusTrap: (trapElement) => {
				if (!this.trapElements.includes(trapElement)) {
					this.trapElements = [...this.trapElements, trapElement]
				}
			},
		}
	},

	props: {
		open: {
			required: true,
			type: Boolean,
		},
	},

	emits: ['update:open'],

	data() {
		return {
			loadingStates: [],
			prioritySettingsText: t('mail', 'Search the body of messages in priority Inbox'),

			optOutSettingsText: t('mail', 'Activate'),
			contextChatText: t('mail', 'Make mails available to Context Chat'),
			followUpReminderText: t('mail', 'Remind about messages that require a reply but received none'),
			internalAddressText: t('mail', 'Highlight external addresses'),
			toggleAutoTagging: false,
			displaySmimeCertificateModal: false,
			sortOrder: 'newest',
			threadOrder: 'oldest',
			showSettings: false,
			showAccountSettings: false,
			showMailSettings: true,
			selectedAccount: null,
			mailvelopeIsAvailable: false,
			trapElements: [],
			bus: mitt(),
			textBlockDialogOpen: false,
			localTextBlock: {
				title: '',
				content: '',
			},
		}
	},

	computed: {
		...mapStores(useMainStore),
		...mapState(useMainStore, [
			'getAccounts',
			'followUpFeatureAvailable',
			'contextChatFeatureAvailable',
			'getMyTextBlocks',
			'getSharedTextBlocks',
		]),

		canRegisterProtocolHandler() {
			return window.navigator.registerProtocolHandler !== undefined
		},

		protocolHandlerUnavailableReason() {
			if (!window.isSecureContext) {
				return t('mail', 'To use Nextcloud as your default mail application, your instance has to be secured with HTTPS')
			} else {
				return t('mail', 'It looks like your browser does not support the application registration feature.')
			}
		},

		useBottomReplies() {
			return this.mainStore.getPreference('reply-mode', 'top') === 'bottom'
		},

		allowNewMailAccounts() {
			return this.mainStore.getPreference('allow-new-accounts', true)
		},

		accountsWithEmail() {
			return this.getAccounts.filter((account) => account && account.emailAddress && !account.isDelegated)
		},

		delegatedAccounts() {
			return this.getAccounts.filter((account) => account && account.emailAddress && account.isDelegated)
		},

		sortFavorites: {
			get() {
				return this.mainStore.getPreference('sort-favorites', 'false') === 'true'
			},

			set(value) {
				this.onToggleSortFavorites(value)
			},
		},

		showPriorityInbox: {
			get() {
				return this.mainStore.isPriorityInboxShown()
			},

			set(value) {
				this.onToggleShowPriorityInbox(value)
			},
		},

		searchPriorityBody: {
			get() {
				return this.mainStore.getPreference('search-priority-body', 'false') === 'true'
			},

			set(value) {
				this.onToggleSearchPriorityBody(value)
			},
		},

		autoMarkAsRead: {
			get() {
				return this.mainStore.getPreference('auto-mark-as-read', '3000')
			},

			set(value) {
				this.onToggleAutoMarkAsRead(value)
			},
		},

		useExternalAvatars: {
			get() {
				return this.mainStore.getPreference('external-avatars', 'true') === 'true'
			},

			set(value) {
				this.onToggleExternalAvatars(value)
			},
		},

		useDataCollection: {
			get() {
				return this.mainStore.getPreference('collect-data', 'true') === 'true'
			},

			set(value) {
				this.onToggleCollectData(value)
			},
		},

		useAlwaysShowExternalImages: {
			get() {
				return this.mainStore.getPreference('always-show-external-images', 'false') === 'true'
			},

			set(value) {
				this.onToggleAlwaysShowExternalImages(value)
			},
		},

		useContextChat: {
			get() {
				return this.mainStore.getPreference('index-context-chat', 'true') === 'true'
			},

			set(value) {
				this.onToggleContextChat(value)
			},
		},

		useInternalAddresses: {
			get() {
				return this.mainStore.highlightExternalAddresses
			},

			set(value) {
				this.onToggleInternalAddress(value)
			},
		},

		useFollowUpReminders: {
			get() {
				return this.mainStore.getPreference('follow-up-reminders', 'true') === 'true'
			},

			set(value) {
				this.onToggleFollowUpReminders(value)
			},
		},

		layoutMode: {
			get() {
				return this.mainStore.getPreference('layout-mode', 'vertical-split')
			},

			set(value) {
				this.setLayout(value)
			},
		},

		compactMode: {
			get() {
				return this.mainStore.getPreference('compact-mode', 'false') === 'true'
			},

			set(value) {
				this.setCompactMode(value)
			},
		},

		layoutMessageView: {
			get() {
				const preference = this.mainStore.getPreference('layout-message-view')
				return preference === 'threaded' ? true : false
			},

			set(value) {
				if (value) {
					this.setLayoutMessageView('threaded')
				} else {
					this.setLayoutMessageView('singleton')
				}
			},
		},
	},

	watch: {
		showSettings(value) {
			if (!value) {
				this.$emit('update:open', value)
			}
		},

		async open(value) {
			if (value) {
				await this.onOpen()
			}
		},
	},

	mounted() {
		this.sortOrder = this.mainStore.getPreference('sort-order', 'newest')
		this.threadOrder = this.mainStore.getPreference('thread-order', 'oldest')
		document.addEventListener.call(window, 'mailvelope', () => this.checkMailvelope())
		if (!this.mainStore.areTextBlocksFetched()) {
			this.mainStore.fetchMyTextBlocks()
			this.mainStore.fetchSharedTextBlocks()
		}
	},

	updated() {
		this.checkMailvelope()
	},

	methods: {
		hasLoadingState(key) {
			return this.loadingStates.includes(key)
		},

		setLoadingState(key, value) {
			const index = this.loadingStates.indexOf(key)
			if (value && index === -1) {
				this.loadingStates.push(key)
			} else if (!value && index !== -1) {
				this.loadingStates.splice(index, 1)
			}
		},

		openAccountSettings(accountId) {
			this.mainStore.showSettingsForAccountMutation(accountId)
			this.showSettings = false
		},

		checkMailvelope() {
			this.mailvelopeIsAvailable = !!window.mailvelope
		},

		async setLayout(layoutMode) {
			this.setLoadingState('layout-mode', true)

			try {
				await this.mainStore.savePreference({
					key: 'layout-mode',
					value: layoutMode,
				})
			} catch (error) {
				Logger.error('Could not save preferences', { error })
			} finally {
				this.setLoadingState('layout-mode', false)
			}
		},

		async setCompactMode(value) {
			this.setLoadingState('compact-mode', true)

			try {
				await this.mainStore.savePreference({
					key: 'compact-mode',
					value: value ? 'true' : 'false',
				})
			} catch (error) {
				Logger.error('Could not save preferences', { error })
			} finally {
				this.setLoadingState('compact-mode', false)
			}
		},

		async setLayoutMessageView(value) {
			this.setLoadingState('layout-message-view', true)

			try {
				await this.mainStore.savePreference({
					key: 'layout-message-view',
					value,
				})
			} catch (error) {
				Logger.error('Could not save preferences', { error })
			} finally {
				this.setLoadingState('layout-message-view', false)
			}
		},

		async onOpen() {
			this.showSettings = true
		},

		openAddMailAccount() {
			this.showSettings = false
			this.$router.push('/setup')
		},

		onToggleButtonReplies(atBottom) {
			this.setLoadingState('reply-mode', true)

			this.mainStore.savePreference({
				key: 'reply-mode',
				value: atBottom ? 'bottom' : 'top',
			})
				.catch((error) => Logger.error('could not save preferences', { error }))
				.then(() => {
					this.setLoadingState('reply-mode', false)
				})
		},

		onToggleExternalAvatars(enabled) {
			this.setLoadingState('external-avatars', true)

			this.mainStore.savePreference({
				key: 'external-avatars',
				value: enabled ? 'true' : 'false',
			})
				.catch((error) => Logger.error('could not save preferences', { error }))
				.then(() => {
					this.setLoadingState('external-avatars', false)
				})
		},

		async onToggleSearchPriorityBody(enabled) {
			this.setLoadingState('search-priority-body', true)

			try {
				await this.mainStore.savePreference({
					key: 'search-priority-body',
					value: enabled ? 'true' : 'false',
				})
			} catch (error) {
				Logger.error('could not save preferences', { error })
			} finally {
				this.setLoadingState('search-priority-body', false)
			}
		},

		async onToggleAutoMarkAsRead(value) {
			this.setLoadingState('auto-mark-as-read', true)

			try {
				await this.mainStore.savePreference({
					key: 'auto-mark-as-read',
					value: String(value),
				})
			} catch (error) {
				Logger.error('could not save preferences', { error })
				showError(t('mail', 'Could not update preference'))
			} finally {
				this.setLoadingState('auto-mark-as-read', false)
			}
		},

		async onToggleSortFavorites(enabled) {
			this.setLoadingState('sort-favorites', true)

			try {
				await this.mainStore.savePreference({
					key: 'sort-favorites',
					value: enabled ? 'true' : 'false',
				})
			} catch (error) {
				Logger.error('could not save preferences', { error })
			} finally {
				this.setLoadingState('sort-favorites', false)
			}
		},

		async onToggleShowPriorityInbox(enabled) {
			this.setLoadingState('priority-inbox', true)

			try {
				await this.mainStore.savePreference({
					key: 'priority-inbox',
					value: enabled ? 'true' : 'false',
				})
				if (!enabled && this.$route.params.mailboxId === PRIORITY_INBOX_ID) {
					await this.$router.push({
						name: 'mailbox',
						params: { mailboxId: this.mainStore.getDefaultMailboxId() },
					})
				}
			} catch (error) {
				Logger.error('could not save preferences', { error })
				showError(t('mail', 'Could not update preference'))
			} finally {
				this.setLoadingState('priority-inbox', false)
			}
		},

		onToggleCollectData(collect) {
			this.setLoadingState('collect-data', true)

			this.mainStore.savePreference({
				key: 'collect-data',
				value: collect ? 'true' : 'false',
			})
				.catch((error) => Logger.error('could not save preferences', { error }))
				.then(() => {
					this.setLoadingState('collect-data', false)
				})
		},

		async onSortByDate(value) {
			this.setLoadingState('sort-order', true)

			const previousValue = this.sortOrder
			try {
				this.sortOrder = value
				await this.mainStore.savePreference({
					key: 'sort-order',
					value,
				})
				this.mainStore.removeAllEnvelopesMutation()
			} catch (error) {
				Logger.error('could not save preferences', { error })
				this.sortOrder = previousValue
				showError(t('mail', 'Could not update preference'))
			} finally {
				this.setLoadingState('sort-order', false)
			}
		},

		async onThreadOrderChange(value) {
			this.setLoadingState('thread-order', true)

			const previousValue = this.threadOrder
			try {
				this.threadOrder = value
				await this.mainStore.savePreference({
					key: 'thread-order',
					value,
				})
			} catch (error) {
				Logger.error('could not save preferences', { error })
				this.threadOrder = previousValue
				showError(t('mail', 'Could not update preference'))
			} finally {
				this.setLoadingState('thread-order', false)
			}
		},

		async onToggleFollowUpReminders(enabled) {
			this.setLoadingState('follow-up-reminders', true)

			try {
				await this.mainStore.savePreference({
					key: 'follow-up-reminders',
					value: enabled ? 'true' : 'false',
				})
			} catch (error) {
				Logger.error('Could not save preferences', { error })
				showError(t('mail', 'Could not update preference'))
			} finally {
				this.setLoadingState('follow-up-reminders', false)
			}
		},

		async onToggleContextChat(enabled) {
			this.setLoadingState('index-context-chat', true)

			try {
				await this.mainStore.savePreference({
					key: 'index-context-chat',
					value: enabled ? 'true' : 'false',
				})
			} catch (error) {
				Logger.error('Could not save preferences', { error })
				showError(t('mail', 'Could not update preference'))
			} finally {
				this.setLoadingState('index-context-chat', false)
			}
		},

		async onToggleAlwaysShowExternalImages(enabled) {
			this.setLoadingState('always-show-external-images', true)

			try {
				await this.mainStore.savePreference({
					key: 'always-show-external-images',
					value: enabled ? 'true' : 'false',
				})
			} catch (error) {
				Logger.error('Could not save preferences', { error })
				showError(t('mail', 'Could not update preference'))
			} finally {
				this.setLoadingState('always-show-external-images', false)
			}
		},

		async onToggleInternalAddress(enabled) {
			this.setLoadingState('internal-addresses', true)

			try {
				await this.mainStore.savePreference({
					key: 'internal-addresses',
					value: enabled ? 'true' : 'false',
				})
			} catch (error) {
				Logger.error('Could not save preferences', { error })
				showError(t('mail', 'Could not update preference'))
			} finally {
				this.setLoadingState('internal-addresses', false)
			}
		},

		registerProtocolHandler() {
			const url = new URL(generateUrl('apps/mail/compose?uri=%s'), window.location.origin).href
			try {
				window.navigator.registerProtocolHandler('mailto', url, OC.theme.name + ' Mail')
			} catch (err) {
				showError(t('mail', 'Could not register protocol handler'))
				Logger.error('could not register protocol handler', { err })
			}
		},

		mailvelopeAuthorizeDomain() {
			const iframe = document.createElement('iframe')
			iframe.style = 'display: none'
			iframe.src = 'https://api.mailvelope.com/authorize-domain/?api=true'
			document.body.append(iframe)
		},

		newTextBlock() {
			this.mainStore.createTextBlock({ ...this.localTextBlock })
			this.textBlockDialogOpen = false
			this.localTextBlock = {
				title: '',
				content: '',
			}
		},

		closeTextBlockDialog() {
			this.textBlockDialogOpen = false
			this.localTextBlock = {
				title: '',
				content: '',
			}
		},
	},
}
</script>

<style lang="scss" scoped>
.text-block-buttons {
	width: 100%;
	justify-self: end;
	display: flex;
	justify-content: flex-end;
	&__button {
		margin: var(--default-grid-baseline);
	}
}

.text-blocks-shared-heading {
	margin: calc(2 * var(--default-grid-baseline)) 0 0;
	padding-inline: var(--form-element-label-offset);
	font-size: var(--font-size);
	font-weight: var(--font-weight-heading, bold);
}
</style>
