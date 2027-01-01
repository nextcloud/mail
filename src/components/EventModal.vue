<!--
  - SPDX-FileCopyrightText: 2021 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<NcModal
		closeOnClickOutside
		size="large"
		:name="t('mail', 'Create event')"
		@close="onClose">
		<div class="modal-content">
			<h2>{{ t('mail', 'Create event') }}</h2>
			<div class="eventTitle">
				<label for="eventTitle">{{ t('mail', 'Title') }}</label>
				<input
					id="eventTitle"
					v-model="eventTitle"
					:disabled="generatingData"
					type="text">
			</div>
			<div class="dateTimePicker">
				<NcDateTimePicker
					v-model="startDate"
					:format="dateFormat"
					:clearable="false"
					:minuteStep="5"
					:showSecond="false"
					:type="datePickerType"
					:showTimezoneSelect="true"
					:timezoneId="startTimezoneId" />
				<NcDateTimePicker
					v-model="endDate"
					:format="dateFormat"
					:clearable="false"
					:minuteStep="5"
					:showSecond="false"
					:type="datePickerType"
					:showTimezoneSelect="true"
					:timezoneId="endTimezoneId" />
			</div>
			<p v-if="!isDateRangeValid" class="date-error" role="alert">
				{{ t('mail', 'The end must be after the start') }}
			</p>
			<div class="all-day">
				<input
					id="allDay"
					v-model="isAllDay"
					type="checkbox"
					class="checkbox">
				<label for="allDay">
					{{ t('mail', 'All day') }}
				</label>
			</div>
			<div class="attendees-field">
				<label for="attendees">{{ t('mail', 'Attendees') }}</label>
				<span v-if="!organizerEmail" class="attendees-disabled-msg">
					{{ t('mail', 'You can only invite attendees if your account has an email address set') }}
				</span>
				<NcSelect
					v-else
					id="attendee"
					:modelValue="attendeesList"
					class="select-users"
					:multiple="true"
					label="displayName"
					trackBy="email"
					:clearable="true"
					:searchable="true"
					:labelOutside="true"
					inputId="uid"
					:disabled="!organizerEmail"
					:options="attendeesOptions"
					:taggable="true"
					:createOption="createRecipientOption"
					@option:selecting="addAttendee">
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
							:option="option"
							class="vs__selected selected"
							@removeRecipient="removeAttendee(option)" />
					</template>
				</NcSelect>
			</div>
			<NcSelect
				v-model="selectedCalendar"
				class="modal-content__calendar-picker"
				:clearable="false"
				label="displayname"
				:aria-label-combobox="t('mail', 'Select calendar')"
				:options="calendars">
				<template #option="option">
					<CalendarPickerOption v-bind="option" />
				</template>
				<template #singleLabel="option">
					<CalendarPickerOption
						:displayIcon="true"
						v-bind="option" />
				</template>
			</NcSelect>
			<label for="description">{{ t('mail', 'Description') }}</label>
			<textarea
				id="description"
				v-model="description"
				:disabled="generatingData"
				class="modal-content__description-input"
				rows="7" />
			<br>
			<button class="primary" :disabled="!isDateRangeValid" @click="onSave">
				{{ t('mail', 'Create') }}
			</button>
		</div>
	</NcModal>
</template>

<script>
import { AttendeeProperty, createEvent, DateTimeValue, TextProperty } from '@nextcloud/calendar-js'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { loadState } from '@nextcloud/initial-state'
import { getTimezoneManager } from '@nextcloud/timezones'
import jstz from 'jstz'
import { mapState, mapStores } from 'pinia'
import NcDateTimePicker from '@nextcloud/vue/components/NcDateTimePicker'
import NcModal from '@nextcloud/vue/components/NcModal'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import CalendarPickerOption from './CalendarPickerOption.vue'
import RecipientListItem from './RecipientListItem.vue'
import logger from '../logger.js'
import { generateEventData } from '../service/AiIntergrationsService.js'
import { getUserCalendars, importCalendarEvent } from '../service/DAVService.js'
import useMainStore from '../store/mainStore.js'

