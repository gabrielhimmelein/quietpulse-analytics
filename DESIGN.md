# QuietPulse Analytics – Design Overview

## Architecture

QuietPulse Analytics is a minimal, zero-dependency, cookieless WordPress analytics plugin (`GPL-2.0-or-later`, text domain `quietpulse-analytics`).

- **Public frontend footprint:** Only `class-settings.php` and `class-tracker.php` load on anonymous page views (plus `class-admin-bar.php` for authorized logged-in users). Tracker JS (`assets/js/pulse.min.js`, built from `assets/js/pulse.js` via `terser`) uses `window.quietpulseCfg` and is protected from LiteSpeed/Cloudflare optimization via `wp_script_attributes` and `wp_inline_script_attributes`.
- **Stateless REST tracking (`quietpulse/v1`):** `/hit`, `/ping`, and `/event` use stateless HMAC signatures (cache-safe behind full-page caching) and daily rotating salt (`quietpulse_daily_salt`) with IP anonymization.
- **Database schema (`{$wpdb->prefix}quietpulse_*`):** 5 tightly indexed InnoDB tables (`categories`, `visitors`, `views`, `events`, `daily_stats`), plus a single autoloaded settings option (`quietpulse_settings`). `Schema::install()` handles idempotent creation, default category seeding, and atomic `RENAME TABLE` upgrades from legacy `qp_*` tables (`QUIETPULSE_DB_VERSION = 1.1.0`).
- **Admin UI & tooling:** Lazy-loaded `class-admin.php`, `class-analytics.php`, `class-classifier.php`, `class-geoip.php` (pure-PHP MMDB v2 reader for DB-IP City Lite and MaxMind GeoLite2), `class-importer.php`, `class-cron.php` (1 daily maintenance hook), and `class-cli.php` (`wp quietpulse ...`).

## Key Technical Decisions

- **Prefix standard:** All globals, options, transients, nonces, admin bar nodes/classes, post column keys, REST routes, WP-CLI commands, and DB tables use `quietpulse` / `quietpulse_` / `quietpulse-` (`>= 4` distinct chars).
- **Asset loading:** All CSS/JS is loaded via WordPress enqueue APIs (`wp_enqueue_style`, `wp_enqueue_script`, `wp_add_inline_style`, `wp_add_inline_script`) – zero raw `<style>` or `<script>` tags in PHP.
- **Scalability:** Post list `Real / All Views` column batch-queries only the IDs on the current `$wp_query` screen using `KEY object_id (object_id)`. Visitor exports stream in 1,000-row keyset-paginated chunks. Pages report `top_src_rows` queries are scoped to the displayed top paths.
- **Privacy defaults:** Zero cookies, zero localStorage tracking IDs, default IP anonymization, Balanced real-visitor rule (`10s+` active reading or intentional action), optional `skip_zero_dwell_storage` toggle.

## Release Summary

- **v1.0.0 & v1.1.0 (completed):** Core cookieless engine, daily HMAC hashing, Real vs. All separation, horizontal Visitor Journeys, link-tag/referrer categorization, Robinson SVG world map with zoom/pan and region presets, custom `From – To` date ranges and timeline brushing, Sources sub-views & Link Tag Builder, DB-IP Lite / MaxMind GeoIP reader, multi-form tracking, 404 referrer insights, admin bar summary, `.pot` template, GitHub Release download workflow.
- **v1.1.1 – WordPress.org Review Fixes:**
  - [x] Enqueue Admin Bar CSS via `wp_register_style()` / `wp_enqueue_style()` / `wp_add_inline_style()` (`includes/class-admin-bar.php`).
  - [x] Complete `>= 4`-char prefix sweep (`quietpulseAdmin`, `quietpulseCfg` + synced `pulse.min.js`, nonces, admin bar nodes/classes, `quietpulse_views`, form/query keys, REST `quietpulse/v1`, WP-CLI `wp quietpulse`, lossless `qp_*` -> `quietpulse_*` DB migration).
  - [x] Replace 404 DB-IP URLs with verified HTTP 200 URLs (`tos.php`, `privacy.php`, canonical MaxMind `geolite/eula`) in `readme.txt`.
  - [x] Batch-query post list `Real / All Views` column per screen + add `KEY object_id` index + stream CSV/JSON exports + scope Pages report top-source lookup.
  - [x] Verify PCP `0 ERRORs`, live migration row-count parity, cached frontend tags, visual checks, GitHub Release `v1.1.1`, and website repo sync.
