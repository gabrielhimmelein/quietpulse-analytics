# Project Agent Guidelines – QuietPulse Analytics

## Mandatory DESIGN.md Rule

- Maintain `DESIGN.md` in the project root with every commit/change (mark completed tasks `[x]`, document the actual final design, keep compact).
- `DESIGN.md` and `AGENTS.md` are excluded from `dist/quietpulse-analytics.zip` via `scripts/build-wporg-zip.sh`.

## WordPress.org & Release Conventions

- **Prefixes:** Always use `quietpulse` / `quietpulse_` / `quietpulse-` (`>= 4` chars) for globals, options, transients, nonces, handles, node IDs, REST namespace (`quietpulse/v1`), CLI command (`wp quietpulse`), and DB tables.
- **Assets:** Never echo raw `<style>` or `<script>` tags in PHP. Use `wp_enqueue_*` / `wp_add_inline_*`. Keep `assets/js/pulse.min.js` synced from `assets/js/pulse.js` via `terser`.
- **Changelogs & Commits:** Never mention legacy competitor plugin names in `CHANGELOG.md`, `readme.txt` Changelog, or Git commit messages. Never force-push `main` on the public repo.
- **Typography:** Always use ` – ` (`U+2013` with surrounding spaces) instead of em-dashes (`U+2014`).
