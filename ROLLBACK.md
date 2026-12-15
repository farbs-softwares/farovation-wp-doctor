# Farovation WP Doctor — ROLLBACK

How changes are reverted safely.

## Principles

- **Every auto-fix creates a backup before it touches anything.**
- The change row records: type, target, before/after hash, backup path, actor.
- Rollback is always possible via the UI, CLI, or by restoring the backup file manually.

## Rolling back via WP admin

1. Open **WP Doctor → Fixes**.
2. Locate the change you want to revert.
3. Click **Rollback**. Confirm the dialog.
4. The row status becomes `rolled_back`; you can see the reason in the message column.

## Rolling back via WP-CLI

```bash
wp fwd rollback <change-id>
wp fwd rollback <change-id> --reason="broke color swatches"
```

Only the actor with `manage_options` may run this.

## Backup location

- Default: `wp-content/uploads/fwd/backups/`
- Overridable with the `fwd_backup_dir` filter to any absolute directory outside the web root.
- Each backup file is named `<file>.<UTC-stamp>.bak` and, for option changes, `opt-<UTC-stamp>-<hash>.json`.

Never delete the `backups/` folder unless you are certain no rollback will ever be needed.

## Manual rollback (server operator)

If WP itself is broken:

1. Find the change id from `wp_fwd_changes` or from the email's `Rollback reference`.
2. Locate the backup path in `rollback_data`.
3. Restore, e.g.:
   ```bash
   sudo cp wp-content/uploads/fwd/backups/name.htaccess.20261215-10-00.bak /path/to/.htaccess
   sudo chown www-data:www-data /path/to/.htaccess
   ```
4. Verify with `wp fwd status`.

## What is automatically reversible

| Fix | Rollback method |
|---|---|
| clean-expired-transients | restores option rows from JSON snapshot |
| file-permissions | chmod back to recorded original mode |
| bot-rate-limit / cache-control | `.htaccess` restored from backup (or block stripped) |
| disable-xmlrpc | option re-enabled |
| add-real-cron | cron line removed via agent; marker cleared |
| undefined-function-fallback | fallback file unlinked |

## What is NOT auto-reversible

- `pm.max_children` (PHP-FPM) — the change row records the original value and the operator restores it in the pool file; see `SERVER-AGENT.md`.
- Changes you make manually outside the plugin.

## Known limits

- Rollback of a file fix requires the target path to still exist and be writable.
- If you uninstalled the plugin, tables are dropped; restore the plugin, then run the manual procedure above using the backup folder.