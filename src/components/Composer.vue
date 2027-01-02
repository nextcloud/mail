<!--
  - SPDX-FileCopyrightText: 2018 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div
		class="message-composer"
		@dragover.prevent
		@drop="onDrop"
		@paste="onPaste">
		<NcReferencePickerModal
			v-if="isPickerOpen"
			id="reference-picker"
			@submit="onPicked"
			@cancel="closePicker" />
		<TextBlockModal v-if="isTextBlockPickerOpen" @close="isTextBlockPickerOpen = false" @insert="onTextBlockInsert" />
		<div class="composer-fields composer-fields__from mail-account">
			<label class="from-label" for="from">
				{{ t('mail', 'From') }}
			</label>
			<div class="composer-fields--custom">
				<NcSelect
					id="from"
					labelOutside
					:clearable="false"
					:modelValue="selectedAlias"
					:options="aliases"
					label="name"
					:getOptionKey="(option) => option.selectId"
					:searchable="false"
					:placeholder="t('mail', 'Select account')"
					:aria-label-combobox="t('mail', 'Select account')"
					:clearOnSelect="false"
					:appendToBody="false"
					:selectable="(option) => option.selectable"
					@option:selected="onAliasChange">
					<template #option="option">
						{{ formatAliases(option) }}
					</template>

					<template #selected-option="option">
						{{ formatAliases(option) }}
					</template>
				</NcSelect>
			</div>
		</div>
		<div class="composer-fields">
			<label class="to-label" for="to">
				{{ t('mail', 'To') }}
			</label>
			<div class="composer-fields--custom">
				<NcSelect
					id="to"
					ref="toLabel"
					:modelValue="selectTo"
					class="select to-select"
					:options="selectableRecipients.filter(recipient => !selectTo.some(to => to.email === recipient.email))"
					:getOptionKey="(option) => option.email"
					:taggable="true"
					:aria-label-combobox="t('mail', 'Select recipient')"
					:filterBy="(option, label, search) => filterOption(option, label, search, 'to')"
					:dropdownShouldOpen="shouldOpenRecipientDropdown"
					:multiple="true"
					:clearSearchOnSelect="true"
					:loading="loadingIndicatorTo"
					:reducible="true"
					:clearable="true"
					:noWrap="!toExpanded"
					:appendToBody="false"
					:createOption="createRecipientOption"
					:clearSearchOnBlur="() => clearOnBlur('to')"
					@update:modelValue="saveDraftDebounced"
					@option:selecting="onNewToAddr"
					@search:blur="onToFieldBlur"
					@search="onAutocomplete($event, 'to')">
					<template #search="{ events, attributes }">
						<input
							:placeholder="t('mail', 'Contact or email address …')"
							type="search"
							class="vs__search"
							v-bind="attributes"
							v-on="events">
					</template>
					<template #selected-option-container="{ option }">
						<RecipientListItem
							v-if="toExpanded || getRecipientIndex(selectTo, option) === 0"
							:option="option"
							class="vs__selected selected"
							@removeRecipient="onRemoveRecipient(option, 'to')" />
						<NcButton
							v-else-if="getRecipientIndex(selectTo, option) === 1"
							:key="option.email"
							variant="tertiary"
							class="vs__selected recipient-overflow"
							@click.prevent.stop="toExpanded = true">
							+{{ selectTo.length - 1 }}
						</NcButton>
						<span v-else />
					</template>
					<template #option="option">
						<div>
							<NcListItemIcon
								:noMargin="true"
								:name="option.label"
								:subname="getSubnameForRecipient(option)"
								:iconClass="!option.id ? 'icon-user' : null"
								:url="option.photo" />
						</div>
					</template>
				</NcSelect>
			</div>
			<div class="composer-fields__to-footer">
				<p
					v-if="displayMissingToWarning"
					role="alert"
					class="composer-fields__helper-text">
					{{ t('mail', 'Messages with no \'To\' recipients may be rejected by some mail providers.') }}
				</p>
				<NcButton
					size="small"
					variant="tertiary-no-background"
					class="copy-toggle"
					@click="toggleViewMode">
					{{ t('mail', 'Cc/Bcc') }}
				</NcButton>
			</div>
		</div>
		<div v-if="showCC" class="composer-fields">
			<label for="cc" class="cc-label">
				{{ t('mail', 'Cc') }}
			</label>
			<div class="composer-fields--custom">
				<NcSelect
					id="cc"
					ref="toLabel"
					:modelValue="selectCc"
					class="select"
					:class="{ opened: !autoLimit }"
					:options="selectableRecipients.filter(recipient => !selectCc.some(cc => cc.email === recipient.email))"
					:getOptionKey="(option) => option.email"
					:noWrap="!ccExpanded"
					:filterBy="(option, label, search) => filterOption(option, label, search, 'cc')"
					:dropdownShouldOpen="shouldOpenRecipientDropdown"
					:taggable="true"
					:clearSearchOnBlur="() => clearOnBlur('cc')"
					:appendToBody="false"
					:multiple="true"
					:placeholder="t('mail', 'Contact or email address …')"
					:aria-label-combobox="t('mail', 'Contact or email address …')"
					:clearSearchOnSelect="true"
					:loading="loadingIndicatorCc"
					:reducible="true"
					:clearable="true"
					:createOption="createRecipientOption"
					@update:modelValue="saveDraftDebounced"
					@option:selecting="onNewCcAddr"
					@search:blur="onNewCcAddr"
					@search="onAutocomplete($event, 'cc')">
					<template #search="{ events, attributes }">
						<input
							:placeholder="t('mail', 'Contact or email address …')"
							type="search"
							class="vs__search"
							v-bind="attributes"
							v-on="events">
					</template>
					<template #selected-option-container="{ option }">
						<RecipientListItem
							v-if="ccExpanded || getRecipientIndex(selectCc, option) === 0"
							:option="option"
							class="vs__selected"
							@removeRecipient="onRemoveRecipient(option, 'cc')" />
						<NcButton
							v-else-if="getRecipientIndex(selectCc, option) === 1"
							:key="option.email"
							variant="tertiary"
							class="vs__selected recipient-overflow"
							@click.prevent.stop="ccExpanded = true">
							+{{ selectCc.length - 1 }}
						</NcButton>
						<span v-else />
					</template>
					<template #option="option">
						<div>
							<NcListItemIcon
								:noMargin="true"
								:name="option.label"
								:subname="getSubnameForRecipient(option)"
								:url="option.photo"
								:iconClass="!option.id ? 'icon-user' : null" />
						</div>
					</template>
				</NcSelect>
			</div>
		</div>
		<div v-if="showBCC" class="composer-fields">
			<label for="bcc" class="bcc-label">
				{{ t('mail', 'Bcc') }}
			</label>
			<div class="composer-fields--custom">
				<NcSelect
					id="bcc"
					ref="toLabel"
					:modelValue="selectBcc"
					class="select"
					:class="{ opened: !autoLimit }"
					:noWrap="!bccExpanded"
					:filterBy="(option, label, search) => filterOption(option, label, search, 'bcc')"
					:options="selectableRecipients.filter(recipient => !selectBcc.some(bcc => bcc.email === recipient.email))"
					:getOptionKey="(option) => option.email"
					:dropdownShouldOpen="shouldOpenRecipientDropdown"
					:taggable="true"
					:clearSearchOnBlur="() => clearOnBlur('bcc')"
					:appendToBody="false"
					:multiple="true"
					:placeholder="t('mail', 'Contact or email address …')"
					:aria-label-combobox="t('mail', 'Contact or email address …')"
					:clearSearchOnSelect="true"
					:resetOnOptionsChange="true"
					:loading="loadingIndicatorBcc"
					:clearable="true"
					:createOption="createRecipientOption"
					@update:modelValue="saveDraftDebounced"
					@option:selecting="onNewBccAddr"
					@search:blur="onNewBccAddr"
					@search="onAutocomplete($event, 'bcc')">
					<template #search="{ events, attributes }">
						<input
							:placeholder="t('mail', 'Contact or email address …')"
							type="search"
							class="vs__search"
							v-bind="attributes"
							dir="auto"
							v-on="events">
					</template>
					<template #selected-option-container="{ option }">
						<RecipientListItem
							v-if="bccExpanded || getRecipientIndex(selectBcc, option) === 0"
							:option="option"
							class="vs__selected"
							@removeRecipient="onRemoveRecipient(option, 'bcc')" />
						<NcButton
							v-else-if="getRecipientIndex(selectBcc, option) === 1"
							:key="option.email"
							variant="tertiary"
							class="vs__selected recipient-overflow"
							@click.prevent.stop="bccExpanded = true">
							+{{ selectBcc.length - 1 }}
						</NcButton>
						<span v-else />
					</template>
					<template #option="option">
						<div>
							<NcListItemIcon
								:noMargin="true"
								:name="option.label"
								:subname="getSubnameForRecipient(option)"
								:url="option.photo"
								:iconClass="!option.id ? 'icon-user' : null" />
						</div>
					</template>
				</NcSelect>
			</div>
		</div>
		<div class="composer-fields composer-fields--subject">
			<label for="subject" class="subject-label hidden-visually">
				{{ t('mail', 'Subject') }}
			</label>
			<input
				id="subject"
				v-model="subjectVal"
				type="text"
				name="subject"
				class="subject"
				autocomplete="off"
				:placeholder="t('mail', 'Subject …')"
				@input="saveDraftDebounced">
			<GovernanceLabelChip
				v-if="governanceLabelLocked && lockedGovernanceLabel"
				:label="lockedGovernanceLabel"
				:title="t('mail', 'The sensitivity label of the forwarded message cannot be changed')" />
			<GovernanceLabelPicker v-else-if="!governanceLabelLocked" v-model="governanceLabelIdVal" :labels="governanceLabels" />
		</div>
		<div v-if="governanceLabelReasonRequired" class="composer-fields">
			<NcTextField
				v-model="governanceLabelReasonVal"
				class="governance-label-reason"
				:label="t('mail', 'Reason for the sensitivity label')"
				:required="true"
				@update:modelValue="saveDraftDebounced" />
		</div>
		<div v-if="noReply" class="warning noreply-warning">
			{{ t('mail', 'This message came from a noreply address so your reply will probably not be read.') }}
		</div>
		<div v-if="wantsSmimeEncrypt && missingSmimeCertificatesForRecipients.length" class="warning noreply-warning">
			{{
				t('mail', 'The following recipients do not have a S/MIME certificate: {recipients}.', {
					recipients: missingSmimeCertificatesForRecipients.join(', '),
				})
			}}
		</div>
		<div v-if="encrypt && mailvelope.keysMissing.length" class="warning noreply-warning">
			{{
				t('mail', 'The following recipients do not have a PGP key: {recipients}.', {
					recipients: mailvelope.keysMissing.join(', '),
				})
			}}
		</div>
		<div class="composer-fields message-editor">
			<!--@keypress="onBodyKeyPress"-->
			<TextEditor
				v-if="!encrypt"
				ref="editor"
				:key="editorMode"
				:modelValue="bodyVal"
				:html="!editorPlainText"
				name="body"
				class="message-body"
				:placeholder="t('mail', 'Write message …')"
				:focus="isReply || !isFirstOpen"
				:bus="bus"
				:textBlocks="textBlocks"
				@update:modelValue="onEditorInput"
				@ready="onEditorReady"
				@mention="handleMention"
				@save="onEditorSave"
				@submit="onEditorSubmit" />
			<MailvelopeEditor
				v-else
				ref="mailvelopeEditor"
				:value="bodyVal"
				:recipients="allRecipients"
				:quotedText="body"
				:isReplyOrForward="isReply || isForward"
				@input="onEditorInput" />
		</div>
		<ComposerAttachments
			ref="composerAttachments"
			v-model="attachments"
			:bus="bus"
			:accountId="selectedAlias.id"
			:uploadSizeLimit="attachmentSizeLimit"
			@update:blocksSending="attachmentsPending = $event"
			@update:sharingLinks="sharingLinks = $event" />
		<div class="composer-actions-right composer-actions">
			<div class="composer-actions--primary-actions">
				<p class="composer-actions-draft-status">
					<span v-if="savingDraft" class="draft-status">{{ t('mail', 'Saving draft …') }}</span>
					<span v-else-if="!canSaveDraft" class="draft-status">{{ t('mail', 'Error saving draft') }}</span>
					<span v-else-if="draftSaved" class="draft-status">{{ t('mail', 'Draft saved') }}</span>
				</p>
				<NcButton
					v-if="!savingDraft && !canSaveDraft"
					class="button"
					variant="tertiary"
					:aria-label="t('mail', 'Save draft')"
					@click="saveDraft">
					<template #icon>
						<Download :size="20" :title="t('mail', 'Save draft')" />
					</template>
				</NcButton>
				<NcButton
					v-if="!savingDraft && draftSaved"
					class="button"
					variant="tertiary"
					:aria-label="t('mail', 'Discard & close draft')"
					@click="$emit('discardDraft')">
					<template #icon>
						<Delete :size="20" :title="t('mail', 'Discard & close draft')" />
					</template>
				</NcButton>
			</div>
			<div class="composer-actions--secondary-actions">
				<NcButton
					v-if="!encrypt && editorPlainText"
					variant="tertiary"
					:aria-label="t('mail', 'Enable formatting')"
					@click="setEditorModeHtml()">
					<template #icon>
						<IconFormat :size="20" :title="t('mail', 'Enable formatting')" />
					</template>
				</NcButton>
				<NcButton
					v-if="!encrypt && !editorPlainText"
					variant="tertiary"
					:pressed="true"
					:aria-label="t('mail', 'Disable formatting')"
					@click="setEditorModeText()">
					<template #icon>
						<IconFormat :size="20" :title="t('mail', 'Disable formatting')" />
					</template>
				</NcButton>

				<NcActions v-model:open="isAddAttachmentsOpen">
					<template #icon>
						<NcLoadingIcon v-if="sharingLinks" :size="20" />
						<Paperclip v-else :size="20" />
					</template>
					<NcActionButton :closeAfterClick="true" @click="onAddLocalAttachment">
						<template #icon>
							<IconUpload :size="20" />
						</template>
						{{
							t('mail', 'Upload attachment')
						}}
					</NcActionButton>
					<NcActionButton :closeAfterClick="true" @click="onAddCloudAttachment">
						<template #icon>
							<IconFolder :size="20" />
						</template>
						{{
							t('mail', 'Add attachment from Files')
						}}
					</NcActionButton>
				</NcActions>

				<NcActions
					v-model:open="isActionsOpen"
					@close="isMoreActionsOpen = false">
					<template v-if="!isMoreActionsOpen">
						<NcActionButton :closeAfterClick="true" @click="openPicker">
							<template #icon>
								<IconLinkPicker :size="20" />
							</template>
							{{
								t('mail', 'Smart picker')
							}}
						</NcActionButton>
						<NcActionButton :closeAfterClick="true" @click="openTextBlockPicker">
							<template #icon>
								<NcIconSvgWrapper
									:size="20"
									:title="t('mail', 'Text blocks')"
									:svg="textBlockSvg" />
							</template>
							{{
								t('mail', 'Text blocks')
							}}
						</NcActionButton>
						<NcActionButton
							v-if="!isScheduledSendingDisabled"
							:closeAfterClick="false"
							@click="isMoreActionsOpen = true">
							<template #icon>
								<SendClock :size="20" :title="t('mail', 'Send later')" />
							</template>
							{{
								t('mail', 'Send later')
							}}
						</NcActionButton>
						<NcActionCheckbox
							:modelValue="requestMdnVal"
							@check="requestMdnVal = true"
							@uncheck="requestMdnVal = false">
							{{ t('mail', 'Request a read receipt') }}
						</NcActionCheckbox>
						<NcActionCheckbox
							:modelValue="isAiGeneratedVal"
							@check="isAiGeneratedVal = true"
							@uncheck="isAiGeneratedVal = false">
							{{ t('mail', 'Mark as AI generated') }}
						</NcActionCheckbox>
						<NcActionCheckbox
							v-if="smimeCertificateForCurrentAlias"
							:modelValue="wantsSmimeSign"
							@check="smimeSignCheck(true)"
							@uncheck="smimeSignCheck(false)">
							{{ t('mail', 'Sign message with S/MIME') }}
						</NcActionCheckbox>
						<NcActionCheckbox
							v-if="smimeCertificateForCurrentAlias"
							:modelValue="wantsSmimeEncrypt"
							:disabled="encrypt"
							@check="wantsSmimeEncrypt = true"
							@uncheck="wantsSmimeEncrypt = false">
							{{ t('mail', 'Encrypt message with S/MIME') }}
						</NcActionCheckbox>
						<NcActionCheckbox
							v-if="mailvelope.available"
							:modelValue="encrypt"
							:disabled="wantsSmimeEncrypt"
							@change="isActionsOpen = false"
							@check="encrypt = true"
							@uncheck="encrypt = false">
							{{ t('mail', 'Encrypt message with Mailvelope') }}
						</NcActionCheckbox>
					</template>
					<template v-if="isMoreActionsOpen">
						<NcActionButton
							:closeAfterClick="false"
							@click="isMoreActionsOpen = false">
							<template #icon>
								<ChevronLeft
									:title="t('mail', 'Send later')"
									:size="20" />
								{{ t('mail', 'Send later') }}
							</template>
						</NcActionButton>
						<NcActionRadio
							v-model="sendAtVal"
							:value="0"
							:name="sendAtVal.toString()"
							class="send-action-radio">
							{{ t('mail', 'Send now') }}
						</NcActionRadio>
						<NcActionRadio
							v-model="sendAtVal"
							:value="dateTomorrowMorning"
							:name="sendAtVal.toString()"
							class="send-action-radio send-action-radio--multiline">
							{{ t('mail', 'Tomorrow morning') }} - {{ convertToLocalDate(dateTomorrowMorning) }}
						</NcActionRadio>
						<NcActionRadio
							v-model="sendAtVal"
							:value="dateTomorrowAfternoon"
							:name="sendAtVal.toString()"
							class="send-action-radio send-action-radio--multiline">
							{{ t('mail', 'Tomorrow afternoon') }} - {{ convertToLocalDate(dateTomorrowAfternoon) }}
						</NcActionRadio>
						<NcActionRadio
							v-model="sendAtVal"
							:value="dateMondayMorning"
							:name="sendAtVal.toString()"
							class="send-action-radio send-action-radio--multiline">
							{{ t('mail', 'Monday morning') }} - {{ convertToLocalDate(dateMondayMorning) }}
						</NcActionRadio>
						<NcActionRadio
							v-model="sendAtVal"
							:name="sendAtVal.toString()"
							class="send-action-radio"
							:value="customSendTime">
							{{ t('mail', 'Custom date and time') }}
						</NcActionRadio>
						<NcActionInput
							v-model="selectedDate"
							:isNativePicker="true"
							:min="dateToday"
							type="datetime-local"
							:firstDayOfWeek="firstDayDatetimePicker"
							:use12h="showAmPm"
							:formatter="formatter"
							format="YYYY-MM-DD HH:mm"
							icon=""
							:minuteStep="5"
							@change="onChangeSendLater(customSendTime)">
							{{ t('mail', 'Enter a date') }}
						</NcActionInput>
					</template>
				</NcActions>

				<NcButton
					:disabled="!canSend || sending"
					type="submit"
					variant="primary"
					:aria-label="submitButtonTitle"
					@click="onSend">
					<template #icon>
						<Send
							:title="submitButtonTitle"
							:size="20" />
					</template>
					{{ submitButtonTitle }}
				</NcButton>
			</div>
		</div>
	</div>
