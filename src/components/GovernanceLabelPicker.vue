<!--
  - SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<span
		v-if="labels.length || modelValue"
		class="governance-label-picker"
		:class="{ 'governance-label-picker--labelled': selectedLabel }"
		:style="{ '--governance-label-color': selectedLabel?.color ?? 'var(--color-main-text)' }">
		<NcActions
			:menuName="menuName"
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
				:modelValue="!modelValue"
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

		labels: {
			type: Array,
			required: true,
		},
	},

	emits: ['update:modelValue'],

	computed: {
		selectedLabel() {
			return this.labels.find((label) => label.id === this.modelValue)
		},

		menuName() {
			if (!this.modelValue) {
				return t('mail', 'No label')
			}
			return this.selectedLabel?.name ?? t('mail', 'Unknown label')
		},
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