export default {
	name: 'EventModal',
	components: {
		RecipientListItem,
		CalendarPickerOption,
		NcDateTimePicker,
		NcModal,
		NcSelect,
	},

	props: {
		envelope: {
			type: Object,
			required: true,
		},
	},

	emits: ['close'],

	data() {
		// Try to determine the current timezone, and fall back to UTC otherwise
		const defaultTimezone = jstz.determine()
		const defaultTimezoneId = defaultTimezone ? defaultTimezone.name() : 'UTC'

		// Default to a one hour event starting on the next full hour
		const startDate = new Date()
		startDate.setHours(startDate.getHours() + 1, 0, 0, 0)
		const endDate = new Date(startDate)
		endDate.setHours(endDate.getHours() + 1)

		return {
			calendars: [],
			eventTitle: this.envelope.subject,
			startDate,
			endDate,
			isAllDay: false,
			startTimezoneId: defaultTimezoneId,
			endTimezoneId: defaultTimezoneId,
			saving: false,
			selectedCalendar: undefined,
			description: this.envelope.previewText,
			generatingData: false,
			llmProcessingEnabled: loadState('mail', 'llm_summaries_available', false),
			attendeesList: [],
			attendeesOptions: [],
		}
	},

	computed: {
		...mapStores(useMainStore),
		...mapState(useMainStore, {
			organizerEmail: 'getCurrentUserPrincipalEmail',
		}),

		dateFormat() {
			return this.isAllDay ? 'yyyy-MM-dd' : 'yyyy-MM-dd HH:mm'
		},

		datePickerType() {
			return this.isAllDay ? 'date' : 'datetime'
		},

		isDateRangeValid() {
			if (this.isAllDay) {
				// Only the days matter, and the end day is part of the event
				return new Date(this.endDate).setHours(0, 0, 0, 0) >= new Date(this.startDate).setHours(0, 0, 0, 0)
			}
			return this.endDate > this.startDate
		},

		prefilledAttendees() {
			const attendees = []
			if (this.envelope.from) {
				attendees.push({
					displayName: this.envelope.from[0].name || this.envelope.from[0].email,
					email: this.envelope.from[0].email || this.envelope.from[0].name,
				})
			}
			if (Array.isArray(this.envelope.to)) {
				this.envelope.to.forEach((person) => {
					if (person.email) {
						attendees.push({
							displayName: person.name || person.email,
							email: person.email,
						})
					}
				})
			}
			return attendees
		},
	},

	watch: {
		startDate(startDate, previousStartDate) {
			// Move the end along with the start so the duration stays the same
			if (this.isAllDay) {
				// Count whole days, the time of day is not shown and may have changed
				const days = Math.round((new Date(startDate).setHours(0, 0, 0, 0) - new Date(previousStartDate).setHours(0, 0, 0, 0)) / 86400000)
				const endDate = new Date(this.endDate)
				endDate.setDate(endDate.getDate() + days)
				this.endDate = endDate
				return
			}
			this.endDate = new Date(this.endDate.getTime() + (startDate - previousStartDate))
		},
	},

	async created() {
		logger.debug('creating event from envelope', {
			envelope: this.envelope,
		})
		this.attendeesOptions = this.prefilledAttendees
		this.attendeesList = [...this.attendeesOptions]

		await this.generateEventData()
	},

	async mounted() {
		if (this.mainStore.highlightExternalAddresses) {
			this.mainStore.refreshInternalAddresses()
		}

		this.calendars = (await getUserCalendars()).filter((c) => c.writable)

		if (this.calendars.length) {
			this.selectedCalendar = this.calendars[0]
		}
	},

	methods: {
		addAttendee(option) {
			if (option === undefined || option === null || option === '') {
				return
			}
			const attendee = { ...option }
			this.attendeesOptions.push(attendee)
			this.attendeesList.push(attendee)
		},

		removeAttendee(option) {
			this.attendeesList = this.attendeesList.filter((attendee) => attendee.email !== option.email)
		},

		async generateEventData() {
			if (!this.llmProcessingEnabled) {
				return
			}
			try {
				this.generatingData = true

				const result = await generateEventData(this.envelope.databaseId)
				if (!result) {
					return
				}
				const { summary, description } = result
				this.eventTitle = summary
				this.description = description + '\n\n' + t('mail', 'This description was generated by AI.')
			} catch (error) {
				logger.error('Could not generate event data', { error })
			} finally {
				this.generatingData = false
			}
		},

		createRecipientOption(value) {
			return { email: value, displayName: value }
		},

		onClose() {
			this.$emit('close')
		},

		async onSave() {
			if (!this.isDateRangeValid) {
				return
			}
			this.saving = true

			try {
				logger.debug('create event', {
					calendar: this.selectedCalendar,
					eventTitle: this.eventTitle,
					startDate: this.startDate,
					startTimezone: this.startTimezoneId,
					endTimezone: this.endTimezoneId,
					description: this.description,
				})

				const timezoneManager = getTimezoneManager()
				// TODO: only do this once
				timezoneManager.registerDefaultTimezones()
				const startTimezone = timezoneManager.getTimezoneForId(this.startTimezoneId)
				const startDateTime = DateTimeValue
					.fromJSDate(this.startDate, true)
					.getInTimezone(startTimezone)
				const endTimezone = timezoneManager.getTimezoneForId(this.endTimezoneId)
				// The end of an all-day event is exclusive (RFC 5545, DTEND)
				const endDate = new Date(this.endDate)
				if (this.isAllDay) {
					endDate.setDate(endDate.getDate() + 1)
				}
				const endDateTime = DateTimeValue
					.fromJSDate(endDate, true)
					.getInTimezone(endTimezone)
				if (this.isAllDay) {
					startDateTime.isDate = true
					endDateTime.isDate = true
				}

				const calendar = createEvent(startDateTime, endDateTime)
				const event = calendar.getFirstComponent('VEVENT')
				event.addProperty(new TextProperty('SUMMARY', this.eventTitle))
				if (this.description) {
					event.addProperty(new TextProperty('DESCRIPTION', this.description))
				}

				const organizerEmail = this.organizerEmail?.toLowerCase() || ''

				if (organizerEmail && this.attendeesList.length > 0) {
					const filteredAttendees = this.attendeesList
						.map((a) => a.email || a.displayName)
						.filter((email) => email && email.toLowerCase() !== organizerEmail)

					filteredAttendees.forEach((att) => {
						event.addProperty(new AttendeeProperty('ATTENDEE', `mailto:${att}`))
					})

					event.addProperty(new AttendeeProperty('ORGANIZER', `mailto:${organizerEmail}`))
				}

				for (const vObject of calendar.getVObjectIterator()) {
					vObject.undirtify()
				}
				logger.debug('calendar object created', { calendar, event })

				await importCalendarEvent(
					this.selectedCalendar.url,
					calendar.toICS(),
				)

				showSuccess(t('mail', 'Event created'))
				this.onClose()
			} catch (error) {
				showError(t('mail', 'Could not create event'))
				logger.error('Creating event from message failed', { error })
			} finally {
				this.saving = false
			}
		},
	},
}
</script>

<style lang="scss" scoped>
:deep(.modal-wrapper .modal-container) {
	width: calc(100vw - 120px) !important;
	height: calc(100vh - 120px) !important;
	max-width: 590px !important;
	max-height: 600px !important;
}

.modal-content {
	padding: 10px 30px 20px !important;

	&__calendar-picker {
		display: block;
	}
	&__description-input {
		width: 100%;
		resize: vertical;
	}
}

input {
	width: 100%;
}

.date-error {
	color: var(--color-error-text);
}

.all-day {
	margin-inline-start: -1px;
	margin-top: 5px;
	margin-bottom: 5px;
}

.eventTitle {
	margin-bottom: 5px;
}

.primary {
	float: inline-end;
}

.vs__search {
	width: 100%;
}

.attendees-disabled-msg {
	display: inline-block;
}

.attendees-field {
	padding-bottom: 10px;
}
</style>
