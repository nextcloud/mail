<!--
  - SPDX-FileCopyrightText: 2021 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div
		v-if="showMessageComposer"
		ref="floatingPanel"
		class="floating-composer"
		:class="{
			'floating-composer--maximized': largerModal,
			'floating-composer--with-recipient': showRecipientPane && !error && !warning && recipientPaneOpen,
		}"
		@mousedown.stop>
		<div class="floating-composer__header">
			<h2 class="floating-composer__title">
				{{ modalTitle }}
			</h2>
			<div class="floating-composer__actions">
				<NcButton
					v-if="showRecipientPane"
					class="floating-composer__action--desktop-only"
					variant="tertiary-no-background"
					:aria-label="recipientPaneOpen ? t('mail', 'Hide contact info') : t('mail', 'Show contact info')"
					:title="recipientPaneOpen ? t('mail', 'Hide contact info') : t('mail', 'Show contact info')"
					@click="recipientPaneOpen = !recipientPaneOpen">
					<template #icon>
						<AccountIcon :size="20" />
					</template>
				</NcButton>
				<NcButton
					class="floating-composer__action--fullscreen-toggle"
					variant="tertiary-no-background"
					:aria-label="largerModal ? t('mail', 'Exit full screen') : t('mail', 'Full screen')"
					:title="largerModal ? t('mail', 'Exit full screen') : t('mail', 'Full screen')"
					:disabled="savingModalSize"
					@click="onMaximize">
					<template #icon>
						<MaximizeIcon v-if="!largerModal" :size="20" />
						<DefaultComposerIcon v-else :size="20" />
					</template>
				</NcButton>
				<NcButton
					variant="tertiary-no-background"
					:aria-label="t('mail', 'Minimize composer')"
					:title="t('mail', 'Minimize composer')"
					@click="onMinimize()">
					<template #icon>
						<MinimizeIcon :size="20" />
					</template>
				</NcButton>
				<NcButton
					variant="tertiary-no-background"
					:aria-label="t('mail', 'Close composer')"
					:title="t('mail', 'Close composer')"
					@click="onClose">
					<template #icon>
						<CloseIcon :size="20" />
					</template>
				</NcButton>
			</div>
		</div>
		<div class="floating-composer__content">
			<div v-if="showRecipientPane && !error && !warning && recipientPaneOpen" class="recipient-pane">
				<NcButton
					class="recipient-pane__close"
					variant="tertiary-no-background"
					:aria-label="t('mail', 'Close contact info')"
					@click="recipientPaneOpen = false">
					<template #icon>
						<CloseIcon :size="20" />
					</template>
				</NcButton>
				<RecipientInfo />
			</div>
			<div class="floating-composer__body">
				<KeepAlive>
					<NcEmptyContent
						v-if="error"
						:name="t('mail', 'Error sending your message')"
						class="empty-content"
						role="alert">
						<template #description>
							{{ error }}
						</template>
						<template #action>
							<NcButton variant="tertiary" :aria-label="t('mail', 'Go back')" @click="error = undefined">
								{{ t('mail', 'Go back') }}
							</NcButton>
							<NcButton variant="tertiary" :aria-label="t('mail', 'Retry')" @click="onSend">
								{{ t('mail', 'Retry') }}
							</NcButton>
						</template>
					</NcEmptyContent>
					<NcEmptyContent
						v-else-if="warning"
						:name="t('mail', 'Warning sending your message')"
						class="empty-content"
						role="alert">
						<template #description>
							{{ warning }}
						</template>
						<template #action>
							<NcButton variant="tertiary" :aria-label="t('mail', 'Go back')" @click="warning = undefined">
								{{ t('mail', 'Go back') }}
							</NcButton>
							<NcButton variant="tertiary" :aria-label="t('mail', 'Send anyway')" @click="onForceSend">
								{{ t('mail', 'Send anyway') }}
							</NcButton>
						</template>
					</NcEmptyContent>

					<Composer
						v-else
						ref="composer"
						:fromAccount="composerData.accountId"
						:fromAlias="composerData.aliasId"
						:to="composerData.to"
						:cc="composerData.cc"
						:bcc="composerData.bcc"
						:subject="composerData.subject"
						:attachmentsData="composerData.attachments"
						:body="composerDataBodyAsTextInstance"
						:editorBody="convertEditorBody(composerData)"
						:inReplyToMessageId="composerData.inReplyToMessageId"
						:replyTo="composerData.replyTo"
						:forwardFrom="composerData.forwardFrom"
						:sendAt="composerData.sendAt * 1000"
						:forwardedMessages="forwardedMessages"
						:smartReply="smartReply"
						:canSaveDraft="canSaveDraft"
						:savingDraft="savingDraft"
						:draftSaved="draftSaved"
						:smimeSign="composerData.smimeSign"
						:smimeEncrypt="composerData.smimeEncrypt"
						:isFirstOpen="modalFirstOpen"
						:isDraft="composerData.draftId !== undefined"
						:requestMdn="composerData.requestMdn"
						:isAiGenerated="composerData.isAiGenerated"
						:governanceLabelId="composerData.governanceLabelId"
						:governanceLabelReason="composerData.governanceLabelReason"
						:governanceLabel="composerData.governanceLabel"
						:governanceLabelLocked="composerData.governanceLabelLocked"
						:accounts="accounts"
						@update:fromAccount="patchComposerData({ accountId: $event })"
						@update:fromAlias="patchComposerData({ aliasId: $event })"
						@update:to="patchComposerData({ to: $event })"
						@update:cc="patchComposerData({ cc: $event })"
						@update:bcc="patchComposerData({ bcc: $event })"
						@update:subject="patchComposerData({ subject: $event })"
						@update:attachmentsData="patchComposerData({ attachments: $event })"
						@update:editorBody="patchEditorBody"
						@update:sendAt="patchComposerData({ sendAt: $event / 1000 })"
						@update:smimeSign="patchComposerData({ smimeSign: $event })"
						@update:smimeEncrypt="patchComposerData({ smimeSign: $event })"
						@update:requestMdn="patchComposerData({ requestMdn: $event })"
						@update:isAiGenerated="patchComposerData({ isAiGenerated: $event })"
						@update:smartReply="patchComposerData({ smartReply: $event }, { edited: false })"
						@update:governanceLabelId="patchComposerData({ governanceLabelId: $event })"
						@update:governanceLabelReason="patchComposerData({ governanceLabelReason: $event })"
						@draft="onDraft"
						@discardDraft="discardDraft"
						@send="onSend" />
				</KeepAlive>
			</div>
		</div>
	</div>
