# Farovation WP Doctor — CHANGELOG

All notable changes to this project are documented here.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/), and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.0.4] — 2026-12-16

### Fixed

- **Central report is now sent after every scan and state change**, not only from the hourly cron:
  - immediately after "Re-run scan now" on the Diagnostics page;
  - after a successful fix or rollback from the admin UI;
  - after remote scan / fix / rollback requested from the central dashboard.
  This makes the central Overview show "Last seen", health and open issues right away instead of waiting for the next `fwd_hourly_scan` cron run.
- Central dashboard Overview now lists open critical/high counts and the top recent issues per site from the last received report.

## [1.0.3] — 2026-12-16

### Added

- Central reporting integration (`CentralReporter`) and site-side remote-action REST controller (`fwd/v1/remote`).
- Central dashboard plugin (`farovation-wp-doctor-central`) for a dedicated WordPress install: signed reports, site registry, health history, remote actions, daily aggregate email.

## [1.0.2] — 2026-12-15

### Added

- **Persian (fa_IR) language pack** — `load_plugin_textdomain` is now registered and a compiled `.mo` translation ships with the plugin (UI, remedy guides and settings).
- **Hosting context settings** — choose the control panel (cPanel / DirectAdmin / other) and hosting tier (shared / VPS).
- **Control-panel-aware remedy guides** — instructions adapt to cPanel/DirectAdmin menus (File Manager, Cron Jobs, MultiPHP INI Editor / PHP Settings).
- **Shared-hosting fallbacks** — server-level remedies (cron, PHP-FPM, OPcache) now show a "contact your host" step instead of shell commands when the hosting tier is shared.
- **Re-run scan after fixes** — a "Re-run scan now (verify fixes)" button on the Diagnostics page executes all scanners immediately so you can confirm a fix cleared the issue.

### Fixed

- Version bookkeeping corrected between 1.0.0/1.0.1 headers, readme, POT and changelog.

## [1.0.1] — 2026-12-15

### Added

- Diagnostics page now shows a step-by-step remedy per issue (who, steps, exact commands, risk, rollback).
- Per-event actions: Preview (dry-run) and Apply fix with nonce + capability checks (admin-post handlers).
- OPcache findings now link to a concrete server-owner guide (opcache-increase).
- FixGuide class centralizing human-readable remediation steps.

## [1.0.0] — 2026-12-15

Initial production release.

### Added

- **WordPress health**: versions, debug flags, autoload bloat, revisions, expired transients, admin-user counts, HTTPS.
- **WooCommerce health**: Action Scheduler backlog/failures/stuck, pending orders, HPOS, table size, payment gateways, webhooks.
- **Request metrics**: probabilistic 1% sampling, deterministic per-route spread, always-capture REST/slow/admin requests, 24h retention.
- **Bot & crawl detection**: behavior-based velocity, distinct-URL depth, compare crawling, filter crawling, XML-RPC floods (no UA-only heuristics).
- **Partner service protection**: Torob and Emalls detection; their paths (`wcpe/v1/products`, `torob-api/v1/`, Emalls) are excluded from all bots; payment (`wc-api/`, `wc/v3`, `wc/store`) and admin-ajax never targeted.
- **OPcache analysis**: memory saturation, low hit rate, rising misses, unexpected/OOM restarts via `opcache_get_status()`.
- **Cron analysis**: DISABLE_WP_CRON detection, overdue events, real-OS-cron marker.
- **Error-log parser**: groups PHP/Apache lines into unique signatures (fatal, error, warning, undefined).
- **.htaccess auditor**: duplicate engines/blocks, rewrite loops, blocked search bots, blocked REST/Torob API, LiteSpeed-on-Apache checks.
- **Email subsystem**: immediate critical/high alerts, daily digest, per-fingerprint silence window, severity escalation, daily cap, SMTP failure logging.
- **Fixes**: clean expired transients, file permissions, bot rate-limit rule, XML-RPC disable (dependency-checked), real cron, cache-control headers, undefined-function fallback; every change is backed up, logged and rollback-capable.
- **Supporting wheels**: WP-CLI (`wp fwd *`), REST (`fwd/v1`), admin UI (Status/Diagnostics/Fixes/Services/Settings), internal job queue, retention policy, central HMAC-signed reporting client, server agent.

### Security

- Capability-gated admin and REST surfaces, nonces everywhere.
- IP/UA only as HMAC hashes; sensitive payloads scrubbed from logs/emails.
- Rate limits on REST; cron/job locks; replay-protected central reports.

### Fixed

- Initial release — no fixes yet.

### Notes

- PHP 7.4–8.3, WordPress 6.4+. Tested against WordPress 6.7 and WooCommerce 9.6 on MariaDB 11.4 and earlier equivalents.