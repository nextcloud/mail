<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2016-2024 Nextcloud GmbH and Nextcloud contributors
 * SPDX-FileCopyrightText: 2016 ownCloud, Inc.
 * SPDX-License-Identifier: AGPL-3.0-only
 */

namespace OCA\Mail\Service\HtmlPurify;

use HTMLPurifier_AttrDef_URI_Host;
use HTMLPurifier_Config;
use HTMLPurifier_Context;
use HTMLPurifier_URI;
use HTMLPurifier_URIFilter;
use HTMLPurifier_URIParser;
use OCA\Mail\Html\ProxyHmacGenerator;
use OCP\IURLGenerator;

class TransformURLScheme extends HTMLPurifier_URIFilter {
	private HTMLPurifier_AttrDef_URI_Host $hostValidator;

	public function __construct(
		private int $messageId,
		private array $inlineAttachments,
		private IURLGenerator $urlGenerator,
		private ProxyHmacGenerator $hmacGenerator,
	) {
		$this->name = 'TransformURLScheme';
		$this->post = true;
		$this->hostValidator = new HTMLPurifier_AttrDef_URI_Host();
	}

	/**
	 * Transformator which will rewrite all HTTPS and HTTP urls to
	 *
	 * @param \HTMLPurifier_URI $uri
	 * @param HTMLPurifier_Config $config
	 * @param HTMLPurifier_Context $context
	 * @return bool
	 */
	#[\Override]
	public function filter(&$uri, $config, $context) {
		if ($uri->scheme === null) {
			// "www.example.com/path" parses as a relative path; without a host the browser resolves it against our own URL
			if ($uri->host === null && $uri->path !== '' && $uri->path[0] !== '/') {
				[$segment, $path] = explode('/', $uri->path, 2) + [1 => null];
				$host = $this->promotableHost(rawurldecode($segment), $config, $context);
				if ($host !== null) {
					$uri->host = $host;
					$uri->path = $path === null ? '' : '/' . $path;
				}
			}
			$attr = $context->exists('CurrentAttr') ? $context->get('CurrentAttr') : null;
			if ($uri->host !== null || $attr !== 'href') {
				$uri->scheme = 'https';
			}
		}

		// Only HTTPS and HTTP urls should get rewritten
		if ($uri->scheme === 'https' || $uri->scheme === 'http' || $uri->scheme === 'ftp') {
			$uri = $this->filterHttpFtp($uri, $context);
		}

		if ($uri->scheme === 'cid') {
			$uri = $this->replaceCidWithUrl($uri);
		}

		return true;
	}

	/**
	 * A dot and a non-numeric last label keep "2024/report.pdf" from becoming an IPv4 host
	 */
	private function promotableHost(string $segment, HTMLPurifier_Config $config, HTMLPurifier_Context $context): ?string {
		$lastDot = strrpos($segment, '.');
		if ($lastDot === false || ctype_digit(substr($segment, $lastDot + 1)) || preg_match('/[\x00-\x20\x7f]/', $segment) === 1) {
			return null;
		}
		$host = $this->hostValidator->validate($segment, $config, $context);
		return is_string($host) ? $host : null;
	}

	private function filterHttpFtp(HTMLPurifier_URI $uri, HTMLPurifier_Context $context): HTMLPurifier_URI {
		$originalURL = $uri->scheme . '://' . $uri->host;

		// Add the port if it's not a default port
		if ($uri->port !== null
			&& !($uri->scheme === 'http' && $uri->port === 80)
			&& !($uri->scheme === 'https' && $uri->port === 443)
			&& !($uri->scheme === 'ftp' && $uri->port === 21)) {
			$originalURL = $originalURL . ':' . $uri->port;
		}

		$originalURL = $originalURL . $uri->path;

		if ($uri->query !== null) {
			$originalURL = $originalURL . '?' . $uri->query;
		}
		if ($uri->fragment !== null) {
			$originalURL = $originalURL . '#' . $uri->fragment;
		}

		// Get the HTML attribute
		$element = $context->exists('CurrentAttr') ? $context->get('CurrentAttr') : null;

		// If element is of type "href" it is most likely a link that should get redirected
		// otherwise it's an element that we send through our proxy
		if ($element === 'href') {
			return $uri;
		}

		$proxyUrl = $this->urlGenerator->linkToRoute('mail.proxy.proxy', [
			'id' => $this->messageId,
			'hmac' => $this->hmacGenerator->generate($this->messageId, $originalURL),
		]);
		$parsedProxyUrl = parse_url($proxyUrl);
		/** @var array{path: string, query: string} $parsedProxyUrl */
		$query = $parsedProxyUrl['query'] . '&src=' . rawurlencode($originalURL);
		// HTMLPurifier_URI takes null for missing components (no scheme and host give
		// a root-relative URL) although its docblock declares string and int. Drop the
		// suppression once https://github.com/ezyang/htmlpurifier/pull/455 is released.
		/** @psalm-suppress NullArgument */
		return new \HTMLPurifier_URI(
			null,
			null,
			null,
			null,
			$parsedProxyUrl['path'],
			$query,
			null
		);
	}

	private function replaceCidWithUrl(HTMLPurifier_URI $uri): HTMLPurifier_URI {
		$inlineAttachment = array_find($this->inlineAttachments, static fn ($attachment) => $attachment['cid'] === $uri->path);

		if ($inlineAttachment === null) {
			return $uri;
		}

		return (new HTMLPurifier_URIParser())->parse($inlineAttachment['url']);
	}
}