</template>

<script>
import { showConfirmation, showError, showWarning } from '@nextcloud/dialogs'
import { getCanonicalLocale, getFirstDay, getLocale, t } from '@nextcloud/l10n'
import moment from '@nextcloud/moment'
import debouncePromise from 'debounce-promise'
import debounce from 'lodash/fp/debounce.js'
import trimStart from 'lodash/fp/trimCharsStart.js'
import uniqBy from 'lodash/fp/uniqBy.js'
import mitt from 'mitt'
import { mapState, mapStores } from 'pinia'
import NcActionButton from '@nextcloud/vue/components/NcActionButton'
import NcActionCheckbox from '@nextcloud/vue/components/NcActionCheckbox'
import NcActionInput from '@nextcloud/vue/components/NcActionInput'
import NcActionRadio from '@nextcloud/vue/components/NcActionRadio'
import NcActions from '@nextcloud/vue/components/NcActions'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import NcListItemIcon from '@nextcloud/vue/components/NcListItemIcon'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import { NcReferencePickerModal } from '@nextcloud/vue/components/NcRichText'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import ChevronLeft from 'vue-material-design-icons/ChevronLeft.vue'
import IconFolder from 'vue-material-design-icons/FolderOutline.vue'
import IconFormat from 'vue-material-design-icons/FormatSize.vue'
import Paperclip from 'vue-material-design-icons/Paperclip.vue'
import SendClock from 'vue-material-design-icons/SendClockOutline.vue'
import Send from 'vue-material-design-icons/SendOutline.vue'
import IconLinkPicker from 'vue-material-design-icons/ShapeOutline.vue'
import Delete from 'vue-material-design-icons/TrashCanOutline.vue'
import Download from 'vue-material-design-icons/TrayArrowDown.vue'
import IconUpload from 'vue-material-design-icons/TrayArrowUp.vue'
import ComposerAttachments from './ComposerAttachments.vue'
import GovernanceLabelChip from './GovernanceLabelChip.vue'
import GovernanceLabelPicker from './GovernanceLabelPicker.vue'
import MailvelopeEditor from './MailvelopeEditor.vue'
import RecipientListItem from './RecipientListItem.vue'
import TextBlockModal from './textBlocks/TextBlockModal.vue'
import TextEditor from './TextEditor.vue'
import { plainTextToLines } from '../ckeditor/mail/clipboard.js'
import { TRIGGER_CHANGE_ALIAS, TRIGGER_EDITOR_READY } from '../ckeditor/signature/InsertSignatureCommand.js'
import { getMailvelope } from '../crypto/mailvelope.js'
import { isPgpgMessage } from '../crypto/pgp.js'
import logger from '../logger.js'
import { buildReplyBody, prepareOriginalBody } from '../ReplyBuilder.js'
import { findRecipient } from '../service/AutocompleteService.js'
import { getGovernanceLabels } from '../service/GovernanceLabelService.ts'
import { savePreference } from '../service/PreferenceService.js'
import { DRAFT_KEEP_ALIVE_INTERVAL, EDITOR_MODE_HTML, EDITOR_MODE_TEXT } from '../store/constants.js'
import useMainStore from '../store/mainStore.js'
import { parseEmailList } from '../util/emailAddress.js'
import { formatDateTime } from '../util/formatDateTime.js'
import { containsImage, detect, html, toHtml, toPlain } from '../util/text.js'
import textBlockSvg from './../../img/text_snippet.svg'

