=== QuietPulse Analytics ===
Contributors: gabrielhimmelein
Tags: analytics, privacy, cookieless, statistics, gdpr
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 1.1.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

GDPR-ready, cookieless WordPress analytics out of the box – no extra settings. Real-visitor filtering, journeys, world map, and local GeoIP.

== Description ==

QuietPulse Analytics is a minimal, fast, privacy-preserving analytics plugin that is **GDPR-ready out of the box without any additional settings**. Built from the ground up with zero external dependencies, zero tracking cookies, no localStorage tracking IDs, default IP anonymization, a daily rotating secret salt, zero third-party data transfer, and a tiny frontend footprint (< 4.5 KB raw, ~1.9 KB gzipped).

**Key Features:**

* **GDPR-Ready Out of the Box (No Extra Settings):** Designed for privacy compliance immediately upon activation with zero cookies, no localStorage tracking IDs, no consent banner required by the plugin, IP anonymization on by default, and daily rotating HMAC-SHA256 hashing so no personal data is stored.
* **Real vs. All Visitor Filtering:** Automatically separates genuine readers from instant 0s single- or multi-hit bots. Default rule: at least 10 seconds of active visible reading time (or an intentional action such as an outbound click, download, or form submit), fully configurable with presets and sliders. Latest Visitors defaults to Real Visitors Only.
* **Full Visitor Journey & Per-Page Dwell Time:** Click any visitor hash to expand the exact chronological path they took, time spent on every page, scroll depth, link tags, and outbound/form events.
* **Link Tags & Referrer Categorization:** Automatically categorizes social networks (including mobile app referrers such as `android-app://com.linkedin.android/`), search engines, AI assistants, and URL query tags (`utm_source`, `ref`, `source`, etc.). Define custom categories with rules and auto-create categories for new link tags.
* **Admin Bar Quick Summary:** Shows today's Real Visitors directly in the WordPress admin bar with a breakdown popover.
* **Cache-Friendly (LiteSpeed, WP Rocket, etc.):** Uses stateless HMAC request signatures instead of expiring WordPress nonces so full-page caching never breaks tracking.
* **Built-In Pure-PHP GeoIP Reader:** Reads local **DB-IP City Lite (CC BY 4.0, free, no account required)** and **MaxMind GeoLite2-City** `.mmdb` files without requiring Composer or external PHP extensions.
* **Events & Conversions:** Tracks outbound link clicks, file downloads (PDF, ZIP, DOCX, etc.), and submissions from Contact Form 7, WPForms, Fluent Forms, Gravity Forms, Ninja Forms, Divi Contact Form, and standard email/contact forms.
* **WP Statistics Importer:** One-click idempotent migration of historical visitors, pageviews, daily totals, settings, and GeoLite2 database from WP Statistics.
* **WP-CLI Support:** `wp quietpulse status`, `wp quietpulse import-wp-statistics`, `wp quietpulse recategorize`, `wp quietpulse prune`, `wp quietpulse benchmark`.

== Installation ==

1. Upload the `quietpulse-analytics` folder to `/wp-content/plugins/`.
2. Activate the plugin through the **Plugins** menu in WordPress.
3. Visit **QuietPulse -> Overview** to view analytics, or **QuietPulse -> Import & Tools** to migrate historical data from WP Statistics.

== Frequently Asked Questions ==

= Does QuietPulse Analytics set any cookies? =
No. It is completely cookieless and uses no localStorage or sessionStorage tracking identifiers.

= Is QuietPulse Analytics GDPR-ready without additional settings? =
Yes. All privacy protections are active by default immediately after activation – no extra configuration, cookie banners, or third-party data processing agreements are needed for the plugin itself. QuietPulse sets zero cookies, uses no localStorage/sessionStorage tracking IDs, anonymizes IP addresses in memory, hashes visitors with a daily rotating secret salt, and keeps 100% of analytics data on your own WordPress server. Website operators remain solely responsible for their site's overall legal compliance and privacy policy disclosures.

