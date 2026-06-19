(function () {
	'use strict';

	var config = window.FGBFW_PLACEMENT || {};

	var HEADER_SELECTORS = [
		'.whb-header',
		'.wd-header-banner',
		'header#masthead',
		'header.site-header',
		'header[role="banner"]',
		'#masthead',
		'.site-header',
		'header'
	];

	var CONTENT_SELECTORS = [
		'.main-page-wrapper',
		'.wd-content-layout',
		'.site-content',
		'#content',
		'.content-area',
		'.wp-site-blocks > main',
		'main',
		'#main',
		'.site-main'
	];

	/**
	 * True when an element lives inside post/page content rather than the chrome.
	 * Keeps us from mistaking an article's <header> for the site header.
	 */
	function isInsideContent(element) {
		return !!element.closest(
			'article, .entry, .post, .type-post, .type-page, .wd-content-layout, .site-main, #content, .content-area, main'
		);
	}

	/**
	 * True for any site-header-like block (incl. Woodmart desktop/mobile variants).
	 */
	function isHeaderNode(element) {
		if (!element || element.nodeType !== 1 || typeof element.matches !== 'function') {
			return false;
		}

		return element.matches(
			'header, .whb-header, .wd-header-banner, .wd-header-mobile, .whb-general-header, .site-header, #masthead, [role="banner"]'
		);
	}

	/**
	 * Walks up from the matched header to the outermost header wrapper so the bar
	 * is inserted after the whole header block, not nested inside it.
	 */
	function outermostHeader(header) {
		var node = header;

		while (node.parentNode && node.parentNode !== document.body) {
			var parent = node.parentNode;
			var className = typeof parent.className === 'string' ? parent.className : '';

			if (/(^|\s)(whb|wd-header|site-header|header)/i.test(className) && !isInsideContent(parent)) {
				node = parent;
				continue;
			}

			break;
		}

		return node;
	}

	/**
	 * Skips consecutive header siblings (e.g. separate desktop + mobile headers)
	 * so the bar is placed after the last one, never between them.
	 */
	function lastConsecutiveHeader(header) {
		var node = header;

		while (node.nextElementSibling && isHeaderNode(node.nextElementSibling)) {
			node = node.nextElementSibling;
		}

		return node;
	}

	function findHeaderAnchor() {
		for (var i = 0; i < HEADER_SELECTORS.length; i++) {
			var element = document.querySelector(HEADER_SELECTORS[i]);

			if (element && element.parentNode && !isInsideContent(element)) {
				return lastConsecutiveHeader(outermostHeader(element));
			}
		}

		return null;
	}

	function findContentAnchor() {
		for (var i = 0; i < CONTENT_SELECTORS.length; i++) {
			var element = document.querySelector(CONTENT_SELECTORS[i]);

			if (element && element.parentNode && !element.closest('header, .whb-header, .wd-header-banner')) {
				return element;
			}
		}

		return null;
	}

	function insertAfter(bar, reference) {
		reference.parentNode.insertBefore(bar, reference.nextSibling);
	}

	function placeBar() {
		var bar = document.querySelector('.fgbfw-bar-root.sitewide');

		if (!bar || bar.dataset.fgbfwPlaced) {
			return;
		}

		var placed = false;

		// Site-specific override: fgbfw_bar_anchor_selector + fgbfw_bar_anchor_position.
		if (config.anchorSelector) {
			var custom = document.querySelector(config.anchorSelector);

			if (custom && custom.parentNode) {
				if ('before' === config.position) {
					custom.parentNode.insertBefore(bar, custom);
				} else if ('prepend' === config.position) {
					custom.insertBefore(bar, custom.firstChild);
				} else if ('append' === config.position) {
					custom.appendChild(bar);
				} else {
					insertAfter(bar, custom);
				}

				placed = true;
			}
		}

		// Primary: drop the bar immediately below the entire site header.
		if (!placed) {
			var header = findHeaderAnchor();

			if (header && header.parentNode) {
				insertAfter(bar, header);
				placed = true;
			}
		}

		// Fallback: place it just above the main content region.
		if (!placed) {
			var content = findContentAnchor();

			if (content && content.parentNode) {
				content.parentNode.insertBefore(bar, content);
				placed = true;
			}
		}

		// Last resort: top of the body.
		if (!placed && document.body.firstChild) {
			document.body.insertBefore(bar, document.body.firstChild);
		}

		bar.dataset.fgbfwPlaced = '1';
		bar.classList.remove('fgbfw-bar--pending');
		bar.classList.add('fgbfw-bar--ready');
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', placeBar);
	} else {
		placeBar();
	}

	window.addEventListener('load', placeBar);

	// Keep the bar live as the cart changes. WooCommerce swaps the inner
	// ".fgbfw-bar-fragment" node via cart fragments; we re-run placement so the
	// sitewide bar stays anchored, and force a fragment refresh on cart/checkout
	// updates that don't emit one on their own.
	if (window.jQuery) {
		var $body = window.jQuery(document.body);

		$body.on('wc_fragments_refreshed wc_fragments_loaded', placeBar);

		$body.on('updated_cart_totals updated_checkout', function () {
			$body.trigger('wc_fragment_refresh');
		});
	}
}());
