<?php

declare(strict_types=1);

/*
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Mail\Service;

use DOMAttr;
use DOMDocument;
use DOMElement;
use DOMText;
use Sabberworm\CSS\CSSList\AtRuleBlockList;
use Sabberworm\CSS\CSSList\CSSList;
use Sabberworm\CSS\OutputFormat;
use Sabberworm\CSS\Parser;
use Sabberworm\CSS\RuleSet\DeclarationBlock;
use Throwable;
use function in_array;
use function iterator_to_array;
use function preg_match;
use function preg_match_all;
use function str_contains;
use function str_ends_with;
use function str_starts_with;
use function stripos;
use function strlen;
use function strtolower;
use function substr;
use function trim;

/**
 * Allowlist based sanitizer for SVG images served through the image proxy.
 */
class SvgSanitizer {
	private const SVG_NAMESPACE = 'http://www.w3.org/2000/svg';
	private const XLINK_NAMESPACE = 'http://www.w3.org/1999/xlink';
	private const XML_NAMESPACE = 'http://www.w3.org/XML/1998/namespace';

	private const MAX_SVG_BYTES = 2 * 1024 * 1024;

	private const ALLOWED_ELEMENTS = [
		'circle', 'clipPath', 'defs', 'desc', 'ellipse', 'feBlend', 'feColorMatrix',
		'feComponentTransfer', 'feComposite', 'feConvolveMatrix', 'feDiffuseLighting',
		'feDisplacementMap', 'feDistantLight', 'feDropShadow', 'feFlood', 'feFuncA',
		'feFuncB', 'feFuncG', 'feFuncR', 'feGaussianBlur', 'feImage', 'feMerge',
		'feMergeNode', 'feMorphology', 'feOffset', 'fePointLight', 'feSpecularLighting',
		'feSpotLight', 'feTile', 'feTurbulence', 'filter', 'g', 'image', 'line',
		'linearGradient', 'marker', 'mask', 'metadata', 'path', 'pattern', 'polygon',
		'polyline', 'radialGradient', 'rect', 'stop', 'style', 'svg', 'switch', 'symbol',
		'text', 'textPath', 'title', 'tspan', 'use',
	];

	private const ALLOWED_ATTRIBUTES = [
		'alignment-baseline', 'amplitude', 'azimuth', 'baseFrequency', 'baseProfile',
		'baseline-shift', 'bias', 'class', 'clip', 'clip-path', 'clip-rule',
		'clipPathUnits', 'color', 'color-interpolation', 'color-interpolation-filters',
		'color-rendering', 'cx', 'cy', 'd', 'diffuseConstant', 'direction', 'display',
		'divisor', 'dominant-baseline', 'dx', 'dy', 'edgeMode', 'elevation',
		'enable-background', 'exponent', 'fill', 'fill-opacity', 'fill-rule', 'filter',
		'filterUnits', 'flood-color', 'flood-opacity', 'font-family', 'font-size',
		'font-size-adjust', 'font-stretch', 'font-style', 'font-variant', 'font-weight',
		'fr', 'fx', 'fy', 'gradientTransform', 'gradientUnits', 'height', 'href', 'id',
		'image-rendering', 'in', 'in2', 'intercept', 'isolation', 'k1', 'k2', 'k3', 'k4',
		'kernelMatrix', 'kernelUnitLength', 'kerning', 'lengthAdjust', 'letter-spacing',
		'lighting-color', 'limitingConeAngle', 'marker-end', 'marker-mid', 'marker-start',
		'markerHeight', 'markerUnits', 'markerWidth', 'mask', 'mask-type',
		'maskContentUnits', 'maskUnits', 'media', 'method', 'mix-blend-mode', 'mode',
		'numOctaves', 'offset', 'opacity', 'operator', 'order', 'orient', 'overflow',
		'paint-order', 'pathLength', 'patternContentUnits', 'patternTransform',
		'patternUnits', 'points', 'pointsAtX', 'pointsAtY', 'pointsAtZ', 'preserveAlpha',
		'preserveAspectRatio', 'primitiveUnits', 'r', 'radius', 'refX', 'refY', 'result',
		'rotate', 'rx', 'ry', 'scale', 'seed', 'shape-rendering', 'side', 'slope',
		'spacing', 'specularConstant', 'specularExponent', 'spreadMethod', 'startOffset',
		'stdDeviation', 'stitchTiles', 'stop-color', 'stop-opacity', 'stroke',
		'stroke-dasharray', 'stroke-dashoffset', 'stroke-linecap', 'stroke-linejoin',
		'stroke-miterlimit', 'stroke-opacity', 'stroke-width', 'style', 'surfaceScale',
		'systemLanguage', 'tableValues', 'targetX', 'targetY', 'text-anchor',
		'text-decoration', 'text-rendering', 'textLength', 'transform', 'transform-origin',
		'type', 'unicode-bidi', 'values', 'vector-effect', 'version', 'viewBox',
		'visibility', 'width', 'word-spacing', 'writing-mode', 'x', 'x1', 'x2',
		'xChannelSelector', 'y', 'y1', 'y2', 'yChannelSelector', 'z',
	];

