<?php
/**
 * Settings view.
 *
 * @package Site_Doctor_WC
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap sdwc-wrap">
	<h1><?php esc_html_e( 'Site Doctor Settings', 'site-doctor-wc' ); ?></h1>
	<form method="post" action="options.php">
		<?php settings_fields( 'sdwc_settings_group' ); ?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Enabled modules', 'site-doctor-wc' ); ?></th>
				<td>
					<?php foreach ( $modules as $id => $scanner ) : ?>
						<label><input type="checkbox" name="sdwc_settings[enabled_modules][]" value="<?php echo esc_attr( $id ); ?>" <?php checked( in_array( $id, (array) $settings['enabled_modules'], true ) ); ?>> <?php echo esc_html( $scanner->get_label() ); ?></label><br>
					<?php endforeach; ?>
					<p class="description"><?php esc_html_e( 'Modules run independently — one failure never stops a scan.', 'site-doctor-wc' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="sdwc-schedule"><?php esc_html_e( 'Scan schedule', 'site-doctor-wc' ); ?></label></th>
				<td>
					<select id="sdwc-schedule" name="sdwc_settings[schedule]">
						<option value="off" <?php selected( $settings['schedule'], 'off' ); ?>><?php esc_html_e( 'Off', 'site-doctor-wc' ); ?></option>
						<option value="daily" <?php selected( $settings['schedule'], 'daily' ); ?>><?php esc_html_e( 'Daily', 'site-doctor-wc' ); ?></option>
						<option value="weekly" <?php selected( $settings['schedule'], 'weekly' ); ?>><?php esc_html_e( 'Weekly', 'site-doctor-wc' ); ?></option>
					</select>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Email digest', 'site-doctor-wc' ); ?></th>
				<td>
					<label><input type="checkbox" name="sdwc_settings[email_alerts]" value="1" <?php checked( ! empty( $settings['email_alerts'] ) ); ?>> <?php esc_html_e( 'Email me a digest after scheduled scans', 'site-doctor-wc' ); ?></label><br>
					<label for="sdwc-digest-mode"><?php esc_html_e( 'Send digest', 'site-doctor-wc' ); ?></label>
					<select id="sdwc-digest-mode" name="sdwc_settings[digest_mode]">
						<option value="critical" <?php selected( isset( $settings['digest_mode'] ) ? $settings['digest_mode'] : 'critical', 'critical' ); ?>><?php esc_html_e( 'Only when critical issues are found', 'site-doctor-wc' ); ?></option>
						<option value="always" <?php selected( isset( $settings['digest_mode'] ) ? $settings['digest_mode'] : 'critical', 'always' ); ?>><?php esc_html_e( 'After every scheduled scan', 'site-doctor-wc' ); ?></option>
						<option value="changes" <?php selected( isset( $settings['digest_mode'] ) ? $settings['digest_mode'] : 'critical', 'changes' ); ?>><?php esc_html_e( 'Only when issues change (new or resolved)', 'site-doctor-wc' ); ?></option>
					</select><br>
					<label for="sdwc-alert-email"><?php esc_html_e( 'Digest email', 'site-doctor-wc' ); ?></label>
					<input type="email" id="sdwc-alert-email" name="sdwc_settings[alert_email]" value="<?php echo esc_attr( $settings['alert_email'] ); ?>" class="regular-text">
					<p class="description"><?php esc_html_e( 'The digest includes the health score, issue counts by severity, new/resolved/recurring issues and the top issues. Issue evidence is never included. Leave the email blank to use the site admin email. A scan schedule (daily or weekly) must be set above.', 'site-doctor-wc' ); ?></p>
					<button type="button" class="button" id="sdwc-send-test-digest"><?php esc_html_e( 'Send test digest', 'site-doctor-wc' ); ?></button>
					<span id="sdwc-test-digest-result" role="status"></span>
					<?php if ( ! empty( $last_digest['at'] ) ) : ?>
						<p class="description">
							<?php
							printf(
								/* translators: 1: date/time, 2: status (sent/failed/skipped), 3: test marker. */
								esc_html__( 'Last digest: %1$s — %2$s%3$s', 'site-doctor-wc' ),
								esc_html( $last_digest['at'] ),
								esc_html( isset( $last_digest['status'] ) ? $last_digest['status'] : '' ),
								! empty( $last_digest['is_test'] ) ? esc_html__( ' (test)', 'site-doctor-wc' ) : ''
							);
							?>
						</p>
					<?php endif; ?>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="sdwc-log-paths"><?php esc_html_e( 'Extra log paths', 'site-doctor-wc' ); ?></label></th>
				<td>
					<textarea id="sdwc-log-paths" name="sdwc_settings[log_paths]" rows="3" cols="50" class="large-text"><?php echo esc_textarea( implode( "\n", (array) $settings['log_paths'] ) ); ?></textarea>
					<p class="description"><?php esc_html_e( 'One path per line. debug.log and the PHP error log are checked automatically.', 'site-doctor-wc' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Optional scanners', 'site-doctor-wc' ); ?></th>
				<td>
					<label><input type="checkbox" name="sdwc_settings[code_scanner_enabled]" value="1" <?php checked( ! empty( $settings['code_scanner_enabled'] ) ); ?>> <?php esc_html_e( 'Code scanner (read-only static analysis of the active theme)', 'site-doctor-wc' ); ?></label><br>
					<label><input type="checkbox" name="sdwc_settings[conflict_detection_enabled]" value="1" <?php checked( ! empty( $settings['conflict_detection_enabled'] ) ); ?>> <?php esc_html_e( 'Conflict detection safe-mode test (session-only, never site-wide)', 'site-doctor-wc' ); ?></label>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'AI assistant (opt-in)', 'site-doctor-wc' ); ?></th>
				<td>
					<label><input type="checkbox" name="sdwc_settings[ai_enabled]" value="1" <?php checked( ! empty( $settings['ai_enabled'] ) ); ?>> <?php esc_html_e( 'Enable AI suggestions for issues with no fix-library match', 'site-doctor-wc' ); ?></label><br>
					<label for="sdwc-ai-provider"><?php esc_html_e( 'Provider', 'site-doctor-wc' ); ?></label>
					<select id="sdwc-ai-provider" name="sdwc_settings[ai_provider]">
						<option value="openai" <?php selected( $settings['ai_provider'], 'openai' ); ?>>OpenAI</option>
						<option value="claude" <?php selected( $settings['ai_provider'], 'claude' ); ?>>Claude</option>
					</select><br>
					<label for="sdwc-ai-key"><?php esc_html_e( 'API key', 'site-doctor-wc' ); ?></label>
					<input type="password" id="sdwc-ai-key" name="sdwc_settings[ai_api_key]" value="<?php echo ! empty( $settings['ai_api_key'] ) ? '********' : ''; ?>" class="regular-text" autocomplete="off">
					<p class="description"><?php esc_html_e( 'The key is stored encrypted with the site salt and never logged. Only sanitised evidence (no passwords, keys or customer data) is sent, and only when you click “AI suggestion”. Suggestions are labelled “AI-generated, review before applying”.', 'site-doctor-wc' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="sdwc-retention"><?php esc_html_e( 'Data retention (days)', 'site-doctor-wc' ); ?></label></th>
				<td><input type="number" id="sdwc-retention" name="sdwc_settings[data_retention]" value="<?php echo (int) $settings['data_retention']; ?>" min="7" step="1"></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Uninstall', 'site-doctor-wc' ); ?></th>
				<td><label><input type="checkbox" name="sdwc_settings[delete_on_uninstall]" value="1" <?php checked( ! empty( $settings['delete_on_uninstall'] ) ); ?>> <?php esc_html_e( 'Delete all Site Doctor data (tables and options) on uninstall', 'site-doctor-wc' ); ?></label></td>
			</tr>
		</table>
		<?php submit_button(); ?>
	</form>

	<h2><?php esc_html_e( 'Fix log', 'site-doctor-wc' ); ?></h2>
	<?php if ( empty( $fix_log ) ) : ?>
		<p><?php esc_html_e( 'No one-click fixes have been applied yet.', 'site-doctor-wc' ); ?></p>
	<?php else : ?>
		<table class="widefat striped">
			<thead><tr><th scope="col"><?php esc_html_e( 'When', 'site-doctor-wc' ); ?></th><th scope="col"><?php esc_html_e( 'Fix', 'site-doctor-wc' ); ?></th><th scope="col"><?php esc_html_e( 'Result', 'site-doctor-wc' ); ?></th><th scope="col"><?php esc_html_e( 'Undo', 'site-doctor-wc' ); ?></th></tr></thead>
			<tbody>
				<?php foreach ( array_reverse( $fix_log, true ) as $index => $entry ) : ?>
					<tr>
						<td><?php echo esc_html( $entry['at'] ); ?></td>
						<td><?php echo esc_html( $entry['fix'] ); ?></td>
						<td><?php echo esc_html( isset( $entry['result']['message'] ) ? $entry['result']['message'] : '' ); ?></td>
						<td><button type="button" class="button sdwc-undo-fix" data-log-index="<?php echo (int) $index; ?>"><?php esc_html_e( 'Undo', 'site-doctor-wc' ); ?></button></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>
</div>
