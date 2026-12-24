<!--
  - SPDX-FileCopyrightText: 2020 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<div class="section-title">
		<div class="app-content-list-item">
			<h2>{{ name }}</h2>

			<NcPopover v-if="inlineHelp" :triggers="['hover', 'focus']">
				<template #trigger>
					<NcButton
						variant="tertiary-no-background"
						:aria-label="inlineHelpLabel"
						class="button">
						<template #icon>
							<IconInfo :size="20" />
						</template>
					</NcButton>
				</template>
				<p class="section-header-info">
					{{ inlineHelp }}
				</p>
			</NcPopover>
		</div>
	</div>
</template>

<script>
import NcButton from '@nextcloud/vue/components/NcButton'
import NcPopover from '@nextcloud/vue/components/NcPopover'
import IconInfo from 'vue-material-design-icons/InformationOutline.vue'

export default {
	name: 'SectionTitle',

	components: {
		NcButton,
		NcPopover,
		IconInfo,
	},

	props: {
		name: {
			type: String,
			required: true,
		},

		inlineHelp: {
			type: String,
			required: false,
			default: null,
		},

		inlineHelpLabel: {
			type: String,
			required: false,
			default: t('mail', 'More information'),
		},
	},
}
</script>

<style lang="scss" scoped>
.section-title {
	display: inline-block;

	.app-content-list-item {
		cursor: auto;

		&:hover {
			background-color: transparent;
		}

		h2 {
			margin: 0;
			font-weight: normal;
			font-size: calc(var(--default-font-size) * 1.2);
			line-height: calc(var(--default-font-size) * 1.2);
			opacity: .8;
		}

		.button {
			inset-inline-start: var(--default-grid-baseline, 4px);
		}
	}
}

.section-header-info {
	max-width: 230px;
	padding: 16px;
}
</style>
