# KMBK Metric Engine

A fast, privacy-first, cookieless self-hosted WordPress analytics plugin — zero cookies, zero stored IP addresses, zero external SaaS scripts, and zero npm/Composer build dependencies.

## Free Core Features

- **Privacy-First Cookieless Architecture:** Daily-rotating cryptographic HMAC-SHA256 visitor hashing (auto-rotates at UTC midnight), `DNT` / `Sec-GPC` opt-out support, built-in bot filtering, role exclusions, and URL prefix exclusions.
- **Interactive SVG Analytics Dashboard:** Zero-CDN interactive area/line charts with hover crosshairs, period-over-period dashed comparison overlay, custom date ranges, and click-to-filter drilldowns across pages, referrers, channels, devices, and UTM campaigns.
- **Engagement & Scroll Telemetry:** Tracks Unique Visitors, Pageviews, Sessions, Bounce Rate, **Active Visible Time-on-Page** (pauses automatically when tabs are hidden), and **Max Scroll Depth %**.
- **Content & Author Reporting:** Top Pages, Landing Pages, Author Leaderboard, Post Types, 404 Error detector, a batched 30-day **Views** column in Posts/Pages list tables, and a 7-day WP Admin Dashboard widget.
- **Acquisition & Full UTM Suite:** Automatic Channel grouping (Direct, Organic, Social, Paid, Email, Referral), Top Referrers, and full `utm_source` / `utm_medium` / `utm_campaign` / `utm_term` / `utm_content` breakdowns.
- **Automatic Events & JS API:** Tracks outbound clicks, file downloads, internal WP searches, and custom events via `window.kmbkMetricEngine.track('cta_click', { label: 'Hero', value: 49 })`.

## Optional Add-On: KMBK Metric Engine Pro

Install the companion **KMBK Metric Engine Pro** add-on alongside KMBK Metric Engine Core to add:

- **Real-Time Live Visitors & Active Pages Stream:** Active visitors right now, 30-minute live pulse chart (auto-refreshing every 5 seconds), active pages table, and live event/hit feed.
- **Conversion Goals & Multi-Step Funnels:** Define URL, event, download, outbound, or revenue goals and analyze multi-step funnel drop-off rates.
- **Real-User Core Web Vitals (RUM):** Measure real visitor LCP, INP, CLS, FCP, and TTFB p75 scores per page and device.
- **WooCommerce & KMBK Member Engine Revenue Attribution:** Attribute completed orders directly to landing pages, referrers, and UTM campaigns.
- **Scheduled Email Digests, CSV Exports & Client Share Links:** One-click CSV export, automated weekly/monthly HTML email summaries, and revocable read-only shareable dashboard URLs.

## License

KMBK Metric Engine is open-source software licensed under the [GNU General Public License v2.0 or later](LICENSE) (`GPL-2.0-or-later`).