const debouncedSearch = debouncePromise(findRecipient, 500)

const NO_ALIAS_SET = -1
const normalizeSignatureText = (text) => text.replace(/\s+/g, '')

export default {
	name: 'Composer',
	components: {
		MailvelopeEditor,
		NcActions,
		NcActionButton,
		NcActionCheckbox,
		NcActionInput,
		NcActionRadio,
		NcButton,
		ComposerAttachments,
		GovernanceLabelChip,
		GovernanceLabelPicker,
		TextBlockModal,
		ChevronLeft,
		Delete,
		Download,
		IconUpload,
		IconFolder,
		IconLinkPicker,
		NcSelect,
		NcTextField,
		NcIconSvgWrapper,
		NcLoadingIcon,
		Paperclip,
		TextEditor,
		NcListItemIcon,
		RecipientListItem,
		Send,
		SendClock,
		IconFormat,
		NcReferencePickerModal,
	},

	props: {
		fromAccount: {
			type: Number,
			default: () => undefined,
		},

		fromAlias: {
			type: Number,
			default: undefined,
		},

		to: {
			type: Array,
			default: () => [],
		},

		cc: {
			type: Array,
			default: () => [],
		},

		bcc: {
			type: Array,
			default: () => [],
		},

		subject: {
			type: String,
			default: '',
		},

		body: {
			type: Object,
			default: () => html(''),
		},

		editorBody: {
			type: String,
			default: '',
		},

		inReplyToMessageId: {
			type: String,
			default: undefined,
		},

		replyTo: {
			type: Object,
			required: false,
			default: () => undefined,
		},

		forwardFrom: {
			type: Object,
			required: false,
			default: () => undefined,
		},

		forwardedMessages: {
			type: Array,
			required: false,
			default: () => [],
		},

		smartReply: {
			type: String,
			required: false,
			default: undefined,
		},

		sendAt: {
			type: Number,
			default: undefined,
		},

		attachmentsData: {
			type: Array,
			default: () => [],
		},

		error: {
			type: String,
			default: undefined,
		},

		canSaveDraft: {
			type: Boolean,
			default: false,
		},

		savingDraft: {
			type: Boolean,
			default: false,
		},

		draftSaved: {
			type: Boolean,
			default: false,
		},

		smimeSign: {
			type: Boolean,
			default: false,
		},

		smimeEncrypt: {
			type: Boolean,
			default: false,
		},

		isFirstOpen: {
			type: Boolean,
			required: true,
		},

		isDraft: {
			type: Boolean,
			default: false,
		},

		requestMdn: {
			type: Boolean,
			default: false,
		},

		isAiGenerated: {
			type: Boolean,
			default: false,
		},

		governanceLabelId: {
			type: String,
			default: null,
		},

		governanceLabelReason: {
			type: String,
			default: null,
		},

		governanceLabel: {
			type: Object,
			default: null,
		},

		governanceLabelLocked: {
			type: Boolean,
			default: false,
		},

		accounts: {
			type: Array,
			required: true,
		},

	},

	emits: [
		'discardDraft',
		'update:to',
		'update:cc',
		'update:bcc',
		'update:subject',
		'update:editorBody',
		'update:attachmentsData',
		'update:sendAt',
		'update:smimeSign',
		'update:smimeEncrypt',
		'update:requestMdn',
		'update:isAiGenerated',
		'update:smartReply',
		'update:governanceLabelId',
		'update:governanceLabelReason',
		'draft',
		'update:fromAccount',
		'update:fromAlias',
		'send',
	],

	data() {
		// Set default custom date time picker value to now + 1 hour
		const selectedDate = new Date()
		selectedDate.setHours(selectedDate.getHours() + 1)

		return {
			sending: false,
			attachmentsPending: false,
			sharingLinks: false,
			textBlockSvg,
			showCC: this.cc.length > 0,
			showBCC: this.bcc.length > 0,
			selectedAlias: NO_ALIAS_SET, // Fixed in `beforeMount`
			autocompleteRecipients: this.to.concat(this.cc).concat(this.bcc),
			newRecipients: [],
			subjectVal: this.subject,
			bodyVal: this.editorBody,
			initialEditorBody: undefined,
			attachments: this.attachmentsData,
			noReply: this.to.some((to) => to.email?.startsWith('noreply@') || to.email?.startsWith('no-reply@')),
			saveDraftDebounced: debounce(5 * 1000, this.saveDraft),
			keepAliveDraft: null,
			selectTo: this.to,
			selectCc: this.cc,
			selectBcc: this.bcc,
			bus: mitt(),
			encrypt: false,
			mailvelope: {
				available: false,
				keyRing: undefined,
				keysMissing: [],
			},

			editorMode: (this.body?.format !== 'html') ? EDITOR_MODE_TEXT : EDITOR_MODE_HTML,
			requestMdnVal: this.requestMdn,
			isAiGeneratedVal: this.isAiGenerated,
			governanceLabelIdVal: this.governanceLabelId,
			governanceLabelReasonVal: this.governanceLabelReason ?? '',
			changeSignature: false,
			loadingIndicatorTo: false,
			loadingIndicatorCc: false,
			loadingIndicatorBcc: false,
			isAddAttachmentsOpen: false,
			isActionsOpen: false,
			isMoreActionsOpen: false,
			selectedDate,
			sendAtVal: Number.isNaN(this.sendAt) ? 0 : this.sendAt,
			firstDayDatetimePicker: getFirstDay() === 0 ? 7 : getFirstDay(),
			formatter: {
				stringify: (date) => {
					return date ? formatDateTime(date) : ''
				},

				parse: (value) => {
					return value ? new Date(value) : null
				},
			},

			autoLimit: true,
			toExpanded: false,
			ccExpanded: false,
			bccExpanded: false,
			wantsSmimeSign: this.smimeSign,
			wantsSmimeEncrypt: this.smimeEncrypt,
			isPickerOpen: false,
			isTextBlockPickerOpen: false,
			recipientSearchTerms: {},
			smimeSignAliases: [],
			toFieldTouched: false,
		}
	},

	computed: {
		...mapStores(useMainStore),
		...mapState(useMainStore, ['isScheduledSendingDisabled']),

		governanceLabels() {
			return getGovernanceLabels(this.selectedAlias.id)
		},

		selectedGovernanceLabel() {
			return this.governanceLabels.find((label) => label.id === this.governanceLabelIdVal)
		},

		governanceLabelReasonRequired() {
			return this.selectedGovernanceLabel?.reasonRequired ?? false
		},

		lockedGovernanceLabel() {
			return this.governanceLabel ?? this.selectedGovernanceLabel
		},

		forwardedMessageIds() {
			if (this.forwardFrom) {
				return [this.forwardFrom.databaseId]
			}
			return this.forwardedMessages.length > 0 ? this.forwardedMessages : undefined
		},

		aliases() {
			let cnt = 0
			const accounts = this.accounts.filter((a) => !a.isUnified)
			const aliases = accounts.flatMap((account) => [
				{
					id: account.id,
					aliasId: null,
					selectId: cnt++,
					editorMode: account.editorMode,
					signature: account.signature,
					name: account.name,
					emailAddress: account.emailAddress,
					signatureAboveQuote: account.signatureAboveQuote,
					smimeCertificateId: account.smimeCertificateId,
					selectable: account.connectionStatus,
				},
				account.aliases.map((alias) => {
					return {
						id: account.id,
						aliasId: alias.id,
						selectId: cnt++,
						editorMode: account.editorMode,
						signature: alias.signature,
						name: alias.name,
						emailAddress: alias.alias,
						signatureAboveQuote: account.signatureAboveQuote,
						smimeCertificateId: alias.smimeCertificateId,
						selectable: account.connectionStatus,
					}
				}),
			])
			return aliases.flat()
		},

		allRecipients() {
			return this.selectTo.concat(this.selectCc).concat(this.selectBcc)
		},

		dateToday() {
			return new Date(new Date().setDate(new Date().getDate()))
		},

		attachmentSizeLimit() {
			return this.mainStore.getPreference('attachment-size-limit')
		},

		selectableRecipients() {
			return uniqBy('email')(this.newRecipients
				.concat(this.autocompleteRecipients)
				.map((recipient) => ({ ...recipient, label: recipient.label || recipient.email })))
		},

		isForward() {
			return this.forwardFrom !== undefined
		},

		isReply() {
			return this.replyTo !== undefined
		},

		replyOnTop() {
			return this.mainStore.getPreference('reply-mode', 'top') === 'top'
		},

		canSend() {
			if (this.wantsSmimeEncrypt && (!this.smimeCertificateForCurrentAlias || this.missingSmimeCertificatesForRecipients.length)) {
				return false
			}

			if (this.encrypt && this.mailvelope.keysMissing.length) {
				return false
			}

			if (this.attachmentsPending) {
				return false
			}

			return this.selectTo.length > 0 || this.selectCc.length > 0 || this.selectBcc.length > 0
		},

		editorPlainText() {
			return this.editorMode === EDITOR_MODE_TEXT
		},

		submitButtonTitle() {
			if (this.wantsSmimeEncrypt) {
				if (this.sendAtVal) {
					return t('mail', 'Encrypt with S/MIME and send later') + ` ${this.convertToLocalDate(this.sendAtVal)}`
				}
				return t('mail', 'Encrypt with S/MIME and send')
			}

			if (this.mailvelope.available && this.encrypt) {
				if (this.sendAtVal) {
					return t('mail', 'Encrypt with Mailvelope and send later') + ` ${this.convertToLocalDate(this.sendAtVal)}`
				}
				return t('mail', 'Encrypt with Mailvelope and send')
			}

			if (this.sendAtVal) {
				return t('mail', 'Send later') + ` ${this.convertToLocalDate(this.sendAtVal)}`
			}
			return t('mail', 'Send')
		},

		dateTomorrowMorning() {
			const today = new Date()
			today.setTime(today.getTime() + 24 * 60 * 60 * 1000)
			return today.setHours(9, 0, 0, 0)
		},

		dateTomorrowAfternoon() {
			const today = new Date()
			today.setTime(today.getTime() + 24 * 60 * 60 * 1000)
			return today.setHours(14, 0, 0, 0)
		},

		dateMondayMorning() {
			const today = new Date()
			today.setHours(9, 0, 0, 0)
			return today.setDate(today.getDate() + (7 - today.getDay()) % 7 + 1)
		},

		customSendTime() {
			return new Date(this.selectedDate).getTime()
		},

		showAmPm() {
			const localeData = moment().locale(getLocale()).localeData()
			const timeFormat = localeData.longDateFormat('LT').toLowerCase()

			return timeFormat.indexOf('a') !== -1
		},

		isSendAtTomorrowMorning() {
			if (this.sendAtVal && Math.floor(this.dateTomorrowMorning / 1000) === Math.floor(this.sendAtVal / 1000)) {
				return true
			} else {
				return false
			}
		},

		isSendAtTomorrowAfternoon() {
			if (this.sendAtVal && Math.floor(this.dateTomorrowAfternoon / 1000) === Math.floor(this.sendAtVal / 1000)) {
				return true
			} else {
				return false
			}
		},

		isSendAtMondayMorning() {
			if (this.sendAtVal && Math.floor(this.dateMondayMorning / 1000) === Math.floor(this.sendAtVal / 1000)) {
				return true
			} else {
				return false
			}
		},

		isSendAtCustom() {
			if (this.sendAtVal && !this.isSendAtTomorrowMorning && !this.isSendAtTomorrowAfternoon && !this.isSendAtMondayMorning) {
				return true
			} else {
				return false
			}
		},

		/**
		 * The S/MIME certificate object of the current alias/account.
		 *
		 * @return {object|undefined} S/MIME certificate of current account or alias if one is selected
		 */
		smimeCertificateForCurrentAlias() {
			if (this.selectedAlias === NO_ALIAS_SET) {
				return undefined
			}

			return this.smimeCertificateForAlias(this.selectedAlias)
		},

		/**
		 * Whether the outgoing message should be signed with S/MIME.
		 *
		 * @return {boolean} True if the message should be signed
		 */
		shouldSmimeSign() {
			return this.wantsSmimeSign && !!this.smimeCertificateForCurrentAlias
		},

		/**
		 * Whether the outgoing message should be encrypted with S/MIME.
		 *
		 * @return {boolean} True if the message should be encrypted
		 */
		shouldSmimeEncrypt() {
			return this.wantsSmimeEncrypt && !!this.smimeCertificateForCurrentAlias && this.missingSmimeCertificatesForRecipients.length === 0
		},

		/**
		 * Return a list of recipients without a matching S/MIME certificate.
		 *
		 * @return {Array} Recipients without matching certificate
		 */
		missingSmimeCertificatesForRecipients() {
			const missingCertificates = []

			this.allRecipients.forEach((recipient) => {
				const recipientCertificate = this.mainStore.getSmimeCertificateByEmail(recipient.email)
				if (!recipientCertificate) {
					missingCertificates.push(recipient.email)
				}
			})

			return missingCertificates
		},

		textBlocks() {
			return this.mainStore.getSharedTextBlocks()?.map((textBlock) => ({ title: textBlock.title, content: textBlock.content }))
				.concat(this.mainStore.getMyTextBlocks().map((textBlock) => ({ title: textBlock.title, content: textBlock.content })))
		},

		displayMissingToWarning() {
			return this.toFieldTouched && this.selectTo.length === 0
		},
	},

	watch: {
		allRecipients() {
			this.checkRecipientsKeys()
		},

		aliases(newAliases) {
			logger.debug('aliases changed')
			if (this.selectedAlias === NO_ALIAS_SET) {
				return
			}

			const newAlias = newAliases.find((alias) => alias.id === this.selectedAlias.id && alias.aliasId === this.selectedAlias.aliasId)
			if (newAlias === undefined) {
				// selected alias does not exist anymore.
				this.onAliasChange(newAliases[0])
			} else {
				// update the selected alias
				this.onAliasChange(newAlias)
			}
		},

		selectTo: {
			handler(val) {
				this.$emit('update:to', val)
			},

			deep: 1,
		},

		selectCc: {
			handler(val) {
				this.$emit('update:cc', val)
			},

			deep: 1,
		},

		selectBcc: {
			handler(val) {
				this.$emit('update:bcc', val)
			},

			deep: 1,
		},

		subjectVal(val) {
			this.$emit('update:subject', val)
		},

		bodyVal(val) {
			const edited = !this.isDraft
				|| (this.initialEditorBody !== undefined && val !== this.initialEditorBody)
			this.$emit('update:editorBody', val, edited)
		},

		attachments(val) {
			this.$emit('update:attachmentsData', val)
			this.saveDraftDebounced()
		},

		sendAtVal(val) {
			this.$emit('update:sendAt', val)
		},

		wantsSmimeSign(val) {
			this.$emit('update:smimeSign', val)
		},

		wantsSmimeEncrypt(val) {
			this.$emit('update:smimeEncrypt', val)
		},

		requestMdnVal(val) {
			this.$emit('update:requestMdn', val)
		},

		isAiGeneratedVal(val) {
			this.$emit('update:isAiGenerated', val)
		},

		governanceLabelIdVal(val) {
			this.$emit('update:governanceLabelId', val)
		},

		governanceLabelReasonVal(val) {
			this.$emit('update:governanceLabelReason', val)
		},

		selectedAlias: {
			handler() {
				const aliasEmailAddress = this.selectedAlias.emailAddress
				this.wantsSmimeSign = this.smimeSignAliases.indexOf(aliasEmailAddress) !== -1
			},

			immediate: true,
		},

		'selectedAlias.id': function(accountId, previousAccountId) {
			// The labels are those of the owner of the From account, so a label picked for another owner is dropped
			if (previousAccountId === undefined || this.governanceLabelLocked || !this.governanceLabelIdVal || this.selectedGovernanceLabel) {
				return
			}
			this.governanceLabelIdVal = null
			showWarning(t('mail', 'The sensitivity label was removed because it cannot be used for messages sent from this account'))
		},
	},

	async beforeMount() {
		this.setAlias()
		this.initBody()
		await this.onMailvelopeLoaded(await getMailvelope())
	},

	mounted() {
		if (this.mainStore.highlightExternalAddresses) {
			this.mainStore.refreshInternalAddresses()
		}

		if (!this.isReply && this.isFirstOpen) {
			this.$nextTick(() => {
				const toField = this.$refs.toLabel
				if (toField?.$el) {
					// Find the search input within the NcSelect/vue-select component
					const searchInput = toField.$el.querySelector('.vs__search')
					if (searchInput) {
						searchInput.focus()
					}
				}
			})
		}

		// Add messages forwarded as attachments
		for (const id of this.forwardedMessages) {
			const env = this.mainStore.getEnvelope(id)
			if (!env) {
				// TODO: also happens when the composer page is reloaded
				showError(t('mail', 'Message {id} could not be found', {
					id,
				}))
				continue
			}

			this.bus.emit('on-add-message-as-attachment', {
				id,
				fileName: env.subject + '.eml',
			})
		}

		// Set custom date and time picker value if initialized with custom send at value
		if (this.sendAt && this.isSendAtCustom) {
			this.selectedDate = new Date(this.sendAt)
		}

		this.smimeSignAliases = this.mainStore.getPreference('smime-sign-aliases', [])
		if (!this.mainStore.areTextBlocksFetched) {
			this.mainStore.fetchSharedTextBlocks()
			this.mainStore.fetchMyTextBlocks()
		}

		this.refreshKeepAliveDraft()
	},

	beforeUnmount() {
		window.removeEventListener('mailvelope', this.onMailvelopeLoaded)
		this.resetKeepAliveDraft()
	},

	methods: {
		/**
		 * Called once a user leaves the recipient picker.
		 *
		 * If the user is typing something that looks like a valid email address (or a
		 * pasted list of addresses), we clear the input (return true) because the
		 * related code in onNewAddr will add the value as a recipient.
		 *
		 * Otherwise, the user is still typing and we don't clear the input.
		 *
		 * @param {string} event usually to, cc or bcc
		 * @return {boolean}
		 */
		clearOnBlur(event) {
			if (this.recipientSearchTerms[event]) {
				return parseEmailList(this.recipientSearchTerms[event]).length > 0
			}
			return false
		},

		openPicker() {
			this.isPickerOpen = true
		},

		openTextBlockPicker() {
			this.isTextBlockPickerOpen = true
		},

		closePicker() {
			this.isPickerOpen = false
		},

		filterOption(option, label, search, list) {
			let select = []
			if (list === 'to') {
				select = this.selectTo
			} else if (list === 'cc') {
				select = this.selectCc
			} else if (list === 'bcc') {
				select = this.selectBcc
			}

			if (select.some((item) => item.email === option.email)) {
				return false // skip option if already selected
			}

			const searchInLowerCase = search.toLocaleLowerCase()

			return (label || '').toLocaleLowerCase().includes(searchInLowerCase)
				|| (option?.email || '').toLocaleLowerCase().includes(searchInLowerCase)
		},

		shouldOpenRecipientDropdown({ noDrop, open, search }) {
			return !noDrop && open && search.trim() !== ''
		},

		setAlias() {
			const previous = this.selectedAlias
			if (this.fromAccount && this.fromAlias) {
				this.selectedAlias = this.aliases.find((alias) => {
					return alias.id === this.fromAccount && alias.aliasId === this.fromAlias
				})
			} else if (this.fromAccount) {
				// Default alias of account: aliasId === null
				this.selectedAlias = this.aliases.find((alias) => {
					return alias.id === this.fromAccount && !alias.aliasId
				})
			} else {
				const currentAccountId = this.mainStore.getMailbox(this.$route.params.mailboxId)?.accountId
				if (currentAccountId) {
					this.selectedAlias = this.aliases.find((alias) => {
						return alias.id === currentAccountId
					})
				} else {
					this.selectedAlias = this.aliases[0]
				}
			}
			// Only overwrite editormode if body is empty
			if (previous === NO_ALIAS_SET && (!this.body || this.body.value === '')) {
				// Pick the mode before the editor exists so insertSignature doesn't have to re-create it
				this.editorMode = containsImage(toHtml(detect(this.selectedAlias.signature)).value)
					? EDITOR_MODE_HTML
					: this.selectedAlias.editorMode
			}
		},

		async checkRecipientsKeys() {
			if (!this.encrypt || !this.mailvelope.available) {
				return
			}

			const recipients = this.allRecipients.map((r) => r.email)
			const keysValid = await this.mailvelope.keyRing.validKeyForAddress(recipients)
			logger.debug('recipients keys validated', { recipients, keysValid })
			this.mailvelope.keysMissing = recipients.filter((r) => keysValid[r] === false)
		},

		initBody() {
			/** @member {Text} body */
			let body
			if (this.replyTo && this.isFirstOpen) {
				body = buildReplyBody(
					prepareOriginalBody(this.body, this.editorPlainText),
					this.replyTo.from[0],
					this.replyTo.dateInt,
					this.replyOnTop,
				).value
			} else if (this.forwardFrom && this.isFirstOpen) {
				body = buildReplyBody(
					prepareOriginalBody(this.body, this.editorPlainText),
					this.forwardFrom.from[0],
					this.forwardFrom.dateInt,
					this.replyOnTop,
				).value
			} else {
				body = this.bodyVal
			}
			this.bodyVal = toHtml(detect(body)).value
		},

		getMessageData() {
			const data = {
				// TODO: Rename account to accountId
				account: this.selectedAlias.id,
				accountId: this.selectedAlias.id,
				aliasId: this.selectedAlias.aliasId,
				to: this.selectTo,
				cc: this.selectCc,
				bcc: this.selectBcc,
				subject: this.subjectVal,
				attachments: this.attachments,
				inReplyToMessageId: this.inReplyToMessageId ?? (this.replyTo ? this.replyTo.messageId : undefined),
				isHtml: !this.encrypt && !this.editorPlainText,
				requestMdn: this.requestMdnVal,
				isAiGenerated: this.isAiGeneratedVal,
				governanceLabelId: this.governanceLabelIdVal ?? undefined,
				governanceLabelReason: this.governanceLabelIdVal && this.selectedGovernanceLabel?.reasonRequired !== false ? this.governanceLabelReasonVal : undefined,
				forwardedMessageIds: this.forwardedMessageIds,
				sendAt: this.sendAtVal !== 0 ? Math.floor(this.sendAtVal / 1000) : undefined,
				smimeSign: this.shouldSmimeSign,
				smimeEncrypt: this.shouldSmimeEncrypt,
				smimeCertificateId: this.smimeCertificateForCurrentAlias?.id,
				isPgpMime: this.encrypt,
			}

			if (data.isHtml) {
				data.bodyHtml = this.bodyVal
			} else if (data.isPgpMime) {
				data.bodyPlain = this.bodyVal
			} else {
				data.bodyPlain = toPlain(html(this.bodyVal)).value
			}
			if (data.subject !== ''
				|| data.cc.length > 0
				|| data.bcc.length > 0
				|| data.to.length > 0
				|| data.attachments.length > 0) {
				data.bodyIsEmpty = false
				return data
			}
			const body = new DOMParser().parseFromString(this.bodyVal, 'text/html').body
			const aliasSignature = new DOMParser().parseFromString(
				toHtml(detect(this.selectedAlias.signature)).value,
				'text/html',
			).body
			const signatureText = normalizeSignatureText(`${this.editorPlainText ? '-- ' : ''}${aliasSignature.textContent}`)
			body.querySelectorAll('.signature').forEach((signature) => {
				if (normalizeSignatureText(signature.textContent) === signatureText
					&& signature.querySelectorAll('img').length === aliasSignature.querySelectorAll('img').length) {
					signature.remove()
				}
			})
			data.bodyIsEmpty = body.textContent.trim() === '' && !body.querySelector('img')

			return data
		},

		refreshKeepAliveDraft() {
			this.resetKeepAliveDraft()

			this.keepAliveDraft = setTimeout(() => {
				this.saveDraft()
			}, DRAFT_KEEP_ALIVE_INTERVAL)
		},

		resetKeepAliveDraft() {
			if (this.keepAliveDraft) {
				clearTimeout(this.keepAliveDraft)
				this.keepAliveDraft = null
			}
		},

		saveDraft() {
			this.resetKeepAliveDraft()
			this.$emit('draft', this.getMessageData())
			this.refreshKeepAliveDraft()
		},

		insertSignature() {
			const signature = toHtml(detect(this.selectedAlias.signature)).value

			/**
			 * Plain text can't carry the images of a signature, they would be
			 * dropped when the body is converted on submit. Switch to rich text
			 * instead of losing them.
			 *
			 * As editorMode is the key for the TextEditor component the change
			 * destroys the current instance and the signature is inserted via
			 * the onEditorReady event of the new instance.
			 */
			if (this.editorPlainText && containsImage(signature)) {
				this.editorMode = EDITOR_MODE_HTML
				return
			}

			let trigger

			if (this.changeSignature) {
				trigger = TRIGGER_CHANGE_ALIAS
			} else {
				trigger = TRIGGER_EDITOR_READY
			}

			this.$refs.editor.editorExecute(
				'insertSignature',
				trigger,
				signature,
				this.selectedAlias.signatureAboveQuote,
				this.editorPlainText,
			)

			this.changeSignature = false
		},

		onPicked(content) {
			this.closePicker()
			this.bus.emit('append-to-body-at-cursor', plainTextToLines(content))
		},

		onTextBlockInsert(content) {
			this.isTextBlockPickerOpen = false
			this.bus.emit('insert-text-block', content)
		},

		onEditorInput(text) {
			this.bodyVal = text
			this.saveDraftDebounced()
		},

		onExpand() {
			this.$refs.editor?.focusEditor()
			this.$refs.composerAttachments.updateLineState()
		},

		onEditorReady(editor) {
			this.bodyVal = editor.getData()
			this.initialEditorBody ??= this.bodyVal

			// Only append signature on opening drafts if alias changed.
			// Otherwise leads to unwanted or even duplicate signatures.
			if (!this.isDraft || this.changeSignature) {
				this.insertSignature()
			}
			if ((this.isReply || this.isForward) && !this.replyOnTop) {
				this.$refs.editor.editorExecute('moveCursorBelowQuote')
			}
			if (this.smartReply) {
				this.bus.emit('append-to-body-at-cursor', this.smartReply)
				this.isAiGeneratedVal = true
				this.$emit('update:smartReply', null)
			}
		},

		onEditorSave(editor) {
			this.saveDraft()
		},

		onEditorSubmit(editor) {
			this.bodyVal = editor.getData()
			this.onSend()
		},

		onChangeSendLater(value) {
			this.sendAtVal = Number.parseInt(value, 10)
		},

		convertToLocalDate(timestamp) {
			const options = {
				month: 'short',
				day: 'numeric',
				hour: '2-digit',
				minute: '2-digit',
			}
			return new Date(timestamp).toLocaleString(getCanonicalLocale(), options)
		},

		onAliasChange(alias) {
			logger.debug('changed alias', { alias })
			this.selectedAlias = alias
			this.changeSignature = true

			this.$emit('update:fromAccount', alias.id)
			this.$emit('update:fromAlias', alias.aliasId)

			if (this.wantsSmimeSign || this.wantsSmimeEncrypt) {
				if (!this.smimeCertificateForAlias(alias)) {
					this.wantsSmimeSign = false
					this.wantsSmimeEncrypt = false
					showWarning(t('mail', 'Sign or Encrypt with S/MIME was selected, but we don\'t have a certificate for the selected alias. The message will not be signed or encrypted.'))
				}
			}

			/**
			 * Alias change may change the editor mode as well.
			 *
			 * As editorMode is the key for the TextEditor component a change will destroy the current instance
			 * and the signature for the alias is inserted via onEditorReady event.
			 *
			 * Otherwise (when editorMode is the same) call insertSignature directly.
			 */
			if (this.editorMode === EDITOR_MODE_TEXT && alias.editorMode === EDITOR_MODE_HTML) {
				this.editorMode = EDITOR_MODE_HTML
			} else {
				this.insertSignature()
			}
		},

		onAddLocalAttachment() {
			this.bus.emit('on-add-local-attachment')
			this.saveDraftDebounced()
		},

		onAddCloudAttachment() {
			this.bus.emit('on-add-cloud-attachment')
			this.saveDraftDebounced()
		},

		onAutocomplete(term, addressType) {
			if (term === undefined || term === '') {
				return
			}
			this.loadingIndicatorTo = addressType === 'to'
			this.loadingIndicatorCc = addressType === 'cc'
			this.loadingIndicatorBcc = addressType === 'bcc'
			this.recipientSearchTerms[addressType] = term

			// Autocomplete from own identifies (useful for testing)
			const accounts = this.accounts.filter((a) => !a.isUnified)
			const selfRecipients = accounts
				.filter((account) => account.emailAddress.toLowerCase().indexOf(term.toLowerCase()) !== -1
					|| account.name.toLowerCase().indexOf(term.toLowerCase()) !== -1)
				.map((account) => ({
					email: account.emailAddress,
					label: account.name,
				}))
			this.autocompleteRecipients = uniqBy('email')(this.autocompleteRecipients.concat(selfRecipients))

			debouncedSearch(term).then((results) => {
				if (addressType === 'to') {
					this.loadingIndicatorTo = false
				} else if (addressType === 'cc') {
					this.loadingIndicatorCc = false
				} else if (addressType === 'bcc') {
					this.loadingIndicatorBcc = false
				}

				// Search results might not have labels
				for (const result of results) {
					if (!result.label) {
						result.label = result.email
					}
				}

				const hasName = (recipient) => recipient.label !== recipient.email
				const named = new Map(uniqBy('email')(results.filter(hasName)).map((recipient) => [recipient.email, recipient]))
				this.autocompleteRecipients = uniqBy('email')([
					...this.autocompleteRecipients.map((recipient) => named.get(recipient.email) ?? recipient),
					...results,
				])
			})
		},

		async onMailvelopeLoaded(mailvelope) {
			this.encrypt = isPgpgMessage(this.body)
			this.mailvelope.available = true
			logger.info('Mailvelope loaded', {
				encrypt: this.encrypt,
				isPgpgMessage: isPgpgMessage(this.body),
				keyRing: this.mailvelope.keyRing,
			})
			this.mailvelope.keyRing = await mailvelope.getKeyring()
			await this.checkRecipientsKeys()
		},

		handleMention(option) {
			this.editorMode = EDITOR_MODE_HTML
			this.onNewToAddr(option)
		},

		onNewToAddr(option) {
			this.onNewAddr(option, this.selectTo, 'to')
		},

		onNewCcAddr(option) {
			this.onNewAddr(option, this.selectCc, 'cc')
		},

		onNewBccAddr(option) {
			this.onNewAddr(option, this.selectBcc, 'bcc')
		},

		onNewAddr(option, list, type) {
			// Build a Set of already-selected emails for O(1) case-insensitive dedup.
			const existing = new Set(list.map((r) => r.email.toLowerCase()))

			if (
				(option === null || option === undefined)
				&& this.recipientSearchTerms[type] !== undefined
				&& this.recipientSearchTerms[type] !== ''
			) {
				const parsedFromSearch = parseEmailList(this.recipientSearchTerms[type])
				if (parsedFromSearch.length === 0) {
					return
				}
				this.recipientSearchTerms[type] = ''

				let changed = false
				for (const addr of parsedFromSearch) {
					if (!existing.has(addr.email.toLowerCase())) {
						const recipient = { ...addr }
						this.newRecipients.push(recipient)
						list.push(recipient)
						existing.add(addr.email.toLowerCase())
						changed = true
					}
				}
				if (changed) {
					this.saveDraftDebounced()
				}
				return
			}

			if (!option) {
				return
			}

			let changed = false
			if (option.id) {
				if (!existing.has(option.email.toLowerCase())) {
					const recipient = { ...option }
					this.newRecipients.push(recipient)
					list.push(recipient)
					changed = true
				}
			} else {
				const emailList = parseEmailList(option.email)
				// When createRecipientOption normalised a named address like
				// "Jane Doe <jane@doe.tld>" it stored the display name in
				// option.label but reduced option.email to the bare address.
				// Re-parsing that bare address loses the display name, so for
				// single-address options we trust option.label directly.
				const recipientsToAdd = emailList.length === 1
					? [{ email: option.email, label: option.label ?? option.email }]
					: emailList
				for (const addr of recipientsToAdd) {
					if (!existing.has(addr.email.toLowerCase())) {
						const recipient = { ...addr }
						this.newRecipients.push(recipient)
						list.push(recipient)
						existing.add(addr.email.toLowerCase())
						changed = true
					}
				}
			}
			if (changed) {
				this.saveDraftDebounced()
			}
		},

		async onSend() {
			if (!this.canSend) {
				return
			}

			this.saveDraftDebounced.cancel()

			if (this.encrypt) {
				logger.debug('get encrypted message from mailvelope')
				await this.$refs.mailvelopeEditor.pull()
			}

			this.$emit('send', {
				...this.getMessageData(),
				force: false,
			})
		},

		reset() {
			this.selectTo = []
			this.selectCc = []
			this.selectBcc = []
			this.subjectVal = ''
			this.bodyVal = '<p></p><p></p>'
			this.attachments = []
			this.autocompleteRecipients = []
			this.newRecipients = []
			this.requestMdnVal = false
			this.changeSignature = false
			this.sendAtVal = 0
			this.isAiGeneratedVal = false
			this.toFieldTouched = false
			this.setAlias()
			this.initBody()
		},

		/**
		 * Format aliases for the Multiselect
		 *
		 * @param {object} alias the alias to format
		 * @return {string}
		 */
		formatAliases(alias) {
			if (!alias.name) {
				return alias.emailAddress
			}

			return `${alias.name} <${alias.emailAddress}>`
		},

		/**
		 * Whether the date is acceptable
		 *
		 * @param {Date} date The date to compare to
		 * @return {boolean}
		 */
		disabledDatetimepickerDate(date) {
			const minimumDate = new Date()
			// Make it one sec before midnight so it shows the next full day as available
			minimumDate.setHours(0, 0, 0)
			minimumDate.setSeconds(minimumDate.getSeconds() - 1)

			return date.getTime() <= minimumDate
		},

		/**
		 * Whether the time for date is acceptable
		 *
		 * @param {Date} date The date to compare to
		 * @return {boolean}
		 */
		disabledDatetimepickerTime(date) {
			const now = new Date()
			const minimumDate = new Date(now.getTime())
			return date.getTime() <= minimumDate
		},

		/**
		 * Remove recipient from recipients array (To,Cc,Bcc)
		 *
		 * @param {Array} option Current option from Multiselect
		 * @param {Array} field List of recipients (ex. this.selectTo)
		 */
		onRemoveRecipient(option, field) {
			switch (field) {
				case 'to':
					this.removeRecipientTo(option)
					break
				case 'cc':
					this.removeRecipientCc(option)
					break
				case 'bcc':
					this.removeRecipientBcc(option)
					break
			}
		},

		removeRecipient(option, list) {
			return list.filter((recipient) => recipient.email !== option.email)
		},

		removeRecipientTo(option) {
			this.selectTo = this.removeRecipient(option, this.selectTo)
		},

		removeRecipientCc(option) {
			this.selectCc = this.removeRecipient(option, this.selectCc)
		},

		removeRecipientBcc(option) {
			this.selectBcc = this.removeRecipient(option, this.selectBcc)
		},

		toggleViewMode() {
			this.autoLimit = !this.autoLimit
			this.showCC = !(this.showCC && this.selectCc.length === 0 && this.autoLimit)
			this.showBCC = !(this.showBCC && this.selectBcc.length === 0 && this.autoLimit)
		},

		getRecipientIndex(recipients, option) {
			return recipients.findIndex((r) => r.email === option.email)
		},

		setEditorModeHtml() {
			this.editorMode = EDITOR_MODE_HTML
		},

		async setEditorModeText() {
			const decision = await showConfirmation({
				name: t('mail', 'Turn off formatting'),
				text: t('mail', 'Any existing formatting (for example bold, italic, underline or inline images) will be removed.'),
				labelConfirm: t('mail', 'Turn off and remove formatting'),
				labelReject: t('mail', 'Keep formatting'),
				severity: 'warning',
			}).catch(() => false)

			if (decision) {
				this.editorMode = EDITOR_MODE_TEXT
			}
		},

		/**
		 * The S/MIME certificate object for an alias/account.
		 *
		 * @param {object} alias object
		 * @return {object|undefined} S/MIME certificate of account or alias if one is selected
		 */
		smimeCertificateForAlias(alias) {
			const certificateId = alias.smimeCertificateId
			if (!certificateId) {
				return undefined
			}
			return this.mainStore.getSmimeCertificate(certificateId)
		},

		smimeSignCheck(value) {
			this.wantsSmimeSign = value
			if (value) {
				this.smimeSignAliases.push(this.selectedAlias.emailAddress)
			} else {
				this.smimeSignAliases = this.smimeSignAliases
					.filter((alias) => alias !== this.selectedAlias.emailAddress)
			}
			savePreference('smime-sign-aliases', JSON.stringify(this.smimeSignAliases))
		},

		/**
		 * Create a new option for the to, cc and bcc selects.
		 *
		 * @param {string} value The string (email) typed by the user
		 * @return {{email: string, label: string}} The new option
		 */
		createRecipientOption(value) {
			const parsed = parseEmailList(value)
			if (parsed.length === 0) {
				throw new Error('Skipping because it does not look like valid email address(es)')
			}
			// For a single address, return the normalised email/label so the chip
			// shows a clean address rather than the raw typed/pasted string.
			if (parsed.length === 1) {
				return { email: parsed[0].email, label: parsed[0].label }
			}
			// For multi-address pastes keep the raw value so onNewAddr can expand
			// all addresses from option.email.
			return { email: value.trim(), label: value.trim() }
		},

		/**
		 * Return the subname for recipient suggestion.
		 *
		 * Empty if label and email are the same or
		 * if the suggestion is a group.
		 *
		 * @param {{email: string, label: string}} option object
		 * @return {string}
		 */
		getSubnameForRecipient(option) {
			if (option.source && option.source === 'groups') {
				return ''
			}

			if (option.label === option.email) {
				return ''
			}

			return option.email
		},

		onDrop(event) {
			event.preventDefault()

			const files = Array.from(event.dataTransfer.files)

			if (!files.length) {
				return
			}

			this.bus.emit('on-add-local-files', files)
			this.saveDraftDebounced()
		},

		onPaste(event) {
			const files = []

			for (const item of event.clipboardData.items) {
				if (item.kind === 'file') {
					const file = item.getAsFile()

					if (file) {
						files.push(file)
					}
				}
			}

			if (!files.length) {
				return
			}

			event.preventDefault()

			this.bus.emit('on-add-local-files', files)
			this.saveDraftDebounced()
		},

		onToFieldBlur(option) {
			this.toFieldTouched = true
			this.onNewToAddr(option)
		},

	},
}
</script>

