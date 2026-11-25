<?php
/**
 * Admin Class — Settings Page.
 *
 * @package Coheto_Orders_Chat
 * @since   1.0.0
 */

if (!defined('ABSPATH')) {
	exit;
}

class Coheto_Orders_Admin
{

	/** @var Coheto_Orders_Admin|null */
	private static $instance = null;

	public static function get_instance()
	{
		if (null === self::$instance) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct()
	{
		add_action('admin_menu', array($this, 'add_settings_page'));
		add_action('admin_init', array($this, 'register_settings'));
		add_filter('option_page_capability_coheto_orders_settings_group', array($this, 'settings_page_capability'));
		add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_scripts'));
		add_filter('plugin_action_links_' . COHETO_ORDERS_PLUGIN_BASENAME, array($this, 'add_action_links'));
		add_action('wp_ajax_coheto_orders_test_connection', array($this, 'ajax_test_connection'));
	}

	/**
	 * Allow WooCommerce Shop Managers (`manage_woocommerce`) to save plugin settings via options.php.
	 *
	 * @return string
	 */
	public function settings_page_capability()
	{
		return 'manage_woocommerce';
	}

	// ─── Menu / Page ──────────────────────────────────────────────────────────

	public function add_settings_page()
	{
		add_submenu_page(
			'woocommerce',
			__('Coheto Orders Chat - For WooCommerce', 'coheto-orders-chat'),
			__('WhatsApp Orders', 'coheto-orders-chat'),
			'manage_woocommerce',
			'coheto-orders-settings',
			array($this, 'render_settings_page')
		);
	}

	/**
	 * Return registered admin tabs (extensible via `coheto_orders_admin_tabs` for Pro/add-ons).
	 *
	 * @return array
	 */
	public function get_admin_tabs()
	{
		$default_tabs = array(
			'general' => __('General Settings', 'coheto-orders-chat'),
		);

		/**
		 * Filter the tabs rendered inside the unified WooCommerce → WhatsApp Orders screen.
		 *
		 * @since 1.1.0
		 *
		 * @param array $tabs Associative array of `tab_slug => label`.
		 */
		$tabs = apply_filters('coheto_orders_admin_tabs', $default_tabs);

		return is_array($tabs) && !empty($tabs) ? $tabs : $default_tabs;
	}

	public function render_settings_page()
	{
		if (!current_user_can('manage_woocommerce')) {
			return;
		}

		$tabs     = $this->get_admin_tabs();
		$tab_keys = array_keys($tabs);
		$fallback = !empty($tab_keys) ? $tab_keys[0] : 'general';

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$requested_tab = isset($_GET['tab']) ? sanitize_key(wp_unslash((string) $_GET['tab'])) : $fallback;
		$current_tab   = isset($tabs[$requested_tab]) ? $requested_tab : $fallback;

		$total_sent = ('general' === $current_tab) ? $this->get_processed_orders_count() : 0;
		include COHETO_ORDERS_PLUGIN_DIR . 'admin/views/settings-page.php';
	}

	/**
	 * Count orders processed with WhatsApp without double-counting under HPOS sync.
	 *
	 * @return int
	 */
	private function get_processed_orders_count()
	{
		global $wpdb;

		$use_hpos = class_exists('\Automattic\WooCommerce\Utilities\OrderUtil')
			&& \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();

		if ($use_hpos) {
			$hpos_table = $wpdb->prefix . 'wc_orders_meta';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $hpos_table)) === $hpos_table) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				return (int) $wpdb->get_var(
					$wpdb->prepare(
						"SELECT COUNT(*) FROM `{$hpos_table}` WHERE meta_key = %s",
						'_coheto_orders_sent'
					)
				);
			}
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = %s",
				'_coheto_orders_sent'
			)
		);
	}

	// ─── Settings registration ─────────────────────────────────────────────────

	public function register_settings()
	{
		register_setting('coheto_orders_settings_group', 'coheto_orders_settings', array($this, 'sanitize_settings'));

		// Section 1 – WhatsApp
		add_settings_section('coheto_orders_whatsapp_section', __('WhatsApp Configuration', 'coheto-orders-chat'), array($this, 'section_whatsapp_callback'), 'coheto-orders-settings');
		add_settings_field('coheto_orders_phone', __('Store WhatsApp Number', 'coheto-orders-chat'), array($this, 'field_phone_callback'), 'coheto-orders-settings', 'coheto_orders_whatsapp_section');
		add_settings_field('coheto_orders_message', __('Message Template', 'coheto-orders-chat'), array($this, 'field_message_callback'), 'coheto-orders-settings', 'coheto_orders_whatsapp_section');

		// Section 2 – Redirect
		add_settings_section('coheto_orders_redirect_section', __('Redirect Settings', 'coheto-orders-chat'), array($this, 'section_redirect_callback'), 'coheto-orders-settings');
		add_settings_field('coheto_orders_enable_redirect', __('Auto Redirect', 'coheto-orders-chat'), array($this, 'field_enable_redirect_callback'), 'coheto-orders-settings', 'coheto_orders_redirect_section');
		add_settings_field('coheto_orders_redirect_delay', __('Redirect Delay (seconds)', 'coheto-orders-chat'), array($this, 'field_redirect_delay_callback'), 'coheto-orders-settings', 'coheto_orders_redirect_section');
		add_settings_field('coheto_orders_thankyou_title', __('Thank You Page Title', 'coheto-orders-chat'), array($this, 'field_thankyou_title_callback'), 'coheto-orders-settings', 'coheto_orders_redirect_section');
		add_settings_field('coheto_orders_thankyou_text', __('Thank You Page Message', 'coheto-orders-chat'), array($this, 'field_thankyou_text_callback'), 'coheto-orders-settings', 'coheto_orders_redirect_section');
		add_settings_field('coheto_orders_button_text', __('WhatsApp Button Text', 'coheto-orders-chat'), array($this, 'field_button_text_callback'), 'coheto-orders-settings', 'coheto_orders_redirect_section');
		add_settings_field('coheto_orders_countdown_text', __('Countdown Message', 'coheto-orders-chat'), array($this, 'field_countdown_text_callback'), 'coheto-orders-settings', 'coheto_orders_redirect_section');
		add_settings_field('coheto_orders_fallback_help_text', __('Fallback Help Text', 'coheto-orders-chat'), array($this, 'field_fallback_help_text_callback'), 'coheto-orders-settings', 'coheto_orders_redirect_section');
	}

	// ─── Sanitization ──────────────────────────────────────────────────────────

	public function sanitize_settings($input)
	{
		$existing      = get_option('coheto_orders_settings', array());
		$defaults      = Coheto_Orders_Core::get_default_settings(true);
		$country_codes = $this->get_country_codes();
		$sanitized     = array();

		if (!is_array($existing)) {
			$existing = array();
		}

		$raw_code = isset($input['phone_country_code']) ? sanitize_text_field(preg_replace('/[^0-9+]/', '', (string) $input['phone_country_code'])) : $defaults['phone_country_code'];
		if (!isset($country_codes[$raw_code])) {
			$raw_code = isset($existing['phone_country_code']) && isset($country_codes[$existing['phone_country_code']])
				? $existing['phone_country_code']
				: $defaults['phone_country_code'];
		}
		$sanitized['phone_country_code'] = $raw_code;

		$raw_phone                 = isset($input['phone_number']) ? (string) $input['phone_number'] : '';
		$sanitized['phone_number'] = sanitize_text_field(preg_replace('/[^0-9]/', '', $raw_phone));

		if (!empty($sanitized['phone_number'])) {
			$full = $sanitized['phone_country_code'] . $sanitized['phone_number'];
			if (!Coheto_Orders_WhatsApp::validate_phone($full)) {
				add_settings_error(
					'coheto_orders_settings',
					'coheto_orders_invalid_phone',
					sprintf(
						/* translators: %s: the phone number the user entered */
						__('The phone number "%s" is invalid. Please include a country code (e.g. +15551234567).', 'coheto-orders-chat'),
						esc_html($full)
					),
					'error'
				);

				// Preserve previous valid phone values instead of saving an invalid number.
				$sanitized['phone_country_code'] = isset($existing['phone_country_code']) ? $existing['phone_country_code'] : $defaults['phone_country_code'];
				$sanitized['phone_number']       = isset($existing['phone_number']) ? $existing['phone_number'] : '';
			}
		}

		$sanitized['message_template']     = isset($input['message_template']) ? sanitize_textarea_field($input['message_template']) : '';
		$sanitized['enable_redirect']      = (isset($input['enable_redirect']) && 'yes' === $input['enable_redirect']) ? 'yes' : 'no';
		// Keep the manual WhatsApp button always enabled on the order confirmation page.
		$sanitized['show_fallback_button'] = 'yes';

		if (isset($input['redirect_delay']) && '' !== trim((string) $input['redirect_delay'])) {
			$delay                       = absint($input['redirect_delay']);
			$sanitized['redirect_delay'] = ($delay >= 0 && $delay <= 20) ? $delay : $defaults['redirect_delay'];
		} else {
			$sanitized['redirect_delay'] = $defaults['redirect_delay'];
		}

		$sanitized['thankyou_title']     = isset($input['thankyou_title']) ? sanitize_text_field($input['thankyou_title']) : '';
		$sanitized['thankyou_text']      = isset($input['thankyou_text']) ? sanitize_textarea_field($input['thankyou_text']) : '';
		$sanitized['button_text']        = isset($input['button_text']) ? sanitize_text_field($input['button_text']) : '';
		$sanitized['countdown_text']     = isset($input['countdown_text']) ? sanitize_text_field($input['countdown_text']) : '';
		$sanitized['fallback_help_text'] = isset($input['fallback_help_text']) ? sanitize_text_field($input['fallback_help_text']) : '';

		return $sanitized;
	}

	// ─── Section callbacks ─────────────────────────────────────────────────────

	public function section_whatsapp_callback()
	{
		echo '<p>' . esc_html__('Configure your store WhatsApp number and the message sent to customers.', 'coheto-orders-chat') . '</p>';
	}

	public function section_redirect_callback()
	{
		echo '<p>' . esc_html__('Control how customers are redirected to WhatsApp after checkout.', 'coheto-orders-chat') . '</p>';
	}

	// ─── Field callbacks ───────────────────────────────────────────────────────

	public function field_phone_callback()
	{
		$settings     = Coheto_Orders_Core::get_instance()->get_settings();
		$country_code = $settings['phone_country_code'];
		$phone_number = $settings['phone_number'];
		?>
		<div class="coheto-orders-phone-field">
			<select name="coheto_orders_settings[phone_country_code]" id="coheto_orders_country_code" class="coheto-orders-country-select">
				<?php foreach ($this->get_country_codes() as $code => $label) : ?>
					<option value="<?php echo esc_attr($code); ?>" <?php selected($country_code, $code); ?>>
						<?php echo esc_html($label . ' (' . $code . ')'); ?>
					</option>
				<?php endforeach; ?>
			</select>
			<input type="text" id="coheto_orders_phone_number" name="coheto_orders_settings[phone_number]"
				value="<?php echo esc_attr($phone_number); ?>" placeholder="9876543210" class="regular-text">
		</div>
		<p class="description">
			<?php esc_html_e('Select your country and enter the number without the leading zero.', 'coheto-orders-chat'); ?>
			<?php if (!empty($phone_number)) : ?>
				<br><span id="coheto-orders-phone-preview" class="coheto-orders-phone-preview">
					<?php esc_html_e('Full number:', 'coheto-orders-chat'); ?>
					<strong><?php echo esc_html($country_code . $phone_number); ?></strong>
				</span>
			<?php else : ?>
				<br><span id="coheto-orders-phone-preview" class="coheto-orders-phone-preview"></span>
			<?php endif; ?>
		</p>
		<div class="coheto-orders-test-connection">
			<button type="button" id="coheto-orders-test-btn" class="button button-secondary">
				<?php esc_html_e('Test Connection', 'coheto-orders-chat'); ?>
			</button>
			<span id="coheto-orders-test-result" class="coheto-orders-test-result" style="display:none;"></span>
		</div>
		<?php
	}

	public function field_message_callback()
	{
		$settings = Coheto_Orders_Core::get_instance()->get_settings();
		$message  = $settings['message_template'];
		?>
		<textarea id="coheto_orders_message_template" name="coheto_orders_settings[message_template]" rows="6"
			class="large-text"><?php echo esc_textarea($message); ?></textarea>
		<p class="description">
			<?php esc_html_e('Available variables (will be sent to WhatsApp):', 'coheto-orders-chat'); ?><br>
			<code>{customer_name}</code> &nbsp;
			<code>{order_number}</code> &nbsp;
			<code>{order_total}</code> &nbsp;
			<code>{products}</code> &nbsp;
			<code>{billing_address}</code> &nbsp;
			<code>{shipping_address}</code> &nbsp;
			<code>{payment_method}</code><br>
			<?php esc_html_e('Tip: Wrap text in *asterisks* for bold formatting in WhatsApp.', 'coheto-orders-chat'); ?>
		</p>
		<div class="coheto-orders-message-preview">
			<p class="coheto-orders-preview-label"><strong><?php esc_html_e('Live Preview:', 'coheto-orders-chat'); ?></strong></p>
			<div id="coheto-orders-preview-box" class="coheto-orders-preview"><?php echo esc_html($message); ?></div>
		</div>
		<?php
	}

	public function field_enable_redirect_callback()
	{
		$settings = Coheto_Orders_Core::get_instance()->get_settings();
		$enabled  = $settings['enable_redirect'];
		?>
		<label>
			<input type="checkbox" name="coheto_orders_settings[enable_redirect]" value="yes" <?php checked('yes', $enabled); ?>>
			<?php esc_html_e('Automatically redirect customers to WhatsApp after order confirmation.', 'coheto-orders-chat'); ?>
		</label>
		<p class="description">
			<?php esc_html_e('The WhatsApp button is always visible on the order confirmation page. Uncheck this option if you prefer customers to open WhatsApp manually.', 'coheto-orders-chat'); ?>
		</p>
		<?php
	}

	public function field_redirect_delay_callback()
	{
		$settings = Coheto_Orders_Core::get_instance()->get_settings();
		$delay    = absint($settings['redirect_delay']);
		?>
		<input type="number" name="coheto_orders_settings[redirect_delay]" value="<?php echo esc_attr($delay); ?>" min="0" max="20"
			class="small-text">
		<p class="description">
			<?php esc_html_e('Seconds before the automatic redirect fires (0–20). Set to 0 for immediate redirect.', 'coheto-orders-chat'); ?>
		</p>
		<?php
	}

	public function field_thankyou_title_callback()
	{
		$settings = Coheto_Orders_Core::get_instance()->get_settings();
		$title    = $settings['thankyou_title'];
		?>
		<input type="text" name="coheto_orders_settings[thankyou_title]" value="<?php echo esc_attr($title); ?>"
			class="regular-text">
		<p class="description"><?php esc_html_e('Main title displayed on the redirect page.', 'coheto-orders-chat'); ?></p>
		<?php
	}

	public function field_thankyou_text_callback()
	{
		$settings = Coheto_Orders_Core::get_instance()->get_settings();
		$text     = $settings['thankyou_text'];
		?>
		<textarea name="coheto_orders_settings[thankyou_text]" rows="3"
			class="large-text"><?php echo esc_textarea($text); ?></textarea>
		<p class="description">
			<?php esc_html_e('Additional explanation text displayed under the title.', 'coheto-orders-chat'); ?></p>
		<?php
	}

	public function field_button_text_callback()
	{
		$settings = Coheto_Orders_Core::get_instance()->get_settings();
		$text     = $settings['button_text'];
		?>
		<input type="text" name="coheto_orders_settings[button_text]" value="<?php echo esc_attr($text); ?>" class="regular-text">
		<p class="description"><?php esc_html_e('Text displayed on the WhatsApp button.', 'coheto-orders-chat'); ?></p>
		<?php
	}

	public function field_countdown_text_callback()
	{
		$settings = Coheto_Orders_Core::get_instance()->get_settings();
		$text     = $settings['countdown_text'];
		?>
		<input type="text" name="coheto_orders_settings[countdown_text]" value="<?php echo esc_attr($text); ?>"
			class="regular-text">
		<p class="description">
			<?php
			/* translators: %s: placeholder token for the countdown number, leave %s unchanged */
			esc_html_e('Use %s for the countdown number.', 'coheto-orders-chat');
			?>
		</p>
		<?php
	}

	public function field_fallback_help_text_callback()
	{
		$settings = Coheto_Orders_Core::get_instance()->get_settings();
		$text     = $settings['fallback_help_text'];
		?>
		<input type="text" name="coheto_orders_settings[fallback_help_text]" value="<?php echo esc_attr($text); ?>"
			class="regular-text">
		<p class="description"><?php esc_html_e('Text shown under the button if auto-redirect fails.', 'coheto-orders-chat'); ?>
		</p>
		<?php
	}

	// ─── AJAX — Test Connection ─────────────────────────────────────────────────

	public function ajax_test_connection()
	{
		check_ajax_referer('coheto_orders_test_nonce', 'nonce');

		if (!current_user_can('manage_woocommerce')) {
			wp_send_json_error(__('Unauthorized.', 'coheto-orders-chat'));
		}

		$settings = Coheto_Orders_Core::get_instance()->get_settings();

		// Use the unsaved input values when provided so Quick Start works before saving.
		$country_code = isset($_POST['country_code'])
			? sanitize_text_field(preg_replace('/[^0-9+]/', '', (string) wp_unslash($_POST['country_code'])))
			: $settings['phone_country_code'];

		$phone_number = isset($_POST['phone_number'])
			? sanitize_text_field(preg_replace('/[^0-9]/', '', (string) wp_unslash($_POST['phone_number'])))
			: $settings['phone_number'];

		if (empty($phone_number)) {
			wp_send_json_error(__('Please enter a WhatsApp phone number first.', 'coheto-orders-chat'));
		}

		if (!empty($country_code) && strpos($country_code, '+') !== 0) {
			$country_code = '+' . $country_code;
		}

		$full_phone = $country_code . $phone_number;
		if (!Coheto_Orders_WhatsApp::validate_phone($full_phone)) {
			wp_send_json_error(
				sprintf(
					/* translators: %s: the phone number the user entered */
					__('The phone number "%s" is invalid. Please include a country code (e.g. +15551234567).', 'coheto-orders-chat'),
					$full_phone
				)
			);
		}

		$message  = __('Coheto Orders Chat - For WooCommerce test message: your WhatsApp connection is working correctly!', 'coheto-orders-chat');
		$test_url = Coheto_Orders_WhatsApp::build_url($full_phone, $message);

		wp_send_json_success(array('url' => $test_url));
	}

	// ─── Enqueue assets ────────────────────────────────────────────────────────

	public function enqueue_admin_scripts($hook)
	{
		if ('woocommerce_page_coheto-orders-settings' !== $hook) {
			return;
		}

		$css_rel  = 'admin/css/admin-styles.css';
		$css_path = COHETO_ORDERS_PLUGIN_DIR . $css_rel;
		$css_ver  = file_exists($css_path) ? COHETO_ORDERS_VERSION . '.' . filemtime($css_path) : COHETO_ORDERS_VERSION;

		$js_rel  = 'admin/js/admin-scripts.js';
		$js_path = COHETO_ORDERS_PLUGIN_DIR . $js_rel;
		$js_ver  = file_exists($js_path) ? COHETO_ORDERS_VERSION . '.' . filemtime($js_path) : COHETO_ORDERS_VERSION;

		wp_enqueue_style(
			'coheto-orders-admin',
			COHETO_ORDERS_PLUGIN_URL . $css_rel,
			array(),
			$css_ver
		);

		wp_enqueue_script(
			'coheto-orders-admin',
			COHETO_ORDERS_PLUGIN_URL . $js_rel,
			array(),
			$js_ver,
			true
		);

		wp_localize_script(
			'coheto-orders-admin',
			'cohetoOrdersAdmin',
			array(
				'ajaxUrl'         => admin_url('admin-ajax.php'),
				'nonce'           => wp_create_nonce('coheto_orders_test_nonce'),
				'fullNumberTxt'   => __('Full number:', 'coheto-orders-chat'),
				'testBtnTxt'      => __('Test Connection', 'coheto-orders-chat'),
				'testingTxt'      => __('Opening WhatsApp…', 'coheto-orders-chat'),
				'testSuccessTxt'  => __('WhatsApp opened in a new tab.', 'coheto-orders-chat'),
				'unknownErrorTxt' => __('Unknown error.', 'coheto-orders-chat'),
				'networkErrorTxt' => __('Network error. Please try again.', 'coheto-orders-chat'),
				'errorTxt'        => __('Error: ', 'coheto-orders-chat'),
				'sampleData'      => array(
					'customer_name'    => __('John Doe', 'coheto-orders-chat'),
					'order_number'     => '12345',
					'order_total'      => '$45.00',
					'products'         => __('Product A x2, Product B x1', 'coheto-orders-chat'),
					'billing_address'  => __('123 Main St, City', 'coheto-orders-chat'),
					'shipping_address' => __('123 Main St, City', 'coheto-orders-chat'),
					'payment_method'   => __('Credit Card', 'coheto-orders-chat'),
				),
			)
		);
	}

	// ─── Plugin action links ────────────────────────────────────────────────────

	public function add_action_links($links)
	{
		$settings_link = '<a href="' . esc_url(admin_url('admin.php?page=coheto-orders-settings')) . '">'
			. esc_html__('Settings', 'coheto-orders-chat') . '</a>';
		array_unshift($links, $settings_link);
		return $links;
	}

	// ─── Country Codes (unique keys only) ──────────────────────────────────────

	private function get_country_codes()
	{
		return array(
			'+93'   => __('Afghanistan', 'coheto-orders-chat'),
			'+355'  => __('Albania', 'coheto-orders-chat'),
			'+213'  => __('Algeria', 'coheto-orders-chat'),
			'+1684' => __('American Samoa', 'coheto-orders-chat'),
			'+376'  => __('Andorra', 'coheto-orders-chat'),
			'+244'  => __('Angola', 'coheto-orders-chat'),
			'+1264' => __('Anguilla', 'coheto-orders-chat'),
			'+1268' => __('Antigua and Barbuda', 'coheto-orders-chat'),
			'+54'   => __('Argentina', 'coheto-orders-chat'),
			'+374'  => __('Armenia', 'coheto-orders-chat'),
			'+297'  => __('Aruba', 'coheto-orders-chat'),
			'+61'   => __('Australia', 'coheto-orders-chat'),
			'+43'   => __('Austria', 'coheto-orders-chat'),
			'+994'  => __('Azerbaijan', 'coheto-orders-chat'),
			'+1242' => __('Bahamas', 'coheto-orders-chat'),
			'+973'  => __('Bahrain', 'coheto-orders-chat'),
			'+880'  => __('Bangladesh', 'coheto-orders-chat'),
			'+1246' => __('Barbados', 'coheto-orders-chat'),
			'+375'  => __('Belarus', 'coheto-orders-chat'),
			'+32'   => __('Belgium', 'coheto-orders-chat'),
			'+501'  => __('Belize', 'coheto-orders-chat'),
			'+229'  => __('Benin', 'coheto-orders-chat'),
			'+1441' => __('Bermuda', 'coheto-orders-chat'),
			'+975'  => __('Bhutan', 'coheto-orders-chat'),
			'+591'  => __('Bolivia', 'coheto-orders-chat'),
			'+387'  => __('Bosnia and Herzegovina', 'coheto-orders-chat'),
			'+267'  => __('Botswana', 'coheto-orders-chat'),
			'+55'   => __('Brazil', 'coheto-orders-chat'),
			'+246'  => __('British Indian Ocean Territory', 'coheto-orders-chat'),
			'+1284' => __('British Virgin Islands', 'coheto-orders-chat'),
			'+673'  => __('Brunei', 'coheto-orders-chat'),
			'+359'  => __('Bulgaria', 'coheto-orders-chat'),
			'+226'  => __('Burkina Faso', 'coheto-orders-chat'),
			'+257'  => __('Burundi', 'coheto-orders-chat'),
			'+855'  => __('Cambodia', 'coheto-orders-chat'),
			'+237'  => __('Cameroon', 'coheto-orders-chat'),
			'+1'    => __('Canada / USA', 'coheto-orders-chat'),
			'+238'  => __('Cape Verde', 'coheto-orders-chat'),
			'+1345' => __('Cayman Islands', 'coheto-orders-chat'),
			'+236'  => __('Central African Republic', 'coheto-orders-chat'),
			'+235'  => __('Chad', 'coheto-orders-chat'),
			'+56'   => __('Chile', 'coheto-orders-chat'),
			'+86'   => __('China', 'coheto-orders-chat'),
			'+57'   => __('Colombia', 'coheto-orders-chat'),
			'+269'  => __('Comoros', 'coheto-orders-chat'),
			'+242'  => __('Congo (Brazzaville)', 'coheto-orders-chat'),
			'+243'  => __('Congo (Kinshasa)', 'coheto-orders-chat'),
			'+682'  => __('Cook Islands', 'coheto-orders-chat'),
			'+506'  => __('Costa Rica', 'coheto-orders-chat'),
			'+385'  => __('Croatia', 'coheto-orders-chat'),
			'+53'   => __('Cuba', 'coheto-orders-chat'),
			'+599'  => __('Curaçao', 'coheto-orders-chat'),
			'+357'  => __('Cyprus', 'coheto-orders-chat'),
			'+420'  => __('Czech Republic', 'coheto-orders-chat'),
			'+45'   => __('Denmark', 'coheto-orders-chat'),
			'+253'  => __('Djibouti', 'coheto-orders-chat'),
			'+1767' => __('Dominica', 'coheto-orders-chat'),
			'+1809' => __('Dominican Republic', 'coheto-orders-chat'),
			'+593'  => __('Ecuador', 'coheto-orders-chat'),
			'+20'   => __('Egypt', 'coheto-orders-chat'),
			'+503'  => __('El Salvador', 'coheto-orders-chat'),
			'+240'  => __('Equatorial Guinea', 'coheto-orders-chat'),
			'+291'  => __('Eritrea', 'coheto-orders-chat'),
			'+372'  => __('Estonia', 'coheto-orders-chat'),
			'+251'  => __('Ethiopia', 'coheto-orders-chat'),
			'+500'  => __('Falkland Islands', 'coheto-orders-chat'),
			'+298'  => __('Faroe Islands', 'coheto-orders-chat'),
			'+679'  => __('Fiji', 'coheto-orders-chat'),
			'+358'  => __('Finland', 'coheto-orders-chat'),
			'+33'   => __('France', 'coheto-orders-chat'),
			'+594'  => __('French Guiana', 'coheto-orders-chat'),
			'+689'  => __('French Polynesia', 'coheto-orders-chat'),
			'+241'  => __('Gabon', 'coheto-orders-chat'),
			'+220'  => __('Gambia', 'coheto-orders-chat'),
			'+995'  => __('Georgia', 'coheto-orders-chat'),
			'+49'   => __('Germany', 'coheto-orders-chat'),
			'+233'  => __('Ghana', 'coheto-orders-chat'),
			'+350'  => __('Gibraltar', 'coheto-orders-chat'),
			'+30'   => __('Greece', 'coheto-orders-chat'),
			'+299'  => __('Greenland', 'coheto-orders-chat'),
			'+1473' => __('Grenada', 'coheto-orders-chat'),
			'+590'  => __('Guadeloupe / Saint Martin', 'coheto-orders-chat'),
			'+1671' => __('Guam', 'coheto-orders-chat'),
			'+502'  => __('Guatemala', 'coheto-orders-chat'),
			'+224'  => __('Guinea', 'coheto-orders-chat'),
			'+245'  => __('Guinea-Bissau', 'coheto-orders-chat'),
			'+592'  => __('Guyana', 'coheto-orders-chat'),
			'+509'  => __('Haiti', 'coheto-orders-chat'),
			'+504'  => __('Honduras', 'coheto-orders-chat'),
			'+852'  => __('Hong Kong', 'coheto-orders-chat'),
			'+36'   => __('Hungary', 'coheto-orders-chat'),
			'+354'  => __('Iceland', 'coheto-orders-chat'),
			'+91'   => __('India', 'coheto-orders-chat'),
			'+62'   => __('Indonesia', 'coheto-orders-chat'),
			'+98'   => __('Iran', 'coheto-orders-chat'),
			'+964'  => __('Iraq', 'coheto-orders-chat'),
			'+353'  => __('Ireland', 'coheto-orders-chat'),
			'+972'  => __('Israel', 'coheto-orders-chat'),
			'+39'   => __('Italy', 'coheto-orders-chat'),
			'+225'  => __('Ivory Coast', 'coheto-orders-chat'),
			'+1876' => __('Jamaica', 'coheto-orders-chat'),
			'+81'   => __('Japan', 'coheto-orders-chat'),
			'+962'  => __('Jordan', 'coheto-orders-chat'),
			'+7'    => __('Kazakhstan / Russia', 'coheto-orders-chat'),
			'+254'  => __('Kenya', 'coheto-orders-chat'),
			'+686'  => __('Kiribati', 'coheto-orders-chat'),
			'+383'  => __('Kosovo', 'coheto-orders-chat'),
			'+965'  => __('Kuwait', 'coheto-orders-chat'),
			'+996'  => __('Kyrgyzstan', 'coheto-orders-chat'),
			'+856'  => __('Laos', 'coheto-orders-chat'),
			'+371'  => __('Latvia', 'coheto-orders-chat'),
			'+961'  => __('Lebanon', 'coheto-orders-chat'),
			'+266'  => __('Lesotho', 'coheto-orders-chat'),
			'+231'  => __('Liberia', 'coheto-orders-chat'),
			'+218'  => __('Libya', 'coheto-orders-chat'),
			'+423'  => __('Liechtenstein', 'coheto-orders-chat'),
			'+370'  => __('Lithuania', 'coheto-orders-chat'),
			'+352'  => __('Luxembourg', 'coheto-orders-chat'),
			'+853'  => __('Macau', 'coheto-orders-chat'),
			'+389'  => __('North Macedonia', 'coheto-orders-chat'),
			'+261'  => __('Madagascar', 'coheto-orders-chat'),
			'+265'  => __('Malawi', 'coheto-orders-chat'),
			'+60'   => __('Malaysia', 'coheto-orders-chat'),
			'+960'  => __('Maldives', 'coheto-orders-chat'),
			'+223'  => __('Mali', 'coheto-orders-chat'),
			'+356'  => __('Malta', 'coheto-orders-chat'),
			'+692'  => __('Marshall Islands', 'coheto-orders-chat'),
			'+596'  => __('Martinique', 'coheto-orders-chat'),
			'+222'  => __('Mauritania', 'coheto-orders-chat'),
			'+230'  => __('Mauritius', 'coheto-orders-chat'),
			'+262'  => __('Réunion / Mayotte', 'coheto-orders-chat'),
			'+52'   => __('Mexico', 'coheto-orders-chat'),
			'+691'  => __('Micronesia', 'coheto-orders-chat'),
			'+373'  => __('Moldova', 'coheto-orders-chat'),
			'+377'  => __('Monaco', 'coheto-orders-chat'),
			'+976'  => __('Mongolia', 'coheto-orders-chat'),
			'+382'  => __('Montenegro', 'coheto-orders-chat'),
			'+1664' => __('Montserrat', 'coheto-orders-chat'),
			'+212'  => __('Morocco', 'coheto-orders-chat'),
			'+258'  => __('Mozambique', 'coheto-orders-chat'),
			'+95'   => __('Myanmar', 'coheto-orders-chat'),
			'+264'  => __('Namibia', 'coheto-orders-chat'),
			'+674'  => __('Nauru', 'coheto-orders-chat'),
			'+977'  => __('Nepal', 'coheto-orders-chat'),
			'+31'   => __('Netherlands', 'coheto-orders-chat'),
			'+687'  => __('New Caledonia', 'coheto-orders-chat'),
			'+64'   => __('New Zealand', 'coheto-orders-chat'),
			'+505'  => __('Nicaragua', 'coheto-orders-chat'),
			'+227'  => __('Niger', 'coheto-orders-chat'),
			'+234'  => __('Nigeria', 'coheto-orders-chat'),
			'+683'  => __('Niue', 'coheto-orders-chat'),
			'+672'  => __('Norfolk Island', 'coheto-orders-chat'),
			'+850'  => __('North Korea', 'coheto-orders-chat'),
			'+1670' => __('Northern Mariana Islands', 'coheto-orders-chat'),
			'+47'   => __('Norway', 'coheto-orders-chat'),
			'+968'  => __('Oman', 'coheto-orders-chat'),
			'+92'   => __('Pakistan', 'coheto-orders-chat'),
			'+680'  => __('Palau', 'coheto-orders-chat'),
			'+970'  => __('Palestine', 'coheto-orders-chat'),
			'+507'  => __('Panama', 'coheto-orders-chat'),
			'+675'  => __('Papua New Guinea', 'coheto-orders-chat'),
			'+595'  => __('Paraguay', 'coheto-orders-chat'),
			'+51'   => __('Peru', 'coheto-orders-chat'),
			'+63'   => __('Philippines', 'coheto-orders-chat'),
			'+48'   => __('Poland', 'coheto-orders-chat'),
			'+351'  => __('Portugal', 'coheto-orders-chat'),
			'+1787' => __('Puerto Rico', 'coheto-orders-chat'),
			'+974'  => __('Qatar', 'coheto-orders-chat'),
			'+40'   => __('Romania', 'coheto-orders-chat'),
			'+250'  => __('Rwanda', 'coheto-orders-chat'),
			'+290'  => __('Saint Helena', 'coheto-orders-chat'),
			'+1869' => __('Saint Kitts and Nevis', 'coheto-orders-chat'),
			'+1758' => __('Saint Lucia', 'coheto-orders-chat'),
			'+508'  => __('Saint Pierre and Miquelon', 'coheto-orders-chat'),
			'+1784' => __('Saint Vincent and the Grenadines', 'coheto-orders-chat'),
			'+685'  => __('Samoa', 'coheto-orders-chat'),
			'+378'  => __('San Marino', 'coheto-orders-chat'),
			'+239'  => __('São Tomé and Príncipe', 'coheto-orders-chat'),
			'+966'  => __('Saudi Arabia', 'coheto-orders-chat'),
			'+221'  => __('Senegal', 'coheto-orders-chat'),
			'+381'  => __('Serbia', 'coheto-orders-chat'),
			'+248'  => __('Seychelles', 'coheto-orders-chat'),
			'+232'  => __('Sierra Leone', 'coheto-orders-chat'),
			'+65'   => __('Singapore', 'coheto-orders-chat'),
			'+1721' => __('Sint Maarten', 'coheto-orders-chat'),
			'+421'  => __('Slovakia', 'coheto-orders-chat'),
			'+386'  => __('Slovenia', 'coheto-orders-chat'),
			'+677'  => __('Solomon Islands', 'coheto-orders-chat'),
			'+252'  => __('Somalia', 'coheto-orders-chat'),
			'+27'   => __('South Africa', 'coheto-orders-chat'),
			'+82'   => __('South Korea', 'coheto-orders-chat'),
			'+211'  => __('South Sudan', 'coheto-orders-chat'),
			'+34'   => __('Spain', 'coheto-orders-chat'),
			'+94'   => __('Sri Lanka', 'coheto-orders-chat'),
			'+249'  => __('Sudan', 'coheto-orders-chat'),
			'+597'  => __('Suriname', 'coheto-orders-chat'),
			'+268'  => __('Eswatini', 'coheto-orders-chat'),
			'+46'   => __('Sweden', 'coheto-orders-chat'),
			'+41'   => __('Switzerland', 'coheto-orders-chat'),
			'+963'  => __('Syria', 'coheto-orders-chat'),
			'+886'  => __('Taiwan', 'coheto-orders-chat'),
			'+992'  => __('Tajikistan', 'coheto-orders-chat'),
			'+255'  => __('Tanzania', 'coheto-orders-chat'),
			'+66'   => __('Thailand', 'coheto-orders-chat'),
			'+670'  => __('Timor-Leste', 'coheto-orders-chat'),
			'+228'  => __('Togo', 'coheto-orders-chat'),
			'+690'  => __('Tokelau', 'coheto-orders-chat'),
			'+676'  => __('Tonga', 'coheto-orders-chat'),
			'+1868' => __('Trinidad and Tobago', 'coheto-orders-chat'),
			'+216'  => __('Tunisia', 'coheto-orders-chat'),
			'+90'   => __('Turkey', 'coheto-orders-chat'),
			'+993'  => __('Turkmenistan', 'coheto-orders-chat'),
			'+1649' => __('Turks and Caicos Islands', 'coheto-orders-chat'),
			'+688'  => __('Tuvalu', 'coheto-orders-chat'),
			'+256'  => __('Uganda', 'coheto-orders-chat'),
			'+380'  => __('Ukraine', 'coheto-orders-chat'),
			'+971'  => __('United Arab Emirates', 'coheto-orders-chat'),
			'+44'   => __('United Kingdom', 'coheto-orders-chat'),
			'+598'  => __('Uruguay', 'coheto-orders-chat'),
			'+1340' => __('US Virgin Islands', 'coheto-orders-chat'),
			'+998'  => __('Uzbekistan', 'coheto-orders-chat'),
			'+678'  => __('Vanuatu', 'coheto-orders-chat'),
			'+58'   => __('Venezuela', 'coheto-orders-chat'),
			'+84'   => __('Vietnam', 'coheto-orders-chat'),
			'+681'  => __('Wallis and Futuna', 'coheto-orders-chat'),
			'+967'  => __('Yemen', 'coheto-orders-chat'),
			'+260'  => __('Zambia', 'coheto-orders-chat'),
			'+263'  => __('Zimbabwe', 'coheto-orders-chat'),
		);
	}
}
