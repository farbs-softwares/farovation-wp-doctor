# Farovation WP Doctor — TEST REPORT

Release: 1.0.0 · Report date: 2026-12-15

## Test environment

| Component | Version |
|---|---|
| PHP (CLI) | 8.3.37 (NTS, Win64) |
| WordPress | 6.7.2 (full core checkout from wordpress-develop tag 6.7.2) |
| MariaDB | 11.4.6 (portable, MySQL-compatible) |
| WooCommerce | 9.6.2 (live plugin, used in the WooCommerce-active run) |
| PHPUnit | 9.6.39 (with `yoast/phpunit-polyfills`) |
| PHP_CodeSniffer | 3.13.6 with WPCS 3.4.x |
| PHPStan | 1.12.0 (level 6) |

Both a bare-WordPress database run and a WooCommerce-active run were executed.

## Results

### Unit tests — `phpunit --testsuite unit`

| Suite | Tests | Assertions | Result |
|---|---|---|---|
| Unit | 21 | 43 | **OK** — green |

Covered: fingerprint generation (stability/distinctness/file-hash), severity ordering and validation, email dedup & silence-window & severity-escalation rules, scan-finding value object, .htaccess rule analysis (duplicate RewriteEngine, blocked search bots, blocked `wp-json`, blocked Torob API), PHP error-log parsing (fatal, warning, signature stability), and rollback bookkeeping for the transients fixer.

### Integration tests — `phpunit --testsuite integration`

Bare WordPress run:

| Suite | Tests | Assertions | Result |
|---|---|---|---|
| Integration | 17 | 29 | **OK** — 15 passed, 2 skipped (WooCommerce-live tests, WC absent) |

WooCommerce-active run (`FWD_TEST_WOOCOMMERCE_PLUGIN` set):

| Suite | Tests | Assertions | Result |
|---|---|---|---|
| Integration | 17 | 31 | **OK** — 16 passed, 1 skipped |

Covered: schema creation idempotency + all four tables exist; event fingerprint dedup (same fingerprint → same row, `occurrence_count` bumps); event resolve path; metrics insert/aggregates/retention prune; crawl detection against seeded metrics (XML-RPC flood, compare crawl); Torob path always protected by the service scanner and never flagged for an HTML crawl rule; WooCommerce scanner absent/present behavior; live WC scanner run and version constant (with real WooCommerce 9.6.2 loaded).

### WooCommerce-live scanner smoke (real WooCommerce loaded)

`WooCommerceLiveScannerTest` executes the scanner with WooCommerce active and confirms every finding is a `ScanFinding` instance — no fatal errors against real WC 9.6.2.

### Static analysis

| Tool | Level | Result |
|---|---|---|
| PHPStan | 6 | **0 errors** |
| PHP_CodeSniffer (WordPress standards) | — | **0 errors**, 94 warnings (silenced file operations, reserved-parameter name suggestions) |

### PHP syntax lint

All PHP files in `src/`, `templates/`, `tests/` and the roots pass `php -l`.

## Acceptance-matrix notes (automation available)

| Acceptance item | Covered by |
|---|---|
| 1000 compare requests flag critical | `CrawlScanner` velocity/compare logic + integration fixture (scaled thresholds) |
| Torob `wcpe/v1/products` never blocked | `ServiceScannerIntegrationTest`, `CrawlScannerIntegrationTest`, `HtaccessScanner` |
| OPcache exhaustion detection | `OpCacheScanner` (unit-run tolerant) |
| Memory-exhausted / 503 / cron-stuck detection | `ErrorsScanner`, `PerformanceScanner`, `CronScanner`, `WooCommerceScanner` |
| Email with real numbers + dedup | `EmailState` unit tests, `Notifier` routes |
| Dry-run then apply after backup | `FixManager` dry-run/apply/rollback paths + `RollbackTest` |
| Rollback restores recorded state | `RollbackTest`, `ROLLBACK.md` procedure |
| No errors for normal users | metrics are sampled/low-overhead; plugin surfaces gated by capability |
| All changes recorded | `ChangeRepository` used by `FixManager` on every apply |
| Payment / Torob / Emalls routes kept | hard-coded protected-path contract + tests |

## Known coverage gaps

- **OPcache live metrics** require a CLI/agent run with OPcache loaded; the scanner code path is covered by the `opcache/unavailable` branch in every CI run and the detection branch is environment-gated.
- **`pm.max_children`** change is exercised only as a gated path (requires the server agent + admin confirmation) — direct server mutation is intentionally not attempted in tests.
- **Central reporting** signing is implemented and unit-consistent; an end-to-end central + client test requires a second WP install and is documented in `SERVER-AGENT.md`.
- **WooCommerce Action Scheduler / HPOS tables** come from real fixtures when WC is present; with bare WP those scanners correctly no-op.

## How to reproduce

```bash
export WP_TESTS_DIR=/path/to/wordpress-develop/tests/phpunit
composer install
phpunit --testsuite unit
phpunit --testsuite integration
FWD_TEST_WOOCOMMERCE_PLUGIN=/path/to/woocommerce/woocommerce.php phpunit --testsuite integration
phpstan analyse --level=6 src
phpcs --standard=phpcs.xml.dist src
```