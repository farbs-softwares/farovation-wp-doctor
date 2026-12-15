# Farovation WP Doctor — SERVER AGENT

Optional but recommended: a restricted agent on the same host that collects OS-level data (PHP-FPM, memory, disk, sockets, journal) that WordPress itself cannot see.

## Recommended layout

```
/usr/local/farovation-wp-doctor/
├── agent                 # the restricted binary (0750, root:root)
├── cron.d/fwd            # dedicated crontab lines (managed by add-cron)
├── pools/fwd-pool.conf   # pm overrides (managed by set-pm-max-children)
├── pools/state.conf      # change journal for environments that need rollback
└── locks/                # lock directory
```

## Allowed actions

| Action | What it does | Notes |
|---|---|---|
| `php-fpm-status` | prints `php-fpm -t` output (config test) | no runtime cooldown needed |
| `free` | `free -m` | capped output |
| `uptime` | `uptime` | capped output |
| `df` | `df -h / /tmp` | capped output |
| `ss` | `ss -s` (socket summary) | capped output |
| `journalctl` | last 40 php-fpm unit lines | restricted unit, capped |
| `check-htaccess` | prints first 32 KB of an allow-listed absolute `.htaccess` path | absolute path required |
| `add-cron` | appends a line to `cron.d/fwd` | dedup by literal line |
| `remove-cron` | removes that literal line | exact match only |
| `set-pm-max-children` | writes `pm.max_children = N` override + journals original | N must be a positive int |

**Nothing else is permitted.** In particular there is no generic `exec`, no option to run arbitrary binaries, and no unrestricted file read.

## Installation

```bash
sudo install -o root -g root -m 0750 bin/agent /usr/local/farovation-wp-doctor/agent
sudo mkdir -p /usr/local/farovation-wp-doctor/locks
sudo chown -R root:root /usr/local/farovation-wp-doctor
```

Optionally run as a dedicated user through sudoers (recommended):

```
farovation  ALL=(root)  NOPASSWD: /usr/local/farovation-wp-doctor/agent *
```

Then in **WP Doctor → Settings → Server agent**, enable the agent and set the binary path.

## Calling convention

The plugin calls the agent with one argument — a JSON document:

```bash
/usr/local/farovation-wp-doctor/agent '{"action":"free"}'
/usr/local/farovation-wp-doctor/agent '{"action":"set-pm-max-children","value":10}'
/usr/local/farovation-wp-doctor/agent '{"action":"add-cron","line":"* * * * * curl -s -o /dev/null https://site/wp-cron.php"}'
```

All output is printed to stdout (capped); status is the exit code.

## Hardening notes

- Do not place the agent on a path that the web process can overwrite.
- Do not export the agent directory to NFS.
- If the box is shared, additionally bind the local socket/listener to `127.0.0.1`.
- Review `locks/` for abuse every so often.
- The WordPress plugin never runs shell commands against arbitrary input; it only ever passes one validated JSON argument.

## Verify

```bash
/usr/local/farovation-wp-doctor/agent '{"action":"free"}'
/usr/local/farovation-wp-doctor/agent '{"action":"evil","value":"rm -rf /"}'   # must ERROR
```