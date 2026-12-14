# Testing Guide — WPSite Doctor

## Install

1. Zip the `site-doctor-wc` folder (or use the provided zip) and upload it via
   **Plugins > Add New > Upload**, or copy it to `wp-content/plugins/`.
2. Activate **WPSite Doctor**.
3. Go to **Site Doctor > Dashboard** and click **Run full scan**.
4. Open **Site Doctor > Issues** and expand a row to see the fix steps.

Requirements: WordPress 6.2+, PHP 7.4+, WooCommerce 8.0+ (optional — Woo
modules are skipped when it is not active).

## Create a broken test site

Use a staging/local site (Local, `wp-env`, or a throwaway host). Never do
this on a live store.

### 1. Deliberately trigger a memory error

Add to `wp-config.php` (temporarily):

```php
define( 'WP_MEMORY_LIMIT', '32M' );
```

Then load a heavy page (e.g. Products with many images, or an import).
Or add this to a test snippet that allocates memory until it fails — the
cleaner way is to set the limit low and run an import.

**Expected result:** the Error Logs scanner reports a critical
"Fatal error in log" issue whose evidence contains
"Allowed memory size of … bytes exhausted", matched to the fix entry
**PHP memory limit exhausted**, with steps to raise `WP_MEMORY_LIMIT` to
512M. The Environment scanner also reports "PHP memory_limit is low"
with an **Apply fix** button (confirmed `wp-config.php` edit, backup made).

Revert: remove the `WP_MEMORY_LIMIT` line, re-run the scan — both issues
should be gone (or marked resolved in Scan History).

### 2. Create an outdated WooCommerce template override

1. Copy `wp-content/plugins/woocommerce/templates/cart/cart.php` to
   `wp-content/themes/<your-active-theme>/woocommerce/cart/cart.php`.
2. Edit the copy's header so it reads `@version 3.0.0` (older than the
   WooCommerce version you run).

**Expected result:** the WooCommerce Core scanner reports
"Outdated WooCommerce template: cart/cart.php" (medium), with steps to
compare the file with the current core template or delete the override.
Check **WooCommerce > Status > Templates** — it should list the same file.

Revert: delete the theme copy, re-run the scan.

### 3. Delete / unassign the checkout page

1. Go to **WooCommerce > Settings > Advanced** and set the Checkout page
   to "— Select a page —", or trash the Checkout page.
2. Visit `/checkout/` — it should 404 or redirect.

**Expected result:** the WooCommerce Core scanner reports
"WooCommerce Checkout page is missing or unpublished" (high) and the
Checkout scanner reports "Checkout page returns 404" (critical), both
with an **Apply fix** button ("Re-create missing WooCommerce pages").
Clicking it (after confirming) recreates the page; re-run the scan and
the issues should be resolved.

### 4. Trigger a white screen / critical error (optional)

Activate a deliberately broken test plugin, e.g. a file containing
`add_action( 'init', function() { undefined_function_xyz(); } );`

**Expected result:** the site shows "There has been a critical error",
the Error Logs scanner groups the fatal error, and the fix entry
"White screen of death" / "Critical error" appears with recovery-mode
steps. Deactivate the test plugin to recover.

### 5. Test email sending

Go to **Site Doctor > WooCommerce** and click **Send test email
(wp_mail)**. If it fails, the Emails & SMTP scanner should report
"No SMTP plugin configured" and the fix entry explains how to set up SMTP.

## WP-CLI checks

```bash
wp sdwc scan --format=json
wp sdwc issues list --severity=critical
wp sdwc fix <issue-id>   # only for issues with a safe one-click fix
```

## What "pass" looks like

- `php -l` passes on every PHP file.
- A clean site scores 90–100 with only low/info issues.
- Each deliberately broken scenario above produces the named issue,
  with the named fix entry attached, and the one-click fix (where offered)
  resolves it on re-scan.
- No PHP fatal errors in `debug.log` during any scan, including with
  WooCommerce deactivated and with the code scanner enabled.
