<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Service\HtmlPurify;

use HTMLPurifier_Injector;
use HTMLPurifier_Token;
use HTMLPurifier_Token_End;
use HTMLPurifier_Token_Tag;

/**
 * HTMLPurifier deletes a link nested in a link together with its text. Close the open link first, like browsers do.
 */
final class CloseNestedLinks extends HTMLPurifier_Injector {
	public $name = 'CloseNestedLinks';
	public $needed = ['a'];

	/**
	 * @param HTMLPurifier_Token $token
	 * @param-out HTMLPurifier_Token|list<HTMLPurifier_Token> $token
	 */
	#[\Override]
	public function handleElement(&$token): void {
		if (!$token instanceof HTMLPurifier_Token_Tag || $token->name !== 'a') {
			return;
		}

		foreach ($this->currentNesting as $open) {
			if ($open->name === 'a') {
				$token = [new HTMLPurifier_Token_End('a'), $token];
				return;
			}
		}
	}
}