<style lang="scss" scoped>
// Subject and editor body must share one text inset so their first characters line up
$composer-text-inset: calc(var(--default-grid-baseline) * 2);

.message-composer {
	z-index: 100;
	display: flex;
	flex-direction: column;
	min-height: 100%;
}

.composer-actions {
	position: sticky;
	background: linear-gradient(rgba(255, 255, 255, 0), var(--color-main-background-translucent) 50%);

	&-right {
		display: flex;
		align-items: center;
		flex-direction: row;
		justify-content: space-between;
		bottom: var(--default-grid-baseline);
	}

	&--primary-actions {
		display: flex;
		flex-direction: row;
		padding-inline-start: calc(var(--default-grid-baseline) * 2);
		align-items: center;

		.button {
			padding: 2px;
		}
	}

	&--secondary-actions {
		display: flex;
		flex-direction: row;
		padding: calc(var(--default-grid-baseline) * 2);
		gap: 5px;
	}

	&-draft-status {
		padding-inline-start: 0;
	}
}

.composer-fields {
	display: flex;
	flex-direction: row;
	flex-wrap: wrap;
	align-items: flex-start;
	padding: 0 calc(var(--default-grid-baseline) * 2);

	&.mail-account {
		border-top: none;
		padding-top: var(--default-grid-baseline);
	}

	input {
		flex-grow: 1;
		max-width: none;
		border: none;
		border-radius: 0;
	}

	&--custom {
		flex: 1;
		min-width: 0;
		display: flex;
		align-items: flex-start;
		justify-content: space-between;

		button {
			margin-top: 0;
			margin-bottom: 0;
			background-color: transparent;
			border: none;
			padding: calc(var(--default-grid-baseline) * 2) calc(var(--default-grid-baseline) * 4);
		}

		.select {
			width: 100%;
		}
		.vs__search{
			width: 100%;
		}
		.v-select{
			flex-grow: 0.95;
		}
	}

	&--subject {
		display: flex;
		flex-direction: row;
		flex-wrap: nowrap;
		align-items: center;
	}

	.subject {
		font-size: 15px;
		font-weight: bold;
		margin: var(--default-grid-baseline) 0 !important;
		padding-block: 0 !important;
		padding-inline: $composer-text-inset !important;
		width: 100%;

		&:focus-visible {
			box-shadow: none !important;
		}
	}

	.message-body {
		height: 100%;
		width: 100%;
		margin: 0;
		border: none !important;
		outline: none !important;
		box-shadow: none !important;

		// CKEditor's own inset is font-relative; pin it to the subject's instead
		:deep(.ck-editor__editable) {
			padding-inline: $composer-text-inset;
		}

		// Fix contenteditable not becoming focused upon clichint within it's
		// boundaries in safari
		-webkit-user-select: text;
		user-select: text;
	}

	&__to-footer {
		flex-basis: 100%;
		display: flex;
		align-items: center;
		gap: calc(var(--default-grid-baseline) * 2);
	}

	&__helper-text {
		flex: 1;
		padding-inline-start: calc(var(--default-grid-baseline) * 12);
		margin-top: calc(var(--default-grid-baseline) * 0.5);
		margin-bottom: calc(var(--default-grid-baseline) * 0.5);
		color: var(--color-text-maxcontrast);
		font-size: var(--font-size-small);
	}
}

