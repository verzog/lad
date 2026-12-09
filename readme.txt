=== Locate a Doctor ===
Contributors: verzog
Tags: map, directory, doctors, leaflet, locator
Requires at least: 6.4
Tested up to: 7.1
Requires PHP: 8.1
Stable tag: 1.10.0
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

A searchable map directory of doctors — map pins, clustering, filtering, grid/list view, and "find doctors near me". No API key required.

== Description ==

This plugin recreates a "Locate a Doctor" tool in WordPress. Doctors are stored
as their own kind of record (a "Doctor" custom post type) that you edit in the
WordPress admin. On the front end, a shortcode or block shows:

* An interactive map (OpenStreetMap via Leaflet) with a pin for each doctor.
* Pins that cluster together when zoomed out.
* A search box (name, suburb, postcode) and an accreditation filter.
* A grid/list toggle.
* A "Use my location" button that sorts doctors by distance from the visitor.

It uses OpenStreetMap, so **no Google Maps API key and no billing are required**.
If you later add a Google Maps API key on the settings page, the plugin will use
Google for geocoding addresses instead.

== Installation ==

1. In WordPress, go to Plugins → Add New → Upload Plugin, choose the plugin ZIP,
   and click Install Now, then Activate.
2. Go to Doctors → Import / Geocode and upload your CSV of doctors
   (see sample-doctors.csv for the column format). Only "name" is required.
3. If your CSV had no latitude/longitude columns, use the Geocoding tool on that
   same page to look up coordinates from the addresses (click the button until
   none remain).
4. Create or edit a page and add the shortcode `[locate_a_doctor]`
   (or the "Locate a Doctor Map" block). To show one region only, use
   `[locate_a_doctor region="AU"]` or `[locate_a_doctor region="NZ"]`.

== Shortcode attributes ==

* `region` — "AU", "NZ", or empty for all doctors. Default: empty.
* `height` — map height in pixels. Default: 520.

Example: `[locate_a_doctor region="AU" height="600"]`

== CSV columns ==

name, clinic, address, suburb, state, postcode, region, phone, email, website,
accreditation, latitude, longitude, photo_url, bio

* `region` should be AU or NZ.
* `accreditation` can list several, separated by a | (pipe) character.
* `latitude`/`longitude` are optional — if blank, use the Geocoding tool.
* `photo_url` is optional — if set, the image is imported as the doctor's photo.

== iMIS Smart Maps export ==

You can import the CSV from the iMIS Smart Maps query directly, without renaming
columns. These headers are recognised automatically:

* FirstName + LastName -> doctor name (the card title)
* Company -> clinic
* AddressNumber1 + AddressNumber2 (or FullAddress) -> address
* City -> suburb, County -> state, Country -> region (AU/NZ)
* Email, Website, Latitude, Longitude -> as-is
* iMISID -> stable key used to match rows on re-import

Because the export already has Latitude/Longitude, no geocoding is needed.

== Changelog ==

= 1.10.0 =
* The Doctors list in the admin now flags any doctor with no map pin. A new
  "Map pin" column shows whether each doctor is on the map, still waiting to be
  geocoded, or failed geocoding; a "No map pin" filter link (with a count) lists
  just those doctors; and a notice links to the geocoding tool. Doctors with no
  coordinates never appear on the public map, so this makes them easy to spot and
  fix.

