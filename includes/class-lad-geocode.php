<?php
// This file is part of Locate a Doctor, a WordPress plugin.
//
// Locate a Doctor is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Locate a Doctor is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Locate a Doctor.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Turns a doctor's address into map coordinates (latitude/longitude).
 *
 * By default it uses the free OpenStreetMap "Nominatim" service, which needs no
 * API key. If you later add a Google Maps API key on the settings page, it will
 * use Google's geocoder instead.
 *
 * @package    LocateADoctor
 * @copyright  2026 Vernon Spain
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class LAD_Geocode
 */
class LAD_Geocode {

	/**
	 * A short code describing why the most recent geocode attempt failed, so the
	 * admin can be told the reason (e.g. a billing problem vs an unmatched address).
	 *
	 * @var string
	 */
	private static $last_error = '';

	/**
	 * The reason the most recent geocode attempt failed (a short code such as
	 * "google:REQUEST_DENIED", "osm:no_match" or "http_error"), or '' if none.
	 *
	 * @return string
	 */
	public static function last_error() {
		return self::$last_error;
	}

	/**
	 * Build a single address string from a doctor's saved fields.
	 *
	 * @param int $post_id The doctor post ID.
	 * @return string The full address, or an empty string if there is nothing to geocode.
	 */
	public static function build_address( $post_id ) {
		$p = LAD_Meta::PREFIX;

		$address  = trim( (string) get_post_meta( $post_id, $p . 'address', true ) );
		$suburb   = trim( (string) get_post_meta( $post_id, $p . 'suburb', true ) );
		$state    = trim( (string) get_post_meta( $post_id, $p . 'state', true ) );
		$postcode = trim( (string) get_post_meta( $post_id, $p . 'postcode', true ) );
		$country  = self::country_name( get_post_meta( $post_id, $p . 'region', true ) );

		// Spell out street-type abbreviations ("Tce" -> "Terrace", "Rd" -> "Road")
		// before the lookup. OpenStreetMap matches the full words far more reliably
		// than the abbreviations, which otherwise land the pin near the right place
		// but on the wrong street.
		$address = self::expand_street_types( $address );

		if ( '' !== $address ) {
			// If the address line *ends with* its own country, it is a complete
			// formatted address (the iMIS GeocodeAddress) — trust it as-is and add
			// nothing. Appending the separate suburb/state/postcode/region can
			// introduce a conflicting locality that makes the lookup fail: e.g. a
			// mis-set region tacking the wrong country onto an otherwise valid
			// address, or a postcode field that disagrees with the one in the line.
			// The country must be the trailing component (not just anywhere), so a
			// street named "10 Australia Avenue" isn't mistaken for a full address.
			$tail = strtolower( rtrim( $address, " \t\n\r\0\x0B.," ) );
			if ( str_ends_with( $tail, 'australia' ) || str_ends_with( $tail, 'new zealand' ) ) {
				return $address;
			}

			// Otherwise, when the address line already contains the postcode, treat
			// it as complete and use it as-is, adding only the country if it isn't
			// there. The postcode (a distinctive token) is the signal, rather than a
			// substring test on the suburb/state, which could wrongly match a street
			// name (e.g. suburb "Newtown" inside "1 Newtown Road").
			if ( '' !== $postcode && false !== strpos( $address, $postcode ) ) {
				$parts = array( $address );
				if ( '' !== $country && false === stripos( $address, $country ) ) {
					$parts[] = $country;
				}
				return implode( ', ', $parts );
			}
		}

		// A bare street (or no address line) — build the full address from the parts.
		return implode( ', ', array_filter( array( $address, $suburb, $state, $postcode, $country ) ) );
	}

	/**
	 * A coarser, suburb-level address (no street line) used as a fallback when the
	 * full street address can't be matched — so a messy street still drops a pin in
	 * the right town rather than failing outright.
	 *
	 * @param int $post_id The doctor post ID.
	 * @return string
	 */
	public static function build_locality( $post_id ) {
		$p = LAD_Meta::PREFIX;

		return implode(
			', ',
			array_filter(
				array(
					trim( (string) get_post_meta( $post_id, $p . 'suburb', true ) ),
					trim( (string) get_post_meta( $post_id, $p . 'state', true ) ),
					trim( (string) get_post_meta( $post_id, $p . 'postcode', true ) ),
					self::country_name( get_post_meta( $post_id, $p . 'region', true ) ),
				)
			)
		);
	}

