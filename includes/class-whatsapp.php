<?php
/**
 * WhatsApp Class — Generate WhatsApp URLs & UI Components.
 *
 * @package Coheto_Orders_Chat
 * @since   1.0.0
 */

if (!defined('ABSPATH')) {
	exit;
}

class Coheto_Orders_WhatsApp
{

	/**
	 * Generate WhatsApp URL for an order.
	 *
	 * @param int $order_id
	 * @return string|null
	 */
	public static function generate_url($order_id)
	{
		$data = self::get_whatsapp_data($order_id);
		return $data ? $data['url'] : null;
	}

	/**
	 * Get complete WhatsApp payload (phone, message, URL, order data) for an order.
	 *
	 * @param int $order_id
	 * @return array|null
	 */
	public static function get_whatsapp_data($order_id)
	{
		$settings = Coheto_Orders_Core::get_instance()->get_settings();
		$phone    = self::get_full_phone_number($settings);
		if (!$phone) {
			return null;
		}

		$order_data = Coheto_Orders_Order_Handler::get_order_data($order_id);
		if (!$order_data) {
			return null;
		}

		$template    = isset($settings['message_template']) ? $settings['message_template'] : '';
		$message     = Coheto_Orders_Order_Handler::format_message($order_data, $template);
		$default_url = self::build_url($phone, $message);

		/**
		 * Filter the final WhatsApp URL for an order.
		 *
		 * @since 1.0.0
		 *
		 * @param string $url        Generated WhatsApp deep-link URL.
		 * @param int    $order_id   WooCommerce order ID.
		 * @param array  $order_data Extracted order data.
		 */
		$filtered_url = apply_filters('coheto_orders_whatsapp_url', $default_url, $order_id, $order_data);

		return array(
			'phone'         => $phone,
			'phone_digits'  => preg_replace('/[^0-9]/', '', (string) $phone),
			'message'       => $message,
			'url'           => $filtered_url,
			'is_custom_url' => ($filtered_url !== $default_url),
			'order_data'    => $order_data,
		);
	}

	/**
	 * Build a full E.164 phone number from settings.
	 *
	 * @param array $settings
	 * @return string|null
	 */
	private static function get_full_phone_number($settings)
	{
		$country_code = isset($settings['phone_country_code']) ? $settings['phone_country_code'] : '';
		$phone_number = isset($settings['phone_number']) ? $settings['phone_number'] : '';

		if (empty($phone_number)) {
			return null;
		}

		$country_code = preg_replace('/[^0-9+]/', '', $country_code);
		$phone_number = preg_replace('/[^0-9]/', '', $phone_number);

		if (!empty($country_code) && strpos($country_code, '+') !== 0) {
			$country_code = '+' . $country_code;
		}

		/**
		 * Filter the destination WhatsApp phone number.
		 *
		 * @since 1.0.0
		 *
		 * @param string $phone    Full E.164 phone number.
		 * @param array  $settings Plugin settings.
		 */
		return apply_filters('coheto_orders_whatsapp_phone', $country_code . $phone_number, $settings);
	}

	/**
	 * Build the WhatsApp deep-link URL using digits-only phone parameter.
	 *
	 * @param string $phone
	 * @param string $message
	 * @return string
	 */
	public static function build_url($phone, $message)
	{
		$phone_digits = preg_replace('/[^0-9]/', '', (string) $phone);
		$base_url     = wp_is_mobile()
			? 'https://api.whatsapp.com/send'
			: 'https://web.whatsapp.com/send';

		return $base_url . '?phone=' . rawurlencode($phone_digits) . '&text=' . rawurlencode((string) $message);
	}

	/**
	 * Validate E.164 phone format (+ followed by 7 to 15 digits, first digit 1–9).
	 *
	 * @param string $phone
	 * @return bool
	 */
	public static function validate_phone($phone)
	{
		$clean = preg_replace('/[^0-9+]/', '', (string) $phone);
		return (bool) preg_match('/^\+[1-9]\d{6,14}$/', $clean);
	}

	/**
	 * Return an inline WhatsApp SVG icon.
	 *
	 * @param int    $size  Width and height in pixels.
	 * @param string $fill  SVG fill color.
	 * @param string $style Optional inline CSS style attribute.
	 * @return string
	 */
	public static function get_icon_svg($size = 20, $fill = 'currentColor', $style = '')
	{
		$size       = absint($size);
		$style_attr = '' !== $style ? ' style="' . esc_attr($style) . '"' : '';

		return '<svg width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="' . esc_attr($fill) . '"' . $style_attr . ' aria-hidden="true">'
			. '<path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413Z"/>'
			. '</svg>';
	}

	/**
	 * Return WhatsApp button HTML.
	 *
	 * @param string      $url
	 * @param string|null $text
	 * @return string
	 */
	public static function get_button_html($url, $text = null)
	{
		if (empty($text)) {
			$text = __('Contact us on WhatsApp', 'coheto-orders-chat');
		}

		$html = sprintf(
			'<a href="%s" class="coheto-orders-whatsapp-button" target="_blank" rel="noopener noreferrer">%s<span>%s</span></a>',
			esc_url($url),
			self::get_icon_svg(20, 'currentColor'),
			esc_html($text)
		);

		/**
		 * Filter the rendered WhatsApp button HTML.
		 *
		 * @since 1.0.0
		 *
		 * @param string $html Button markup.
		 * @param string $url  WhatsApp URL.
		 * @param string $text Button label.
		 */
		return apply_filters('coheto_orders_button_html', $html, $url, $text);
	}
}