</template>

<script>
import { showError, showLoading, showSuccess, TOAST_DEFAULT_TIMEOUT } from '@nextcloud/dialogs'
import { t } from '@nextcloud/l10n'
import { mapActions, mapState, mapStores } from 'pinia'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import AccountIcon from 'vue-material-design-icons/Account.vue'
import DefaultComposerIcon from 'vue-material-design-icons/ArrowCollapse.vue'
import MaximizeIcon from 'vue-material-design-icons/ArrowExpand.vue'
import CloseIcon from 'vue-material-design-icons/Close.vue'
import MinimizeIcon from 'vue-material-design-icons/Minus.vue'
import Composer from './Composer.vue'
import RecipientInfo from './RecipientInfo.vue'
import AttachmentMissingError from '../errors/AttachmentMissingError.js'
import GovernanceLabelError from '../errors/GovernanceLabelError.js'
import ManyRecipientsError from '../errors/ManyRecipientsError.js'
import { matchError } from '../errors/match.js'
import NoSentMailboxConfiguredError from '../errors/NoSentMailboxConfiguredError.js'
import SubjectMissingError from '../errors/SubjectMissingError.js'
import logger from '../logger.js'
import { deleteDraft, saveDraft, updateDraft } from '../service/DraftService.js'
import { UNDO_DELAY } from '../store/constants.js'
import useMainStore from '../store/mainStore.js'
import useOutboxStore from '../store/outboxStore.js'
import { messageBodyToTextInstance } from '../util/message.js'
import { toPlain } from '../util/text.js'

