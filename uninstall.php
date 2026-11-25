<?php
/**
 * Uninstall Coheto Orders Chat - For WooCommerce
 *
 * @package Coheto_Orders_Chat
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
	exit;
}

// Delete plugin options.
delete_option('coheto_orders_settings');

global $wpdb;
$meta_like = $wpdb->esc_like('_coheto_orders_') . '%';

// Delete order meta — classic postmeta table.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s",
		$meta_like
	)
);

// Delete order meta — HPOS wc_orders_meta table (if it exists).
$hpos_table = $wpdb->prefix . 'wc_orders_meta';
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $hpos_table)) === $hpos_table) {
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM `{$hpos_table}` WHERE meta_key LIKE %s",
			$meta_like
		)
	);
}
