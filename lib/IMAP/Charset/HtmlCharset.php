<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\IMAP\Charset;

use function preg_match;
use function preg_match_all;
use function strcasecmp;
use function strtolower;
use function substr;
use function trim;

/**
 * Finds the charset that an HTML document declares in a <meta> element.
 *
 * Like the prescan of the HTML standard, it reads only the first 1024 bytes
 * and skips comments and attribute values.
 *
 * @see https://html.spec.whatwg.org/multipage/parsing.html#prescan-a-byte-stream-to-determine-its-encoding
 */
final class HtmlCharset {
	private const TAG = <<<'REGEX'
		~<!--.*?(?:-->|$)|<([a-z][^\s/>]*)(?=[\s/>])((?:[^>"']|"[^"]*"|'[^']*')*)>~is
		REGEX;

	private const ATTRIBUTE = <<<'REGEX'
		~([^\s/="'<>]+)(?:\s*=\s*(?:"([^"]*)"|'([^']*)'|([^\s>]+)))?~
		REGEX;

	private const PRAGMA_CHARSET = <<<'REGEX'
		~(?:^|;)\s*charset\s*=\s*(?:"([^"]*)"|'([^']*)'|([^\s;]+))~i
		REGEX;

	/**
	 * Labels that the HTML standard maps to a different encoding.
	 *
	 * @see https://encoding.spec.whatwg.org/#names-and-labels
	 */
	private const ALIASES = [
		'utf-16' => 'UTF-8',
		'utf-16be' => 'UTF-8',
		'utf-16le' => 'UTF-8',
		'ascii' => 'Windows-1252',
		'us-ascii' => 'Windows-1252',
		'iso-8859-1' => 'Windows-1252',
		'latin1' => 'Windows-1252',
		'x-user-defined' => 'Windows-1252',
	];

	public static function detect(string $html): ?string {
		preg_match_all(self::TAG, substr($html, 0, 1024), $tags, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);
		foreach ($tags as $tag) {
			if ($tag[1] === null || strcasecmp($tag[1], 'meta') !== 0) {
				continue;
			}

			$charset = self::metaCharset($tag[2] ?? '');
			if ($charset !== null) {
				return $charset;
			}
		}

		return null;
	}

	private static function metaCharset(string $attributeSource): ?string {
		preg_match_all(self::ATTRIBUTE, $attributeSource, $matches, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);
		$attributes = [];
		foreach ($matches as [, $name, $doubleQuoted, $singleQuoted, $unquoted]) {
			$attributes[strtolower((string)$name)] ??= $doubleQuoted ?? $singleQuoted ?? $unquoted ?? '';
		}

		$charset = $attributes['charset'] ?? null;
		if ($charset === null
			&& strcasecmp($attributes['http-equiv'] ?? '', 'content-type') === 0
			&& preg_match(self::PRAGMA_CHARSET, $attributes['content'] ?? '', $pragma, PREG_UNMATCHED_AS_NULL) === 1) {
			$charset = $pragma[1] ?? $pragma[2] ?? $pragma[3];
		}

		$charset = trim($charset ?? '');
		if ($charset === '') {
			return null;
		}
		return self::ALIASES[strtolower($charset)] ?? $charset;
	}
}
