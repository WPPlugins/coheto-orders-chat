/**
 * Coheto Orders Chat - For WooCommerce — Admin Scripts
 *
 * Handles live message preview, phone preview, and Test Connection AJAX.
 *
 * @package Coheto_Orders_Chat
 * @since   1.0.0
 */

(function () {
	'use strict';

	document.addEventListener('DOMContentLoaded', function () {
		var cfg = (typeof cohetoOrdersAdmin !== 'undefined') ? cohetoOrdersAdmin : {};
		var sample = cfg.sampleData || {
			customer_name: 'John Doe',
			order_number: '12345',
			order_total: '$45.00',
			products: 'Product A x2, Product B x1',
			billing_address: '123 Main St, City',
			shipping_address: '123 Main St, City',
			payment_method: 'Credit Card'
		};

		// ── Live message preview ──────────────────────────────────────────────────
		var templateInput = document.getElementById('coheto_orders_message_template');
		var previewBox    = document.getElementById('coheto-orders-preview-box');

		function updatePreview() {
			if (!templateInput || !previewBox) {
				return;
			}
			var template = templateInput.value || '';
			var preview = template
				.replace(/\{customer_name\}/g, sample.customer_name || '')
				.replace(/\{order_number\}/g, sample.order_number || '')
				.replace(/\{order_total\}/g, sample.order_total || '')
				.replace(/\{products\}/g, sample.products || '')
				.replace(/\{billing_address\}/g, sample.billing_address || '')
				.replace(/\{shipping_address\}/g, sample.shipping_address || '')
				.replace(/\{payment_method\}/g, sample.payment_method || '');

			previewBox.textContent = preview;
		}

		if (templateInput) {
			templateInput.addEventListener('input', updatePreview);
			updatePreview();
		}

		// ── Phone number preview ──────────────────────────────────────────────────
		var countrySelect = document.getElementById('coheto_orders_country_code');
		var phoneInput    = document.getElementById('coheto_orders_phone_number');
		var phonePreview  = document.getElementById('coheto-orders-phone-preview');

		function updatePhonePreview() {
			if (!phonePreview || !countrySelect || !phoneInput) {
				return;
			}
			var code   = countrySelect.value || '';
			var number = (phoneInput.value || '').replace(/[^0-9]/g, '');

			phonePreview.textContent = '';
			if (number.length > 0) {
				var label = (cfg.fullNumberTxt || 'Full number:') + ' ';
				phonePreview.appendChild(document.createTextNode(label));
				var strong = document.createElement('strong');
				strong.textContent = code + number;
				phonePreview.appendChild(strong);
			}
		}

		if (countrySelect) {
			countrySelect.addEventListener('change', updatePhonePreview);
		}
		if (phoneInput) {
			phoneInput.addEventListener('input', updatePhonePreview);
		}

		// ── Test Connection button ────────────────────────────────────────────────
		var testBtn    = document.getElementById('coheto-orders-test-btn');
		var testResult = document.getElementById('coheto-orders-test-result');

		if (testBtn && testResult) {
			testBtn.addEventListener('click', function () {
				testBtn.disabled = true;
				testBtn.textContent = cfg.testingTxt || 'Opening WhatsApp…';
				testResult.style.display = 'none';
				testResult.classList.remove('coheto-orders-test-success', 'coheto-orders-test-error');

				var body = new URLSearchParams();
				body.append('action', 'coheto_orders_test_connection');
				body.append('nonce', cfg.nonce || '');
				body.append('country_code', countrySelect ? countrySelect.value : '');
				body.append('phone_number', phoneInput ? phoneInput.value : '');

				var ajaxEndpoint = cfg.ajaxUrl || (typeof ajaxurl !== 'undefined' ? ajaxurl : '');

				fetch(ajaxEndpoint, {
					method: 'POST',
					credentials: 'same-origin',
					headers: {
						'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
					},
					body: body.toString()
				})
					.then(function (res) {
						if (!res.ok) {
							throw new Error('HTTP ' + res.status);
						}
						return res.json();
					})
					.then(function (response) {
						if (response && response.success && response.data && response.data.url) {
							window.open(response.data.url, '_blank', 'noopener,noreferrer');
							testResult.classList.add('coheto-orders-test-success');
							testResult.textContent = '✓ ' + (cfg.testSuccessTxt || 'WhatsApp opened in a new tab.');
							testResult.style.display = 'inline-block';
						} else {
							var msg = (response && response.data) ? response.data : (cfg.unknownErrorTxt || 'Unknown error.');
							testResult.classList.add('coheto-orders-test-error');
							testResult.textContent = (cfg.errorTxt || 'Error: ') + msg;
							testResult.style.display = 'inline-block';
						}
					})
					.catch(function () {
						testResult.classList.add('coheto-orders-test-error');
						testResult.textContent = cfg.networkErrorTxt || 'Network error. Please try again.';
						testResult.style.display = 'inline-block';
					})
					.finally(function () {
						testBtn.disabled = false;
						testBtn.textContent = cfg.testBtnTxt || 'Test Connection';
					});
			});
		}
	});
}());