export default {
	name: 'NewMessageModal',
	components: {
		NcButton,
		Composer,
		NcEmptyContent,
		AccountIcon,
		MinimizeIcon,
		RecipientInfo,
		MaximizeIcon,
		DefaultComposerIcon,
		CloseIcon,
	},

	provide() {
		return {
			addToFocusTrap: (trapElement) => this.additionalTrapElements.push(trapElement),
		}
	},

	props: {
		accounts: {
			type: Array,
			required: true,
		},
	},

	data() {
		return {
			original: undefined,
			draftsPromise: Promise.resolve(),
			canSaveDraft: true,
			savingDraft: false,
			draftSaved: false,
			sending: false,
			error: undefined,
			warning: undefined,
			modalFirstOpen: true,
			cookedComposerData: undefined,
			changed: false,
			savingModalSize: false,
			additionalTrapElements: [],
			recipient: {
				name: '',
				email: '',
			},

			recipientPaneOpen: true,
		}
	},

	computed: {
		...mapStores(useOutboxStore, useMainStore),
		...mapState(useMainStore, ['showMessageComposer']),
		...mapActions(useMainStore, ['getPreference']),
		composerDataBodyAsTextInstance() {
			return messageBodyToTextInstance(this.composerData)
		},

		modalTitle() {
			if (this.composerMessage.type === 'outbox') {
				return t('mail', 'Edit message')
			}
			if (this.composerData.draftId !== undefined) {
				return t('mail', 'Draft')
			}
			if (this.composerData.replyTo) {
				return t('mail', 'Reply')
			}
			if (this.composerData.forwardFrom) {
				return t('mail', 'Forward')
			}
			if (this.composerData.subject) {
				return this.composerData.subject
			}
			return t('mail', 'New message')
		},

		composerMessage() {
			return this.mainStore.composerMessage
		},

		composerData() {
			return this.mainStore.composerMessage?.data ?? {}
		},

		forwardedMessages() {
			return this.composerMessage?.options?.forwardedMessages ?? []
		},

		smartReply() {
			return this.composerData?.smartReply ?? null
		},

		largerModal() {
			return this.mainStore.getPreference('modal-size') === 'large'
		},

		showRecipientPane() {
			return this.composerData.to
				&& this.composerData.to.length > 0
				&& !this.largerModal
		},
	},

	watch: {
		'composerData.to': function(newTo, oldTo) {
			if (newTo?.length > 0 && !oldTo?.length) {
				this.recipientPaneOpen = true
			}
		},
	},

	created() {
		const id = this.composerData?.id
		if (id) {
			this.draftsPromise = Promise.resolve(id)
		}
		window.addEventListener('beforeunload', this.onBeforeUnload)
	},

	async mounted() {
		await this.$nextTick()
		this.updateCookedComposerData()
	},

	beforeUnmount() {
		window.removeEventListener('beforeunload', this.onBeforeUnload)
	},

	methods: {
		async onMaximize() {
			this.savingModalSize = true
			try {
				await this.mainStore.saveModalSize(this.largerModal ? 'normal' : 'large')
			} catch (error) {
				logger.error('Failed to save the composer size', { error })
				// TRANSLATORS The composer can be shown in a larger size ("full screen"). This choice is saved on the server.
				showError(t('mail', 'Could not save the composer size'))
			} finally {
				this.savingModalSize = false
			}
		},

		async onMinimize({ showToast = true } = {}) {
			this.modalFirstOpen = false

			await this.mainStore.hideMessageComposerMutation()
			if (!this.mainStore.composerMessageIsSaved && this.changed) {
				await this.onDraft(this.cookedComposerData, { showToast })
			}
		},

		isEmptyNewMessage(data) {
			return !this.composerData.draftId
				&& data?.subject === ''
				&& data.bodyIsEmpty
				&& data.cc.length === 0
				&& data.bcc.length === 0
				&& data.to.length === 0
				&& data.attachments.length === 0
				&& data.sendAt === undefined
		},

		/**
		 * @param {object} data Message data
		 * @param {object=} opts Options
		 * @param {boolean=} opts.showToast Show a toast after saving
		 * @return {Promise<number>} Draft id promise
		 */
		// TODO: when there's no draft is saved, Cloning won't move ie case 2 doesn't work
		onDraft(data, { showToast = false } = {}) {
			if (!this.composerMessage) {
				logger.info('Ignoring draft because there is no message anymore', { data })
				return this.draftsPromise
			}
			if (!this.composerData.id && this.isEmptyNewMessage(data)) {
				logger.debug('Nothing substantial to save, ignoring draft save')
				this.changed = false
				this.canSaveDraft = true
				this.mainStore.setComposerMessageSavedMutation(true)
				return this.draftsPromise
			}
			this.changed = true
			const isOutbox = this.composerMessage.type === 'outbox'
			const outboxMessageId = this.composerData.id

			this.draftsPromise = this.draftsPromise.then(async (id) => {
				this.savingDraft = true
				this.draftSaved = false
				try {
					let idToReturn
					const dataForServer = this.getDataForServer(data, true)
					if (isOutbox) {
						await this.outboxStore.stopMessage({ message: { ...dataForServer, id: outboxMessageId } })
						idToReturn = outboxMessageId
					} else if (!id) {
						if (dataForServer.draftId) {
							this.mainStore.removeEnvelopeMutation({ id: dataForServer.draftId })
						}
						const { id } = await saveDraft(dataForServer)
						dataForServer.id = id
						await this.mainStore.patchComposerData({ id, draftId: dataForServer.draftId })
						idToReturn = id
					} else {
						dataForServer.id = id
						await updateDraft(dataForServer)
						idToReturn = id
					}

					this.canSaveDraft = true
					this.draftSaved = true
					this.mainStore.setComposerMessageSavedMutation(true)

					if (showToast) {
						showSuccess(isOutbox ? t('mail', 'Message saved') : t('mail', 'Draft saved'))
					}

					if (idToReturn !== undefined) {
						return idToReturn
					}
				} catch (error) {
					logger.error('Could not save draft', { error })
					this.canSaveDraft = false
					this.mainStore.setComposerIndicatorDisabledMutation(false)

					if (error instanceof GovernanceLabelError) {
						showError(error.message)
					} else if (showToast) {
						showError(isOutbox ? t('mail', 'Failed to save message') : t('mail', 'Failed to save draft'))
					}

					return id
				} finally {
					this.savingDraft = false
				}
			})

			return this.draftsPromise
		},

		getDataForServer(data) {
			const dataForServer = {
				...data,
				id: data.id,
				accountId: data.accountId,
				to: data.to,
				cc: data.cc,
				bcc: data.bcc,
				attachments: data.attachments,
				aliasId: data.aliasId,
				inReplyToMessageId: data.inReplyToMessageId,
				sendAt: data.sendAt,
				draftId: this.composerData?.draftId,
			}

			if (data.isHtml) {
				delete dataForServer.bodyPlain
			} else {
				delete dataForServer.bodyHtml
			}
			delete dataForServer.bodyIsEmpty

			return dataForServer
		},

		async onSend(data, force = false) {
			logger.debug('sending message', { data })

			if (this.sending) {
				return
			}
			this.sending = true
			let sendingToast
			try {
				if (!force && !data.subject?.trim()) {
					throw new SubjectMissingError()
				}

				if (!force && data.attachments.length === 0) {
					const lines = toPlain(messageBodyToTextInstance(data)).value.toLowerCase().split('\n')
					const wordAttachment = t('mail', 'attachment').toLowerCase()
					const wordAttached = t('mail', 'attached').toLowerCase()
					for (const line of lines) {
						if (line.startsWith('>') || line.startsWith('--')) {
							break
						}
						if (line.includes(wordAttachment) || line.includes(wordAttached)) {
							throw new AttachmentMissingError()
						}
					}
				}

				this.mainStore.setComposerIndicatorDisabledMutation(true)
				this.mainStore.hideMessageComposerMutation()
				sendingToast = showLoading(t('mail', 'Preparing message…'))

				const now = new Date().getTime()
				for (const attachment of data.attachments) {
					if (!attachment.type) {
						// todo move to backend: https://github.com/nextcloud/mail/issues/6227
						attachment.type = 'local'
					}
				}
				const dataForServer = this.getDataForServer({
					...data,
					id: await this.draftsPromise,
					sendAt: data.sendAt ? data.sendAt : Math.floor((now + UNDO_DELAY) / 1000),
				})
				if (dataForServer.sendAt < Math.floor((now + UNDO_DELAY) / 1000)) {
					dataForServer.sendAt = Math.floor((now + UNDO_DELAY) / 1000)
				}

				if (!this.composerData.id) {
					// This is a new message
					const { id } = await saveDraft(dataForServer)
					dataForServer.id = id
					await this.outboxStore.enqueueFromDraft({
						draftMessage: dataForServer,
						id,
					})
				} else if (this.composerMessage.type === 'outbox') {
					// This is an outbox message
					dataForServer.id = this.composerData.id
					await this.outboxStore.updateMessage({
						message: dataForServer,
						id: this.composerData.id,
					})
				} else {
					// This is a draft
					await updateDraft(dataForServer)
					dataForServer.id = this.composerData.id
					await this.outboxStore.enqueueFromDraft({
						draftMessage: dataForServer,
						id: this.composerData.id,
					})
				}

				if (!data.sendAt || data.sendAt < Math.floor((now + UNDO_DELAY) / 1000)) {
					// Awaiting here would keep the modal open for a long time and thus block the user
					this.outboxStore.sendMessageWithUndo({ id: dataForServer.id }).catch((error) => {
						logger.debug('Could not send message', { error })
					})
				}
				if (dataForServer.id) {
					// Remove old draft envelope
					this.mainStore.removeMessageMutation({ id: dataForServer.id })
				}
				await this.mainStore.stopComposerSession()
			} catch (error) {
				if (sendingToast) {
					this.mainStore.setComposerIndicatorDisabledMutation(false)
					this.mainStore.showMessageComposerMutation()
				}
				this.error = await matchError(error, {
					[NoSentMailboxConfiguredError.getName()]() {
						logger.error('could not send message', { error })
						return t('mail', 'No "sent" folder configured. Please pick one in the account settings.')
					},
					[ManyRecipientsError.getName()]() {
						logger.error('could not send message', { error })
						return t('mail', 'You are trying to send to many recipients in To and/or Cc. Consider using Bcc to hide recipient addresses.')
					},
					[GovernanceLabelError.getName()]() {
						logger.info('could not send message', { error })
						showError(error.message, { timeout: TOAST_DEFAULT_TIMEOUT * 4 })
					},
					default(error) {
						logger.error('could not send message', { error })
					},
				})
				this.warning = await matchError(error, {
					[SubjectMissingError.getName()]() {
						logger.info('showing the missing subject warning', { error })
						return t('mail', 'Your message has no subject. Do you want to send it anyway?')
					},
					[AttachmentMissingError.getName()]() {
						logger.info('showing the did you forgot an attachment warning', { error })
						return t('mail', 'You mentioned an attachment. Did you forget to add it?')
					},
					default(error) {
						logger.warn('Could not send message', { error })
					},
				})
				if (!this.error && !this.warning && !(error instanceof GovernanceLabelError)) {
					showError(t('mail', 'Could not send message'), { timeout: TOAST_DEFAULT_TIMEOUT * 4 })
				}
			} finally {
				sendingToast?.hideToast()
				this.sending = false
			}

			// Sync sent mailbox when it's currently open
			const account = this.mainStore.getAccount(data.accountId)
			if (account && parseInt(this.$route.params.mailboxId, 10) === account.sentMailboxId) {
				setTimeout(() => {
					this.mainStore.syncEnvelopes({
						mailboxId: account.sentMailboxId,
						query: '',
						init: false,
					})
				}, 500)
			}
		},

		async onForceSend() {
			await this.onSend(this.cookedComposerData, true)
		},

		recipientToRfc822(recipient) {
			if (recipient.email === recipient.label) {
				// From mailto or sender without proper label
				return recipient.email
			} else if (recipient.label === '') {
				// Invalid label
				return recipient.email
			} else if (recipient.email.search(/^[a-zA-Z]+:/) === 0) {
				// Group integration
				return recipient.email
			} else {
				// Proper layout with label
				return `"${recipient.label}" <${recipient.email}>`
			}
		},

		async discardDraft() {
			let id = await this.draftsPromise
			const isOutbox = this.composerMessage.type === 'outbox'
			if (isOutbox) {
				id = this.composerMessage.data.id
			}

			// It's safe to stop the session and ultimately destroy this component as only data
			// local to this function is accessed afterwards
			await this.mainStore.stopComposerSession()

			try {
				if (isOutbox) {
					await this.outboxStore.deleteMessage({ id })
				} else {
					deleteDraft(id)
				}
				showSuccess(t('mail', 'Message discarded'))
			} catch (error) {
				logger.error('Could not discard draft', { error })
				showError(t('mail', 'Could not discard message'))
			}
		},

		convertEditorBody(composerData) {
			if (composerData.isHtml) {
				return composerData.bodyHtml
			}

			return composerData.bodyPlain
		},

		patchEditorBody(editorBody, edited = true) {
			if (this.composerData.isHtml) {
				this.patchComposerData({ bodyHtml: editorBody }, { edited })
			} else {
				this.patchComposerData({ bodyPlain: editorBody }, { edited })
			}
		},

		updateCookedComposerData() {
			if (!this.$refs.composer) {
				// Composer is not rendered yet
				return
			}

			// Extract data to save drafts while the composer is not rendered.
			// This is hacky but there is no other way for now.
			this.cookedComposerData = this.$refs.composer.getMessageData()
		},

		async patchComposerData(data, { edited = true } = {}) {
			if (edited) {
				this.changed = true
			}
			this.updateCookedComposerData()
			// The composer emits a last update while it is being torn down, when its
			// ref is already gone and no cooked data can be extracted any more.
			const isHtml = this.cookedComposerData?.isHtml ?? this.composerData.isHtml
			await this.mainStore.patchComposerData({ ...data, isHtml }, { edited })
		},

		onBeforeUnload(e) {
			if (this.canSaveDraft && this.changed) {
				e.preventDefault()
				e.returnValue = true
				if (!this.composerMessage.indicatorDisabled) {
					this.mainStore.showMessageComposerMutation()
				}
			} else {
				logger.debug('no unsaved changes, closing')
			}
		},

		async onClose() {
			const isOutbox = this.composerMessage.type === 'outbox'
			const isEmpty = !isOutbox && this.isEmptyNewMessage(this.cookedComposerData)
			const savingToast = this.changed && !isEmpty
				? showLoading(isOutbox ? t('mail', 'Saving message…') : t('mail', 'Saving draft…'))
				: undefined
			this.mainStore.setComposerIndicatorDisabledMutation(true)
			try {
				if (isEmpty) {
					this.mainStore.hideMessageComposerMutation()
					const id = await this.draftsPromise
					if (id) {
						await deleteDraft(id)
					}
					this.mainStore.setComposerMessageSavedMutation(true)
					await this.mainStore.stopComposerSession({ moveToImap: false })
					return
				}

				await this.onMinimize({ showToast: false })

				// End the session only if all unsaved changes have been saved
				if (this.canSaveDraft && (!this.changed || this.draftSaved)) {
					logger.debug('Closing composer session due to close button click')
					await this.mainStore.stopComposerSession({
						restoreOriginalSendAt: true,
						moveToImap: this.changed,
						id: this.composerData.id,
					})
					if (this.changed) {
						showSuccess(isOutbox ? t('mail', 'Message saved') : t('mail', 'Draft saved'))
					}
					return
				}
			} catch (error) {
				logger.error('Could not close composer session', { error })
			} finally {
				savingToast?.hideToast()
			}

			this.mainStore.setComposerIndicatorDisabledMutation(false)
			this.mainStore.showMessageComposerMutation()
			const errorMessage = isOutbox ? t('mail', 'Failed to save message') : t('mail', 'Failed to save draft')
			showError(isEmpty ? t('mail', 'Could not discard message') : errorMessage, { timeout: TOAST_DEFAULT_TIMEOUT * 4 })
		},
	},
}

