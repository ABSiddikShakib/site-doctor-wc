# WPSite Doctor

A WordPress & WooCommerce bug scanner that finds errors, conflicts, security risks and performance issues — and gives plain-language, step-by-step fixes for each one.

**Version:** 1.1.1 · **License:** GPLv2 or later · **Requires:** WordPress 6.2+, PHP 7.4+ (WooCommerce 8.0+ if WooCommerce is used)

A scan is read-only. Nothing on your site changes unless you click an explicit one-click fix.

## What it checks

14 scanner modules: Environment, Error Logs, Plugins & Themes, Conflict Detection, Database, Performance, Security, REST & Cron, Frontend & JS, WooCommerce Core, WooCommerce Checkout, WooCommerce Data, Emails & SMTP, and an optional Code Scanner (off by default, tokenizer-based, read-only — it never executes scanned code).

WooCommerce is optional: Woo modules disable gracefully when it is not active.

## Fixes

Every issue ships with a fix entry from a built-in library of 58 known problems — white screen of death, memory exhausted, checkout not loading, "No shipping options available", order emails not sent, stuck Action Scheduler, REST 401/403, permalink 404s, slow admin-ajax and more. Each entry includes an explanation, likely causes, numbered non-developer steps, developer steps, the exact admin path, a verify step, a risk/backup warning and official docs links.

Safe one-click fixes — delete expired transients, flush permalinks, clear WooCommerce sessions, re-create missing WooCommerce pages, raise `WP_MEMORY_LIMIT` (confirmed `wp-config.php` edit with backup) — create a restore point first, are logged, and offer Undo.

## Features

- Dashboard with health score (0–100) and scan progress
- Filterable Issues screen, WooCommerce screen, Logs, Scan History, Settings, Export
- Admin-bar critical issue count
- Export: client-ready HTML report (printable to PDF) plus JSON
- Scan history: new / resolved / recurring issues
- Scheduled scans (daily/weekly) with an email digest: health score, per-severity counts, new/resolved/recurring and top issues — critical-only, every scan, or on-change; evidence is never emailed
- WP-CLI: `wp sdwc scan`, `wp sdwc issues list`, `wp sdwc fix <issue-id>`
- REST: `site-doctor-wc/v1/scan`, `/issues`, `/health` (`manage_options` only)
- HPOS + cart/checkout Blocks compatibility declared
- Multisite network admin view
- Optional AI assistant, off by default: your own OpenAI/Claude key stored encrypted, never logged, sanitised evidence only with explicit consent, output labelled "AI-generated, review before applying". No external requests by default.

## Installation

1. Upload the `site-doctor-wc` folder to `/wp-content/plugins/`.
2. Activate the plugin through the Plugins menu.
3. Go to **Site Doctor > Dashboard** and click "Run full scan".

## Privacy

Scan results are stored in your own database (`{prefix}sdwc_issues` and `{prefix}sdwc_scans`) and nothing is sent to any third party by default. Evidence is masked before display. The optional AI assistant only sends sanitised issue titles and evidence, only when you click "AI suggestion" for a specific issue.

## Author

[ABSiddikShakib](https://github.com/ABSiddikShakib) — freelance WordPress/WooCommerce developer, TheWebUnion.
