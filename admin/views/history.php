<?php
/**
 * Scan history view.
 *
 * @package Site_Doctor_WC
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap sdwc-wrap">
	<h1><?php esc_html_e( 'Scan History', 'site-doctor-wc' ); ?></h1>
	<?php if ( count( $scans ) >= 2 ) : ?>
		<p>
			<?php /* translators: %d: number of new issues. */ printf( esc_html__( 'New since last scan: %d', 'site-doctor-wc' ), count( $compare['new'] ) ); ?> ·
			<?php /* translators: %d: number of resolved issues. */ printf( esc_html__( 'Resolved: %d', 'site-doctor-wc' ), count( $compare['resolved'] ) ); ?> ·
			<?php /* translators: %d: number of recurring issues. */ printf( esc_html__( 'Recurring: %d', 'site-doctor-wc' ), count( $compare['recurring'] ) ); ?>
		</p>
	<?php endif; ?>
	<table class="widefat striped">
		<thead><tr><th scope="col"><?php esc_html_e( 'Scan', 'site-doctor-wc' ); ?></th><th scope="col"><?php esc_html_e( 'Finished', 'site-doctor-wc' ); ?></th><th scope="col"><?php esc_html_e( 'Health', 'site-doctor-wc' ); ?></th><th scope="col"><?php esc_html_e( 'Issues', 'site-doctor-wc' ); ?></th><th scope="col"><?php esc_html_e( 'Critical', 'site-doctor-wc' ); ?></th><th scope="col"><?php esc_html_e( 'High', 'site-doctor-wc' ); ?></th><th scope="col"><?php esc_html_e( 'Status', 'site-doctor-wc' ); ?></th></tr></thead>
		<tbody>
			<?php foreach ( $scans as $scan_row ) : ?>
				<tr>
					<td>#<?php echo (int) $scan_row['id']; ?></td>
					<td><?php echo esc_html( $scan_row['finished_at'] ? $scan_row['finished_at'] : $scan_row['started_at'] ); ?></td>
					<td><?php echo (int) $scan_row['health_score']; ?>/100</td>
					<td><?php echo (int) $scan_row['total_issues']; ?></td>
					<td><?php echo (int) $scan_row['critical_count']; ?></td>
					<td><?php echo (int) $scan_row['high_count']; ?></td>
					<td><?php echo esc_html( $scan_row['status'] ); ?></td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
	<?php if ( empty( $scans ) ) : ?>
		<p><?php esc_html_e( 'No scans yet.', 'site-doctor-wc' ); ?></p>
	<?php endif; ?>
</div>
