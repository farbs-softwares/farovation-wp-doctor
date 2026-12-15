# Farovation WP Doctor — INSTALL

Version: 1.0.0 · WordPress ≥ 6.4 · PHP 7.4–8.3

## Requirements

- WordPress 6.4 or newer.
- PHP 7.4 – 8.3. PHP 8.1/8.3 recommended.
- Apache, LiteSpeed or Nginx.
- WooCommerce is optional but recommended; all WooCommerce checks are skipped automatically when it is not active.

## Installation

1. Unzip `farovation-wp-doctor.zip`.
2. Upload the `farovation-wp-doctor/` folder to `/wp-content/plugins/`.
3. Go to **Plugins → Installed Plugins**, activate **Farovation WP Doctor**.
4. Open **WP Doctor → Settings** and configure your email recipient(s).

## First-run checklist (staging then production)

Start in **Monitor** mode:

1. Activate the plugin with mode `monitor`.
2. Wait 24 hours so metrics and email patterns accumulate.
3. Review every email for false positives.
4. Confirm the business routes are intact:
   - `/wp-json/wcpe/v1/products` (Torob)
   - `/wp-json/torob-api/v1/`
   - `/wc-api/` (payment callbacks)
   - `/wp-json/wc/v3/` and `/wp-json/wc/store/`
5. Switch to **Recommend** mode.
6. Run `wp fwd scan --dry-run` (see WP-CLI) to verify nothing is changed.
7. Enable **Auto Fix** only for the low-risk rules, then verify daily.

## Optional: server agent

To collect PHP-FPM / OS-level metrics, install the restricted agent:

```bash
sudo install -o root -g root -m 0750 bin/agent /usr/local/farovation-wp-doctor/agent
sudo mkdir -p /usr/local/farovation-wp-doctor/locks
```

See `SERVER-AGENT.md` for the full specification and sudoers example.

## Optional: central point

If you run the optional central install on `doctor.example.com`:

1. Install WordPress on `doctor.example.com` with a **separate database and DB user**. Do not install WooCommerce or a heavy theme.
2. Restrict access to the admin area to your allowed IPs (or a URL-authenticated route).
3. On each monitored site, enable **Central reporting** in Settings and enter the central URL.

The plugin signing uses HMAC-SHA256 over a canonical JSON payload with a fresh nonce and a 5-minute timestamp window; the central endpoint verifies the signature and rejects replays.

## WP-CLI quick start

```bash
wp fwd scan                 # full scan, heavy mode
wp fwd status               # one-line dashboard
wp fwd events list --format=json
wp fwd mail test            # verify email delivery
wp fwd fix <event-id> --dry-run
wp fwd fix <event-id> --apply
```

## Uninstall

Deactivate, then delete the plugin. On uninstall, the four tables, options and cron hooks are removed. **Backup files are intentionally left** under `wp-content/uploads/fwd/backups` so you can roll back after removal if needed — delete that folder only once you are certain no rollback is required.

## Troubleshooting

| Symptom | Solution |
|---|---|
| No emails | Check `SMTP` settings; run `wp fwd mail test`. Check `wp-content/uploads/fwd/logs/current.log`. |
| `No events` shown | Let the first hourly scan run, or run `wp fwd scan`. |
| Tables missing | The plugin checks on `init`; verify with `wp db query "SHOW TABLES LIKE 'fwd_%'"` or re-activate. |
| Requests not sampled | Confirm sampling rate > 0 and that the site is not behind a full-page cache serving `< 1%` of dynamic requests. |

See `ADMIN-GUIDE.md`, `SECURITY.md` and `ROLLBACK.md` for operational guidance.