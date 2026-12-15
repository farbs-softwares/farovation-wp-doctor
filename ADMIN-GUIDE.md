# Farovation WP Doctor — ADMIN GUIDE

Operations manual for site administrators.

## Pages

### Status
- Health score (0–100) and counts of open issues by severity.
- Key signals: last scan, last email, WP-Cron mode, OPcache availability, protected partner paths, email alerts on/off.

### Diagnostics
- Filter by severity, status (open/resolved).
- Each row shows id, severity, type, title, last seen and hit count.
- **Remedy column (open per event):** every issue displays a step-by-step solution —
  who can fix it, the exact commands, the evidence, the recommended action, risk and rollback path.
- When the issue has a safe fixer, the remedy box shows two action buttons:
  - **Preview (dry-run)** — validates and describes what would happen, changes nothing.
  - **Apply fix** — runs the fix after the plugin's safety checks (backup first, duplicate/route/approval guards). The result appears in the notice bar and the change is recorded on the Fixes page.
- Issues that only a server owner can fix (e.g. OPcache, PHP-FPM) show the exact steps/commands instead of buttons.

### Fixes
- History of every applied change: id, fix type, target, before/after hash, actor, status, applied at, and a Rollback button.
- Only changes that have not already been rolled back show Rollback.
- The available-fixes table documents what each fixer does and its risk class.

### Services
- Torob, Emalls and custom service definitions, their paths, plugins, external hosts, and whether the route is protected.
- Protected paths are excluded from every bot rule automatically.

### Settings
- Operation mode, email settings, sampling, retention, bot thresholds, excluded paths, central reporting, server agent.

## Workflow

1. **Monitor** — nothing changes, only detects + emails.
2. **Recommend** — alerts include exact recommended actions.
3. **Auto Fix** — only rules marked low risk fire automatically; medium risk requires a manual click; high risk always requires approval.

## Interpreting an alert email

Every alert contains:

- **Severity**, **Site**, **Detected at**
- **Current impact** (real numbers: ms, % , counts)
- **Latest evidence**
- **Likely cause**
- **Affected route** (never raw IP/UA)
- **Business risk**
- **Recommended action**
- **Auto-fix status** (`Available: <fix-id>` or explanation)
- **Rollback reference** (change-id when one exists)
- **Next check time**

## Rules you should follow

- **Never bulk-delete failed Action Scheduler jobs** without reading a few first.
- **Never force-disable XML-RPC** if Jetpack/Akismet/payment plugins are active — the fixer refuses automatically.
- **Review daily report** to spot trends (slow routes, bot velocity) before they are critical.
- **Keep the plugin in Monitor for the first 24h** on a new install.
- **Business routes are protected.** If you see `protected` text next to a partner service, leave those rules untouched; blocking them can break Torob or payment callbacks.

## Reporting

- Critical/high events email immediately.
- Low/medium events appear in the daily digest.
- A daily cap (default 20 emails/day) protects your mailbox.
- Identical fingerprints are silenced for the configured window (default 30 min); a severity jump still triggers a new email.

## Common escalation

1. Action Scheduler stuck → ensure a real OS cron hits `wp-cron.php`:
   `*/5 * * * * curl -s -o /dev/null "https://site/wp-cron.php"`
2. OPcache exhausted → increase `opcache.memory_consumption` (requires server admin; see `SERVER-AGENT.md`).
3. `/compare/` crawl → check `crawl/compare_crawl`; rate-limit the client, keep `/wp-json/wcpe/v1/products` reachable.

See `ROLLBACK.md` and `SECURITY.md`.