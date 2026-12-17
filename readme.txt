=== Farovation WP Doctor ===
Contributors: farovation
Tags: monitoring, woocommerce, health-check, performance, security
Requires at least: 6.4
Tested up to: 6.7
Requires PHP: 7.4
Stable tag: 1.0.6
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Self-hosted WordPress & WooCommerce monitoring with email alerts, safe auto-fixes and optional central reporting. No external cloud or dashboard required.

== Description ==

Farovation WP Doctor monitors your WordPress and WooCommerce site continuously and independently:

* **WordPress health** — versions, debug flags, autoload bloat, revisions, transients, admin users, HTTPS.
* **WooCommerce health** — Action Scheduler backlog/failures, pending orders, HPOS, payment gateways, webhooks.
* **Performance** — low-overhead request sampling (1% default), slow routes, query counts, 5xx errors.
* **Security** — PHP files in uploads, sensitive file permissions, suspicious wp-config.php code, XML-RPC, REST.
* **Crawl & bot detection** — behavior-based (velocity, depth, compare/filter crawling, XML-RPC floods), never User-Agent alone.
* **Partner service protection** — Torob and Emalls routes are detected and permanently excluded from blocking. Payment and store API routes are never blocked.
* **Operational** — OPcache, cron, PHP-FPM saturation (via the optional server agent).
* **Email alerts** — immediate for critical/high, daily digest for low/info; deduplicated and capped.
* **Safe auto-fix** — dry-run first, backup before change, full rollback history. High-risk fixes require approval.
* **WP-CLI** — `wp fwd scan`, `wp fwd status`, `wp fwd fix`, `wp fwd rollback`, `wp fwd mail test`, `wp fwd cleanup` and more.
* **Optional central point** — a separate WordPress install (e.g. doctor.example.com) receives signed, replay-protected reports.

No cloud dependency. No performance penalty for your visitors.

== Installation ==

1. Upload `farovation-wp-doctor` to `/wp-content/plugins/`.
2. Activate the plugin through the *Plugins* screen.
3. See *WP Doctor* in the admin menu and set your email recipient in Settings.
4. Start in **Monitor** mode, review the first 24h of alerts, then enable Recommended actions.
5. Run `wp fwd scan` from command line for an immediate full check.

See `INSTALL.md`, `ADMIN-GUIDE.md` and `SERVER-AGENT.md` in the plugin folder for details.

== Frequently Asked Questions ==

= Does this send my data to a cloud service? =

No. Everything is processed locally and emailed directly. The optional central reporting install is hosted on your own server and receives only signed, non-sensitive summaries.

= Will it block Torob or payment callbacks? =

No. Known partner routes (wcpe/v1/products, torob-api/v1, Emalls, wc-api, wc store and wc/v3) are detected and excluded from all bot rules — and are verified by tests.

= Can changes be undone? =

Yes. Every change is backed up before being applied and can be rolled back from the Fixes page or via `wp fwd rollback <id>`.

== Changelog ==

= 1.0.6 =
* Daily email report: fixed UTC-window timing bug — report is now sent once per local day at the configured time; changing the time in settings reschedules the cron event immediately.
* Email reliability: notifications are marked as sent only when wp_mail() succeeds; every HTML email now includes a plain-text part; severity impact lines corrected.
* Central reporting: connection requires URL, Site ID and shared key (missing pieces named in the error); identical successful results are no longer re-sent; diagnostics now distinguish signature failures from disabled/missing config.
* Central dashboard (server side): report endpoint returns the freshly persisted health snapshot so "Last seen" and health are never stale in the response.
* Severity accuracy: slow-route severity now requires a minimum sample count; OPcache rising-misses check is gated on miss dominance or a real hit-rate drop to avoid noise.
* Security: remote-control replay transient is stored only after signature verification; wp-config scanner no longer flags preg_replace with /e twice; DISALLOW_FILE_EDIT check now also runs from cron and CLI.
* Settings: option migration runs once per request; custom central URL is normalized via esc_url_raw; changing the daily report time is validated and reschedules the cron.
* WP-CLI: DoctorCommand constructor simplified; fixed static-analysis issues across templates.

= 1.0.0 =
* Initial release: full scan engine, email subsystem, safe fixes, WP-CLI, REST API, admin pages, central reporting client and server agent docs.