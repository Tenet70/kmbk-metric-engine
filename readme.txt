=== KMBK Metric Engine ===
Contributors: tenet70
Tags: analytics, privacy, statistics, cookieless, utm
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Privacy-first, cookieless self-hosted analytics with interactive charts, active time, scroll depth, UTMs, outbound clicks, and downloads.

== Description ==

KMBK Metric Engine is a fast, privacy-first, cookieless analytics engine built directly into your site — with zero external SaaS scripts, zero cookies, and zero stored IP addresses.

= Privacy-First by Design =

* **100% Cookieless:** Never sets tracking cookies and never stores raw visitor IP addresses.
* **Daily Rotating Salt:** Unique visitors are counted using a cryptographic HMAC-SHA256 hash salted with a key that automatically rotates at UTC midnight.
* **Respects Opt-Outs & Exclusions:** Honors browser `DNT` and `Sec-GPC` headers, excludes logged-in roles and custom URL prefixes, and filters bots and crawlers automatically.

= Core Features (Free) =

* **Interactive Self-Hosted Dashboard:** Smooth SVG area charts with hover tooltips, period-over-period comparison overlays, custom date ranges, and click-to-filter drilldowns.
* **Deep Engagement Metrics:** Tracks Unique Visitors, Pageviews, Sessions, Views/Session, Bounce Rate, Active Visible Time-on-Page (pauses when tab is hidden), and Max Scroll Depth %.
* **Content & Author Intelligence:** Top Pages, Entry (Landing) Pages, Author Leaderboard, Post Types breakdown, 404 Error Page detector, Posts/Pages admin Views column, and a 7-day Dashboard widget.
* **Acquisition & UTM Campaigns:** Automatic Channel classification (Direct, Organic Search, Social, Email, Paid, Referral), Top Referring Domains, and full `utm_source`, `utm_medium`, `utm_campaign`, `utm_term`, and `utm_content` reporting.
* **Automatic Events & Developer API:** Tracks outbound link clicks, file downloads, internal site searches, and custom JavaScript events via `window.kmbkMetricEngine.track()`.
* **Lightweight `<3 KB` Tracker:** Zero external dependencies; uses `fetch(keepalive)` and `navigator.sendBeacon()`.

= Optional Add-On: KMBK Metric Engine Pro =

Install the companion KMBK Metric Engine Pro add-on for Real-Time Live Visitors & Active Pages Stream, Conversion Goals & Multi-Step Funnels, Real-User Core Web Vitals (LCP, INP, CLS, FCP, TTFB), WooCommerce & KMBK Member Engine Revenue Attribution, Scheduled Email Digests, CSV Exports, and Shareable Client Dashboard Links.

== Installation ==

1. Upload the `kmbk-metric-engine` folder to `/wp-content/plugins/` or upload `kmbk-metric-engine.zip` via **Plugins -> Add New -> Upload Plugin**.
2. Activate the plugin through the **Plugins** menu.
3. Open **KMBK Metric Engine** in your Admin sidebar to view live reports and customize privacy or retention settings under **KMBK Metric Engine -> Settings**.

== Frequently Asked Questions ==

= Does KMBK Metric Engine use cookies or send data to third-party servers? =

No. KMBK Metric Engine is 100% self-hosted in your own database, sets no tracking cookies, and never sends visitor data to external servers.

= Are there any traffic or pageview limits in KMBK Metric Engine Free? =

No. KMBK Metric Engine Free tracks unlimited pageviews, visitors, and events.

= Does KMBK Metric Engine remove its tables on uninstall? =

Only if you explicitly enable **Delete all KMBK Metric Engine tables and settings when uninstalled** under **KMBK Metric Engine -> Settings**.

== Changelog ==

= 1.0.0 =
* Initial release of KMBK Metric Engine Free Core with cookieless tracking, interactive SVG dashboard, engagement/scroll telemetry, UTM & channel reports, outbound/download/search/404 tracking, Posts Views column, and Dashboard widget.
