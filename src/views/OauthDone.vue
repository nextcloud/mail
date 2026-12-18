<!--
  - SPDX-FileCopyrightText: 2022 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->

<template>
	<NcGuestContent>
		<template v-if="failed">
			<h2>{{ t('mail', 'Account not connected') }}</h2>
			<span>{{ t('mail', 'The authorization did not succeed. You can close this window and try again.') }}</span>
		</template>
		<template v-else>
			<h2>{{ t('mail', 'Account connected') }}</h2>
			<span>{{ t('mail', 'You can close this window') }}</span>
		</template>
	</NcGuestContent>
</template>

<script>
import NcGuestContent from '@nextcloud/vue/components/NcGuestContent'

export default {
	name: 'OauthDone',
	components: {
		NcGuestContent,
	},

	props: {
		failed: {
			type: Boolean,
			default: false,
		},
	},
}
</script>
