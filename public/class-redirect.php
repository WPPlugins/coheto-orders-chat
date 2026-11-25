<?php
/**
 * Redirect Class — Render WhatsApp UI on the order-received page.
 *
 * @package Coheto_Orders_Chat
 * @since   1.0.0
 */

if (!defined('ABSPATH')) {
	exit;
}

class Coheto_Orders_Redirect
{

	/** @var Coheto_Orders_Redirect|null */
	private static $instance = null;

	public static function get_instance()
	{
		if (null === self::$instance) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Render the WhatsApp redirect UI.
	 *
	 * @param int        $order_id
	 * @param bool       $is_first_visit
	 * @param array|null $data Precomputed WhatsApp payload (optional).
	 */
	public function render_redirect($order_id, $is_first_visit = true, $data = null)
	{
		if (null === $data) {
			$data = Coheto_Orders_WhatsApp::get_whatsapp_data($order_id);
		}
		if (!$data || empty($data['url'])) {
			return;
		}

		$settings        = Coheto_Orders_Core::get_instance()->get_settings();
		$enable_redirect = $settings['enable_redirect'];
		$redirect_delay  = absint($settings['redirect_delay']);

		$this->output_redirect_html($data, $settings, $enable_redirect, $redirect_delay, $is_first_visit);
	}

	/**
	 * Output the redirect HTML block.
	 *
	 * @param array  $data
	 * @param array  $settings
	 * @param string $enable_redirect
	 * @param int    $redirect_delay
	 * @param bool   $is_first_visit
	 */
	private function output_redirect_html($data, $settings, $enable_redirect, $redirect_delay, $is_first_visit)
	{
		$defaults = Coheto_Orders_Core::get_default_settings(true);

		$title         = isset($settings['thankyou_title']) ? trim((string) $settings['thankyou_title']) : $defaults['thankyou_title'];
		$text          = isset($settings['thankyou_text']) ? trim((string) $settings['thankyou_text']) : $defaults['thankyou_text'];
		$btn_text      = !empty($settings['button_text']) ? $settings['button_text'] : $defaults['button_text'];
		$countdown_txt = !empty($settings['countdown_text']) ? $settings['countdown_text'] : $defaults['countdown_text'];
		$fallback_txt  = isset($settings['fallback_help_text']) ? trim((string) $settings['fallback_help_text']) : $defaults['fallback_help_text'];

		$countdown_html = str_replace(
			'%s',
			'<span id="coheto-orders-countdown">' . esc_html((string) $redirect_delay) . '</span>',
			esc_html($countdown_txt)
		);
		?>
		<div class="coheto-orders-redirect-container">

			<?php if ('yes' === $enable_redirect && $is_first_visit) : ?>
				<div class="coheto-orders-redirect-notice">
					<div class="coheto-orders-redirect-icon">
						<?php echo Coheto_Orders_WhatsApp::get_icon_svg(48, '#25D366'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					</div>
					<?php if ('' !== $title) : ?>
						<h3><?php echo esc_html($title); ?></h3>
					<?php endif; ?>
					<?php if ($redirect_delay > 0) : ?>
						<p class="coheto-orders-redirect-countdown">
							<?php echo wp_kses($countdown_html, array('span' => array('id' => array()))); ?>
						</p>
					<?php endif; ?>
					<?php if ('' !== $text) : ?>
						<p class="coheto-orders-redirect-description"><?php echo esc_html($text); ?></p>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<div class="coheto-orders-fallback-button">
				<?php echo Coheto_Orders_WhatsApp::get_button_html($data['url'], $btn_text); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<?php if ('yes' === $enable_redirect && $is_first_visit && '' !== $fallback_txt) : ?>
					<p class="coheto-orders-fallback-help"><?php echo esc_html($fallback_txt); ?></p>
				<?php endif; ?>
			</div>

			<div id="coheto-orders-redirect-data"
				data-url="<?php echo esc_url($data['url']); ?>"
				data-custom-url="<?php echo esc_attr(!empty($data['is_custom_url']) ? 'yes' : 'no'); ?>"
				data-phone="<?php echo esc_attr($data['phone_digits']); ?>"
				data-message-raw="<?php echo esc_attr(rawurlencode($data['message'])); ?>"
				data-auto-redirect="<?php echo esc_attr($enable_redirect); ?>"
				data-first-visit="<?php echo esc_attr($is_first_visit ? 'yes' : 'no'); ?>"
				data-delay="<?php echo esc_attr((string) $redirect_delay); ?>"
				style="display:none;">
			</div>

		</div>
		<?php
	}
}
