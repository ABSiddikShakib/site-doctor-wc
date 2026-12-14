<?php
/**
 * Export view.
 *
 * @package Site_Doctor_WC
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$export_nonce = wp_create_nonce( 'sdwc_export' );
?>
<div class="wrap sdwc-wrap">
	<h1><?php esc_html_e( 'Export Report', 'site-doctor-wc' ); ?></h1>
	<p><?php esc_html_e( 'Download a report of the latest scan, formatted so you can send it to a client.', 'site-doctor-wc' ); ?></p>
	<?php if ( ! $scan ) : ?>
		<p><?php esc_html_e( 'No scan has run yet. Run a scan from the Dashboard first.', 'site-doctor-wc' ); ?></p>
	<?php else : ?>
		<p>
			<a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=site-doctor-wc-export&format=html&_wpnonce=' . $export_nonce ) ); ?>"><?php esc_html_e( 'Download HTML report (printable to PDF)', 'site-doctor-wc' ); ?></a>
			<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=site-doctor-wc-export&format=json&_wpnonce=' . $export_nonce ) ); ?>"><?php esc_html_e( 'Download JSON report', 'site-doctor-wc' ); ?></a>
		</p>
		<p><?php esc_html_e( 'PDF: open the HTML report in your browser and choose “Save as PDF” from the print dialog.', 'site-doctor-wc' ); ?></p>
	<?php endif; ?>
</div>
