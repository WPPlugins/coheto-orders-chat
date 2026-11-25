/**
 * Coheto Orders Chat - For WooCommerce — Redirect Handler
 *
 * Controls the automatic countdown and WhatsApp redirect on order-received.
 *
 * @package Coheto_Orders_Chat
 * @since   1.0.0
 */

(function () {
	'use strict';

	document.addEventListener('DOMContentLoaded', function () {
		var redirectData = document.getElementById('coheto-orders-redirect-data');
		if (!redirectData) {
			return;
		}

		var isMobile   = /Android|webOS|iPhone|iPad|iPod|BlackBerry|IEMobile|Opera Mini/i.test(navigator.userAgent);
		var customUrl  = redirectData.getAttribute('data-custom-url') === 'yes';
		var phone      = (redirectData.getAttribute('data-phone') || '').replace(/[^0-9]/g, '');
		var messageRaw = redirectData.getAttribute('data-message-raw') || '';
		var url        = redirectData.getAttribute('data-url') || '';
		var buttons    = document.querySelectorAll('.coheto-orders-whatsapp-button');

		// Build URL client-side for accurate mobile/desktop detection and newline preservation,
		// unless a filter customized the URL server-side via `coheto_orders_whatsapp_url`.
		if (!customUrl && phone && messageRaw) {
			var message = decodeURIComponent(messageRaw);
			var baseUrl = isMobile ? 'https://api.whatsapp.com/send' : 'https://web.whatsapp.com/send';
			url = baseUrl + '?phone=' + encodeURIComponent(phone) + '&text=' + encodeURIComponent(message);
			for (var i = 0; i < buttons.length; i++) {
				buttons[i].setAttribute('href', url);
			}
		}

		var autoRedirect    = redirectData.getAttribute('data-auto-redirect');
		var firstVisit      = redirectData.getAttribute('data-first-visit');
		var rawDelay        = parseInt(redirectData.getAttribute('data-delay'), 10);
		var delay           = isNaN(rawDelay) ? 3 : Math.max(0, rawDelay);
		var redirectTimeout = null;
		var countdownTimer  = null;

		var notice       = document.querySelector('.coheto-orders-redirect-notice');
		var fallbackWrap = document.querySelector('.coheto-orders-fallback-button');
		var fallbackHelp = document.querySelector('.coheto-orders-fallback-help');

		function hideRedirectNotice(hideHelp) {
			if (notice) {
				notice.style.display = 'none';
			}
			if (hideHelp && fallbackHelp) {
				fallbackHelp.style.display = 'none';
			}
		}

		// Manual button click — cancel pending auto-redirect and report optional gtag event.
		for (var j = 0; j < buttons.length; j++) {
			buttons[j].addEventListener('click', function () {
				if (redirectTimeout !== null) {
					clearTimeout(redirectTimeout);
					redirectTimeout = null;
				}
				if (countdownTimer !== null) {
					clearInterval(countdownTimer);
					countdownTimer = null;
				}
				hideRedirectNotice(true);
				if (fallbackWrap) {
					fallbackWrap.classList.remove('coheto-orders-fallback-highlighted');
				}

				if (typeof gtag === 'function') {
					gtag('event', 'click', {
						event_category: 'CohetoOrders',
						event_label:    'WhatsApp Manual Click'
					});
				}
			});
		}

		// Detect back/forward navigation (Navigation Timing Level 2).
		var isBackNav = false;
		if (window.performance && typeof performance.getEntriesByType === 'function') {
			var navEntries = performance.getEntriesByType('navigation');
			if (navEntries.length > 0 && navEntries[0].type === 'back_forward') {
				isBackNav = true;
			}
		}

		// Also hide notice if restored from bfcache.
		window.addEventListener('pageshow', function (event) {
			if (event.persisted) {
				hideRedirectNotice(true);
			}
		});

		if (isBackNav || autoRedirect !== 'yes' || firstVisit !== 'yes' || !url) {
			hideRedirectNotice(true);
			return;
		}

		// Countdown timer (only when delay > 0).
		var countdown     = delay;
		var countdownSpan = document.getElementById('coheto-orders-countdown');

		if (delay > 0 && countdownSpan) {
			countdownTimer = setInterval(function () {
				countdown--;
				countdownSpan.textContent = String(Math.max(0, countdown));
				if (countdown <= 0) {
					clearInterval(countdownTimer);
					countdownTimer = null;
				}
			}, 1000);
		}

		// Auto-redirect after delay (supports 0 for immediate redirect).
		redirectTimeout = setTimeout(function () {
			try {
				if (isMobile) {
					window.location.href = url;
				} else {
					var newWin = window.open(url, '_blank');
					if (!newWin || newWin.closed || typeof newWin.closed === 'undefined') {
						throw new Error('Popup blocked');
					}
					try {
						newWin.opener = null;
					} catch (openerErr) {
						// Ignore cross-origin opener restriction.
					}
					hideRedirectNotice(true);
				}
			} catch (e) {
				// Hide frozen "Redirecting in 0 seconds" notice and highlight the manual WhatsApp button.
				hideRedirectNotice(false);
				if (fallbackWrap) {
					fallbackWrap.classList.add('coheto-orders-fallback-highlighted');
				}
				if (countdownTimer !== null) {
					clearInterval(countdownTimer);
					countdownTimer = null;
				}
			}
		}, delay * 1000);
	});
}());
