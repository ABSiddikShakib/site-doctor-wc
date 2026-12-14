# Roadmap

## 1.1 — Scan depth & automation
- Scheduled scan email digests with a per-severity summary.
- Opt-in vulnerability database lookup for installed plugin/theme versions.
- Conflict safe-mode test: one-click, session-only plugin bisection from the Issues screen (the current release reports evidence and documents the test; 1.1 wires the loopback bisection into the UI).
- More one-click fixes: regenerate image sizes, clear all transients network-wide on multisite.
- Fix-library growth to 80+ entries, driven by the most common scan findings.

## 1.2 — Teams & reporting
- Staging-aware before/after scan comparison with a shareable link.
- Slack / webhook notifications for critical issues.
- Import/export of ignore rules and settings between sites.
- PHPStan level 8, full WordPress test-suite CI, and Plugin Check in CI.
- Optional nikic/php-parser based code scanner (deeper than the tokenizer scan in 1.0).
