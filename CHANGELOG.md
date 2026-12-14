# Changelog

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
