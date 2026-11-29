# Locate a Doctor

A WordPress plugin that renders a searchable map directory of doctors — map pins
with clustering, text/accreditation filtering, a grid/list toggle, and a
"find doctors near me" option. Doctors are stored as a custom post type and can
be seeded from a CSV export (including the iMIS Smart Maps export).

It uses **Leaflet + OpenStreetMap**, so **no Google Maps API key or billing is
required**. A Google key can optionally be added later for faster, more accurate
geocoding.

## Install

1. Download this repository as a ZIP (or build one from the repo root).
2. In WordPress: **Plugins → Add New → Upload Plugin**, upload the ZIP, Activate.
3. A **Doctors** menu appears in the admin.

## Quick start

1. **Doctors → Import / Geocode** — upload a CSV of doctors (see `examples/`).
   The iMIS Smart Maps export is recognised directly; only `name` (or
   `FirstName` + `LastName`) is required.
2. If coordinates are blank, use the **Geocoding** tool on that screen to fill
   them from the addresses.
3. Add the shortcode `[locate_a_doctor]` to a page, or the
   **Locate a Doctor Map** block. Limit to a region with
   `[locate_a_doctor region="AU"]` or `region="NZ"`.

## Privacy

This is a public directory, so the importer is built to protect personal data:

- Rows whose `OptOut` column is true are never published.
- If an `address_type` / `address_purpose` column is present, only
  practice/work addresses are imported (home/personal rows are skipped).

The reliable control is still to filter these out in the source query; the
plugin enforces them as a safety net.

## Layout

| Path | What it is |
|------|------------|
| `locate-a-doctor.php` | Plugin bootstrap |
| `includes/` | Post type, meta, geocoder, REST, shortcode, block, importer, settings |
| `assets/` | Front-end CSS/JS and the block editor script |
| `languages/` | Translation files (`.po`/`.mo`) |
| `readme.txt` | WordPress-style plugin readme |
| `examples/` | Sample CSVs, a page-import XML, and the intro content blocks |

## Examples

- `examples/sample-imis-export.csv` — mirrors the iMIS Smart Maps query columns.
- `examples/sample-doctors.csv` — the plugin's own simple column format.
- `examples/locate-a-doctor-pages.xml` — WordPress import file that creates the
  AU and NZ pages (intro content + map) in one step.
- `examples/intro-block-au.html` / `intro-block-nz.html` — the intro content to
  paste into a Custom HTML block above the map.
- `examples/scan-your-skin-finder-pages.xml` — WordPress import file that creates
  the two consumer "Scan Your Skin" finders (`scan-locate-a-doctor-au` /
  `scan-locate-a-doctor-nz`). They reuse the same directory and feed — just
  `region="AU"`/`"NZ"` with the public "Accredited Doctor Service" framing — so no
  new data or feed is involved.
- `examples/scan-intro-block-au.html` / `scan-intro-block-nz.html` — the Scan Your
  Skin intro content for those finders.

## Requirements

WordPress 6.4+, PHP 8.1+.

## Licence

GPL-2.0-or-later.
