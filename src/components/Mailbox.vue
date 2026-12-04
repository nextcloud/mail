<!--
  - SPDX-FileCopyrightText: 2020 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<div
		class="mailbox"
		:class="{
			'mailbox--priority-inbox': isPriorityInbox,
			'empty-content': (!hasMessages && !loadingEnvelopes) || error,
		}">
		<Error
			v-if="error"
			:error="t('mail', 'Could not open folder')"
			message=""
			role="alert" />
		<LoadingSkeleton v-else-if="loadingEnvelopes" :numberOfLines="20" />
		<Loading
			v-else-if="loadingCacheInitialization"
			:hint="t('mail', 'Loading messages …')"
			:slowHint="t('mail', 'Indexing your messages. This can take a bit longer for larger folders.')" />
		<EmptyMailboxSection v-else-if="isPriorityInbox && !hasMessages" key="empty-priority-inbox" />
		<EmptyMailbox v-else-if="!hasMessages" key="empty-mailbox" />
		<template v-else-if="hasGroupedEnvelopes && !isPriorityInbox">
			<div v-for="[label, group] in groupEnvelopes" :key="label">
				<SectionTitle class="section-title" :name="getLabelForGroup(label)" />
				<EnvelopeList
					:account="account"
					:mailbox="mailbox"
					:searchQuery="searchQuery"
					:envelopes="group"
					:loadingMore="false"
					:loadMoreButton="false"
					:skipTransition="skipListTransition"
					:dateGrouped="true"
					@delete="onDelete"
					@move="onMove" />
			</div>
		</template>
		<EnvelopeList
			v-else
			:account="account"
			:loadMoreLabel="loadMoreLabel"
			:mailbox="mailbox"
			:searchQuery="searchQuery"
			:envelopes="envelopesToShow"
			:loadingMore="loadingMore"
			:loadMoreButton="showLoadMore"
			:skipTransition="skipListTransition"
			@delete="onDelete"
			@move="onMove"
			@loadMore="loadMore" />
	</div>
</template>

<script>
import { showError, showWarning } from '@nextcloud/dialogs'
import { mapStores } from 'pinia'
import { findIndex, propEq } from 'ramda'
import EmptyMailbox from './EmptyMailbox.vue'
import EmptyMailboxSection from './EmptyMailboxSection.vue'
import EnvelopeList from './EnvelopeList.vue'
import Error from './Error.vue'
import Loading from './Loading.vue'
import LoadingSkeleton from './LoadingSkeleton.vue'
import SectionTitle from './SectionTitle.vue'
import dragEventBus from '../directives/drag-and-drop/util/dragEventBus.js'
import MailboxLockedError from '../errors/MailboxLockedError.js'
import MailboxNotCachedError from '../errors/MailboxNotCachedError.js'
import { matchError } from '../errors/match.js'
import NoTrashMailboxConfiguredError
	from '../errors/NoTrashMailboxConfiguredError.js'
import logger from '../logger.js'
import useMainStore from '../store/mainStore.js'
import { mailboxHasRights } from '../util/acl.js'
import { wait } from '../util/wait.js'