	/**
	 * Expand common Australian and New Zealand street-type abbreviations in an
	 * address line to their full words (for example "Tce" to "Terrace", "Rd" to
	 * "Road"). OpenStreetMap's geocoder matches the full words far more reliably,
	 * so an address written "161 Given Tce" no longer drops its pin on the wrong
	 * street.
	 *
	 * Only unambiguous suffixes are expanded. "St" and "Dr" are deliberately left
	 * alone: "St" is also "Saint" (as in the suburb "St Lucia"), and "Dr" is also
	 * the title and appears in street names honouring doctors (such as "Dr Mary
	 * Glowrey Drive"), so expanding either would do more harm than good.
	 *
	 * @param string $address An address line.
	 * @return string The address with its street types spelled out.
	 */
	public static function expand_street_types( $address ) {
		$types = array(
			'Ave'  => 'Avenue',
			'Blvd' => 'Boulevard',
			'Cct'  => 'Circuit',
			'Cl'   => 'Close',
			'Cres' => 'Crescent',
			'Ct'   => 'Court',
			'Esp'  => 'Esplanade',
			'Hwy'  => 'Highway',
			'Ln'   => 'Lane',
			'Pde'  => 'Parade',
			'Pkwy' => 'Parkway',
			'Pl'   => 'Place',
			'Rd'   => 'Road',
			'Sq'   => 'Square',
			'Tce'  => 'Terrace',
		);

		foreach ( $types as $abbr => $full ) {
			// Whole word only, any case, with an optional trailing full stop ("Tce.").
			$address = preg_replace( '/\b' . preg_quote( $abbr, '/' ) . '\b\.?/i', $full, $address );
		}

		return $address;
	}

	/**
	 * Turn a region (AU/NZ/…) into a country name for the geocoder.
	 *
	 * @param string $region The stored region value.
	 * @return string
	 */
	private static function country_name( $region ) {
		$region = trim( (string) $region );
		if ( '' === $region ) {
			return '';
		}
		$upper = strtoupper( $region );
		return ( 'NZ' === $upper ) ? 'New Zealand' : ( ( 'AU' === $upper ) ? 'Australia' : $region );
	}

	/**
	 * Geocode a doctor post and save the result onto it.
	 *
	 * @param int $post_id The doctor post ID.
	 * @return bool True if coordinates were found and saved.
	 */
	public static function geocode_post( $post_id ) {
		$p = LAD_Meta::PREFIX;

		self::$last_error = '';

		// Try the full street address first.
		$queries = array();
		$full    = self::build_address( $post_id );
		if ( '' !== $full ) {
			$queries[] = $full;
		}

		// Fall back to a suburb-level lookup only when there is something more
		// specific than a state/country to anchor it — a suburb or a postcode.
		// Without one, build_locality() would be just "Australia"/"New Zealand",
		// and saving a whole country's centre as the doctor's location (and marking
		// it matched, so it is never retried) is worse than leaving it unmatched.
		$suburb   = trim( (string) get_post_meta( $post_id, $p . 'suburb', true ) );
		$postcode = trim( (string) get_post_meta( $post_id, $p . 'postcode', true ) );
		if ( '' !== $suburb || '' !== $postcode ) {
			$locality = self::build_locality( $post_id );
			if ( '' !== $locality && ! in_array( $locality, $queries, true ) ) {
				$queries[] = $locality;
			}
		}

		$has_google = ( '' !== trim( (string) get_option( 'lad_google_api_key', '' ) ) );
		$first      = true;
		foreach ( $queries as $query ) {
			// Keep at least a second between Nominatim requests — including our own
			// full-then-fallback pair — to honour its 1-request-per-second policy.
			// Google has no such limit, so don't slow it down.
			if ( ! $first && ! $has_google ) {
				sleep( 1 );
			}
			$first = false;

			$coords = self::geocode_address( $query );
			if ( $coords ) {
				update_post_meta( $post_id, $p . 'latitude', (string) $coords['lat'] );
				update_post_meta( $post_id, $p . 'longitude', (string) $coords['lng'] );
				return true;
			}
		}

		if ( empty( $queries ) ) {
			self::$last_error = 'empty_address';
		}

		return false;
	}

