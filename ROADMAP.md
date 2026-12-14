# Roadmap

## Shipped in 1.1.0
- Scheduled scan email digests with a per-severity summary (critical-only / every scan / on-change modes, test digest, last-digest status).

## Next — Scan depth & automation
- Opt-in vulnerability database lookup for installed plugin/theme versions.
- Conflict safe-mode test: one-click, session-only plugin bisection from the Issues screen (the current release reports evidence and documents the test; a future release wires the loopback bisection into the UI).
- More one-click fixes: regenerate image sizes, clear all transients network-wide on multisite.
- Fix-library growth to 80+ entries, driven by the most common scan findings.

## Later — Teams & reporting
- Staging-aware before/after scan comparison with a shareable link.
- Slack / webhook notifications for critical issues.
- Import/export of ignore rules and settings between sites.
- PHPStan level 8, full WordPress test-suite CI, and Plugin Check in CI.
- Optional nikic/php-parser based code scanner (deeper than the tokenizer scan in 1.0).
