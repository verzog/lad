# CLAUDE.md — Locate a Doctor

Brief for working on this repository with Claude Code.

## What this is

A single WordPress plugin (**Locate a Doctor**) that renders a public, searchable
map directory of doctors. It is a rebuild of the Skin Cancer College Australasia
"Locate a Doctor" tool that previously ran inside iMIS (Causeis Smart Maps).

The repo root **is** the installable plugin: zip the root and upload it via
Plugins → Add New → Upload Plugin.

## Stack & layout

- PHP 8.1+, WordPress 6.4+. No build step, no Composer, no npm.
- Map: **Leaflet + OpenStreetMap** (loaded from unpkg CDN). **No Google Maps key
  or billing required.** A Google key is optional, for geocoding only.

| Path | Role |
|------|------|
| `locate-a-doctor.php` | Bootstrap: constants, loads classes, activation hooks |
| `includes/class-lad-cpt.php` | `lad_doctor` post type + `lad_accreditation` taxonomy |
| `includes/class-lad-meta.php` | Doctor fields (meta) + admin edit box; `fields()` is the single source of truth |
| `includes/class-lad-geocode.php` | Address → lat/lng (Nominatim, or Google if a key is set) |
| `includes/class-lad-rest.php` | Public `GET /wp-json/lad/v1/doctors` (publish-only) feeding the map JS |
| `includes/class-lad-shortcode.php` | `[locate_a_doctor]`; enqueues Leaflet + assets |
| `includes/class-lad-block.php` | "Locate a Doctor Map" block (wraps the shortcode) |
| `includes/class-lad-importer.php` | CSV importer + batched geocoding admin tool |
| `includes/class-lad-settings.php` | Settings (map centre/zoom, optional Google key) |
| `assets/js/locate-a-doctor.js` | Front-end map/cards/filter/near-me (plain JS) |
| `assets/js/block.js` | Block editor script (plain JS, no JSX) |
| `assets/css/locate-a-doctor.css` | Front-end styles (brand colours as CSS vars) |
| `examples/` | Sample CSVs, page-import XML, intro content blocks (not shipped) |

## Conventions

- **Australian English** in UI/readme text (customise, organise, centre, enrolment).
- **No build step.** `assets/js/*.js` are shipped as-is — edit them directly.
- Bump `LAD_VERSION` (in `locate-a-doctor.php`) **and** the `readme.txt` changelog
  whenever CSS/JS/behaviour changes — it is the cache-buster for enqueued assets.
- Escape output (`esc_html`, `esc_attr`, `esc_url`); build DOM in JS with
  `textContent`, never `innerHTML`, for doctor data.
- Checks before committing: `composer lint` (parallel-lint), `composer phpcs`
  (warnings fail), `composer test` (PHPUnit), and `node --check` on both JS files.

## House standard & licence

This follows the **verzog WordPress plugin standard** — the reference plugin is
`verzog/wormiss`. Shared conventions:

- **Licence GPL-3.0-or-later.** Every PHP file opens with the GPLv3 boilerplate
  comment, then a docblock with `@copyright 2026 Vernon Spain` and the GPL v3
  `@license`. `LICENSE` holds the GPLv3 text. Copyright year = year the file was
  first created; don't bump it when editing.
- **WordPress Coding Standards** via `phpcs.xml.dist` (WPCS + PHPCompatibilityWP,
  `testVersion 8.1-`). WPCS means **tab indentation** and Yoda conditions — run
  `composer phpcs` (and `composer run -- phpcbf` to auto-fix) before pushing.
- **CI** (`.github/workflows/ci.yml`): a static stage (lint, phpcs, a header↔
  constant↔readme version-match, an LF/trailing-whitespace/stray-image guard)
  then a PHPUnit matrix (WP 6.4→latest, PHP 8.1→8.4, MySQL + MariaDB), `TZ`
  Australia/Sydney. Warnings fail. Keep the three versions in step or CI goes red.
- **Release** (`.github/workflows/release.yml`): publishing a GitHub release tag
  `vX.Y.Z` (matching the plugin `Version`) builds `locate-a-doctor-<tag>.zip` with
  a `locate-a-doctor/` root folder and attaches it. Never attach zips by hand.
- **`.gitattributes`**: LF endings; dev files (`.github`, `tests`, `examples`,
  composer/phpcs/phpunit configs, `CLAUDE.md`) are `export-ignore`d so they stay
  out of the release zip. `uninstall.php` removes the plugin's options (doctor
  records are left in place on purpose).

## Data model & iMIS import

Each doctor is a `lad_doctor` post: title = doctor name, featured image = photo,
meta fields defined in `LAD_Meta::fields()` (clinic, address, suburb, state,
postcode, region, phone, email, website, latitude, longitude) plus a hidden
`_lad_imis_id`. Accreditation is the `lad_accreditation` taxonomy.

The importer (`normalize_row()`) accepts the plugin's own column names **and** the
iMIS Smart Maps export directly: `FirstName`+`LastName`→name, `Company`→clinic,
`AddressNumber1`/`AddressNumber2` (or `FullAddress`)→address, `City`→suburb,
`County`→state, `Country`→region (normalised to AU/NZ), `Work Phone`, `Zip`,
`Latitude`/`Longitude`, `iMISID`→match key. Headers are matched case-insensitively
and space-insensitively, with a UTF-8 BOM stripped from the first header.

Re-imports match an existing doctor by **iMIS ID first**, then website, then email,
then exact name — but a website/email/name match is rejected if the existing post
has a *different* iMIS ID (so two doctors sharing a clinic contact never merge).

## Privacy — treat as load-bearing

This is a **public** directory. Protections, in the importer:

- **OptOut**: a truthy `OptOut` / `opt_out` column is never published; an already-
  published matching doctor is **set to draft** (`unpublish_existing()`) so
  withdrawn consent is enforced on re-import.
- **Address type**: when an `address_type` / `address_purpose` column is present,
  only practice/work values import; home/personal rows are skipped (and also
  unpublish an existing record).
- The source iMIS query is expected to filter opt-outs and non-practice addresses
  too; the plugin is the safety net, not the only line of defence.

Never weaken these to make a demo pass. The REST endpoint serves `publish` only —
keep it that way.

## Geocoding

iMIS coordinates are often blank, so after import run Doctors → Import / Geocode.
It geocodes up to `GEOCODE_BATCH` (50) per click via Nominatim (~1s each, fair-use),
or instantly via Google if a key is set. The `_lad_geocode_failed` marker is
cleared on every import so corrected addresses are retried.

## Deliberately out of scope

- iMIS member **logins/accounts** — this publishes doctor *records*, not identities.
- A per-doctor **enquiry form** — contact is via the phone/email links on each card.

Add either only if the user asks.

## Front-end pages

Two pages (AU, NZ) each hold an intro content block (see `examples/`) above
`[locate_a_doctor region="AU"|"NZ"]`. `examples/locate-a-doctor-pages.xml` creates
both via Tools → Import → WordPress.
