<?php
/**
 * Admin view — Unified Settings Page (Core + Extensible Tabs for Pro).
 *
 * @package Coheto_Orders_Chat
 * @since   1.0.0
 */

if (!defined('ABSPATH')) {
	exit;
}

$wa_icon    = Coheto_Orders_WhatsApp::get_icon_svg(28, '#25D366', 'vertical-align:middle');
$has_pro    = class_exists('Coheto_Orders_Pro_Core');
$page_title = $has_pro
	? __('Coheto Orders Chat Pro - For WooCommerce', 'coheto-orders-chat')
	: __('Coheto Orders Chat - For WooCommerce', 'coheto-orders-chat');
?>
<div class="wrap coheto-orders-settings-wrap">

	<h1>
		<?php echo $wa_icon; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		<span><?php echo esc_html($page_title); ?></span>
		<?php
		/**
		 * Render optional badges next to the settings page heading (e.g. PRO badge).
		 *
		 * @since 1.1.0
		 */
		do_action('coheto_orders_admin_header_badges');
		?>
	</h1>

	<?php settings_errors(); ?>

	<?php if (isset($tabs) && is_array($tabs) && count($tabs) > 1) : ?>
		<nav class="nav-tab-wrapper coheto-orders-nav-tabs" aria-label="<?php esc_attr_e('WhatsApp Orders Settings Sections', 'coheto-orders-chat'); ?>">
			<?php foreach ($tabs as $tab_slug => $tab_label) : ?>
				<?php
				$tab_url = add_query_arg(
					array(
						'page' => 'coheto-orders-settings',
						'tab'  => $tab_slug,
					),
					admin_url('admin.php')
				);
				$is_active = ($current_tab === $tab_slug);
				?>
				<a href="<?php echo esc_url($tab_url); ?>" class="nav-tab <?php echo $is_active ? 'nav-tab-active' : ''; ?>">
					<?php echo esc_html($tab_label); ?>
				</a>
			<?php endforeach; ?>
		</nav>
	<?php endif; ?>

	<?php if ('general' === $current_tab) : ?>

		<div class="coheto-orders-settings-container">

			<!-- Main form -->
			<div class="coheto-orders-settings-main">
				<form method="post" action="options.php">
					<?php
					settings_fields('coheto_orders_settings_group');
					do_settings_sections('coheto-orders-settings');
					submit_button(__('Save Settings', 'coheto-orders-chat'));
					?>
				</form>
			</div>

			<!-- Sidebar -->
			<div class="coheto-orders-settings-sidebar">

				<!-- Quick Start -->
				<div class="coheto-orders-sidebar-box">
					<h3><?php esc_html_e('Quick Start', 'coheto-orders-chat'); ?></h3>
					<ol class="coheto-orders-checklist">
						<li><?php esc_html_e('Select your country and enter your WhatsApp number.', 'coheto-orders-chat'); ?></li>
						<li><?php esc_html_e('Customize the message template with the available variables.', 'coheto-orders-chat'); ?></li>
						<li><?php esc_html_e('Click "Test Connection" to verify everything works.', 'coheto-orders-chat'); ?></li>
						<li><?php esc_html_e('Save settings and place a test order.', 'coheto-orders-chat'); ?></li>
					</ol>
				</div>

				<!-- Stats (HPOS-compatible) -->
				<?php if (!empty($total_sent) && $total_sent > 0) : ?>
					<div class="coheto-orders-sidebar-box coheto-orders-stats">
						<h3><?php esc_html_e('Statistics', 'coheto-orders-chat'); ?></h3>
						<div class="coheto-orders-stat-item">
							<span class="coheto-orders-stat-number"><?php echo esc_html((string) $total_sent); ?></span>
							<span class="coheto-orders-stat-label"><?php esc_html_e('Orders processed with WhatsApp', 'coheto-orders-chat'); ?></span>
						</div>
					</div>
				<?php endif; ?>

				<!-- Support & Docs (SoftCoheto) -->
				<div class="coheto-orders-sidebar-box">
					<h3><?php esc_html_e('Need Help?', 'coheto-orders-chat'); ?></h3>
					<p style="font-size:13px;">
						<?php esc_html_e('Visit SoftCoheto for documentation, support, and Pro add-on details.', 'coheto-orders-chat'); ?>
					</p>
					<div class="coheto-orders-sidebar-actions">
						<a href="<?php echo esc_url(COHETO_ORDERS_DOCS_URL); ?>" class="button" target="_blank"
							rel="noopener noreferrer">
							<?php esc_html_e('Documentation', 'coheto-orders-chat'); ?>
						</a>
						<?php if (!$has_pro) : ?>
							<a href="<?php echo esc_url(defined('COHETO_ORDERS_PRO_URL') ? COHETO_ORDERS_PRO_URL : COHETO_ORDERS_SITE_URL); ?>" class="button button-primary" target="_blank"
								rel="noopener noreferrer">
								<?php esc_html_e('Get Pro', 'coheto-orders-chat'); ?>
							</a>
						<?php endif; ?>
					</div>
				</div>

			</div><!-- /.coheto-orders-settings-sidebar -->

		</div><!-- /.coheto-orders-settings-container -->

	<?php else : ?>

		<?php
		/**
		 * Render the content of a custom registered admin tab (used by Pro / add-ons).
		 *
		 * @since 1.1.0
		 *
		 * @param string $current_tab Active tab slug.
		 */
		do_action('coheto_orders_render_admin_tab', $current_tab);
		?>

	<?php endif; ?>

</div><!-- /.wrap -->
