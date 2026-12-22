<!--
  - SPDX-FileCopyrightText: 2022 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<ul class="list-item-content__actions--primary">
		<slot />
	</ul>
</template>

<script>
export default {
	// NcActions drops children whose component name doesn't start with "NcAction"
	name: 'NcActionEnvelopePrimary',
}
</script>

<style>
.list-item-content__actions--primary {
	display: flex;
	justify-content: space-between;
}

.list-item-content__actions--primary .action--primary .action-button {
	align-items: center;
	flex-direction: column;
	padding: 10px 10px 0 10px;
	gap: 10px;

	.material-design-icon {
		align-self: center;
		margin-bottom: -15px;
	}
}

.list-item-content__actions--primary .action--primary .action-button__text,
.list-item-content__actions--primary .action--primary .action-button__icon {
	height: auto;
}
</style>
