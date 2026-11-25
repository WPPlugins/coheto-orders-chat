<?php
/**
 * Order Handler Class — Extract Order Data.
 *
 * @package Coheto_Orders_Chat
 * @since   1.0.0
 */

if (!defined('ABSPATH')) {
	exit;
}

class Coheto_Orders_Order_Handler
{

	/**
	 * Get order data.
	 *
	 * @param int $order_id
	 * @return array|null
	 */
	public static function get_order_data($order_id)
	{
		$order = wc_get_order($order_id);

		if (!$order) {
			return null;
		}

		$date_created = $order->get_date_created();

		return array(
			'order_id'         => $order_id,
			'order_number'     => $order->get_order_number(),
			'customer_name'    => self::get_customer_name($order),
			'customer_email'   => $order->get_billing_email(),
			'customer_phone'   => $order->get_billing_phone(),
			'billing_address'  => self::get_billing_address($order),
			'shipping_address' => self::get_shipping_address($order),
			'products'         => self::get_products_list($order),
			'products_simple'  => self::get_products_simple($order),
			'subtotal'         => $order->get_subtotal(),
			'total'            => $order->get_total(),
			'order_total'      => wc_price($order->get_total(), array('currency' => $order->get_currency())),
			'currency'         => $order->get_currency(),
			'payment_method'   => $order->get_payment_method_title(),
			'status'           => $order->get_status(),
			'created_date'     => $date_created ? $date_created->date('Y-m-d H:i:s') : '',
		);
	}

	/**
	 * Get customer full name.
	 *
	 * @param WC_Order $order
	 * @return string
	 */
	private static function get_customer_name($order)
	{
		return trim($order->get_billing_first_name() . ' ' . $order->get_billing_last_name());
	}

	/**
	 * Get formatted billing address.
	 *
	 * @param WC_Order $order
	 * @return string
	 */
	private static function get_billing_address($order)
	{
		$parts = array_filter(
			array(
				$order->get_billing_address_1(),
				$order->get_billing_address_2(),
				$order->get_billing_city(),
				$order->get_billing_state(),
				$order->get_billing_postcode(),
				$order->get_billing_country(),
			)
		);
		return implode(', ', $parts);
	}

	/**
	 * Get formatted shipping address.
	 *
	 * @param WC_Order $order
	 * @return string
	 */
	private static function get_shipping_address($order)
	{
		$parts = array_filter(
			array(
				$order->get_shipping_address_1(),
				$order->get_shipping_address_2(),
				$order->get_shipping_city(),
				$order->get_shipping_state(),
				$order->get_shipping_postcode(),
				$order->get_shipping_country(),
			)
		);
		return implode(', ', $parts);
	}

	/**
	 * Get detailed products list (available for extension filters).
	 *
	 * @param WC_Order $order
	 * @return array
	 */
	private static function get_products_list($order)
	{
		$products = array();
		foreach ($order->get_items() as $item) {
			$product    = $item->get_product();
			$products[] = array(
				'name'     => $item->get_name(),
				'quantity' => $item->get_quantity(),
				'price'    => $product ? $product->get_price() : 0,
				'total'    => $item->get_total(),
				'sku'      => $product ? $product->get_sku() : '',
			);
		}
		return $products;
	}

	/**
	 * Get compact comma-separated products string.
	 *
	 * @param WC_Order $order
	 * @return string
	 */
	private static function get_products_simple($order)
	{
		$items = array();
		foreach ($order->get_items() as $item) {
			$items[] = sprintf('%s x%d', $item->get_name(), $item->get_quantity());
		}
		return implode(', ', $items);
	}

	/**
	 * Format order data for WhatsApp message.
	 *
	 * @param array  $order_data
	 * @param string $template
	 * @return string
	 */
	public static function format_message($order_data, $template)
	{
		$template = str_replace(array("\r\n", "\r"), "\n", (string) $template);

		$replacements = array(
			'{customer_name}'    => html_entity_decode(wp_strip_all_tags((string) $order_data['customer_name']), ENT_QUOTES, 'UTF-8'),
			'{order_number}'     => wp_strip_all_tags((string) $order_data['order_number']),
			'{order_total}'      => html_entity_decode(wp_strip_all_tags((string) $order_data['order_total']), ENT_QUOTES, 'UTF-8'),
			'{products}'         => html_entity_decode(wp_strip_all_tags((string) $order_data['products_simple']), ENT_QUOTES, 'UTF-8'),
			'{billing_address}'  => html_entity_decode(wp_strip_all_tags((string) $order_data['billing_address']), ENT_QUOTES, 'UTF-8'),
			'{shipping_address}' => html_entity_decode(wp_strip_all_tags((string) $order_data['shipping_address']), ENT_QUOTES, 'UTF-8'),
			'{payment_method}'   => html_entity_decode(wp_strip_all_tags((string) $order_data['payment_method']), ENT_QUOTES, 'UTF-8'),
		);

		$message = str_replace(array_keys($replacements), array_values($replacements), $template);

		/**
		 * Filter the formatted WhatsApp message before URL encoding.
		 *
		 * @since 1.0.0
		 *
		 * @param string $message    Formatted message text.
		 * @param array  $order_data Extracted order data.
		 */
		return apply_filters('coheto_orders_whatsapp_message', $message, $order_data);
	}
}
