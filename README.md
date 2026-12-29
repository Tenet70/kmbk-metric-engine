# KMBK Metric Engine

A lightweight, cookieless, privacy-first WordPress analytics plugin (`v1.3.0`) — zero cookies, zero stored IP addresses, zero external chart libraries or SaaS dependencies.

## Key Features (v1.3.0)

- **100% Cookieless & GDPR-Friendly:** Daily-rotating cryptographic visitor hashes (no cookies, no stored raw IPs), DNT & Global Privacy Control (`Sec-GPC`) support, same-site `Origin`/`Referer` beacon hardening, excluded roles, excluded URL prefixes, and **Excluded IP Addresses / CIDR** blocks.
- **WordPress Site-Timezone Analytics:** Accurate "Today", "Yesterday", 7D, 30D, 90D, 12M, and Custom date ranges computed in your site's WordPress timezone (`wp_timezone()`), with previous-period delta comparison and zero-dependency SVG area & donut charts.
- **Chart Annotations (Timeline Notes):** Pin notes directly onto your traffic chart (e.g., *"Launched v1.1"*, *"Sent newsletter"*) with tooltip markers.
- **Content Intelligence:** Top Pages with per-page **Bounce Rate**, **Entry (Landing) Pages**, **Exit Pages**, **WordPress Categories**, **Top Authors**, Post Types, 404 Error Pages, and live table search.
- **Acquisition, AI Search Channel & UTM Link Builder:** Dedicated **`ai`** channel detection (`ChatGPT`, `Perplexity`, `Claude`, `Gemini`, `Copilot`) alongside Organic, Paid, Social, Email, Referral, and Direct; clickable Country/Channel/Referrer/Campaign drill-down filters; and a built-in **UTM Campaign URL Builder** right in the dashboard.
- **Zero-Code Behavioral Signals & SPA Support:** Active visible engagement time, max scroll depth %, outbound link clicks, file downloads, **`mailto:` & `tel:` contact clicks**, **zero-code form submissions** (native HTML, CF7, WPForms, Gravity Forms, Fluent Forms, KMBK Page Engine Forms), `data-kmbk-track` declarative CTA attributes, **SPA / History API navigation** (`pushState`/`popstate`), internal site searches, and `window.kmbkMetricEngine.track()`.
- **Frontend Shortcodes & Admin Tools:** `[kmbk_metric_engine_views]` post view badge, `[kmbk_metric_engine_popular_posts]` popular posts list, **Role-Based Dashboard Viewer Permissions**, WP Admin Dashboard widget, Posts/Pages 30-day Views column, and **Database Storage & Diagnostics** panel with 1-click manual rollup & retention cleanup.

## Optional Add-On: KMBK Metric Engine Pro

Install **KMBK Metric Engine Pro** alongside KMBK Metric Engine Free to unlock:
- **Real-Time Live Visitors & 30-Minute Pulse Stream**
- **Conversion Goals, Multi-Step Funnels & Zero-Code Form Conversion Rates** (with date ranges & funnel deletion)
- **Real-User Core Web Vitals (LCP, INP, CLS, FCP, TTFB)**
- **Full WooCommerce Shopping Funnel & Revenue Attribution** (Product Views → Add to Cart → Checkout → Orders, Cart Abandonment %, Top Products, Refunds, plus native **KMBK Member Engine** revenue attribution)
- **Interactive SVG World Map & Geo Breakdown** (zero external map APIs, with built-in local `.mmdb` / DB-IP Country Lite fallback)
- **AI Crawler & Search Bot Monitor** (`GPTBot`, `ClaudeBot`, `PerplexityBot`, `Googlebot`, `Bingbot`, isolated from human metrics, with inline-SVG threat badges and Bot & Threat Breakdown Donut)
- **Bot Honeypot, Fingerprinting Log & Procedural Endless Maze** (PHP-worker-safe zero-blocking trap, automatic `robots.txt` `Disallow` & `X-Robots-Tag: noindex`, scanner probe capture, 7d/14d Probe & Trap Activity Chart, Live Status Pulse, Maze Depth progress bar, and 1-click Cloudflare WAF Rule export)
- **UTM Campaign Analytics & Presets + Shareable Report Links**
- **Traffic Spike, Zero-Traffic Drop, 404 Surge & Honeypot Critical/Burst Alerts + Webhooks** (Email, Slack, Discord, Zapier)
- **Multi-Dataset CSV/JSON Exports, Weekly/Monthly Email Digests & White-Label Printable Client Reports** (date switcher, embedded SVG trend chart, optional password gate, custom logo/title/color, and Print/Save as PDF)
- **1-Click Verified Automatic Updates** via **KMBK License Engine**

## Installation

1. Upload `kmbk-metric-engine.zip` via **WordPress Admin → Plugins → Add New → Upload Plugin** and activate it.
2. Open **KMBK Metric Engine** in the sidebar to view live traffic, or configure exclusions and viewer roles under **Settings**.

## License

Proprietary software licensed exclusively by KMBK Services (https://kmbk.ca/). All rights reserved. See [LICENSE](LICENSE).
