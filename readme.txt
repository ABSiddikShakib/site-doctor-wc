=== WPSite Doctor ===
Contributors: ABSiddikShakib
Tags: woocommerce, diagnostics, debugging, security, performance
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.1.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Scans WordPress + WooCommerce for bugs, conflicts, security and performance problems, with clear step-by-step fixes for each.

== Description ==

WPSite Doctor runs a one-click health scan of your WordPress and WooCommerce site, then explains every problem in plain language: what is wrong, why it matters, the likely cause, and numbered steps to fix it.

**What it checks**

* Environment: PHP version and EOL status, missing extensions, memory/time limits, MySQL version, HTTPS, WP_DEBUG, WP-Cron, permalinks, writable directories.
* Error logs: fatal errors, warnings, notices and deprecations in `debug.log` and the PHP error log, grouped by message, file and line.
* Plugins & themes: outdated, abandoned and inactive plugins, missing WooCommerce template support, child-theme problems.
* Database: autoload bloat, orphaned meta, expired transients, revision bloat, MyISAM tables, stuck Action Scheduler jobs.
* Performance: object/page cache, TTFB via loopback, large images, plugin count.
* Security: exposed `wp-config.php` backups, directory listing, XML-RPC, the `admin` username, file permissions, security headers, debug output, user enumeration, publicly accessible `debug.log`.
* REST API & Cron: failing endpoints, blocked `wp-json`, missed cron events.
* Frontend & JS: loopback fetch of home, shop, product, cart and checkout; PHP errors in output, HTTP status, mixed content, 404 assets.
* WooCommerce: missing pages, outdated template overrides, HPOS compatibility, payment gateways, shipping zones, currency/tax setup.
* WooCommerce checkout & data: checkout loading, webhooks, stuck orders, products without price/stock/category, negative stock, duplicate SKUs, orphaned variations, bad coupons.
* Emails & SMTP: `wp_mail` health, missing SMTP, SPF hints, outdated email templates.
* Code scanner (optional, off by default): read-only tokenizer scan for deprecated functions, unprepared queries, missing nonces, `eval`, base64 payloads. It never executes scanned code.

**Fixes**

Every issue ships with a fix entry from a built-in library of 50+ known problems (white screen of death, memory exhausted, checkout not loading, "No shipping options available", order emails not sent, stuck Action Scheduler queue, REST 401/403, permalink 404s, slow admin-ajax and more). Safe one-click fixes — delete expired transients, flush permalinks, clear WooCommerce sessions, re-create missing WooCommerce pages — create a restore point first, are logged, and offer Undo.

An optional AI assistant (off by default) can suggest a diagnosis for issues with no library match, using your own OpenAI or Claude API key. The key is stored encrypted, never logged, and nothing is sent without you clicking "AI suggestion". Suggestions are labelled "AI-generated, review before applying".

**Reports**

Export a client-ready HTML report (printable to PDF) or JSON from Site Doctor > Export. Scan history compares runs and shows new, resolved and recurring issues. WP-CLI commands included: `wp sdwc scan`, `wp sdwc issues list`, `wp sdwc fix <issue-id>`.

== Installation ==

1. Upload the `site-doctor-wc` folder to `/wp-content/plugins/`.
2. Activate the plugin through the Plugins menu.
3. Go to Site Doctor > Dashboard and click "Run full scan".

No configuration is required. WooCommerce is optional — Woo modules are disabled gracefully when it is not active.

== Frequently Asked Questions ==

= Does it change anything on my site? =
No. A scan is read-only. Nothing is changed unless you click an explicit "Apply fix" button, which shows a confirmation dialog, creates a restore point first, and logs the change.

= Does it work without WooCommerce? =
Yes. All WooCommerce modules are skipped and the rest of the scan runs normally.

= Does it send data anywhere? =
No, by default. The plugin makes no external requests. The only outbound calls are the optional AI assistant (opt-in, your own API key) and the loopback requests to your own site used to measure TTFB and fetch pages.

= How do I run a scan from the command line? =
`wp sdwc scan --format=json`, `wp sdwc issues list --severity=critical`, `wp sdwc fix <issue-id>`.

= Where are results stored? =
In two custom tables, `{prefix}sdwc_issues` and `{prefix}sdwc_scans`. They are removed on uninstall only if you enable "Delete all data on uninstall" in Settings.

== Changelog ==

= 1.1.1 =
* Plugin Check cleanup (translators comments, ordered placeholders, WordPress function alternatives), tested-up-to updated to WordPress 7.2 / WooCommerce 11.3. No behaviour change.

= 1.1.0 =
* Scheduled email digest: health score, per-severity counts, new/resolved/recurring issues and top issues by email after scheduled scans (critical-only, every scan, or on-change modes; evidence never included). Test-digest button and last-digest status in Settings. Fixed scan rescheduling when the schedule setting changes.

= 1.0.0 =
* Initial release: 14 scanner modules, 50+ fix-library entries, dashboard/issues/Woo/logs/history/settings/export screens, one-click fixes with restore points and Undo, WP-CLI commands, REST endpoints, HPOS + Blocks compatibility, multisite network view.

== Roadmap ==

= Next =
* Vulnerability database lookup (opt-in) for installed plugin versions.
* Conflict safe-mode test: one-click session-only bisection from the Issues screen.
* More one-click fixes (clear transients for all sites on multisite, regenerate image sizes).

= Later =
* Staging-aware "before/after" scan comparison with a shareable link.
* Slack/email webhook notifications for critical issues.
* Import/export of ignore rules and settings between sites.
* PHPStan level 8 and full WordPress test-suite CI.

== Privacy ==

WPSite Doctor stores scan results (issue titles, evidence, file paths, line numbers) in your own database and sends nothing to any third party by default. The optional scheduled email digest is sent only to the recipient you configure in Settings and never includes issue evidence. Evidence is masked before display (database passwords, salts, API keys, customer emails and card numbers are replaced with `***`). The optional AI assistant, when you enable it and paste a key, sends only sanitised issue titles and evidence to OpenAI or Anthropic, and only when you click "AI suggestion" for a specific issue. The API key is stored encrypted with your site salt and is never logged. See the readme privacy section and Settings > AI assistant for details.