	/**
	 * Geocode a plain address string.
	 *
	 * @param string $address The address to look up.
	 * @return array{lat: float, lng: float}|false Coordinates, or false on failure.
	 */
	public static function geocode_address( $address ) {
		$google_key = trim( (string) get_option( 'lad_google_api_key', '' ) );

		if ( '' !== $google_key ) {
			return self::geocode_google( $address, $google_key );
		}

		return self::geocode_nominatim( $address );
	}

	/**
	 * Geocode using OpenStreetMap Nominatim (free, no key).
	 *
	 * @param string $address The address to look up.
	 * @return array{lat: float, lng: float}|false
	 */
	private static function geocode_nominatim( $address ) {
		$args = array(
			'q'      => rawurlencode( $address ),
			'format' => 'json',
			'limit'  => 1,
		);

		// Constrain the search to the country named at the end of the address — the
		// trailing component build_address()/build_locality() append — so a street or
		// building name that happens to contain a country name can't pull the pin
		// across the world.
		$parts = array_map( 'trim', explode( ',', $address ) );
		$tail  = strtolower( (string) end( $parts ) );
		if ( 'new zealand' === $tail ) {
			$args['countrycodes'] = 'nz';
		} elseif ( 'australia' === $tail ) {
			$args['countrycodes'] = 'au';
		}

		$url = add_query_arg( $args, 'https://nominatim.openstreetmap.org/search' );

		// Nominatim's usage policy asks for an identifying User-Agent. We use the
		// site name and address — never a person's email — to identify the site.
		$response = wp_remote_get(
			$url,
			array(
				'timeout' => 15,
				'headers' => array(
					'User-Agent' => 'LocateADoctor-WordPress/' . LAD_VERSION . ' (' . home_url( '/' ) . ')',
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			self::$last_error = 'http_error';
			return false;
		}

		// A non-200 (e.g. 429 rate-limited, 403 blocked, 503 down) returns an error
		// page, not results — that's a service problem, not an unmatched address.
		if ( 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			self::$last_error = 'http_error';
			return false;
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( empty( $body ) || ! isset( $body[0]['lat'], $body[0]['lon'] ) ) {
			self::$last_error = 'osm:no_match';
			return false;
		}

		return array(
			'lat' => (float) $body[0]['lat'],
			'lng' => (float) $body[0]['lon'],
		);
	}

	/**
	 * Geocode using the Google Maps Geocoding API (needs a key + billing).
	 *
	 * @param string $address The address to look up.
	 * @param string $key     The Google Maps API key.
	 * @return array{lat: float, lng: float}|false
	 */
	private static function geocode_google( $address, $key ) {
		$url = add_query_arg(
			array(
				'address' => rawurlencode( $address ),
				'key'     => rawurlencode( $key ),
			),
			'https://maps.googleapis.com/maps/api/geocode/json'
		);

		$response = wp_remote_get( $url, array( 'timeout' => 15 ) );
		if ( is_wp_error( $response ) ) {
			self::$last_error = 'http_error';
			return false;
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( empty( $body['results'][0]['geometry']['location'] ) ) {
			// Record Google's own status (e.g. REQUEST_DENIED when billing isn't
			// enabled, OVER_QUERY_LIMIT, ZERO_RESULTS) so the admin sees the reason.
			$status           = isset( $body['status'] ) ? (string) $body['status'] : 'no_result';
			self::$last_error = 'google:' . $status;
			return false;
		}

		$loc = $body['results'][0]['geometry']['location'];

		return array(
			'lat' => (float) $loc['lat'],
			'lng' => (float) $loc['lng'],
		);
	}
}
