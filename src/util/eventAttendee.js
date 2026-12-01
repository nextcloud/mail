/**
 * SPDX-FileCopyrightText: 2022 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/*
 * Remove the mailto prefix from a URI and return it
 *
 * @param {string} uri URI to remove the prefix from
 * @return {string} URI without a mailto prefix
 */
export function removeMailtoPrefix(uri) {
	if (uri.toLowerCase().startsWith('mailto:')) {
		return uri.substring(7)
	}

	return uri
}

/**
 * Extract the email addresses from a calendar-user-address-set
 *
 * @param {Array<string>} addressSet Hrefs of the principal, URL encoded
 * @return {Array<string>} Lower case email addresses
 */
export function emailsFromAddressSet(addressSet) {
	return addressSet
		.map((address) => decodeURIComponent(address).toLowerCase())
		.filter((address) => address.startsWith('mailto:'))
		.map(removeMailtoPrefix)
}
