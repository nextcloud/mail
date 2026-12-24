<!--
  - SPDX-FileCopyrightText: 2020 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<div class="section-title">
		<div class="app-content-list-item">
			<h2>{{ name }}</h2>
		</div>
	</div>
</template>

<script>
export default {
	name: 'SectionTitle',
	props: {
		name: {
			type: String,
			required: true,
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
			font-weight: normal;
			font-size: 17px;
			margin-bottom: 2px;
			opacity: .8;
		}
	}
}
</style>
