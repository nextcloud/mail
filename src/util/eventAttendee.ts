/**
 * SPDX-FileCopyrightText: 2022 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/**
 * Remove the mailto prefix from a URI and return it
 *
 * @param uri URI to remove the prefix from
 * @return URI without a mailto prefix
 */
export function removeMailtoPrefix(uri: string): string {
	if (uri.toLowerCase().startsWith('mailto:')) {
		return uri.substring(7)
	}

	return uri
}

/**
 * Extract the email addresses from a calendar-user-address-set
 *
 * @param addressSet Hrefs of the principal, URL encoded
 * @return Lower case email addresses
 */
export function emailsFromAddressSet(addressSet: string[]): string[] {
	return addressSet
		.map((address) => decodeURIComponent(address).toLowerCase())
		.filter((address) => address.startsWith('mailto:'))
		.map(removeMailtoPrefix)
}
