<?php
/**
 * WooCommerce view.
 *
 * @package Site_Doctor_WC
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap sdwc-wrap">
	<h1><?php esc_html_e( 'WooCommerce', 'site-doctor-wc' ); ?></h1>
	<?php if ( ! sdwc_woocommerce_active() ) : ?>
		<div class="notice notice-warning"><p><?php esc_html_e( 'WooCommerce is not active. WooCommerce modules are disabled until it is installed and activated.', 'site-doctor-wc' ); ?></p></div>
	<?php else : ?>
		<p><?php /* translators: %s: WooCommerce version. */ printf( esc_html__( 'WooCommerce %s is active.', 'site-doctor-wc' ), esc_html( defined( 'WC_VERSION' ) ? WC_VERSION : '' ) ); ?></p>
		<h2><?php esc_html_e( 'Checkout test summary', 'site-doctor-wc' ); ?></h2>
		<ul>
			<li><?php esc_html_e( 'Checkout page:', 'site-doctor-wc' ); ?> <a href="<?php echo esc_url( function_exists( 'wc_get_checkout_url' ) ? wc_get_checkout_url() : home_url() ); ?>" target="_blank" rel="noopener"><?php echo esc_url( function_exists( 'wc_get_checkout_url' ) ? wc_get_checkout_url() : '' ); ?></a></li>
			<li><?php esc_html_e( 'Shop page:', 'site-doctor-wc' ); ?> <?php echo esc_html( get_permalink( function_exists( 'wc_get_page_id' ) ? wc_get_page_id( 'shop' ) : 0 ) ); ?></li>
			<li><?php esc_html_e( 'Payment gateways enabled:', 'site-doctor-wc' ); ?> <?php echo esc_html( implode( ', ', array_keys( function_exists( 'WC' ) ? WC()->payment_gateways()->get_available_payment_gateways() : array() ) ) ); ?></li>
		</ul>
		<p><button type="button" class="button" id="sdwc-test-email"><?php esc_html_e( 'Send test email (wp_mail)', 'site-doctor-wc' ); ?></button> <span id="sdwc-test-email-result" aria-live="polite"></span></p>
		<h2><?php esc_html_e( 'WooCommerce issues', 'site-doctor-wc' ); ?></h2>
		<?php if ( empty( $woo_issues ) ) : ?>
			<p><?php esc_html_e( 'No WooCommerce issues found in the latest scan.', 'site-doctor-wc' ); ?></p>
		<?php else : ?>
			<table class="widefat striped">
				<thead><tr><th scope="col"><?php esc_html_e( 'Severity', 'site-doctor-wc' ); ?></th><th scope="col"><?php esc_html_e( 'Issue', 'site-doctor-wc' ); ?></th><th scope="col"><?php esc_html_e( 'Module', 'site-doctor-wc' ); ?></th></tr></thead>
				<tbody>
					<?php foreach ( $woo_issues as $issue ) : ?>
						<tr>
							<td><span class="sdwc-sev sdwc-sev-<?php echo esc_attr( $issue['severity'] ); ?>"><?php echo esc_html( ucfirst( $issue['severity'] ) ); ?></span></td>
							<td><strong><?php echo esc_html( $issue['title'] ); ?></strong><br><?php echo esc_html( $issue['description'] ); ?></td>
							<td><?php echo esc_html( $issue['module'] ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
		<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=site-doctor-wc-issues&module=woocommerce-core' ) ); ?>"><?php esc_html_e( 'See all WooCommerce issues', 'site-doctor-wc' ); ?></a> · <a href="<?php echo esc_url( admin_url( 'admin.php?page=wc-status' ) ); ?>"><?php esc_html_e( 'WooCommerce Status', 'site-doctor-wc' ); ?></a></p>
	<?php endif; ?>
</div>
