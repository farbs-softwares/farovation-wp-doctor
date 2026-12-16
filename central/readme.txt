=== Farovation WP Doctor Central ===
Contributors: farovation
Tags: monitoring, dashboard, managed-service
Requires at least: 6.4
Tested up to: 6.7
Requires PHP: 7.4
Stable tag: 1.0.2
License: GPLv2 or later

Central dashboard for Farovation WP Doctor. Runs on a dedicated WordPress install (e.g. doctor.example.com) and receives signed reports from every managed site.

== Description ==

* Receives HMAC-SHA256 signed, replay-protected reports from sites running Farovation WP Doctor.
* Stores per-site health history.
* Dashboard: sites, health score, open critical/high issues, last seen.
* Remote actions: request a scan, apply a fix, or roll back a change on a site (site must allow remote actions).
* Daily aggregate email summarizing all sites.

Install the **Farovation WP Doctor** plugin on each managed site, then register the site here (Sites → Add site) and copy the generated API key into the site's Settings → Central reporting → Shared site key.

== Changelog ==

= 1.0.0 =
* Initial release.