export default {
	name: 'Mailbox',
	components: {
		EmptyMailboxSection,
		EmptyMailbox,
		EnvelopeList,
		Error,
		Loading,
		LoadingSkeleton,
		SectionTitle,
	},

	props: {
		groupEnvelopes: {
			type: Array,
			required: false,
			default: () => [],
		},

		loadMoreLabel: {
			type: String,
			default: undefined,
		},

		account: {
			type: Object,
			required: true,
		},

		mailbox: {
			type: Object,
			required: true,
		},

		bus: {
			type: Object,
			required: true,
		},

		paginate: {
			type: String,
			default: 'scroll',
		},

		initialPageSize: {
			type: Number,
			default: 20,
		},

		searchQuery: {
			type: String,
			required: false,
			default: undefined,
		},

		isPriorityInbox: {
			type: Boolean,
			required: false,
			default: false,
		},
	},

	data() {
		return {
			error: false,
			runningSyncs: new Map(),
			loadingMore: false,
			loadingEnvelopes: false,
			loadingCacheInitialization: false,
			loadMailboxInterval: undefined,
			expanded: false,
			endReached: false,
			syncedMailboxes: new Set(),
			skipListTransition: false,
			loadId: 0,
			currentLoad: undefined,
			isUnmounted: false,
		}
	},

	computed: {
		...mapStores(useMainStore),
		sortOrder() {
			return this.mainStore.getPreference('sort-order', 'newest')
		},

		hasConnectionError() {
			const accounts = this.account.isUnified ? this.mainStore.getAccounts : [this.account]
			return accounts.some((account) => account.error && account.mailboxes.length > 0)
		},

		envelopes() {
			return this.mainStore.getEnvelopes(this.mailbox.databaseId, this.searchQuery)
		},

		mailboxKey() {
			return this.mailbox.databaseId + (this.searchQuery ?? '')
		},

		envelopesToShow() {
			if (this.paginate === 'manual' && !this.expanded) {
				return this.envelopes.slice(0, this.initialPageSize)
			}
			return this.envelopes
		},

		hasGroupedEnvelopes() {
			return this.groupEnvelopes && this.groupEnvelopes.length > 0
		},

		hasMessages() {
			if (this.hasGroupedEnvelopes) {
				return this.groupEnvelopes.some(([, group]) => group.length > 0)
			}
			return this.envelopesToShow?.length > 0
		},

		showLoadMore() {
			return !this.endReached && this.paginate === 'manual'
		},
	},

	watch: {
		async mailbox(mailbox) {
			await this.loadEnvelopes()
			if (mailbox.databaseId !== this.mailbox.databaseId) {
				return
			}

			logger.debug(`syncing mailbox ${this.mailbox.databaseId} (${this.searchQuery}) after folder change`)
			await this.sync(false)
		},

		searchQuery() {
			this.loadEnvelopes()
		},

		sortOrder() {
			this.loadEnvelopes()
		},
	},

	created() {
		this.bus.on('loadMore', this.onScroll)
		this.bus.on('delete', this.onDelete)
		this.bus.on('move', this.onMove)
		this.bus.on('archive', this.onArchive)
		this.bus.on('shortcut', this.handleShortcut)
		dragEventBus.on('envelopes-dropped', this.onEnvelopesDropped)
		this.loadMailboxInterval = setInterval(this.loadMailbox, 60000)
	},

	async mounted() {
		if (this.mainStore.hasFetchedInitialEnvelopes) {
			if (this.envelopes.length === 0) {
				await this.loadEnvelopes({ quiet: true })
			}
			return
		}

		await this.loadEnvelopes()
		if (this.isUnmounted) {
			return
		}

		logger.debug(`syncing folder ${this.mailbox.databaseId} (${this.searchQuery}) after mount`)
		await this.sync(false)

		// The prefetch logs in for every folder
		if (!this.hasConnectionError) {
			await this.prefetchOtherMailboxes()
		}

		this.mainStore.setHasFetchedInitialEnvelopesMutation(true)
	},

	unmounted() {
		this.isUnmounted = true
		this.bus.off('loadMore', this.onScroll)
		this.bus.off('delete', this.onDelete)
		this.bus.off('move', this.onMove)
		this.bus.off('archive', this.onArchive)
		this.bus.off('shortcut', this.handleShortcut)
		dragEventBus.off('envelopes-dropped', this.onEnvelopesDropped)
		this.stopInterval()
	},

	methods: {
		async initializeCache(loadId) {
			const key = this.mailboxKey
			const folder = `${this.mailbox.databaseId} (${this.searchQuery})`
			logger.info(`Folder ${folder} not cached. Triggering initialization`)
			this.loadingEnvelopes = false
			this.loadingCacheInitialization = true
			this.error = false

			let initError = false
			try {
				await this.sync(true)
				this.syncedMailboxes.add(key)
			} catch (error) {
				if (error instanceof MailboxLockedError) {
					logger.info(`Folder ${folder} is already being initialized, loading its messages instead`)
				} else {
					logger.error(`Could not initialize cache of folder ${folder}`, { error })
					initError = error
				}
			}

			if (loadId !== this.loadId) {
				return
			}

			this.loadingCacheInitialization = false
			if (initError) {
				this.error = initError
				return
			}

			return this.loadEnvelopes()
		},

		/**
		 * A load that a newer one replaced resolves once the newest load finished, so callers continue once the list shows what is current.
		 *
		 * @param {object} options load options
		 * @param {boolean} options.quiet whether to only log a failed load instead of showing it or retrying a locked folder. An uncached folder is still initialized and then loaded like after a folder switch
		 */
		async loadEnvelopes({ quiet = false } = {}) {
			if (this.isUnmounted) {
				return
			}

			this.currentLoad = this.loadFirstPage(++this.loadId, quiet)
			let load
			while (load !== this.currentLoad) {
				load = this.currentLoad
				await load
			}
		},

		async loadFirstPage(loadId, quiet) {
			const key = this.mailboxKey
			logger.debug(`Fetching envelopes for folder ${this.mailbox.databaseId} (${this.searchQuery})`, this.mailbox)
			this.endReached = false
			if (!this.syncedMailboxes.has(key)) {
				// Only trigger skeleton if we didn't sync envelopes yet
				this.loadingEnvelopes = true
			} else {
				this.skipListTransition = true
				this.$nextTick(() => {
					this.skipListTransition = false
				})
			}

			this.loadingCacheInitialization = false
			this.error = false

			try {
				const envelopes = await this.mainStore.fetchEnvelopes({
					mailboxId: this.mailbox.databaseId,
					query: this.searchQuery,
					limit: this.initialPageSize,
				})
				if (loadId !== this.loadId) {
					return
				}

				logger.debug(envelopes.length + ' envelopes fetched', { envelopes })

				this.syncedMailboxes.add(key)
				this.loadingEnvelopes = false
			} catch (error) {
				if (loadId !== this.loadId) {
					return
				}
				if (error instanceof MailboxNotCachedError) {
					return this.initializeCache(loadId)
				}
				if (quiet) {
					logger.info('Could not load the cached messages of a list that mounted later, waiting for the next sync', { error })
					this.loadingEnvelopes = false
					return
				}
				if (!(error instanceof MailboxLockedError)) {
					logger.error(`Could not fetch envelopes of folder ${this.mailbox.databaseId} (${this.searchQuery})`, { error })
					this.loadingEnvelopes = false
					this.error = error
					return
				}

				const initialSync = this.mainStore.runningInitialSyncs.get(this.mailbox.databaseId)
				if (initialSync) {
					logger.info(`Folder ${this.mailbox.databaseId} (${this.searchQuery}) is being initialized, loading its messages once that finished`)
					await Promise.allSettled([initialSync])
				} else {
					logger.info(`Mailbox ${this.mailbox.databaseId} (${this.searchQuery}) is locked`, { error })
					await wait(15 * 1000)
				}
				if (loadId !== this.loadId) {
					return
				}

				// Keep trying
				return this.loadEnvelopes()
			}
		},

		async loadMore() {
			if (!this.hasMessages || this.loadingEnvelopes || this.loadingMore || this.endReached || this.error) {
				return
			}

			if (!this.expanded && this.envelopesToShow.length < this.envelopes.length) {
				logger.debug('expanding envelope list')
				this.expanded = true
				return
			}

			logger.debug('fetching next envelope page')
			this.loadingMore = true
			this.skipListTransition = true

			try {
				const envelopes = await this.mainStore.fetchNextEnvelopePage({
					mailboxId: this.mailbox.databaseId,
					query: this.searchQuery,
				})
				if (envelopes.length === 0) {
					logger.info('envelope list end reached')
					this.endReached = true
				}
			} catch (error) {
				logger.error('could not fetch next envelope page', { error })
			} finally {
				this.loadingMore = false
				this.$nextTick(() => {
					this.skipListTransition = false
				})
			}
		},

		async prefetchOtherMailboxes() {
			for (const mailbox of this.mainStore.getRecursiveMailboxIterator(this.account.id)) {
				if (mailbox.databaseId === this.mailbox.databaseId) {
					continue
				}

				if (!mailbox.isSubscribed || mailbox.attributes?.includes('\\noselect')) {
					continue
				}

				try {
					const envelopes = await this.mainStore.fetchEnvelopes({
						mailboxId: mailbox.databaseId,
						limit: this.initialPageSize,
						includeCacheBuster: true,
					})
					this.syncedMailboxes.add(mailbox.databaseId + (this.searchQuery ?? ''))
					logger.debug(`Prefetched ${envelopes.length} envelopes for folder ${mailbox.displayName} (${mailbox.databaseId})`)
				} catch (error) {
					if (error instanceof MailboxNotCachedError) {
						// Just ignore
						continue
					}

					logger.error(`Failed to prefetch envelopes for folder ${mailbox.displayName} (${mailbox.databaseId}): ${error}`, {
						error,
					})
				}
			}
		},

		hasDeleteAcl() {
			return mailboxHasRights(this.mailbox, 'x')
		},

		hasSeenAcl() {
			return mailboxHasRights(this.mailbox, 's')
		},

		hasArchiveAcl() {
			return mailboxHasRights(this.mailbox, 'te')
		},

		scrollEnvelopeIntoView(id) {
			this.$el.querySelector(`[data-envelope-id="${id}"]`)
				?.scrollIntoView({ block: 'nearest', container: 'nearest' })
		},

		async handleShortcut(e) {
			const envelopes = this.envelopes
			const currentId = parseInt(this.$route.params.threadId, 10)

			const env = envelopes.find((e) => e.databaseId === currentId)
			const idx = envelopes.indexOf(env)
			let next

			if (!env) {
				logger.debug('envelope is not in the list, ignoring shortcut', {
					srcKey: e.srcKey,
				})
				return
			}

			switch (e.srcKey) {
				case 'next':
				case 'prev':
					if (e.srcKey === 'next') {
						next = envelopes[idx + 1]
					} else {
						next = envelopes[idx - 1]
					}

					if (!next) {
						logger.debug('ignoring shortcut: head or tail of envelope list reached', {
							envelopes,
							idx,
							srcKey: e.srcKey,
						})
						return
					}

					// Keep the selected account-mailbox combination, but navigate to a different message
					// (it's not a bug that we don't use next.accountId and next.mailboxId here)
					this.$router.push({
						name: 'message',
						params: {
							mailboxId: this.$route.params.mailboxId,
							filter: this.$route.params.filter ? this.$route.params.filter : undefined,
							threadId: next.databaseId,
						},
					})
					this.scrollEnvelopeIntoView(next.databaseId)
					break
				case 'del':
					if (!this.hasDeleteAcl()) {
						return
					}
					logger.debug('deleting', { env })
					this.onDelete(env.databaseId)
					try {
						await this.mainStore.deleteThread({
							envelope: env,
						})
					} catch (error) {
						logger.error('could not delete envelope', {
							env,
							error,
						})

						showError(await matchError(error, {
							[NoTrashMailboxConfiguredError.getName()]() {
								return t('mail', 'No trash folder configured')
							},
							default() {
								return t('mail', 'Could not delete message')
							},
						}))
					}

					break
				case 'arch': {
					logger.debug('archiving via shortcut')

					// In unified mailboxes this.account is the unified account which
					// has no archive mailbox, so resolve the envelope's actual account
					const account = this.mainStore.getAccount(env.accountId)

					if (account.archiveMailboxId === null) {
						showWarning(t('mail', 'To archive a message please configure an archive folder in account settings'))
						return
					}

					if (!this.hasArchiveAcl()) {
						showWarning(t('mail', 'You are not allowed to move this message to the archive folder and/or delete this message from the current folder'))
						return
					}

					if (env.mailboxId === account.archiveMailboxId) {
						logger.debug('message is already in archive folder')
						return
					}

					logger.debug('archiving', { env })
					this.onDelete(env.databaseId)
					try {
						await this.mainStore.moveThread({
							envelope: env,
							destMailboxId: account.archiveMailboxId,
						})
					} catch (error) {
						logger.error('could not archive envelope', {
							env,
							error,
						})

						showError(t('mail', 'Could not archive message'))
					}
					break
				}
				case 'flag':
					logger.debug('flagging envelope via shortkey', { env })
					this.mainStore.toggleEnvelopeFlagged(env).catch((error) => logger.error('could not flag envelope via shortkey', {
						env,
						error,
					}))
					break
				case 'unseen':
					logger.debug('marking as seen/unseen via shortcut')

					if (!this.hasSeenAcl()) {
						showWarning(t('mail', 'Your IMAP server does not support storing the seen/unseen state.'))
						return
					}

					logger.debug('marking as seen/unseen', { env })
					try {
						await this.mainStore.setThreadSeen({ envelope: env })
					} catch (error) {
						logger.error('could not mark envelope as seen/unseen via shortkey', {
							env,
							error,
						})
						showError(t('mail', 'Could not mark message as seen/unseen'))
					}
					break
				default:
					logger.warn('shortcut ' + e.srcKey + ' is unknown. ignoring.')
			}
		},

		async sync(init = false) {
			if (this.isUnmounted) {
				return
			}

			const key = this.mailboxKey
			if (!init && this.runningSyncs.has(key)) {
				logger.debug(`already sync'ing folder ${this.mailbox.databaseId} (${this.searchQuery}), aborting`, { init })
				return
			}

			const sync = this.mainStore.syncEnvelopes({
				mailboxId: this.mailbox.databaseId,
				query: this.searchQuery,
				init,
			})
			this.runningSyncs.set(key, sync)
			try {
				const newMessages = await sync
				// A sync can replace the list with its first page, which only loadMore can complete
				if (key === this.mailboxKey && [newMessages].flat(Infinity).some(Boolean)) {
					this.endReached = false
				}
			} catch (error) {
				matchError(error, {
					[MailboxLockedError.getName()](error) {
						logger.info('Background sync failed because the folder is locked', {
							error,
							init,
						})
					},
					default(error) {
						logger.error('Could not sync envelopes: ' + error.message, {
							error,
							init,
						})
					},
				})
				throw error
			} finally {
				if (this.runningSyncs.get(key) === sync) {
					this.runningSyncs.delete(key)
				}
				logger.debug(`finished sync'ing folder ${this.mailbox.databaseId} (${this.searchQuery})`, { init })

				this.mainStore.updateSyncTimestamp()
			}
		},

		// onDelete(id): Load more message and navigate to other message if needed
		// id: The id of the message being delete
		onDelete(id) {
			// Get a new message
			this.mainStore.fetchNextEnvelopes({
				mailboxId: this.mailbox.databaseId,
				query: this.searchQuery,
				quantity: 1,
			})
			const idx = findIndex(propEq(id, 'databaseId'), this.envelopes)
			if (idx === -1) {
				logger.debug('envelope to delete does not exist in envelope list')
				return
			}
			if (id !== parseInt(this.$route.params.threadId, 10)) {
				logger.debug('other message open, not jumping to the next/previous message')
				return
			}

			const next = this.envelopes[idx + 1] ?? this.envelopes[idx - 1]
			if (!next) {
				logger.debug('no next/previous envelope, not navigating')
				return
			}

			// Keep the selected mailbox, but navigate to a different message
			// (it's not a bug that we don't use next.mailboxId here)
			this.$router.push({
				name: 'message',
				params: {
					mailboxId: this.$route.params.mailboxId,
					filter: this.$route.params.filter ? this.$route.params.filter : undefined,
					threadId: next.databaseId,
				},
			})
		},

		onArchive(id) {
			this.onDelete(id)
		},

		onEnvelopesDropped({ envelopes }) {
			const currentThreadId = this.$route.params.threadId
			if (!currentThreadId) {
				return
			}
			const movedIds = envelopes.map((envelope) => envelope.databaseId)
			const wasMoved = movedIds.some((id) => String(id) === String(currentThreadId))
			if (wasMoved) {
				this.onMove(movedIds)
			}
		},

		onMove(ids) {
			const currentThreadId = this.$route.params.threadId
			if (currentThreadId === undefined || currentThreadId === null) {
				return
			}
			const movedId = ids.find((id) => String(id) === String(currentThreadId))
			if (movedId !== undefined) {
				this.navigateToAdjacentEnvelope(movedId, ids)
			}
		},

		// Navigate to the nearest envelope that is not being moved, preferring
		// the more recent one above (idx - 1) unless we're at the top of the list
		navigateToAdjacentEnvelope(id, excludeIds = []) {
			const idx = findIndex(propEq(id, 'databaseId'), this.envelopes)
			if (idx === -1) {
				logger.debug('envelope does not exist in envelope list')
				return
			}
			if (String(id) !== String(this.$route.params.threadId)) {
				logger.debug('other message open, not jumping to the next/previous message')
				return
			}

			const excludeIdSet = new Set(excludeIds.map(String))
			const notExcluded = (envelope) => !excludeIdSet.has(String(envelope.databaseId))
			const next = this.envelopes.slice(0, idx).reverse().find(notExcluded)
				?? this.envelopes.slice(idx + 1).find(notExcluded)
			if (!next) {
				logger.debug('no next/previous envelope, not navigating')
				return
			}

			// Keep the selected mailbox, but navigate to a different message
			// (it's not a bug that we don't use next.mailboxId here)
			this.$router.push({
				name: 'message',
				params: {
					mailboxId: this.$route.params.mailboxId,
					filter: this.$route.params.filter ? this.$route.params.filter : undefined,
					threadId: next.databaseId,
				},
			})
		},

		onScroll() {
			if (this.paginate !== 'scroll') {
				logger.debug('ignoring scroll pagination')
				return
			}

			this.loadMore()
		},

		async loadMailbox() {
			// When the account is unified or inbox, return nothing, else sync the mailbox
			if (this.account.isUnified || this.mailbox.specialRole === 'inbox') {
				return
			}
			try {
				logger.debug(`syncing folder ${this.mailbox.databaseId} (${this.searchQuery}) in background`)
				await this.sync(false)
			} catch (error) {
				logger.error('Background sync failed: ' + error.message, { error })
			}
		},

		stopInterval() {
			clearInterval(this.loadMailboxInterval)
			this.loadMailboxInterval = undefined
		},

		getLabelForGroup(group) {
			switch (group) {
				case 'lastHour':
					return t('mail', 'Last hour')
				case 'today':
					return t('mail', 'Today')
				case 'yesterday':
					return t('mail', 'Yesterday')
				case 'thisWeek':
					return t('mail', 'This week')
				case 'lastWeek':
					return t('mail', 'Last week')
				case 'lastMonth':
					return t('mail', 'Last month')
				default:
					return group
			}
		},
	},
}
</script>

<style lang="scss" scoped>
.mailbox {
	height: 100%;
}

.mailbox--priority-inbox {
	flex-shrink: 0;
	height: auto;
}

// Fix vertical space between sections in priority inbox
.nameimportant {
	:deep(#load-more-mail-messages) {
		margin-top: 0;
	}
}

.empty-content {
	height: 100%;
	display: flex;
	justify-content: center;
}
</style>