// Make composer editor expand
.message-editor {
	flex: 1 1 auto;
	min-height: 200px;
	border-top: 1px solid var(--color-border);
}

.draft-status {
	padding: calc(var(--default-grid-baseline) * 0.5);
	opacity: 0.5;
	font-size: small;
	display: block;
}

.from-label,
.to-label,
.cc-label,
.bcc-label {
	width: calc(var(--default-grid-baseline) * 12);
	flex-shrink: 0;
	padding-top: calc(var(--default-grid-baseline) * 3);
	color: var(--color-text-maxcontrast);
	white-space: nowrap;
	overflow: hidden;
	text-overflow: ellipsis;
}

// NcSelect caps the toggle at 100px with overflow-y:auto, preventing expanded
// chips from pushing CC/BCC down. The no-wrap/select--no-wrap CSS already
// controls whether chips wrap (flex-wrap:nowrap on vs__selected-options), so
// removing the height cap here is safe for both collapsed and expanded states.
:deep(.v-select.select .vs__dropdown-toggle) {
	max-height: none;
	overflow-y: visible;
	border-radius: var(--border-radius-large);
}

// Keep the recipient pickers as tall as the single-select From picker
:deep(.nc-select.v-select.select.vs--multiple) {
	.vs__dropdown-toggle {
		padding-block: 0;
	}

	.vs__search {
		min-height: calc(var(--default-clickable-area) - 2 * var(--border-width-input-focused, 2px));
	}

	.vs__selected {
		margin-block: calc(var(--default-grid-baseline) / 4);
	}
}