</script>

<style lang="scss" scoped>
$composer-width: 600px;
$recipient-pane-width: 400px;
$composer-height: 500px;
$header-height: calc(var(--default-clickable-area) + calc(var(--default-grid-baseline) * 2));
$bottom-offset: calc(var(--body-container-margin, 0px) + var(--default-grid-baseline));
$panel-max-height: calc(100vh - (var(--body-container-margin, 0px) + var(--default-grid-baseline) * 3) - 40px);

.floating-composer {
	position: fixed;
	bottom: $bottom-offset;
	inset-inline-end: calc(var(--body-container-margin, 0px) + var(--default-grid-baseline));
	z-index: 9001;

	width: $composer-width;
	max-width: calc(100vw - 2 * var(--default-grid-baseline));
	height: auto;
	min-height: $composer-height;
	max-height: $panel-max-height;
	overflow: hidden;

	display: flex;
	flex-direction: column;

	background-color: var(--color-main-background);
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large);
	box-shadow: 0 4px 24px rgba(0, 0, 0, 0.15);

	&--maximized {
		inset-inline-end: 10vw;
		bottom: 10vh;
		width: 80vw;
		max-width: 80vw;
		height: 80vh;
		max-height: 80vh;
	}

	&--with-recipient {
		width: calc(#{$composer-width} + #{$recipient-pane-width});
	}

	@media (max-width: #{$composer-width}) {
		inset-inline-end: 0;
		inset-inline-start: 0;
		top: var(--header-height, 44px);
		bottom: 0;
		width: 100%;
		max-width: 100%;
		min-height: 0;
		height: calc(100% - var(--header-height, 44px));
		max-height: calc(100% - var(--header-height, 44px));
		border-radius: 0;

		.floating-composer__action--desktop-only,
		.floating-composer__action--fullscreen-toggle {
			display: none;
		}
	}
}

