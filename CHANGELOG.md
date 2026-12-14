# Changelog

## 1.1.1 — 2026-12-14
- Plugin Check cleanup: fixed 95 of 97 errors (translators comments, ordered placeholders, correct PHPCS ignore codes for custom-table queries and streaming log reads, wp_strip_all_tags()/wp_is_writable()). Remaining 2 errors are dev files in the repo (.editorconfig, phpunit.xml.dist), excluded from the release zip.
- Tested-up-to headers updated from the live test: WordPress 7.2, WooCommerce 11.3. Readme tags trimmed to 5, short description shortened.
- No behaviour change.

## 1.1.0 — 2026-12-14
- Scheduled email digest: after a scheduled scan, email a plain-text summary with health score (and change vs the previous scan), issue counts by severity, new/resolved/recurring issues and the top 10 issues. Issue evidence is never included.
- Digest modes in Settings: only when critical issues are found (default, same trigger as 1.0.0), after every scheduled scan, or only when issues change. Recipient falls back to the site admin email; "Send test digest" button and last-digest status added to Settings.
- Fixed scan scheduling: changing the schedule (daily/weekly/off) now actually reschedules or clears the cron event; previously the first schedule stuck.
- Settings hardening: schedule and digest mode are whitelist-validated. Uninstall cleanup now also removes digest/fix-log/JS-error options and clears the scheduled hook.
- Filters/actions for developers: `sdwc_digest_email`, `sdwc_digest_sent`.

## 1.0.0 — 2026-12-11
- Initial release.
- 14 scanner modules: Environment, Error Logs, Plugins & Themes, Conflict Detection, Database, Performance, Security, REST & Cron, Frontend & JS, WooCommerce Core, WooCommerce Checkout, WooCommerce Data, Emails & SMTP, Code Scanner (opt-in).
- Fix library with 58 entries, each with plain-language explanation, ordered causes, numbered fix steps, developer steps, admin menu path, verify step, risk level, backup warning and official docs links.
- Admin screens: Dashboard (health score 0–100), Issues (filterable, expandable), WooCommerce, Logs, Scan History, Settings, Export (HTML printable to PDF + JSON).
- One-click fixes with restore points, logging and Undo: delete expired transients, flush permalinks, clear WooCommerce sessions, re-create missing WooCommerce pages, raise WP_MEMORY_LIMIT (confirmed wp-config.php edit with backup).
- WP-CLI: `wp sdwc scan`, `wp sdwc issues list`, `wp sdwc fix <issue-id>`.
- REST API: `site-doctor-wc/v1/scan`, `/issues`, `/health` (manage_options only).
- HPOS + cart/checkout Blocks compatibility declared; multisite network admin view.
- AI assistant (off by default, encrypted key, sanitised evidence only, labelled output).