= 1.9.1 =
* Geocoding now spells out common, unambiguous street-type abbreviations ("Tce"
  to "Terrace", "Rd" to "Road") before looking up an address, and limits the
  search to the country named at the end of the address. OpenStreetMap matches
  the full words far more reliably, so an address such as "161 Given Tce,
  Paddington" no longer lands its pin on the wrong street. Abbreviations that are
  also words or titles ("St" as in "St Lucia", "Dr" as in "Dr Mary Glowrey
  Drive") are left unchanged. Existing pins keep their saved coordinates — clear
  a doctor's latitude/longitude and re-run the geocoder to apply the improved
  lookup.

= 1.9.0 =
* The doctor edit screen now has a "Profile preview" box that shows the finished
  public profile card, rendered from the saved details, so someone adding a
  doctor by hand can see what the page will look like. It uses the same template
  and styles as the live page (so it can't drift from it) and refreshes when the
  doctor is saved.

= 1.8.3 =
* More robust geocoding: when an imported address already names its country
  (e.g. the iMIS GeocodeAddress), it is now used exactly as given instead of
  having the separate region/state/postcode appended. That stops a mis-set
  region or a mismatched postcode from turning a valid address into an
  impossible, conflicting query — a few addresses that previously failed now
  resolve.

= 1.8.2 =
* Geocoding diagnostics: the Import / Geocode page now lists the doctors whose
  address could not be matched, with the reason for each (e.g. Google billing
  not enabled, or an address that can't be placed), and a per-reason summary.
* New "Retry failed addresses" button re-attempts just the failed doctors —
  handy after enabling Google billing or correcting an address — without
  re-importing the whole file.

= 1.8.1 =
* Each doctor profile now also has an "Open in Google Maps" link next to the
  map (the embedded map stays OpenStreetMap), for visitors who prefer Google
  Maps for directions.

= 1.8.0 =
* Optional "remove doctors not in this file" step on import, for enforcing
  opt-outs and clearing doctors who have left. It is off until enabled in
  Settings (a deliberate kill-switch), asks you to confirm the number before
  removing anything, and compares against either the regions in the file or the
  whole directory (your choice per import). Removed doctors are moved to Trash
  and permanently deleted after 7 days by a daily cleanup task, so a mistake can
  be undone from the Trash in the meantime. Doctors added by hand are never
  touched. Opting a doctor out this way also removes all of their locations.

= 1.7.1 =
* The directory list now follows the map: it shows the doctors currently in
  view and updates as you zoom or pan, instead of one very long list. Doctors
  without map coordinates are always listed (they can't be placed on the map).

= 1.7.0 =
* Redesigned the doctor profile page into a branded card: a photo/clinic/
  accreditation header with "Back to search", "Share profile" and "Send
  enquiry" actions, an About section, a Contact Details and Address two-column
  row, and the map. "Send enquiry" opens an email to the clinic; "Share
  profile" uses the device share sheet or copies the link.

= 1.6.2 =
* Geocoding is much more reliable: the address sent to the geocoder no longer
  repeats the suburb/state/postcode that a full address line (e.g. the iMIS
  GeocodeAddress) already contains — that duplication was causing many lookups
  to fail. If the full street address still can't be matched, the geocoder now
  falls back to a suburb-level lookup so the pin lands in the right town.
* Fixed the geocoding progress messages showing a literal "%s" instead of the
  number of doctors remaining / not matched.

= 1.6.1 =
* The doctor profile page now renders inside the active theme, so it keeps the
  site's header, footer and branding instead of falling back to a bare,
  unstyled layout on block (full-site-editing) themes.
* The address line no longer repeats the suburb and postcode when the imported
  address already contains them (e.g. the iMIS GeocodeAddress).
* A doctor without map coordinates yet now shows a "View location on a map"
  link from the address, instead of no map at all.

= 1.6.0 =
* Multiple practice locations: a doctor who works at several clinics can now
  appear at each one (a pin per clinic). Add a per-location id column
  (location_id) to the CSV — e.g. the SCCA workplace address number — and the
  importer keeps one record per doctor+location instead of collapsing them.
  Doctors imported before this (iMIS ID only) are migrated, not duplicated.
* A GeocodeAddress column (from the iMIS Smart Maps multi-location export) is
  used as both the clinic address and the per-location key, so that export
  works without adding or duplicating any column.
* Opting a doctor out now unpublishes all of their locations.
* The front-end search now also matches the full address.

= 1.5.0 =
* Import and geocoding now run in small automatic batches driven by the browser
  with a progress bar, so a large CSV no longer times out (the 502 error) and
  geocoding no longer needs repeated clicking. Imports are resumable.
* Each doctor now has a proper profile page (photo, clinic, address, phone,
  email, accreditation, a map and a back-to-directory link) instead of the
  theme's default post layout.
* New optional "Directory page URL" setting for the profile's back link.
* The map can now be full width: [locate_a_doctor full="yes"] spans the whole
  browser width, and layout="stacked" puts a full-width map above the results.
  Both are also toggles on the block.

= 1.4.0 =
* Opt-out / non-practice rows now unpublish an already-published doctor on
  re-import, so withdrawn consent is enforced (was: skipped but left visible).
* Re-import no longer merges two different doctors who share a clinic website
  or email: a website/email/name match is rejected if the existing post has a
  different iMIS ID.
* An empty accreditation value in the CSV now clears the doctor's terms
  (instead of keeping stale badges); a CSV without the column leaves them alone.
* The geocode-failure marker is cleared on import, so a corrected address is
  retried on the next geocode run.
* Importer strips a UTF-8 BOM from the first header, fixing silent "imported
  nothing" on BOM-prefixed spreadsheet exports.
* Result cards: Enter/Space on a nested phone/email/profile link now activates
  the link instead of being hijacked by the card's map-focus shortcut.

= 1.3.1 =
* Geocoding batch size raised to 50 per click, with the request time limit
  lifted so large batches don't time out.

= 1.3.0 =
* Consent: a doctor with an OptOut column set to a true value (1/true/yes) is
  never published. Skipped rows are counted in the import result.

= 1.2.0 =
* Privacy safeguard: if the CSV has an address_type / address_purpose column,
  only practice/work addresses are imported; home/personal rows are skipped
  and counted. Added a privacy note to the import screen.
* Fixed: imports that derive the name from FirstName + LastName (no "name"
  column) are no longer skipped.

= 1.1.1 =
* Importer now tolerates spaces in column headers (e.g. "Work Phone" is read
  the same as "WorkPhone"). Added postcode and Work Phone to the sample export.

= 1.1.0 =
* Importer now recognises iMIS Smart Maps export column names directly
  (FirstName/LastName, Company, City, County, Country, AddressNumber1/2,
  FullAddress, iMISID). Re-imports match on iMISID first.

= 1.0.0 =
* First release: Doctor post type, CSV importer, address geocoding
  (OpenStreetMap or Google), REST endpoint, shortcode, and block.
