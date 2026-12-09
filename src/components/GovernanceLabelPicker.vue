<!--
  - SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<span
		v-if="labels.length"
		class="governance-label-picker"
		:class="{ 'governance-label-picker--labelled': selectedLabel }"
		:style="{ '--governance-label-color': selectedLabel?.color ?? 'var(--color-main-text)' }">
		<NcActions
			:menuName="selectedLabel?.name ?? t('mail', 'No label')"
			:aria-label="t('mail', 'Sensitivity label')"
			variant="tertiary">
			<template #icon>
				<IconSecurity class="governance-label-picker__icon" :size="20" />
			</template>
			<NcActionButton
				v-for="label in labels"
				:key="label.id"
				type="radio"
				:modelValue="label.id === selectedLabel?.id"
				closeAfterClick
				@update:modelValue="selectLabel(label.id)">
				<template #icon>
					<span
						class="governance-label-picker__dot"
						:style="{ color: label.color ?? 'var(--color-main-text)' }" />
				</template>
				{{ label.name }}
			</NcActionButton>
			<NcActionButton
				type="radio"
				:modelValue="selectedLabel === undefined"
				closeAfterClick
				@update:modelValue="selectLabel(null)">
				<template #icon>
					<MinusIcon :size="20" />
				</template>
				{{ t('mail', 'No label') }}
			</NcActionButton>
		</NcActions>
	</span>
</template>

<script>
import { translate as t } from '@nextcloud/l10n'
import NcActionButton from '@nextcloud/vue/components/NcActionButton'
import NcActions from '@nextcloud/vue/components/NcActions'
import MinusIcon from 'vue-material-design-icons/Minus.vue'
import IconSecurity from 'vue-material-design-icons/Security.vue'
import logger from '../logger.js'
import { getGovernanceLabels } from '../service/GovernanceLabelService.ts'

export default {
	name: 'GovernanceLabelPicker',
	components: {
		NcActionButton,
		NcActions,
		IconSecurity,
		MinusIcon,
	},

	props: {
		modelValue: {
			type: String,
			default: null,
		},
	},

	emits: ['update:modelValue'],

	data() {
		return {
			labels: [],
		}
	},

	computed: {
		selectedLabel() {
			return this.labels.find((label) => label.id === this.modelValue)
		},
	},

	async mounted() {
		try {
			const labels = await getGovernanceLabels()
			this.labels = labels.filter((label) => label.assignable)
		} catch (error) {
			logger.error('Could not fetch governance labels', { error })
		}
	},

	methods: {
		t,

		selectLabel(id) {
			this.$emit('update:modelValue', id)
		},
	},
}
</script>

<style lang="scss" scoped>
.governance-label-picker {
	flex-shrink: 0;
	border-radius: var(--border-radius-element);

	&--labelled {
		background-color: color-mix(in srgb, var(--governance-label-color) 12%, transparent);
	}

	&__icon {
		color: var(--governance-label-color);
	}

	&__dot {
		display: flex;
		flex-shrink: 0;
		align-items: center;
		justify-content: center;
		width: var(--default-clickable-area);
		height: var(--default-clickable-area);

		&::before {
			width: calc(var(--default-grid-baseline) * 3);
			height: calc(var(--default-grid-baseline) * 3);
			border-radius: 50%;
			background-color: currentColor;
			content: '';
		}
	}
}
</style>