// NcSelect adds a rectangular outline on focus/active/open — override with none
// so the rounded border-radius is not broken by a sharp outline.
:deep(.v-select.select:not(.vs--disabled, .vs--open) .vs__dropdown-toggle:active),
:deep(.v-select.select:not(.vs--disabled, .vs--open) .vs__dropdown-toggle:focus-within),
:deep(.v-select.select.vs--open .vs__dropdown-toggle) {
	outline: none;
}

.recipient-overflow {
	display: inline-flex;
	align-items: center;
	align-self: center;
	padding: 0 calc(var(--default-grid-baseline) * 2);
	height: calc(var(--default-clickable-area-small, 28px));
	border-radius: var(--border-radius-pill);
	background-color: var(--color-background-dark);
	white-space: nowrap;
	font-size: var(--default-font-size);
	flex-shrink: 0;
	border: none;
	cursor: pointer;
	color: var(--color-main-text);

	&:hover {
		background-color: var(--color-background-darker);
	}
}

.copy-toggle {
	margin-inline-start: auto;

	:deep(.button-vue__text) {
		font-weight: normal;
		color: var(--color-text-maxcontrast);
	}

	&:hover :deep(.button-vue__text),
	&:focus :deep(.button-vue__text) {
		color: var(--color-main-text);
	}
}

.subject {
	border: none !important;
}

#from{
	width: 100%;
	cursor: pointer;
}

:deep(.vs__actions){
	display: none;
}

:deep(.v-select.select){
	inset-inline-start: 0 !important;
}

:deep(.vs__dropdown-menu){
	padding: 0 !important;
}

:deep(.vs__dropdown-option){
	border-radius: 0  !important;
}

.button {
	background-color: transparent;
	border: none;
}

@media only screen and (max-width: 580px) {
	.composer-actions {
		&-right {
			align-items: end;
			flex-direction: column-reverse;
		}
		&-draft-status {
			text-align: end;
			padding-inline-end: 15px;
		}
		&--primary-actions {
			padding-inline-end: 5px;
		}
	}
}

</style>
