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
 * Finds the charset that an HTML document declares in a <meta> element,
 * under a name that mbstring or iconv accept.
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
	 * The encodings of the Encoding Standard, under names that mbstring or
	 * iconv decode the same way, with their labels. Labels that are not listed
	 * are ignored, as browsers ignore them.
	 *
	 * Shift_JIS, GBK, EUC-JP and EUC-KR include the Windows extensions there, so
	 * they map to CP932, CP936, eucJP-win and UHC. The replacement encoding is
	 * left out, so the body falls back to detection instead.
	 *
	 * @see https://encoding.spec.whatwg.org/#names-and-labels
	 */
	private const ENCODINGS = [
		'UTF-8' => ['unicode-1-1-utf-8', 'unicode11utf8', 'unicode20utf8', 'utf-8', 'utf8', 'x-unicode20utf8',
			// The prescan treats a UTF-16 declaration as UTF-8
			'unicodefffe', 'utf-16be', 'csunicode', 'iso-10646-ucs-2', 'ucs-2', 'unicode', 'unicodefeff', 'utf-16', 'utf-16le'],
		'CP866' => ['866', 'cp866', 'csibm866', 'ibm866'],
		'ISO-8859-2' => ['csisolatin2', 'iso-8859-2', 'iso-ir-101', 'iso8859-2', 'iso88592', 'iso_8859-2', 'iso_8859-2:1987', 'l2', 'latin2'],
		'ISO-8859-3' => ['csisolatin3', 'iso-8859-3', 'iso-ir-109', 'iso8859-3', 'iso88593', 'iso_8859-3', 'iso_8859-3:1988', 'l3', 'latin3'],
		'ISO-8859-4' => ['csisolatin4', 'iso-8859-4', 'iso-ir-110', 'iso8859-4', 'iso88594', 'iso_8859-4', 'iso_8859-4:1988', 'l4', 'latin4'],
		'ISO-8859-5' => ['csisolatincyrillic', 'cyrillic', 'iso-8859-5', 'iso-ir-144', 'iso8859-5', 'iso88595', 'iso_8859-5', 'iso_8859-5:1988'],
		'ISO-8859-6' => ['arabic', 'asmo-708', 'csiso88596e', 'csiso88596i', 'csisolatinarabic', 'ecma-114', 'iso-8859-6', 'iso-8859-6-e', 'iso-8859-6-i', 'iso-ir-127', 'iso8859-6', 'iso88596', 'iso_8859-6', 'iso_8859-6:1987'],
		'ISO-8859-7' => ['csisolatingreek', 'ecma-118', 'elot_928', 'greek', 'greek8', 'iso-8859-7', 'iso-ir-126', 'iso8859-7', 'iso88597', 'iso_8859-7', 'iso_8859-7:1987', 'sun_eu_greek'],
		'ISO-8859-8' => ['csiso88598e', 'csisolatinhebrew', 'hebrew', 'iso-8859-8', 'iso-8859-8-e', 'iso-ir-138', 'iso8859-8', 'iso88598', 'iso_8859-8', 'iso_8859-8:1988', 'visual',
			// ISO-8859-8-I differs only in the direction of the text
			'csiso88598i', 'iso-8859-8-i', 'logical'],
		'ISO-8859-10' => ['csisolatin6', 'iso-8859-10', 'iso-ir-157', 'iso8859-10', 'iso885910', 'l6', 'latin6'],
		'ISO-8859-13' => ['iso-8859-13', 'iso8859-13', 'iso885913'],
		'ISO-8859-14' => ['iso-8859-14', 'iso8859-14', 'iso885914'],
		'ISO-8859-15' => ['csisolatin9', 'iso-8859-15', 'iso8859-15', 'iso885915', 'iso_8859-15', 'l9'],
		'ISO-8859-16' => ['iso-8859-16'],
		'KOI8-R' => ['cskoi8r', 'koi', 'koi8', 'koi8-r', 'koi8_r'],
		'KOI8-U' => ['koi8-ru', 'koi8-u'],
		'MACINTOSH' => ['csmacintosh', 'mac', 'macintosh', 'x-mac-roman'],
		'CP874' => ['dos-874', 'iso-8859-11', 'iso8859-11', 'iso885911', 'tis-620', 'windows-874'],
		'Windows-1250' => ['cp1250', 'windows-1250', 'x-cp1250'],
		'Windows-1251' => ['cp1251', 'windows-1251', 'x-cp1251'],
		'Windows-1252' => ['ansi_x3.4-1968', 'ascii', 'cp1252', 'cp819', 'csisolatin1', 'ibm819', 'iso-8859-1', 'iso-ir-100', 'iso8859-1', 'iso88591', 'iso_8859-1', 'iso_8859-1:1987', 'l1', 'latin1', 'us-ascii', 'windows-1252', 'x-cp1252',
			// The prescan treats x-user-defined as windows-1252
			'x-user-defined'],
		'Windows-1253' => ['cp1253', 'windows-1253', 'x-cp1253'],
		'Windows-1254' => ['cp1254', 'csisolatin5', 'iso-8859-9', 'iso-ir-148', 'iso8859-9', 'iso88599', 'iso_8859-9', 'iso_8859-9:1989', 'l5', 'latin5', 'windows-1254', 'x-cp1254'],
		'Windows-1255' => ['cp1255', 'windows-1255', 'x-cp1255'],
		'Windows-1256' => ['cp1256', 'windows-1256', 'x-cp1256'],
		'Windows-1257' => ['cp1257', 'windows-1257', 'x-cp1257'],
		'Windows-1258' => ['cp1258', 'windows-1258', 'x-cp1258'],
		'MAC-CYRILLIC' => ['x-mac-cyrillic', 'x-mac-ukrainian'],
		'CP936' => ['chinese', 'csgb2312', 'csiso58gb231280', 'gb2312', 'gb_2312', 'gb_2312-80', 'gbk', 'iso-ir-58', 'x-gbk'],
		'GB18030' => ['gb18030'],
		'BIG5-HKSCS' => ['big5', 'big5-hkscs', 'cn-big5', 'csbig5', 'x-x-big5'],
		'eucJP-win' => ['cseucpkdfmtjapanese', 'euc-jp', 'x-euc-jp'],
		'CP50221' => ['csiso2022jp', 'iso-2022-jp'],
		'CP932' => ['csshiftjis', 'ms932', 'ms_kanji', 'shift-jis', 'shift_jis', 'sjis', 'windows-31j', 'x-sjis'],
		'UHC' => ['cseuckr', 'csksc56011987', 'euc-kr', 'iso-ir-149', 'korean', 'ks_c_5601-1987', 'ks_c_5601-1989', 'ksc5601', 'ksc_5601', 'windows-949'],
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

		return $charset === null ? null : self::encodingForLabel($charset);
	}

	private static function encodingForLabel(string $label): ?string {
		/** @var array<string, string>|null $encodings */
		static $encodings = null;
		if ($encodings === null) {
			$encodings = [];
			foreach (self::ENCODINGS as $encoding => $labels) {
				foreach ($labels as $encodingLabel) {
					$encodings[$encodingLabel] = $encoding;
				}
			}
		}

		return $encodings[strtolower(trim($label))] ?? null;
	}
}
