<?php
/**
 * Issues view: filterable, expandable table.
 *
 * @package Site_Doctor_WC
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap sdwc-wrap">
	<h1><?php esc_html_e( 'Issues', 'site-doctor-wc' ); ?></h1>
	<form method="get" class="sdwc-filters" aria-label="<?php esc_attr_e( 'Filter issues', 'site-doctor-wc' ); ?>">
		<input type="hidden" name="page" value="site-doctor-wc-issues">
		<label><?php esc_html_e( 'Severity', 'site-doctor-wc' ); ?>
			<select name="severity">
				<option value=""><?php esc_html_e( 'All', 'site-doctor-wc' ); ?></option>
				<?php foreach ( array( 'critical', 'high', 'medium', 'low', 'info' ) as $sev ) : ?>
					<option value="<?php echo esc_attr( $sev ); ?>" <?php selected( $filters['severity'], $sev ); ?>><?php echo esc_html( ucfirst( $sev ) ); ?></option>
				<?php endforeach; ?>
			</select>
		</label>
		<label><?php esc_html_e( 'Module', 'site-doctor-wc' ); ?>
			<select name="module">
				<option value=""><?php esc_html_e( 'All', 'site-doctor-wc' ); ?></option>
				<?php foreach ( $modules as $id => $scanner ) : ?>
					<option value="<?php echo esc_attr( $id ); ?>" <?php selected( $filters['module'], $id ); ?>><?php echo esc_html( $scanner->get_label() ); ?></option>
				<?php endforeach; ?>
			</select>
		</label>
		<label><?php esc_html_e( 'Status', 'site-doctor-wc' ); ?>
			<select name="status">
				<option value=""><?php esc_html_e( 'All', 'site-doctor-wc' ); ?></option>
				<?php foreach ( array( 'open', 'fixed', 'ignored' ) as $st ) : ?>
					<option value="<?php echo esc_attr( $st ); ?>" <?php selected( $filters['status'], $st ); ?>><?php echo esc_html( ucfirst( $st ) ); ?></option>
				<?php endforeach; ?>
			</select>
		</label>
		<button type="submit" class="button"><?php esc_html_e( 'Filter', 'site-doctor-wc' ); ?></button>
	</form>

	<?php if ( empty( $issues ) ) : ?>
		<p><?php esc_html_e( 'No issues match. Run a scan from the Dashboard first.', 'site-doctor-wc' ); ?></p>
	<?php else : ?>
		<table class="widefat striped sdwc-table">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Severity', 'site-doctor-wc' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Issue', 'site-doctor-wc' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Module', 'site-doctor-wc' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Component', 'site-doctor-wc' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Status', 'site-doctor-wc' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Details', 'site-doctor-wc' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $issues as $issue ) : ?>
					<?php $steps = json_decode( $issue['fix_steps'], true ); ?>
					<?php $docs = json_decode( $issue['docs_links'], true ); ?>
					<tr>
						<td><span class="sdwc-sev sdwc-sev-<?php echo esc_attr( $issue['severity'] ); ?>"><?php echo esc_html( ucfirst( $issue['severity'] ) ); ?></span></td>
						<td><strong><?php echo esc_html( $issue['title'] ); ?></strong><br><span class="description"><?php echo esc_html( wp_trim_words( $issue['description'], 20 ) ); ?></span></td>
						<td><?php echo esc_html( $issue['module'] ); ?></td>
						<td><?php echo esc_html( $issue['affected_component'] ); ?></td>
						<td><?php echo esc_html( ucfirst( $issue['status'] ) ); ?></td>
						<td><button type="button" class="button sdwc-toggle" aria-expanded="false" data-target="sdwc-detail-<?php echo esc_attr( $issue['issue_id'] ); ?>"><?php esc_html_e( 'Show fix', 'site-doctor-wc' ); ?></button></td>
					</tr>
					<tr id="sdwc-detail-<?php echo esc_attr( $issue['issue_id'] ); ?>" class="sdwc-detail" hidden>
						<td colspan="6">
							<p><strong><?php esc_html_e( 'What is wrong', 'site-doctor-wc' ); ?>:</strong> <?php echo esc_html( $issue['description'] ); ?></p>
							<?php if ( ! empty( $issue['evidence'] ) ) : ?>
								<p><strong><?php esc_html_e( 'Evidence', 'site-doctor-wc' ); ?>:</strong></p>
								<pre class="sdwc-evidence"><code><?php echo esc_html( $issue['evidence'] ); ?></code></pre>
							<?php endif; ?>
							<?php if ( is_array( $steps ) && ! empty( $steps ) ) : ?>
								<p><strong><?php esc_html_e( 'How to fix it', 'site-doctor-wc' ); ?>:</strong></p>
								<ol>
									<?php foreach ( $steps as $step ) : ?>
										<li><?php echo esc_html( $step ); ?></li>
									<?php endforeach; ?>
								</ol>
							<?php else : ?>
								<p><?php esc_html_e( 'No step-by-step fix is in the library for this issue yet. Use the AI suggestion button below (opt-in, Settings) or check the documentation links.', 'site-doctor-wc' ); ?></p>
							<?php endif; ?>
							<?php if ( is_array( $docs ) && ! empty( $docs ) ) : ?>
								<p><strong><?php esc_html_e( 'Documentation', 'site-doctor-wc' ); ?>:</strong>
								<?php foreach ( $docs as $doc ) : ?>
									<a href="<?php echo esc_url( $doc ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $doc ); ?></a><br>
								<?php endforeach; ?>
								</p>
							<?php endif; ?>
							<p class="sdwc-actions">
								<button type="button" class="button sdwc-issue-action" data-issue="<?php echo esc_attr( $issue['issue_id'] ); ?>" data-action-type="fixed"><?php esc_html_e( 'Mark as fixed', 'site-doctor-wc' ); ?></button>
								<button type="button" class="button sdwc-issue-action" data-issue="<?php echo esc_attr( $issue['issue_id'] ); ?>" data-action-type="ignored"><?php esc_html_e( 'Ignore', 'site-doctor-wc' ); ?></button>
								<button type="button" class="button sdwc-recheck"><?php esc_html_e( 'Re-check', 'site-doctor-wc' ); ?></button>
								<?php if ( '1' === (string) $issue['auto_fixable'] && ! empty( $issue['fix_callback'] ) ) : ?>
									<button type="button" class="button button-primary sdwc-apply-fix" data-issue="<?php echo esc_attr( $issue['issue_id'] ); ?>" data-fix="<?php echo esc_attr( $issue['fix_callback'] ); ?>"><?php esc_html_e( 'Apply fix', 'site-doctor-wc' ); ?></button>
								<?php endif; ?>
								<button type="button" class="button sdwc-ai-suggest" data-issue="<?php echo esc_attr( $issue['issue_id'] ); ?>"><?php esc_html_e( 'AI suggestion', 'site-doctor-wc' ); ?></button>
							</p>
							<div class="sdwc-ai-result" aria-live="polite"></div>
							<div class="sdwc-action-result" aria-live="polite"></div>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>
</div>
