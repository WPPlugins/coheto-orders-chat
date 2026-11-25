<?php
/**
 * Plugin Name: Coheto Orders Chat
 * Plugin URI: https://softcoheto.com/plugins/coheto-orders-chat
 * Description: Automatically redirect WooCommerce customers to WhatsApp after checkout with a pre-filled order message.
 * Version: 1.1.0
 * Requires at least: 6.5
 * Requires PHP: 8.1
 * Requires Plugins: woocommerce
 * Author: Coheto
 * Author URI: https://softcoheto.com
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: coheto-orders-chat
 * Domain Path: /languages
 * WC requires at least: 8.2
 * WC tested up to: 11.3
 *
 * @package Coheto_Orders_Chat
 */

// Exit if accessed directly.
if (!defined('ABSPATH')) {
	exit;
}

// Define plugin constants.
define('COHETO_ORDERS_VERSION', '1.1.0');
define('COHETO_ORDERS_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('COHETO_ORDERS_PLUGIN_URL', plugin_dir_url(__FILE__));
define('COHETO_ORDERS_PLUGIN_BASENAME', plugin_basename(__FILE__));
define('COHETO_ORDERS_SITE_URL', 'https://softcoheto.com');
define('COHETO_ORDERS_PRO_URL', 'https://softcoheto.com/plugins/coheto-orders-chat-pro');
define('COHETO_ORDERS_DOCS_URL', 'https://softcoheto.com/docs/coheto-orders-chat');

/**
 * Declare compatibility with WooCommerce features.
 * Must hook before WooCommerce initializes.
 */
add_action(
	'before_woocommerce_init',
	function () {
		if (class_exists('\Automattic\WooCommerce\Utilities\FeaturesUtil')) {
			// High-Performance Order Storage (HPOS).
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
				'custom_order_tables',
				__FILE__,
				true
			);
			// Cart & Checkout Blocks.
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
				'cart_checkout_blocks',
				__FILE__,
				true
			);
		}
	}
);

/**
 * Check if WooCommerce is active.
 *
 * @return bool
 */
function coheto_orders_check_woocommerce()
{
	if (!class_exists('WooCommerce')) {
		if (is_admin()) {
			add_action('admin_notices', 'coheto_orders_woocommerce_missing_notice');
		}
		return false;
	}
	return true;
}

/**
 * Admin notice when WooCommerce is not active.
 */
function coheto_orders_woocommerce_missing_notice()
{
	?>
	<div class="notice notice-error">
		<p>
			<?php esc_html_e('Coheto Orders Chat - For WooCommerce requires WooCommerce to be installed and active.', 'coheto-orders-chat'); ?>
		</p>
	</div>
	<?php
}

/**
 * Initialize the plugin.
 */
function coheto_orders_init()
{
	if (!coheto_orders_check_woocommerce()) {
		return;
	}

	require_once COHETO_ORDERS_PLUGIN_DIR . 'includes/class-core.php';
	require_once COHETO_ORDERS_PLUGIN_DIR . 'includes/class-admin.php';
	require_once COHETO_ORDERS_PLUGIN_DIR . 'includes/class-order-handler.php';
	require_once COHETO_ORDERS_PLUGIN_DIR . 'includes/class-whatsapp.php';
	require_once COHETO_ORDERS_PLUGIN_DIR . 'public/class-redirect.php';

	Coheto_Orders_Core::get_instance();
}
add_action('plugins_loaded', 'coheto_orders_init');

/**
 * Activation hook — write default options once.
 */
function coheto_orders_activate()
{
	if (!class_exists('WooCommerce')) {
		if (!function_exists('deactivate_plugins')) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		deactivate_plugins(COHETO_ORDERS_PLUGIN_BASENAME);
		wp_die(
			esc_html__('Coheto Orders Chat - For WooCommerce requires WooCommerce to be installed and active. Please install WooCommerce first.', 'coheto-orders-chat'),
			esc_html__('Plugin Activation Error', 'coheto-orders-chat'),
			array('back_link' => true)
		);
	}

	require_once COHETO_ORDERS_PLUGIN_DIR . 'includes/class-core.php';

	add_option('coheto_orders_settings', Coheto_Orders_Core::get_default_settings(true));
}
register_activation_hook(__FILE__, 'coheto_orders_activate');
