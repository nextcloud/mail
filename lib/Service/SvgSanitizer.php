<?php

declare(strict_types=1);

/*
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Service;

use DOMDocument;
use enshrined\svgSanitize\Sanitizer;
use function is_string;
use function libxml_clear_errors;
use function libxml_use_internal_errors;
use function stripos;
use function strlen;

class SvgSanitizer {
	private const SVG_NAMESPACE = 'http://www.w3.org/2000/svg';
	private const MAX_SVG_BYTES = 2 * 1024 * 1024;

	public function looksLikeSvg(string $content): bool {
		if (!$this->isWithinSizeLimit($content) || stripos($content, '<svg') === false) {
			return false;
		}

		$dom = new DOMDocument();
		$previousErrors = libxml_use_internal_errors(true);
		$loaded = $dom->loadXML($content, LIBXML_NONET);
		libxml_clear_errors();
		libxml_use_internal_errors($previousErrors);

		return $loaded
			&& $dom->documentElement?->namespaceURI === self::SVG_NAMESPACE
			&& $dom->documentElement->localName === 'svg';
	}

	/**
	 * @return string The sanitized markup, or an empty string if the input
	 *                cannot be sanitized safely
	 */
	public function sanitize(string $svg): string {
		if (!$this->isWithinSizeLimit($svg)) {
			return '';
		}

		$sanitizer = new Sanitizer();
		$sanitizer->removeRemoteReferences(true);
		$sanitizer->removeXMLTag(true);
		$result = $sanitizer->sanitize($svg);

		return is_string($result) ? $result : '';
	}

	/**
	 * @psalm-assert-if-true non-empty-string $content
	 */
	private function isWithinSizeLimit(string $content): bool {
		return $content !== '' && strlen($content) <= self::MAX_SVG_BYTES;
	}
}
