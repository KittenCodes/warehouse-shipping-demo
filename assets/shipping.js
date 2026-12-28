(function ($) {
	'use strict';
	// The server supplies the remaining seconds, avoiding the visitor's local clock.
	let timer, remaining = 0, closedMessage = '';
	function render() {
		const box = document.getElementById('wsd-cutoff');
		if (!box) return;
		if (remaining <= 0) {
			box.textContent = closedMessage;
			return;
		}
		const h = Math.floor(remaining / 3600);
		const m = Math.floor((remaining % 3600) / 60);
		const s = remaining % 60;
		const parts = [];
		if (h) parts.push(h + (h === 1 ? ' hour' : ' hours'));
		if (m) parts.push(m + (m === 1 ? ' minute' : ' minutes'));
		if (!h && s) parts.push(s + (s === 1 ? ' second' : ' seconds'));
		box.textContent = 'Order within ' + parts.join(' ') + ' for next-day delivery.';
		remaining--;
	}
	function refresh() {
		$.getJSON(wsdShipping.url).done(function (data) {
			clearInterval(timer);
			let box = document.getElementById('wsd-cutoff');
			if (!data.active) { if (box) box.remove(); return; }
			if (!box) {
				box = document.createElement('div');
				box.id = 'wsd-cutoff';
				box.setAttribute('role', 'status');
				box.className = 'woocommerce-info';
				const form = document.querySelector('.woocommerce-cart-form, form.checkout');
				if (!form) return;
				form.before(box);
			}
			remaining = data.remaining;
			closedMessage = data.message;
			render();
			if (remaining > 0) {
				timer = setInterval(function () { render(); if (remaining === 0) { clearInterval(timer); refresh(); } }, 1000);
			}
		});
	}
	$(document.body).on('added_to_cart removed_from_cart updated_wc_div updated_checkout', refresh);
	$(document).on('change', '#wsd-delivery-date', function () { $(document.body).trigger('update_checkout'); });
	document.addEventListener('visibilitychange', function () { if (!document.hidden) refresh(); });
	$(refresh);
})(jQuery);
