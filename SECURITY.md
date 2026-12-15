# Farovation WP Doctor — SECURITY

Security notes for operators and reviewers.

## Capabilities

- All admin surfaces require the `manage_options` capability by default (filterable with `fwd_capability`).
- REST endpoints require a valid nonce or Application Password **and** the capability.
- Every admin form has a nonce; every POST handler calls `check_admin_referer`.

## Data handling

- Raw IP addresses and User-Agents are **never** stored or emailed. `ip_hash` / `user_agent_hash` are HMAC-SHA256 digests salted with the site auth salt.
- Email bodies never contain passwords, tokens, order contents, or chat/payment payloads.
- Order data is never transferred to the central point.
- Backups live under `wp-content/uploads/fwd/backups` (filterable to anywhere outside the web root) and each directory carries an `index.php` and a `Deny from all` guard.

## Input/output discipline

- All request input is sanitized; all output is escaped (`esc_html`, `esc_attr`, `esc_url`, `esc_textarea`).
- REST args are validated with the `args` schema; paths are normalized.
- WP query columns are validated against allow-lists before `ORDER BY`.

## Anti-abuse for the plugin itself

- REST routes are rate-limited per IP (30 requests/minute for `fwd/v1`).
- A dedicated lock (option-based, 30-minute stale expiry) prevents duplicated cron runs.
- Jobs are claimed atomically (`locked_at`), stale locks are released, and both recover from crashes.

## Bot rule safety

- Bot findings only recommend rules; they never touch:
  - `/wp-json/wcpe/v1/products` (Torob)
  - `/wp-json/torob-api/v1/`
  - `/wc-api/`
  - `/wp-json/wc/v3/`
  - `/wp-json/wc/store/`
  - `/wp-admin/admin-ajax.php`
- The protected-path set is recorded in `fwd_protected_paths` and re-checked before any `.htaccess` fix.

## Server agent

- The agent binary accepts only a fixed whitelist of actions (`php-fpm-status`, `free`, `uptime`, `df`, `ss`, `journalctl`, `check-htaccess`, `add-cron`, `remove-cron`, `set-pm-max-children`).
- The plugin **never** runs arbitrary shell commands from WordPress.
- Recommended: run the agent under a dedicated sudoers rule that forces the absolute binary path.

## Central reporting

- Reports are signed with HMAC-SHA256; the signature covers the canonical JSON body plus timestamp and nonce.
- Timestamps older than 5 minutes are rejected (replay protection).
- `site_id`, `site_url`, versions, health score and a compact metrics summary are the only fields sent.

## Logging & retention

- Logs are capped (2 MB/file, 5 files) and rotated; sensitive keys are scrubbed from context.
- Metrics are cleaned every 24h; events default 90 days; jobs 30 days; old backups pruned to the newest 30.

## Responsible disclosure

Report vulnerabilities privately to `security@farovation.com`. Do not open public issues for explosives.