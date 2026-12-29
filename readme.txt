=== KMBK Metric Engine ===
Contributors: tenet70
Tags: analytics, privacy, gdpr, cookieless, statistics, pageviews, utm
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 8.3
Stable tag: 1.4.0
License: Proprietary
License URI: https://kmbk.ca/

Privacy-first, cookieless WordPress analytics with site-timezone charts, annotations, Exit Pages, AI Search channel, UTM Builder, form & contact tracking, local GeoIP (.mmdb) country fallback, and shortcodes.

== Description ==

KMBK Metric Engine is a fast, privacy-first, cookieless analytics plugin built natively for WordPress — zero cookies, zero stored IP addresses, and zero external chart or tracking scripts.

= Core Features (Free) =

* 100% cookieless daily-rotating visitor hashes, DNT/Sec-GPC opt-out, same-site origin verification, and excluded roles, paths & IP/CIDR blocks
* Site-timezone date ranges (Today, Yesterday, 7D, 30D, 90D, 12M, Custom) with previous-period comparison and zero-dependency SVG charts
* Interactive Chart Annotations (timeline notes pinned directly onto the traffic trend graph)
* Page Performance with per-page Bounce Rate, Entry Pages, Exit Pages, WordPress Categories, Top Authors, Post Types, and 404 Error tracking
* Dedicated AI Search Referral channel (ChatGPT, Perplexity, Claude, Gemini, Copilot), clickable Country/Channel/Referrer/Campaign filters, local GeoIP (`.mmdb` / DB-IP Country Lite) fallback, and built-in UTM Campaign URL Builder
* Automatic tracking for active engagement time, scroll depth, outbound clicks, downloads, mailto/tel contact clicks, zero-code form submissions, SPA History API navigation, internal searches, and `data-kmbk-track` attributes
* Frontend `[kmbk_metric_engine_views]` and `[kmbk_metric_engine_popular_posts]` shortcodes
* Role-based dashboard viewer permissions, WP Dashboard widget, Posts/Pages 30-day Views column, and Database Storage & Diagnostics panel

= KMBK Metric Engine Pro (Optional Add-On) =

Upgrade anytime with **KMBK Metric Engine Pro** to unlock Real-Time Live Stream, Goals & Multi-Step Funnels with Form Conversions, Core Web Vitals, Full WooCommerce Shopping Funnel & KMBK Member Engine Revenue Attribution, Interactive SVG World Map (with local GeoLite2 `.mmdb` support), AI Crawler & Bot Monitor, **Bot Honeypot, Fingerprinting Log & Procedural Endless Maze** (with Threat Breakdown Donut, 7d/14d Probe & Trap Activity Chart, Live Status Pulse, and 1-Click Cloudflare WAF Rule Export), UTM Campaign Presets, Shareable Client Report Links, Traffic Alerts & Slack/Discord/Zapier Webhooks, Multi-Dataset CSV/JSON Exports, Weekly/Monthly Email Digests, White-Label Printable Client Reports, and 1-click updates via **KMBK License Server**.

== Changelog ==

= 1.4.0 =
* Added zero-external-request local GeoIP (`.mmdb`) country fallback using vendored pure-PHP `maxmind-db/reader` (edge headers checked first, private/reserved IP guard, static reader handle).
* Added protected `wp-content/uploads/kmbk-metric-engine/` storage with automatic `index.php` and `.htaccess` guards.
* Added opt-in monthly DB-IP Country Lite auto-updater via WP-Cron, plus Settings UI for status, manual download/update, deletion, custom `.mmdb` upload, and DB-IP attribution.

= 1.3.0 =
* Compatibility & API enhancements for KMBK Metric Engine Pro v1.3.0 (Bot Honeypot & Endless Maze isolation from human analytics and Most Crawled Pages).
* Improved collector handling for bot and probe isolation.

= 1.2.0 =
* Added single-row grouped admin navigation, tracker health badge, SpeedyCache nocache headers, cohort_hash, is_exit, and search result_count tracking.

= 1.1.0 =
* Fixed date range and time-series buckets to use the WordPress site timezone instead of UTC.
* Security: Added same-site Origin/Referer beacon check and Excluded IP Addresses / CIDR rules.
* Analytics: Added Exit Pages, per-page Bounce Rate, WordPress Categories breakdown, dedicated AI Search Referral channel, clickable Country & Channel filters, Chart Annotations, live table search, and built-in UTM Campaign URL Builder.
* Tracking & Shortcodes: Added automatic mailto/tel contact tracking, zero-code form submission tracking, declarative `data-kmbk-track` click tracking, SPA History API navigation support, `[kmbk_metric_engine_views]`, and `[kmbk_metric_engine_popular_posts]`.
* Admin: Added Role-Based Dashboard Viewer Permissions and Database Storage & Diagnostics panel with manual rollup/prune controls.

= 1.0.0 =
* Initial release with cookieless analytics dashboard, active engagement time, scroll depth, UTM tracking, outbound/download/search/404 tracking, and KMBK Metric Engine Pro extensibility hooks.