	private const ALLOWED_CSS_FUNCTIONS = [
		'calc', 'clamp', 'color', 'hsl', 'hsla', 'hwb', 'lab', 'lch', 'matrix', 'max',
		'min', 'oklab', 'oklch', 'rgb', 'rgba', 'rotate', 'scale', 'scalex', 'scaley',
		'skew', 'skewx', 'skewy', 'translate', 'translatex', 'translatey', 'url', 'var',
	];

	private const ALLOWED_CSS_AT_RULES = ['media', 'supports'];

	private const ELEMENTS_WITH_DATA_IMAGES = ['image', 'feImage'];

	public function looksLikeSvg(string $content): bool {
		if (stripos($content, '<svg') === false) {
			return false;
		}
		return $this->parse($content) !== null;
	}

	/**
	 * @return string The sanitized markup, or an empty string if the input is
	 *                not an SVG document that can be parsed safely
	 */
	public function sanitize(string $svg): string {
		$dom = $this->parse($svg);
		if ($dom === null) {
			return '';
		}

		$root = $dom->documentElement;
		$this->sanitizeAttributes($root);
		$this->sanitizeChildren($root);

		$result = $dom->saveXML($root);
		return $result === false ? '' : $result;
	}

	private function parse(string $svg): ?DOMDocument {
		if ($svg === '' || strlen($svg) > self::MAX_SVG_BYTES) {
			return null;
		}

		$dom = new DOMDocument();
		$previousErrors = libxml_use_internal_errors(true);
		$loaded = $dom->loadXML($svg, LIBXML_NONET);
		libxml_clear_errors();
		libxml_use_internal_errors($previousErrors);
		if (!$loaded) {
			return null;
		}

		// A public DOCTYPE is harmless as the DTD is never loaded, but an internal
		// subset can declare entities.
		$doctype = $dom->doctype;
		if ($doctype !== null
			&& (trim($doctype->internalSubset ?? '') !== ''
				|| $doctype->entities->length > 0
				|| $doctype->notations->length > 0)) {
			return null;
		}

		$root = $dom->documentElement;
		if ($root === null
			|| $root->namespaceURI !== self::SVG_NAMESPACE
			|| $root->localName !== 'svg') {
			return null;
		}

		return $dom;
	}

	private function sanitizeChildren(DOMElement $parent): void {
		foreach (iterator_to_array($parent->childNodes) as $child) {
			if ($child instanceof DOMElement && $this->isAllowedElement($child)) {
				$this->sanitizeAttributes($child);
				if ($child->localName === 'style') {
					$child->textContent = $this->sanitizeStyleSheet($child->textContent);
				} else {
					$this->sanitizeChildren($child);
				}
			} elseif (!($child instanceof DOMText)) {
				$parent->removeChild($child);
			}
		}
	}

	private function isAllowedElement(DOMElement $element): bool {
		return $element->namespaceURI === self::SVG_NAMESPACE
			&& in_array($element->localName, self::ALLOWED_ELEMENTS, true);
	}

