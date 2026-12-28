(function ($) {
	'use strict';
	function updateFields() {
		// Variations can inherit the parent shipping class or choose their own.
		const parentClass = String($('#product_shipping_class').val() || '');
		const isBundle = $('#product-type').val() === 'bundle';
		$('.wsd-shipping-maximum, .wsd-parcel-maximum').each(function () {
			const field = $(this);
			const variation = field.closest('.woocommerce_variation');
			let selected = parentClass;
			if (variation.length) {
				const ownClass = variation.find('select[name^="variable_shipping_class"]').val();
				if (ownClass && ownClass !== '-1' && ownClass !== 'parent') selected = String(ownClass);
			}
			const standard = selected === wsdProductShipping['wsd-standard-pallet'];
			const extraLong = selected === wsdProductShipping['wsd-long-freight'];
			const crossover = selected === wsdProductShipping['wsd-small-crossover'] || selected === wsdProductShipping['wsd-medium-crossover'];
			if (field.hasClass('wsd-parcel-maximum')) {
				field.toggle(!isBundle && crossover);
				return;
			}
			field.toggle(!isBundle && (standard || extraLong || crossover));
			field.find('label').text(extraLong ? 'Maximum items per shipment' : 'Maximum items per pallet');
			let description = extraLong
				? 'Enter how many of this product can be sent together for one delivery charge. Leave blank to charge delivery separately for each item.'
				: 'Enter how many of this product can safely fit on one pallet. Leave blank to calculate this using the product weight.';
			if (variation.length) {
				description = extraLong
					? 'Enter how many of this variation can be sent together for one delivery charge. Leave blank to use the main product’s setting.'
					: 'Enter how many of this variation can safely fit on one pallet. Leave blank to use the main product’s setting.';
			}
			field.find('.description').text(description);
		});
	}
	$(document).on('change', '#product_shipping_class, #product-type, select[name^="variable_shipping_class"]', updateFields);
	$(document).on('woocommerce_variations_loaded woocommerce_variations_added', updateFields);
	$(updateFields);
})(jQuery);
