<!--
  - SPDX-FileCopyrightText: 2020 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<MailboxPicker
		v-model:selected="destMailboxId"
		:account="account"
		:loading="moving"
		:pickedMailbox="mailbox"
		:allowRoot="true"
		:labelSelect="t('mail', 'Move')"
		:labelSelectLoading="t('mail', 'Moving')"
		:select="onMove"
		@close="onClose" />
</template>

<script>
import { mapStores } from 'pinia'
import MailboxPicker from './MailboxPicker.vue'
import logger from '../logger.js'
import useMainStore from '../store/mainStore.js'

export default {
	name: 'MoveMailboxModal',
	components: {
		MailboxPicker,
	},

	props: {
		account: {
			type: Object,
			required: true,
		},

		mailbox: {
			type: Object,
			required: true,
		},
	},

	emits: ['close'],

	data() {
		return {
			moving: false,
			destMailboxId: undefined,
		}
	},

	computed: {
		...mapStores(useMainStore),
	},

	methods: {
		onClose() {
			this.$emit('close')
		},

		async onMove() {
			const newName = this.destMailboxId
				? this.mainStore.getMailbox(this.destMailboxId).name + this.mailbox.delimiter + this.mailbox.displayName
				: this.mailbox.displayName
			// Picking the folder's current parent (or the root for a top-level folder) would
			// rename it to its own name, which the server rejects
			if (newName === this.mailbox.name) {
				this.$emit('close')
				return
			}

			this.moving = true
			try {
				await this.mainStore.renameMailbox({
					account: this.account,
					mailbox: this.mailbox,
					newName,
				})
			} catch (error) {
				logger.error('could not move folder', {
					error,
				})
			} finally {
				this.moving = false
				this.$emit('close')
			}
		},

		genId(mailbox) {
			return 'mailbox-' + mailbox.databaseId
		},
	},
}
</script>
