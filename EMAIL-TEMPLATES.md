# Farovation WP Doctor — EMAIL TEMPLATES

Rules: every email is short, prioritized and actionable. It contains real numbers, an exact recommended action and never raw IP/UA/tokens.

## Alert email (critical/high)

```
Subject: [CRITICAL][kalacar.net] OPcache memory exhausted

Severity:          CRITICAL
Site:              kalacar.net
Detected at:       2026-12-15 10:30:00 +0330
Current impact:    TTFB +300 ms, risk of intermittent 503
Latest evidence:   • free: 0.1%   • hit rate: 42%   • wasted: 3.2 MB
                   • 129 product-API requests in 15 minutes
Likely cause:      OPcache memory_consumption (128 MB) below working set
Affected route:    - (system-level)
Business risk:     Checkout pages may time out during peaks
Recommended action: Increase opcache.memory_consumption to 768 MB via the
                    server agent; then controlled php-fpm reload.
Auto-fix status:   Requires admin approval (php-fpm-settings)
Rollback reference: change-2026-12-15-001
Next check time:   2026-12-15 10:45:00 +0330
```

## Daily digest

A single email with the sections from the spec:

- Overall status (health score + open critical/high/medium)
- Events seen in last 24h by type
- Sampled requests, slow request count
- Top expensive routes (route + avg ms)
- Bot-like / XML-RPC request counts
- Torob/affiliate service status
- WooCommerce & Action Scheduler state
- 5xx counts
- OPcache snapshot (when available)
- Changes applied
- Priority action for the day

## Auto-fix result email

```
Subject: [FIXED][kalacar.net] clean-expired-transients succeeded

What changed:     removed 1'204 expired transient rows
Backup:           change-2026-12-15-002 (restorable from Fixes page)
Verification:     autoload option set shrank by 812 KB; TTFB unchanged
```

If the fix failed:

```
Subject: [FIX-ERROR][kalacar.net] clean-expired-transients failed
Details:          Could not write ephemeral backup file to ... (permission)
```

## Anti-noise rules (enforced)

1. One email per fingerprint per silence window (default 30 min).
2. A severity rise overrides the window and sends again.
3. Daily cap (default 20). Low severity only appears in the digest.
4. Every email has a concrete action line — never just "site is slow".
5. Fixes send result + test; failures send the exact error.