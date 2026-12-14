<?php
/**
 * Dashboard view.
 *
 * @package Site_Doctor_WC
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap sdwc-wrap">
	<h1><?php esc_html_e( 'Site Doctor', 'site-doctor-wc' ); ?></h1>
	<p><?php esc_html_e( 'One click runs a full scan. Every issue gets a severity, an explanation, the likely cause, and numbered fix steps.', 'site-doctor-wc' ); ?></p>

	<div class="sdwc-score-card">
		<?php if ( null !== $score ) : ?>
			<div class="sdwc-score" aria-label="<?php /* translators: %d: health score. */ echo esc_attr( sprintf( __( 'Health score %d out of 100', 'site-doctor-wc' ), $score ) ); ?>"><?php echo (int) $score; ?><span>/100</span></div>
			<p>
				<?php
				if ( $score >= 90 ) {
					esc_html_e( 'Healthy — keep it up.', 'site-doctor-wc' );
				} elseif ( $score >= 70 ) {
					esc_html_e( 'Fair — a few things need attention.', 'site-doctor-wc' );
				} elseif ( $score >= 50 ) {
					esc_html_e( 'Poor — fix the high-severity issues soon.', 'site-doctor-wc' );
				} else {
					esc_html_e( 'Critical — fix the critical issues now.', 'site-doctor-wc' );
				}
				?>
			</p>
			<ul class="sdwc-counts">
				<li><span class="sdwc-sev sdwc-sev-critical"><?php esc_html_e( 'Critical', 'site-doctor-wc' ); ?></span> <?php echo (int) $scan['critical_count']; ?></li>
				<li><span class="sdwc-sev sdwc-sev-high"><?php esc_html_e( 'High', 'site-doctor-wc' ); ?></span> <?php echo (int) $scan['high_count']; ?></li>
				<li><span class="sdwc-sev sdwc-sev-medium"><?php esc_html_e( 'Medium', 'site-doctor-wc' ); ?></span> <?php echo (int) $scan['medium_count']; ?></li>
				<li><span class="sdwc-sev sdwc-sev-low"><?php esc_html_e( 'Low', 'site-doctor-wc' ); ?></span> <?php echo (int) $scan['low_count']; ?></li>
				<li><span class="sdwc-sev sdwc-sev-info"><?php esc_html_e( 'Info', 'site-doctor-wc' ); ?></span> <?php echo (int) $scan['info_count']; ?></li>
			</ul>
			<p><?php /* translators: %s: date/time. */ printf( esc_html__( 'Last scan: %s', 'site-doctor-wc' ), esc_html( $scan['finished_at'] ? $scan['finished_at'] : $scan['started_at'] ) ); ?></p>
		<?php else : ?>
			<p><?php esc_html_e( 'No scan has run yet. Run your first scan below.', 'site-doctor-wc' ); ?></p>
		<?php endif; ?>
	</div>

	<p>
		<button type="button" class="button button-primary button-hero" id="sdwc-run-scan"><?php esc_html_e( 'Run full scan', 'site-doctor-wc' ); ?></button>
		<a class="button button-hero" href="<?php echo esc_url( admin_url( 'admin.php?page=site-doctor-wc-issues' ) ); ?>"><?php esc_html_e( 'View issues', 'site-doctor-wc' ); ?></a>
	</p>
	<div id="sdwc-progress" class="sdwc-progress" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" aria-label="<?php esc_attr_e( 'Scan progress', 'site-doctor-wc' ); ?>" hidden>
		<div id="sdwc-progress-bar" class="sdwc-progress-bar" style="width:0%"></div>
		<span id="sdwc-progress-text"></span>
	</div>
	<div id="sdwc-scan-result" aria-live="polite"></div>

	<h2><?php esc_html_e( 'What gets scanned', 'site-doctor-wc' ); ?></h2>
	<ul>
		<?php foreach ( SDWC_Scan_Engine::instance()->get_scanners() as $id => $scanner ) : ?>
			<li>
				<strong><?php echo esc_html( $scanner->get_label() ); ?></strong>
				<?php if ( $scanner->requires_woocommerce() ) : ?>
					<em><?php esc_html_e( '(needs WooCommerce)', 'site-doctor-wc' ); ?></em>
				<?php endif; ?>
				<?php if ( ! sdwc_module_enabled( $id ) ) : ?>
					<em><?php esc_html_e( '(disabled in Settings)', 'site-doctor-wc' ); ?></em>
				<?php endif; ?>
			</li>
		<?php endforeach; ?>
	</ul>
	<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=site-doctor-wc-settings' ) ); ?>"><?php esc_html_e( 'Change which modules run in Settings', 'site-doctor-wc' ); ?></a></p>
</div>