	private function sanitizeAttributes(DOMElement $element): void {
		/** @var DOMAttr $attribute */
		foreach (iterator_to_array($element->attributes ?? []) as $attribute) {
			$value = $attribute->value;
			$keep = match ($attribute->namespaceURI) {
				null => in_array($attribute->nodeName, self::ALLOWED_ATTRIBUTES, true),
				self::XLINK_NAMESPACE => $attribute->localName === 'href',
				self::XML_NAMESPACE => in_array($attribute->localName, ['lang', 'space'], true),
				default => false,
			};

			if ($keep && $attribute->localName === 'href') {
				$keep = $this->isAllowedReference($element, $value);
			} elseif ($keep && $attribute->nodeName === 'style') {
				$value = $this->sanitizeDeclarations($value);
				$attribute->value = $value;
				$keep = $value !== '';
			} elseif ($keep) {
				$keep = $this->isSafeCssValue($value);
			}

			if (!$keep) {
				$element->removeAttributeNode($attribute);
			}
		}
	}

	private function isAllowedReference(DOMElement $element, string $reference): bool {
		$reference = trim($reference);
		if (str_starts_with($reference, '#')) {
			return true;
		}
		return in_array($element->localName, self::ELEMENTS_WITH_DATA_IMAGES, true)
			&& preg_match('/^data:image\/(?:png|jpe?g|gif|webp);base64,[a-z0-9+\/=\s]+$/i', $reference) === 1;
	}

	/**
	 * Rejects escapes and any function except a fixed set, and only allows url()
	 * to reference fragments, so no value can make the browser fetch a resource.
	 */
	private function isSafeCssValue(string $value): bool {
		if (str_contains($value, '\\')) {
			return false;
		}
		preg_match_all('/([a-z][a-z0-9-]*)\(\s*[\'"]?\s*(.?)/i', $value, $matches, PREG_SET_ORDER);
		foreach ($matches as [, $function, $firstArgumentCharacter]) {
			$function = strtolower($function);
			if (!in_array($function, self::ALLOWED_CSS_FUNCTIONS, true)) {
				return false;
			}
			if ($function === 'url' && $firstArgumentCharacter !== '#') {
				return false;
			}
		}
		return true;
	}

	private function sanitizeStyleSheet(string $css): string {
		try {
			$document = (new Parser($css))->parse();
		} catch (Throwable) {
			return '';
		}
		$this->sanitizeCssList($document);
		return $document->render(OutputFormat::createCompact());
	}

	private function sanitizeCssList(CSSList $list): void {
		foreach ($list->getContents() as $item) {
			if ($item instanceof DeclarationBlock) {
				$this->sanitizeDeclarationBlock($item);
			} elseif ($item instanceof AtRuleBlockList
				&& in_array(strtolower($item->atRuleName()), self::ALLOWED_CSS_AT_RULES, true)
				&& $this->isSafeCssValue($item->atRuleArgs())) {
				$this->sanitizeCssList($item);
			} else {
				$list->remove($item);
			}
		}
	}

	private function sanitizeDeclarationBlock(DeclarationBlock $block): void {
		$format = OutputFormat::createCompact();
		foreach ($block->getDeclarations() as $declaration) {
			if (!$this->isSafeCssValue($declaration->render($format))) {
				$block->removeDeclaration($declaration);
			}
		}
	}

	private function sanitizeDeclarations(string $declarations): string {
		try {
			$document = (new Parser('x{' . $declarations . '}'))->parse();
		} catch (Throwable) {
			return '';
		}

		$format = OutputFormat::createCompact();
		$result = '';
		foreach ($document->getContents() as $item) {
			if (!($item instanceof DeclarationBlock)) {
				continue;
			}
			$this->sanitizeDeclarationBlock($item);
			foreach ($item->getDeclarations() as $declaration) {
				$result .= $declaration->render($format);
			}
		}
		return str_ends_with($result, ';') ? substr($result, 0, -1) : $result;
	}
}
