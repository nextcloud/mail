<?php

declare(strict_types=1);

/*
 * SPDX-FileCopyrightText: 2025 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Mail\Html;

use DOMComment;
use DOMDocument;
use DOMProcessingInstruction;
use function libxml_clear_errors;
use function libxml_use_internal_errors;
use function mb_check_encoding;
use function preg_match;
use function str_starts_with;
use function strlen;
use function substr;

class Parser {

	private const UTF8_PROCESSING_INSTRUCTION = '<?xml encoding="UTF-8"?>';
	private const UTF8_PROCESSING_INSTRUCTION_AS_COMMENT = '?xml encoding="UTF-8"?';
	private const UTF8_BOM = "\xEF\xBB\xBF";

	/**
	 * libxml HTML_PARSE_IGNORE_ENC (libxml 2.8+, no PHP constant): ignore the
	 * charset declared by the document itself (meta charset, http-equiv)
	 */
	private const LIBXML_HTML_IGNORE_ENC = 1 << 21;

	/**
	 * Parse a DOM document from a string
	 *
	 * @psalm-param non-empty-string $html
	 *
	 * DOMDocument uses libxml to parse HTML and that expects HTML4. It
	 * is likely that some markup cause an error, which is otherwise
	 * logged. Therefore, we ignore any error here.
	 * @todo Migrate to \Dom\HTMLDocument::createFromString when this app uses PHP8.4+
	 */
	public static function parseToDomDocument(string $html): DOMDocument {
		$document = new DOMDocument();
		$previousLibxmlErrorsState = libxml_use_internal_errors(true);
		$options = LIBXML_NONET | LIBXML_HTML_NODEFDTD | LIBXML_HTML_NOIMPLIED;
		$isUtf8 = self::isUtf8($html);
		if ($isUtf8) {
			// Message bodies are converted to UTF-8 before they get here, but
			// they keep the charset they declared originally, e.g.
			// <meta charset="windows-1250">. libxml would decode them again
			// with that charset, or with ISO-8859-1 if there is none.
			if (str_starts_with($html, self::UTF8_BOM)) {
				$html = substr($html, strlen(self::UTF8_BOM));
			}
			$html = self::UTF8_PROCESSING_INSTRUCTION . $html;
			$options |= self::LIBXML_HTML_IGNORE_ENC;
		}
		$document->loadHTML($html, $options);
		if ($isUtf8) {
			self::removeUtf8ProcessingInstruction($document);
		}
		libxml_clear_errors();
		libxml_use_internal_errors($previousLibxmlErrorsState);
		return $document;
	}

	/**
	 * libxml 2.14+ parses HTML5, where the processing instruction becomes
	 * a comment
	 */
	private static function removeUtf8ProcessingInstruction(DOMDocument $document): void {
		foreach ($document->childNodes as $child) {
			if (($child instanceof DOMProcessingInstruction && $child->target === 'xml')
				|| ($child instanceof DOMComment && $child->data === self::UTF8_PROCESSING_INSTRUCTION_AS_COMMENT)) {
				$document->removeChild($child);
				return;
			}
		}
	}

	/**
	 * 7-bit ISO-2022 charsets (ISO-2022-JP, -KR, -CN) are valid UTF-8 as well.
	 * Input with their escape sequences (ESC $ or ESC () is left to libxml and
	 * its charset declaration.
	 */
	private static function isUtf8(string $html): bool {
		return preg_match('/\x1B[$(]/', $html) !== 1 && mb_check_encoding($html, 'UTF-8');
	}

}