= How does it stay fast with page caching plugins like LiteSpeed Cache? =
Public frontend requests only load 2–3 tiny PHP files. Tracking requests use a compact `< 4.5 KB` (`~1.9 KB` gzipped) script marked `data-no-optimize="1"` and stateless HMAC signatures instead of expiring nonces.

= How are Real Visitors defined? =
By default, a visitor counts as "Real" when they spend at least 10 seconds actively reading a page (or take an intentional action such as an outbound click, download, or form submit), filtering out 0s single- and multi-hit bots. All thresholds and AND/OR presets are customizable under Settings.

= Can I import my existing WP Statistics history? =
Yes. Go to **QuietPulse -> Import & Tools** and click **Run WP Statistics Import** (or run `wp quietpulse import-wp-statistics`). The import is idempotent and preserves the original tables untouched.

== Privacy Policy Note ==

QuietPulse Analytics processes IP addresses only in memory during the request, anonymizes them by default, and hashes them with a daily rotating secret salt so visitor hashes cannot be tracked across days or reversed to personal identities. Optional local GeoIP lookup runs purely on your own server with no third-party data transfer.

== Screenshots ==

1. Overview dashboard showing Real vs. All Visitors & Views KPI cards, Traffic Trend chart with live online badge, and the interactive Deep Ocean Blue world map.
2. Zoomed Europe view on the interactive world map with country hover tooltip and linked Top Countries highlighting (Finland highlighted).
3. Latest Visitors filtered to Real Visitors Only with channel & country filter chips and an expanded horizontal Visitor Journey showing per-page dwell time.
4. Sources view with the built-in Link Tag & UTM Builder, quick-fill category chips, live category match preview, and detected link tags/referrers.
5. Beginner-friendly Real Visitor Rule Builder (expanded) with presets, sliders, and privacy-first cookieless settings.

== External Services ==

QuietPulse Analytics does not send any visitor data to external services. All tracking, hashing, and GeoIP lookups run 100% locally on your own WordPress server.

If an administrator explicitly clicks **Save & Download / Update GeoIP** under **QuietPulse -> Import & Tools**, your server downloads a local `.mmdb` IP geolocation database from the provider you choose:

* **DB-IP City Lite (default, CC BY 4.0):** Downloaded from `https://download.db-ip.com/free/dbip-city-lite-YYYY-MM.mmdb.gz`. No account or API key required. See https://db-ip.com/tos.php and https://db-ip.com/privacy.php.
* **MaxMind GeoLite2-City (optional):** Downloaded from `https://download.maxmind.com/app/geoip_download` using your own MaxMind license key. See https://www.maxmind.com/en/geolite/eula and https://www.maxmind.com/en/privacy-policy.

No visitor IPs or pageview data are transmitted to either provider.

== Legal & Trademark Notice ==

**No Legal Advice & Operator Responsibility:** QuietPulse Analytics is designed with privacy-by-default principles to help website owners collect cookieless analytics with minimal data exposure. However, this plugin and its documentation do not constitute legal advice and cannot guarantee compliance with the GDPR, ePrivacy Directive, CCPA, or other laws. The software is provided "as is" under the GPLv2 (or later) license without warranty or liability of any kind. Website operators remain solely responsible for evaluating their legal obligations, maintaining an accurate privacy policy, and ensuring compliance with applicable regulations in their jurisdiction.

**Trademarks & Independence:** All third-party product names and trademarks mentioned for compatibility or migration purposes (such as Contact Form 7, WPForms, Fluent Forms, Gravity Forms, Ninja Forms, Divi, WP Statistics, DB-IP, and MaxMind GeoLite2) are the property of their respective owners. QuietPulse Analytics is an independent plugin and is not affiliated with, sponsored by, or endorsed by any of those parties.

== Changelog ==

