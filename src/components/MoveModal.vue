<!--
  - SPDX-FileCopyrightText: 2020 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<MailboxPicker
		v-model:selected="destMailboxId"
		:account="account"
		:loading="moving"
		:labelSelect="moveThread ? t('mail', 'Move thread') : t('mail', 'Move message')"
		:labelSelectLoading="moveThread ? t('mail', 'Moving thread') : t('mail', 'Moving message')"
		:select="onMove"
		@close="onClose" />
</template>

<script>
import { mapStores } from 'pinia'
import MailboxPicker from './MailboxPicker.vue'
import logger from '../logger.js'
import useMainStore from '../store/mainStore.js'

export default {
	name: 'MoveModal',
	components: {
		MailboxPicker,
	},

	props: {
		account: {
			type: Object,
			required: true,
		},

		envelopes: {
			type: Array,
			required: true,
		},

		moveThread: {
			type: Boolean,
			default: false,
		},
	},

	emits: ['close', 'move'],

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
			this.moving = true

			try {
				const envelopes = this.envelopes
					.filter((envelope) => envelope.mailboxId !== this.destMailboxId)

				if (envelopes.length === 0) {
					return
				}

				// Emit before the move so the parent can navigate to the adjacent
				// message while the envelopes are still in the list
				this.$emit('move', envelopes.map((envelope) => envelope.databaseId))

				for (const envelope of envelopes) {
					if (this.moveThread) {
						await this.mainStore.moveThread({ envelope, destMailboxId: this.destMailboxId })
					} else {
						await this.mainStore.moveMessage({ id: envelope.databaseId, destMailboxId: this.destMailboxId })
					}
				}

				await this.mainStore.syncEnvelopes({ mailboxId: this.destMailboxId })
			} catch (error) {
				logger.error('could not move messages', {
					error,
				})
			} finally {
				this.moving = false
				this.$emit('close')
			}
		},
	},
}
</script>
