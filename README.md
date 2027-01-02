![QuietPulse Analytics](wordpress-org-assets/banner-1544x500.png)

# QuietPulse Analytics

Ultra-lightweight, cookieless WordPress analytics – GDPR-ready out of the box with no additional settings required, built for speed, accuracy, and full data ownership.

**[Download Latest Release (`quietpulse-analytics.zip`)](https://github.com/gabrielhimmelein/quietpulse-analytics/releases/latest/download/quietpulse-analytics.zip)** · [All Releases](https://github.com/gabrielhimmelein/quietpulse-analytics/releases) · [Changelog](CHANGELOG.md)

## Download & Installation (Without WordPress.org)

You can install QuietPulse Analytics directly from GitHub without waiting for or using WordPress.org.

### Option 1: WordPress Admin Upload (Recommended)

1. Download the latest installable ZIP: [`quietpulse-analytics.zip`](https://github.com/gabrielhimmelein/quietpulse-analytics/releases/latest/download/quietpulse-analytics.zip) *(or browse [all releases](https://github.com/gabrielhimmelein/quietpulse-analytics/releases))*.
2. In your WordPress admin, go to **Plugins -> Add New -> Upload Plugin**.
3. Select `quietpulse-analytics.zip`, click **Install Now**, and then **Activate Plugin**.
4. Open **QuietPulse -> Overview**.

### Option 2: WP-CLI

```bash
wp plugin install https://github.com/gabrielhimmelein/quietpulse-analytics/releases/latest/download/quietpulse-analytics.zip --activate
```

### Option 3: Build ZIP from Source

```bash
git clone https://github.com/gabrielhimmelein/quietpulse-analytics.git
cd quietpulse-analytics
./scripts/build-wporg-zip.sh
```

The ready-to-upload plugin archive is generated at `dist/quietpulse-analytics.zip`.

### Updating

Download the newest [`quietpulse-analytics.zip`](https://github.com/gabrielhimmelein/quietpulse-analytics/releases/latest/download/quietpulse-analytics.zip) and upload it again via **Plugins -> Add New -> Upload Plugin** (choose **Replace current with uploaded**), or run:

```bash
wp plugin install https://github.com/gabrielhimmelein/quietpulse-analytics/releases/latest/download/quietpulse-analytics.zip --force
```

All existing settings and analytics data are preserved.

## Highlights

- **GDPR-Ready Out of the Box (No Extra Settings):** Zero cookies, zero localStorage IDs, zero third-party data transfer, and IP anonymization + daily rotating HMAC-SHA256 visitor hashing active immediately on activation.
- **Real vs. All Visitors Separation:** Default filter (`>= 10s` active reading or intentional action, filtering out 0s single- and multi-hit bots; configurable presets and sliders). Latest Visitors shows **Real Visitors Only** by default.
- **Interactive World Map & Region Zoom:** Local Robinson-projected SVG map (zero external JS libraries) in Deep Ocean Blue with zoom/pan, region focus buttons (`World`, `Europe`, `N. America`, `S. America`, `Asia`), linked sidebar hover, and click-to-filter visitors.
- **Custom Date Ranges & Timeline Drill-Down:** Global `From – To` date picker across all tabs plus clickable days and drag-to-select date brushing on the Traffic Trend chart.
- **Expandable Visitor Journeys:** Exact page sequence, per-page dwell time, scroll depth, query tags, and outbound/download/form events.
- **Link Tags, Channels, Categories & Link Builder:** Parses `utm_source`, `ref`, `source`, mobile app referrers (`android-app://com.linkedin.android/`), search engines, social networks, and AI assistants. Includes dedicated **Channels** | **Categories** | **Link Tags & Referrers** views and a built-in **Link Tag & UTM Builder**.
- **Live Online Indicator & Admin Bar Summary:** Shows active visitors from the last 5 minutes plus today's Real Visitors in the WordPress admin bar and dashboard.
- **Broad Form & Event Tracking:** Outbound link clicks, file downloads, Contact Form 7, WPForms, Fluent Forms, Gravity Forms, Ninja Forms, Divi Contact Form, and standard email/contact forms.
- **404 Broken-Link Referrer Insights:** Shows which external referrers send visitors to missing 404 URLs.
- **Pure-PHP Local GeoIP (DB-IP Lite & MaxMind):** Zero-dependency MMDB v2 reader (IPv4 + IPv6) supporting free **DB-IP City Lite (CC BY 4.0)** out of the box or **MaxMind GeoLite2-City** with your own license key.
- **Translation-Ready (i18n):** Includes `languages/quietpulse-analytics.pot` with the `quietpulse-analytics` text domain.
- **Minimal Resource Footprint:** Strict lazy loading (`3` PHP files on frontend requests), single compact option row, 5 tightly indexed InnoDB tables, zero external JS/CSS libraries, 1 daily maintenance cron hook.
- **Built-In WP Statistics Migration:** Optional idempotent importer for visitors, pageviews, daily summaries, settings, and GeoLite2 DB (leaves original tables untouched).

## WP-CLI Commands

```bash
wp quietpulse status
wp quietpulse import-wp-statistics [--dry-run]
wp quietpulse recategorize
wp quietpulse prune
wp quietpulse benchmark
```

## Legal & Trademark Notice

**No Legal Advice & Operator Responsibility:** QuietPulse Analytics is designed with privacy-by-default principles to help website owners collect cookieless analytics with minimal data exposure. However, this plugin and its documentation do not constitute legal advice and cannot guarantee compliance with the GDPR, ePrivacy Directive, CCPA, or other laws. The software is provided "as is" under the GPLv2 (or later) license without warranty or liability of any kind. Website operators remain solely responsible for evaluating their legal obligations, maintaining an accurate privacy policy, and ensuring compliance with applicable regulations in their jurisdiction.

**Trademarks & Independence:** All third-party product names and trademarks mentioned for compatibility or migration purposes (such as Contact Form 7, WPForms, Fluent Forms, Gravity Forms, Ninja Forms, Divi, WP Statistics, DB-IP, and MaxMind GeoLite2) are the property of their respective owners. QuietPulse Analytics is an independent plugin and is not affiliated with, sponsored by, or endorsed by any of those parties.