= 1.1.1 =
* Enqueued WordPress Admin Bar CSS through `wp_register_style()`, `wp_enqueue_style()`, and `wp_add_inline_style()` instead of printing an inline `<style>` tag.
* Standardized all plugin prefixes (`>= 4` characters) across JS globals (`quietpulseAdmin`, `quietpulseCfg`), nonces, admin bar node IDs, post list column keys, admin form/query keys, REST API namespace (`quietpulse/v1`), WP-CLI command (`wp quietpulse`), and database tables (`quietpulse_*` with automatic lossless table rename migration on upgrade).
* Optimized the post list `Real / All Views` column to batch-query only the post IDs rendered on the current admin screen with a dedicated `object_id` index, scoped top-source lookups in the Pages report to the displayed rows, and added chunked keyset-paginated streaming for CSV/JSON visitor exports.
* Updated DB-IP and MaxMind Terms/Privacy links in `readme.txt` to verified active HTTP 200 URLs.

= 1.1.0 =
* Added interactive Robinson-projected SVG world map (Deep Ocean Blue palette) with zoom/pan (`+`, `−`, `Reset`, drag-to-pan, mouse-wheel zoom), region focus presets (`World`, `Europe`, `N. America`, `S. America`, `Asia`), microstate markers, linked Top Countries hover highlight, and click-to-filter visitors by country.
* Added global `From – To` custom date picker across Overview, Latest Visitors, Sources, Pages, and Events with URL preservation across tabs and removable date chips.
* Added clickable days and drag-to-select date brushing on the Traffic Trend timeline to drill directly into Latest Visitors for any day or range.
* Bundled Overview KPIs into 4 cohesive cards (Visitors, Views, Engagement, Tracked Events) with real-share progress bars and replaced permanent chart dots with hover-only crosshair tooltips.
* Renamed `Pages & Projects` to generic `Pages` with automatic discovery of all published public WordPress post types.
* Added dedicated `Sources` sub-views (`Channels` | `Categories` | `Link Tags & Referrers`), instant channel share bar hover tooltips, and an interactive **Link Tag & UTM Builder**.
* Added live **Online now (5m)** indicator on Overview and in the WordPress Admin Bar.
* Added official GeoIP provider support for **DB-IP City Lite (CC BY 4.0, free, no account required)** and optional **MaxMind GeoLite2-City (with license key)** via a pure-PHP TAR/GZ extractor.
* Added broad debounced multi-form tracking (Contact Form 7, WPForms, Fluent Forms, Gravity Forms, Ninja Forms, Divi Contact Form, and standard email/contact forms) plus **404 broken-link referrer insights**.
* Added beginner-friendly, collapsible **Real Visitor Rule Builder** (Balanced default: 10s+ active reading time or intentional action), horizontal Visitor Journey layout, optional **Do not store 0-second visits** toggle, and **Send Test Digest Email** button.
* Replaced the placeholder admin header square with the official QuietPulse SVG logo and added legal, GDPR-ready, and trademark notices across docs and Privacy Settings.
* Switched fresh-install default query parameter exclusions to generic preview parameters (`preview`, `et_fb`, `et_pb_preview`) and updated the GeoIP setting label to `Enable local GeoIP City/Country lookup`.
* Added GNU gettext translation template (`languages/quietpulse-analytics.pot`), resolved all WordPress.org Plugin Check (PCP) errors, and hardened LiteSpeed/Cloudflare script optimization exclusions via `wp_script_attributes`.

= 1.0.0 =
* Initial release of QuietPulse Analytics – cookieless, GDPR-ready WordPress analytics built with zero external dependencies and zero tracking cookies.
* Daily rotating cryptographic salt with HMAC-SHA256 hashing over anonymized IP addresses and browser family (no cross-day tracking, no personal data stored).
* Real vs. All visitor separation (Latest Visitors defaults to Real Visitors Only) and expandable Visitor Journeys with per-page dwell time, scroll depth, query tags, and events.
* Link-tag & referrer categorization engine (URL parameters, mobile app referrers, search engines, social networks, and AI assistants) with auto-created categories.
* Pure-PHP MMDB v2 GeoIP reader (IPv4 & IPv6), WordPress Admin Bar quick summary, cache-safe stateless HMAC REST API endpoints (`qp/v1`), outbound/download/form event tracking, optional idempotent historical analytics importer, and WP-CLI commands (`wp qp ...`).
