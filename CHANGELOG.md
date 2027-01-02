# Changelog

All notable changes to QuietPulse Analytics are documented in this file.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and this project uses [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.1.1] – 2027-01-02

### Changed
- Enqueued WordPress Admin Bar CSS via `wp_register_style()`, `wp_enqueue_style()`, and `wp_add_inline_style()` on `wp_enqueue_scripts` and `admin_enqueue_scripts` instead of outputting a raw `<style>` tag.
- Standardized all plugin prefixes (`>= 4` characters) across JS globals (`quietpulseAdmin`, `quietpulseCfg` with synced minified tracker), nonces, admin bar node IDs and CSS classes, post list column keys (`quietpulse_views`), admin form/query parameters, REST API namespace (`quietpulse/v1`), WP-CLI command (`wp quietpulse`), and database tables (`quietpulse_*` via automatic lossless `RENAME TABLE` migration on upgrade).
- Rebuilt `assets/js/pulse.min.js` from `assets/js/pulse.js` via `terser`.

### Fixed
- Eliminated full-table aggregation in the post list `Real / All Views` column by batch-querying only the post IDs displayed on the current admin screen, backed by a new `object_id` index on `quietpulse_views`.
- Hardened CSV/JSON visitor exports with chunked keyset-paginated streaming (`1,000` rows per batch) and scoped top-source lookups in the Pages report to the displayed paths.
- Updated DB-IP (`tos.php`, `privacy.php`) and MaxMind (`geolite/eula`) Terms/Privacy links in `readme.txt` to verified active HTTP 200 URLs.

## [1.1.0] – 2026-12-28

### Added
- Interactive Robinson-projected SVG world map (Deep Ocean Blue palette) with zoom/pan (`+`, `−`, `Reset`, drag-to-pan, mouse-wheel zoom), region focus presets (`World`, `Europe`, `N. America`, `S. America`, `Asia`), microstate markers, linked Top Countries sidebar hover highlight, and click-to-filter visitors by country.
- Global `From – To` custom date picker across Overview, Latest Visitors, Sources, Pages, and Events with URL preservation across tabs and removable date chips.
- Clickable days and drag-to-select date brushing on the Traffic Trend timeline to drill directly into Latest Visitors for the selected day or range.
- Dedicated `Sources` sub-views (`Channels` | `Categories` | `Link Tags & Referrers`) with channel/category/country filter chips in Latest Visitors and instant channel share bar hover tooltips.
- Built-in **Link Tag & UTM Builder** under `Sources -> Link Tags & Referrers` with quick-fill category chips, live category match preview, and one-click copy.
- Live **Online now (5m)** indicator on the Overview dashboard and in the WordPress Admin Bar.
- Official GeoIP provider support for **DB-IP City Lite (CC BY 4.0, free, no account required)** and optional **MaxMind GeoLite2-City (with license key)** via a pure-PHP TAR/GZ extractor.
- Broad debounced multi-form conversion tracking (Contact Form 7, WPForms, Fluent Forms, Gravity Forms, Ninja Forms, Divi Contact Form, and standard email/contact forms).
- **404 broken-link referrer insights** under `Pages`.
- Beginner-friendly, collapsible **Real Visitor Rule Builder** with presets, sliders, and customizable AND/OR logic (Balanced default: 10s+ active reading time or intentional action).
- Optional **Do not store 0-second visits in the database** privacy toggle (disabled by default).
- **Send Test Digest Email** button under `Settings`, enriched weekly digest with Top Source and Top Page, and GNU gettext translation template (`languages/quietpulse-analytics.pot`).
- Legal, GDPR-ready, and trademark notices in `readme.txt`, `README.md`, and the Privacy Settings card.

### Changed
- Bundled Overview KPIs into 4 cohesive cards (Visitors, Views, Engagement, Tracked Events) with real-share progress bars.
- Replaced permanent chart dots with clean lines and hover-only crosshair tooltips for readability across long ranges.
- Renamed `Pages & Projects` to generic `Pages` with automatic discovery of all published public WordPress post types.
- Displayed Visitor Journey steps horizontally with arrow connectors when space allows.
- Replaced the placeholder admin header square with the official QuietPulse SVG logo.
- Switched default fresh-install query parameter exclusions to generic preview parameters (`preview`, `et_fb`, `et_pb_preview`) and updated the GeoIP setting label to `Enable local GeoIP City/Country lookup`.
- Ensured external tracker script optimization exclusions apply independently via `wp_script_attributes` alongside `wp_inline_script_attributes` (full LiteSpeed Cache & Cloudflare compatibility).

### Fixed
- Resolved all WordPress.org Plugin Check (PCP) errors (`hidden_files`, input sanitization, translator comments, global prefixing, `WP_Filesystem` file operations, script enqueueing, and readme metadata).
- Fixed `POST` form key sanitization ordering and `min()`/`max()` escaping in admin views.

## [1.0.0] – 2026-12-27

### Added
- Initial release of QuietPulse Analytics – cookieless, GDPR-ready WordPress analytics built with zero external dependencies and zero tracking cookies.
- Daily rotating cryptographic salt with HMAC-SHA256 hashing over anonymized IP addresses and browser family (no cross-day tracking, no personal data stored).
- Real vs. All visitor separation with Latest Visitors defaulting to Real Visitors Only.
- Expandable Visitor Journeys showing exact chronological page paths, per-page dwell time, scroll depth, query tags, and events.
- Link-tag & referrer categorization engine parsing URL parameters (`utm_source`, `ref`, `source`, etc.), mobile app referrers (such as `android-app://com.linkedin.android/`), search engines, social networks, and AI assistants, with auto-created category support.
- Pure-PHP MMDB v2 GeoIP reader (IPv4 & IPv6) with zero Composer or extension requirements.
- WordPress Admin Bar quick summary with today's Real Visitors and breakdown popover.
- Cache-safe stateless HMAC REST API endpoints (`qp/v1`) and lightweight frontend beacon.
- Outbound link click, file download, and form submission event tracking.
- Optional idempotent historical analytics importer (leaves source tables untouched).
- WP-CLI command suite (`wp qp status`, `wp qp recategorize`, `wp qp prune`, `wp qp benchmark`).
