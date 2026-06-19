(function ($) {
	'use strict';

	$(function () {
		var $wrap = $('#fgbfw-tiers');

		if (!$wrap.length) {
			return;
		}

		// Next index continues past any server-rendered rows.
		var nextIndex = $wrap.find('.fgbfw-tier-row').not('.fgbfw-tier-row--head').length;

		$('#fgbfw-add-tier').on('click', function (event) {
			event.preventDefault();

			var template = $('#fgbfw-tier-template').html();

			if (!template) {
				return;
			}

			var markup = template.replace(/__INDEX__/g, nextIndex);
			var $row = $(markup);

			$wrap.append($row);
			nextIndex++;

			// Let WooCommerce initialise the product search on the new row only
			// (it skips selects already flagged ".enhanced").
			$(document.body).trigger('wc-enhanced-select-init');

			$row.find('.fgbfw-tier-row__threshold-input').trigger('focus');
		});

		$wrap.on('click', '.fgbfw-remove-tier', function (event) {
			event.preventDefault();

			var $rows = $wrap.find('.fgbfw-tier-row').not('.fgbfw-tier-row--head');
			var $row = $(this).closest('.fgbfw-tier-row');

			// Keep at least one editable row so the table never empties out.
			if ($rows.length <= 1) {
				$row.find('.fgbfw-tier-row__threshold-input').val('');
				$row.find('.fgbfw-tier-row__gift').val(null).trigger('change');
				return;
			}

			$row.remove();
		});
	});
}(jQuery));
