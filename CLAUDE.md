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
| `includes/class-lad-importer.php` | CSV importer + geocoder; both run in AJAX batches with a progress bar |
| `includes/class-lad-single.php` | Swaps the theme's single view for the doctor profile template |
| `includes/class-lad-settings.php` | Settings (map centre/zoom, optional Google key, directory URL) |
| `templates/single-lad-doctor.php` | Doctor profile page (details + an OpenStreetMap embed) |
| `assets/js/admin-import.js` | Drives the batched import/geocode progress on the admin page |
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

**Multiple practice locations.** A doctor who works at several clinics gets one
record (one pin) *per location*. When a row carries a `location_id` (e.g. the SCCA
workplace address number, hidden meta `_lad_location_id`), the match key becomes
**iMIS ID + location_id**: an exact match updates that location, a legacy record
with the same iMIS ID but no location_id yet is absorbed (migrating pre-1.6.0
single-location doctors without duplicating them), otherwise a new record is
created. Opt-out/non-practice drafts *every* record for that iMIS ID. The source
SCCA view returns one row per workplace, so don't DISTINCT that away — each row is
a real location; alias the workplace address as `address`, the workplace name as
`clinic`, and the workplace address number as `location_id`.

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

## Import & geocoding (batched)

Both the CSV import and the geocoder run in **small AJAX batches** so a large job
never hits the web server's gateway timeout (which shows as a **502**) or the PHP
memory limit — the earlier synchronous versions did, on a few-hundred-row import.

- Import: the upload is parsed into a transient job (`lad_import_job_<user>`),
  then `assets/js/admin-import.js` calls `wp_ajax_lad_import_step` repeatedly
  (`IMPORT_CHUNK` rows each) with a progress bar; resumable, deletes the job when done.
- Geocode: `wp_ajax_lad_geocode_step` does `GEOCODE_CHUNK` lookups per call via
  Nominatim (~1s each, fair-use) or instantly via Google if a key is set; the JS
  loops until none remain. The `_lad_geocode_failed` marker is cleared on every
  import so corrected addresses are retried.
- Don't put the uploaded CSV in `wp-content/uploads/` — it's web-served (and
  YunoHost is nginx, so `.htaccess` deny won't protect it). The transient keeps
  the personal data in the database instead.

## Deliberately out of scope

- iMIS member **logins/accounts** — this publishes doctor *records*, not identities.
- A per-doctor **enquiry form** — contact is via the phone/email links on each card.

Add either only if the user asks.

## Front-end pages

Two pages (AU, NZ) each hold an intro content block (see `examples/`) above
`[locate_a_doctor region="AU"|"NZ"]`. `examples/locate-a-doctor-pages.xml` creates
both via Tools → Import → WordPress.
