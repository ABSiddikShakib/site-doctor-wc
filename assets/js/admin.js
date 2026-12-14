/* WPSite Doctor admin JS: scan progress, expandable rows, copy, confirm dialogs. */
(function ($) {
	'use strict';

	function post(action, data) {
		data = data || {};
		data.action = action;
		data.nonce = sdwcData.nonce;
		return $.post(sdwcData.ajaxUrl, data);
	}

	// Run full scan with live progress.
	$('#sdwc-run-scan').on('click', function () {
		var $btn = $(this), $progress = $('#sdwc-progress'), $bar = $('#sdwc-progress-bar'),
			$text = $('#sdwc-progress-text'), $result = $('#sdwc-scan-result');
		$btn.prop('disabled', true);
		$progress.prop('hidden', false);
		$text.text(sdwcData.i18n.scanRunning);
		var poll = setInterval(function () {
			post('sdwc_scan_progress').done(function (r) {
				if (r.success && r.data && r.data.total) {
					var pct = Math.round((r.data.done / r.data.total) * 100);
					$bar.css('width', pct + '%');
					$progress.attr('aria-valuenow', pct);
					$text.text(sdwcData.i18n.scanRunning + ' ' + r.data.done + '/' + r.data.total);
				}
			});
		}, 1500);
		post('sdwc_run_scan').done(function (r) {
			clearInterval(poll);
			$bar.css('width', '100%');
			if (r.success) {
				$text.text(sdwcData.i18n.scanDone);
				$result.html('<p><strong>Health score: ' + r.data.health_score + '/100</strong> — ' +
					r.data.total_issues + ' issues (' + r.data.critical_count + ' critical, ' +
					r.data.high_count + ' high). <a href="?page=site-doctor-wc-issues">View issues</a></p>');
			} else {
				$text.text('Scan failed: ' + (r.data && r.data.message ? r.data.message : 'unknown error'));
			}
			$btn.prop('disabled', false);
		}).fail(function () {
			clearInterval(poll);
			$text.text('Scan request failed.');
			$btn.prop('disabled', false);
		});
	});

	// Expandable issue rows.
	$(document).on('click', '.sdwc-toggle', function () {
		var $btn = $(this), $row = $('#' + $btn.data('target'));
		var open = $row.prop('hidden');
		$row.prop('hidden', !open);
		$btn.attr('aria-expanded', String(open));
		$btn.text(open ? 'Hide fix' : 'Show fix');
	});

	// Mark as fixed / ignore.
	$(document).on('click', '.sdwc-issue-action', function () {
		var $btn = $(this), $row = $btn.closest('tr').prev('tr');
		post('sdwc_issue_action', { issue_id: $btn.data('issue'), action_type: $btn.data('action-type') })
			.done(function (r) {
				$btn.closest('.sdwc-detail').find('.sdwc-action-result').text(r.success ? 'Saved: ' + r.data.status : 'Failed.');
				if (r.success) { $row.find('td').eq(4).text(r.data.status.charAt(0).toUpperCase() + r.data.status.slice(1)); }
			});
	});

	// Re-check: re-run a scan.
	$(document).on('click', '.sdwc-recheck', function () {
		$('#sdwc-run-scan').trigger('click');
		window.scrollTo({ top: 0, behavior: 'smooth' });
	});

	// Apply fix (with confirmation dialog).
	$(document).on('click', '.sdwc-apply-fix', function () {
		var $btn = $(this);
		if (!window.confirm(sdwcData.i18n.confirmFix)) { return; }
		$btn.prop('disabled', true);
		post('sdwc_apply_fix', { issue_id: $btn.data('issue'), fix_callback: $btn.data('fix'), confirmed: '1' })
			.done(function (r) {
				$btn.closest('.sdwc-detail').find('.sdwc-action-result').text(r.success ? r.data.message : (r.data && r.data.message ? r.data.message : 'Fix failed.'));
				$btn.prop('disabled', false);
			}).fail(function () {
				$btn.closest('.sdwc-detail').find('.sdwc-action-result').text('Fix request failed.');
				$btn.prop('disabled', false);
			});
	});

	// Undo fix.
	$(document).on('click', '.sdwc-undo-fix', function () {
		var $btn = $(this);
		post('sdwc_undo_fix', { log_index: $btn.data('log-index') })
			.done(function (r) { alert(r.success ? r.data.message : (r.data && r.data.message ? r.data.message : 'Undo failed.')); })
			.fail(function () { alert('Undo request failed.'); });
	});

	// Test email.
	$('#sdwc-test-email').on('click', function () {
		var $out = $('#sdwc-test-email-result');
		$out.text('Sending…');
		post('sdwc_test_email').done(function (r) {
			$out.text(r.success ? r.data.message : (r.data && r.data.message ? r.data.message : 'Failed.'));
		});
	});

	// Test digest.
	$('#sdwc-send-test-digest').on('click', function () {
		var $btn = $(this), $out = $('#sdwc-test-digest-result');
		$btn.prop('disabled', true);
		$out.text('Sending…');
		post('sdwc_send_test_digest').done(function (r) {
			$out.text(r.success ? r.data.message : (r.data && r.data.message ? r.data.message : 'Failed.'));
			$btn.prop('disabled', false);
		}).fail(function () {
			$out.text('Digest request failed.');
			$btn.prop('disabled', false);
		});
	});

	// Clear log.
	$('#sdwc-clear-log').on('click', function () {
		if (!window.confirm(sdwcData.i18n.confirmClearLog)) { return; }
		post('sdwc_clear_log').done(function (r) {
			$('#sdwc-clear-log-result').text(r.success ? r.data.message : (r.data && r.data.message ? r.data.message : 'Failed.'));
			if (r.success) { $('.sdwc-log').text(''); }
		});
	});

	// AI suggestion (opt-in only; the button does nothing useful when disabled).
	$(document).on('click', '.sdwc-ai-suggest', function () {
		var $btn = $(this), $box = $btn.closest('.sdwc-detail').find('.sdwc-ai-result');
		$box.text('Asking the AI assistant…');
		post('sdwc_ai_suggest', { issue_id: $btn.data('issue') })
			.done(function (r) {
				if (r.success) {
					$box.html('<p><strong>' + $('<div>').text(r.data.label).html() + '</strong></p><p>' + $('<div>').text(r.data.suggestion).html() + '</p>');
				} else {
					$box.text(r.data && r.data.message ? r.data.message : 'No suggestion.');
				}
			});
	});

	// Optional admin-only JS error collector: report console errors once per page.
	var reported = 0;
	window.addEventListener('error', function (e) {
		if (reported >= 3 || !e.message) { return; }
		reported++;
		post('sdwc_js_error', { message: e.message + ' @ ' + (e.filename || '') + ':' + (e.lineno || '') });
	});
})(jQuery);
