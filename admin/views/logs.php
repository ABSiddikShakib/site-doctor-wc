<?php
/**
 * Logs view.
 *
 * @package Site_Doctor_WC
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap sdwc-wrap">
	<h1><?php esc_html_e( 'Error Logs', 'site-doctor-wc' ); ?></h1>
	<form method="get" class="sdwc-filters">
		<input type="hidden" name="page" value="site-doctor-wc-logs">
		<label for="sdwc-log-search"><?php esc_html_e( 'Search', 'site-doctor-wc' ); ?></label>
		<input type="search" id="sdwc-log-search" name="s" value="<?php echo esc_attr( $search ); ?>">
		<button type="submit" class="button"><?php esc_html_e( 'Search', 'site-doctor-wc' ); ?></button>
		<button type="button" class="button" id="sdwc-clear-log"><?php esc_html_e( 'Clear log', 'site-doctor-wc' ); ?></button>
		<span id="sdwc-clear-log-result" aria-live="polite"></span>
	</form>
	<p><?php esc_html_e( 'Showing the most recent 500 matching lines (newest first). Secrets are masked.', 'site-doctor-wc' ); ?></p>
	<pre class="sdwc-log" tabindex="0"><?php
	foreach ( $lines as $line ) {
		echo esc_html( sdwc_mask_secrets( $line ) ) . "\n";
	}
	?></pre>
</div>
