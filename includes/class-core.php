<?php
/**
 * Core Class — Main Plugin Orchestrator.
 *
 * @package Coheto_Orders_Chat
 * @since   1.0.0
 */

if (!defined('ABSPATH')) {
	exit;
}

class Coheto_Orders_Core
{

	/** @var Coheto_Orders_Core|null */
	private static $instance = null;

	/**
	 * Singleton.
	 *
	 * @return Coheto_Orders_Core
	 */
	public static function get_instance()
	{
		if (null === self::$instance) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/** Constructor. */
	private function __construct()
	{
		$this->init_hooks();
	}

	/**
	 * Return default plugin settings (single source of truth).
	 *
	 * @param bool $translated Whether to translate user-facing default strings (safe after `init`).
	 * @return array
	 */
	public static function get_default_settings($translated = true)
	{
		return array(
			'phone_country_code'   => '+1',
			'phone_number'         => '',
			'message_template'     => "Hello *{customer_name}*, thank you for your order *#{order_number}*!\n\n*Total:* {order_total}\n*Products:* {products}\n*Shipping to:* {shipping_address}",
			'enable_redirect'      => 'yes',
			'redirect_delay'       => 3,
			'show_fallback_button' => 'yes',
			'thankyou_title'       => $translated ? __('Redirecting to WhatsApp...', 'coheto-orders-chat') : 'Redirecting to WhatsApp...',
			'thankyou_text'        => $translated ? __("We're connecting you with our team to confirm your order details.", 'coheto-orders-chat') : "We're connecting you with our team to confirm your order details.",
			'button_text'          => $translated ? __('Send order via WhatsApp', 'coheto-orders-chat') : 'Send order via WhatsApp',
			'countdown_text'       => $translated ? (
				/* translators: %s: number of seconds until automatic redirect */
				__('You will be redirected in %s seconds', 'coheto-orders-chat')
			) : 'You will be redirected in %s seconds',
			'fallback_help_text'   => $translated ? __('If you are not redirected automatically, click the button above.', 'coheto-orders-chat') : 'If you are not redirected automatically, click the button above.',
		);
	}

	/**
	 * Register WordPress / WooCommerce hooks.
	 */
	private function init_hooks()
	{
		if (is_admin()) {
			Coheto_Orders_Admin::get_instance();
		}

		// Low priority (5) so it appears ABOVE the order details table.
		add_action('woocommerce_thankyou', array($this, 'handle_order_received'), 5, 1);

		// Enqueue frontend assets only on order-received page.
		add_action('wp_enqueue_scripts', array($this, 'enqueue_frontend_scripts'));
	}

	/**
	 * Handle the order-received (thank-you) page.
	 *
	 * @param int $order_id
	 */
	public function handle_order_received($order_id)
	{
		if (!$order_id) {
			return;
		}

		$settings = $this->get_settings();

		if (empty($settings['phone_number'])) {
			return;
		}

		// HPOS-compatible order loading.
		$order = wc_get_order($order_id);
		if (!$order || !$this->is_order_status_eligible($order)) {
			return;
		}

		$whatsapp_data = Coheto_Orders_WhatsApp::get_whatsapp_data($order_id);
		if (!$whatsapp_data) {
			return;
		}

		$already_redirected = $order->get_meta('_coheto_orders_auto_redirected', true);
		$is_first_visit     = empty($already_redirected);

		if ($is_first_visit) {
			$now = current_time('mysql');
			$order->update_meta_data('_coheto_orders_auto_redirected', $now);
			$order->update_meta_data('_coheto_orders_sent', $now);
			$order->save();
		}

		Coheto_Orders_Redirect::get_instance()->render_redirect($order_id, $is_first_visit, $whatsapp_data);
	}

	/**
	 * Determine whether an order's current status is eligible for WhatsApp redirect / button display.
	 *
	 * Excludes failed, cancelled, refunded, trashed, and draft orders while preserving
	 * valid offline/manual payment flows such as `on-hold` (e.g. bank transfer, cheque) and `pending`.
	 *
	 * @since 1.1.0
	 *
	 * @param WC_Order $order WooCommerce order object.
	 * @return bool
	 */
	public function is_order_status_eligible($order)
	{
		if (!$order || !is_a($order, 'WC_Order')) {
			return false;
		}

		/**
		 * Filter WooCommerce order statuses that should NOT trigger the WhatsApp redirect or button.
		 *
		 * @since 1.1.0
		 *
		 * @param array    $excluded_statuses Order status slugs (without `wc-` prefix).
		 * @param WC_Order $order             WooCommerce order object.
		 */
		$excluded_statuses = apply_filters(
			'coheto_orders_excluded_statuses',
			array('failed', 'cancelled', 'refunded', 'trash', 'checkout-draft'),
			$order
		);

		$is_eligible = !is_array($excluded_statuses) || !$order->has_status($excluded_statuses);

		/**
		 * Filter whether a specific order is eligible for WhatsApp redirect / button display.
		 *
		 * @since 1.1.0
		 *
		 * @param bool     $is_eligible Whether the order should show the WhatsApp UI.
		 * @param WC_Order $order       WooCommerce order object.
		 */
		return (bool) apply_filters('coheto_orders_is_order_eligible', $is_eligible, $order);
	}

	/**
	 * Enqueue CSS and JS for the frontend order-received page.
	 */
	public function enqueue_frontend_scripts()
	{
		if (!function_exists('is_order_received_page') || !is_order_received_page()) {
			return;
		}

		$settings = $this->get_settings();
		if (empty($settings['phone_number'])) {
			return;
		}

		global $wp;
		if (isset($wp->query_vars['order-received'])) {
			$order_id = absint($wp->query_vars['order-received']);
			if ($order_id > 0) {
				$order = wc_get_order($order_id);
				if ($order && !$this->is_order_status_eligible($order)) {
					return;
				}
			}
		}

		$css_rel  = 'public/css/frontend-styles.css';
		$css_path = COHETO_ORDERS_PLUGIN_DIR . $css_rel;
		$css_ver  = file_exists($css_path) ? COHETO_ORDERS_VERSION . '.' . filemtime($css_path) : COHETO_ORDERS_VERSION;

		$js_rel  = 'public/js/redirect-handler.js';
		$js_path = COHETO_ORDERS_PLUGIN_DIR . $js_rel;
		$js_ver  = file_exists($js_path) ? COHETO_ORDERS_VERSION . '.' . filemtime($js_path) : COHETO_ORDERS_VERSION;

		wp_enqueue_style(
			'coheto-orders-frontend',
			COHETO_ORDERS_PLUGIN_URL . $css_rel,
			array(),
			$css_ver
		);

		wp_enqueue_script(
			'coheto-orders-redirect',
			COHETO_ORDERS_PLUGIN_URL . $js_rel,
			array(),
			$js_ver,
			true
		);
	}

	/**
	 * Return all settings merged with defaults.
	 *
	 * @return array
	 */
	public function get_settings()
	{
		$saved = get_option('coheto_orders_settings', array());
		if (!is_array($saved)) {
			$saved = array();
		}

		$settings = wp_parse_args($saved, self::get_default_settings((bool) did_action('init')));
		// Manual WhatsApp button is always active on order confirmation.
		$settings['show_fallback_button'] = 'yes';

		return $settings;
	}

	/**
	 * Return a single setting value.
	 *
	 * @param string $key
	 * @param mixed  $default
	 * @return mixed
	 */
	public function get_setting($key, $default = null)
	{
		$settings = $this->get_settings();
		return isset($settings[$key]) ? $settings[$key] : $default;
	}
}
