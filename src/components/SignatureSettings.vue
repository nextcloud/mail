<!--
  - SPDX-FileCopyrightText: 2019 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<NcFormBox>
		<NcFormBoxSwitch
			:label="t('mail', 'Place signature above quoted text')"
			:modelValue="account.signatureAboveQuote"
			:disabled="savingSignatureAbove"
			@update:modelValue="onToggleSignatureAbove" />
	</NcFormBox>

	<div>
		<NcSelect
			v-if="identities.length > 1"
			:allowEmpty="false"
			:options="identities"
			:aria-label-combobox="t('mail', 'Select an alias')"
			:searchable="false"
			:modelValue="identity"
			label="label"
			trackBy="id"
			@option:selected="changeIdentity" />

		<!-- Plugins are picked when the editor is created, so re-create it whenever html changes -->
		<TextEditor
			:key="allowHtml"
			v-model="signature"
			:html="allowHtml"
			:isBordered="true"
			:placeholder="t('mail', 'Signature …')"
			:bus="bus" />

		<NcNoteCard v-if="isLargeSignature" type="warning">
			<!-- TRANSLATORS: "It is added to every message" refers to the signature, not to the image -->
			<p>{{ t('mail', 'This signature is larger than 2 MB, usually because an image is embedded in it. It is added to every message you send and may slow down the editor.') }}</p>
		</NcNoteCard>

		<NcNoteCard v-if="overridesPlainText" type="warning">
			<!-- TRANSLATORS: "writing mode", "rich text" and "plain text" are labels of the Writing mode setting -->
			<p>{{ t('mail', 'This signature contains images. New messages will use rich text, even though your writing mode is set to plain text.') }}</p>
		</NcNoteCard>

		<div class="mail-button-row">
			<NcButton
				variant="primary"
				:disabled="loading"
				:aria-label="t('mail', 'Save signature')"
				@click="saveSignature">
				<template #icon>
					<NcLoadingIcon v-if="loading" :size="20" fillColor="white" />
					<IconCheck v-else :size="20" />
				</template>
				{{ t('mail', 'Save signature') }}
			</NcButton>
			<NcButton
				v-if="signature"
				:aria-label="t('mail', 'Delete')"
				variant="tertiary-no-background"
				@click="deleteSignature">
				{{ t('mail', 'Delete') }}
			</NcButton>
		</div>
	</div>
</template>

<script>
import mitt from 'mitt'
import { mapStores } from 'pinia'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcFormBox from '@nextcloud/vue/components/NcFormBox'
import NcFormBoxSwitch from '@nextcloud/vue/components/NcFormBoxSwitch'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import IconCheck from 'vue-material-design-icons/Check.vue'
import TextEditor from './TextEditor.vue'
import logger from '../logger.js'
import { EDITOR_MODE_HTML } from '../store/constants.js'
import useMainStore from '../store/mainStore.js'
import { containsImage, detect, toHtml } from '../util/text.js'

export default {
	name: 'SignatureSettings',
	components: {
		TextEditor,
		NcNoteCard,
		NcSelect,
		NcButton,
		NcFormBox,
		NcFormBoxSwitch,
		NcLoadingIcon,
		IconCheck,
	},

	props: {
		account: {
			type: Object,
			required: true,
		},
	},

	data() {
		return {
			loading: false,
			bus: mitt(),
			identity: null,
			signature: '',
			// Snapshot from the loaded signature: deleting the image while editing must
			// not swap the editor under the cursor
			signatureEnforcesHtml: false,
			savingSignatureAbove: false,
		}
	},

	computed: {
		...mapStores(useMainStore),
		identities() {
			const identities = this.account.aliases.map((alias) => {
				return {
					id: alias.id,
					label: alias.name + ' (' + alias.alias + ')',
					signature: alias.signature,
				}
			})

			identities.unshift({
				id: -1,
				label: this.account.name + ' (' + this.account.emailAddress + ')',
				signature: this.account.signature,
			})

			return identities
		},

		/**
		 * Plain text accounts get the plain text editor so they can't add images to
		 * their signature in the first place. Signatures that already contain one
		 * keep the rich text editor, otherwise the image would be stripped on load
		 * and silently lost on save.
		 *
		 * @return {boolean}
		 */
		allowHtml() {
			return this.account.editorMode === EDITOR_MODE_HTML || this.signatureEnforcesHtml
		},

		/**
		 * Unlike allowHtml this follows the current content so the warning disappears
		 * as soon as the image is gone.
		 *
		 * @return {boolean}
		 */
		overridesPlainText() {
			return this.account.editorMode !== EDITOR_MODE_HTML
				&& !!this.signature
				&& containsImage(this.signature)
		},

		isLargeSignature() {
			return (new Blob([this.signature])).size > 2 * 1024 * 1024
		},
	},

	beforeMount() {
		this.changeIdentity(this.identities[0])
	},

	methods: {
		async onToggleSignatureAbove(val) {
			try {
				this.savingSignatureAbove = true

				await this.mainStore.patchAccount({
					account: this.account,
					data: {
						signatureAboveQuote: val,
					},
				})
				logger.debug('signature above quoted updated to ' + val)
			} catch (e) {
				logger.error('could not update signature above quote', { e })
			} finally {
				this.savingSignatureAbove = false
			}
		},

		changeIdentity(identity) {
			logger.debug('select identity', { identity })
			this.identity = identity
			this.signature = identity.signature
				? toHtml(detect(identity.signature)).value
				: ''
			this.signatureEnforcesHtml = containsImage(this.signature)
		},

		async deleteSignature() {
			this.signature = ''
			await this.saveSignature()
		},

		async saveSignature() {
			this.loading = true

			const payload = {
				account: this.account,
				signature: this.signature,
			}

			if (this.identity.id > -1) {
				payload.aliasId = this.identity.id
				return this.mainStore.updateAliasSignature(payload)
					.then(() => {
						logger.info('signature updated')
						this.loading = false
					})
					.catch((error) => {
						logger.error('could not update account signature', { error })
						throw error
					})
			}

			return this.mainStore.updateAccountSignature(payload)
				.then(() => {
					logger.info('signature updated')
					this.loading = false
				})
				.catch((error) => {
					logger.error('could not update account signature', { error })
					throw error
				})
		},
	},
}
</script>
