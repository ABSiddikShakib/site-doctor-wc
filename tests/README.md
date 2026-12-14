# Tests

## Running

Pure unit tests (fix library, helpers, scanner metadata) run without WordPress:

```bash
composer require --dev phpunit/phpunit ^9
vendor/bin/phpunit --configuration phpunit.xml.dist
```

## WordPress integration tests

For tests that call `run()` on a scanner, install the WordPress test suite
and set `WP_TESTS_DIR`:

```bash
WP_TESTS_DIR=/tmp/wordpress-tests-lib vendor/bin/phpunit
```

The bootstrap loads the plugin when `WP_TESTS_DIR` is set; otherwise it
stubs the handful of WordPress functions the pure tests need.

## Coverage

- `FixLibraryTest.php` — ≥40 entries, required fields, unique ids, log-regex
  and callback matching, enrich(), and coverage of every required known issue.
- `ScannersTest.php` — one data-driven test per scanner module (14): the
  class exists, implements `SDWC_Scanner_Interface`, reports the right id,
  and declares whether it needs WooCommerce; plus issue-format validation.
- `FunctionsTest.php` — shorthand-to-bytes conversion, secret masking,
  stable issue ids, encrypt/decrypt round-trip.
- `HealthScoreTest.php` — health-score maths.

Integration tests for `run()` (environment, error logs, database, WooCommerce
modules) are intended to run against a test WordPress install with
WooCommerce active; they are not included as pure tests because `run()`
calls WordPress APIs.