.recipient-pane {
	flex: 0 0 $recipient-pane-width;
	overflow-y: auto;
	position: relative;
	border-inline-end: 1px solid var(--color-border);
	padding: calc(var(--default-grid-baseline) * 2);
	padding-top: calc(var(--default-grid-baseline) * 6);

	@media (max-width: #{$composer-width}) {
		display: none;
	}
}

.recipient-pane__close {
	position: absolute;
	top: var(--default-grid-baseline);
	inset-inline-end: 8px;
}

.floating-composer__header {
	position: relative;
	z-index: 101;
	display: flex;
	align-items: center;
	height: $header-height;
	flex-shrink: 0;
	padding: 0 calc(var(--default-grid-baseline) * 2);
	border-bottom: 1px solid var(--color-border);
	border-radius: var(--border-radius-large) var(--border-radius-large) 0 0;
	background-color: var(--color-main-background);
	cursor: default;
	user-select: none;
}

.floating-composer__title {
	flex: 1;
	margin: 0;
	font-size: var(--default-font-size);
	font-weight: bold;
	overflow: hidden;
	text-overflow: ellipsis;
	white-space: nowrap;
}

.floating-composer__actions {
	display: flex;
	flex-shrink: 0;
	gap: 0;
}

.floating-composer__content {
	display: flex;
	flex-direction: row;
	flex: 1;
	min-height: 0;
	overflow: hidden;
}

.floating-composer__body {
	flex: 1;
	overflow-y: auto;
	min-height: 0;
	min-width: 0;
	display: flex;
	flex-direction: column;
}

.empty-content {
	height: 100%;
	display: flex;
}
</style>
