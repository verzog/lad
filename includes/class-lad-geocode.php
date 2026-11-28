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
	 * Build a single address string from a doctor's saved fields.
	 *
	 * @param int $post_id The doctor post ID.
	 * @return string The full address, or an empty string if there is nothing to geocode.
	 */
	public static function build_address( $post_id ) {
		$p = LAD_Meta::PREFIX;

		$region  = get_post_meta( $post_id, $p . 'region', true );
		$country = '';
		if ( '' !== $region ) {
			$upper   = strtoupper( $region );
			$country = ( 'NZ' === $upper ) ? 'New Zealand' : ( ( 'AU' === $upper ) ? 'Australia' : $region );
		}

		$parts = array(
			get_post_meta( $post_id, $p . 'address', true ),
			get_post_meta( $post_id, $p . 'suburb', true ),
			get_post_meta( $post_id, $p . 'state', true ),
			get_post_meta( $post_id, $p . 'postcode', true ),
			$country,
		);

		// Drop empty parts and join with commas.
		$parts = array_filter( array_map( 'trim', $parts ) );

		return implode( ', ', $parts );
	}

	/**
	 * Geocode a doctor post and save the result onto it.
	 *
	 * @param int $post_id The doctor post ID.
	 * @return bool True if coordinates were found and saved.
	 */
	public static function geocode_post( $post_id ) {
		$address = self::build_address( $post_id );
		if ( '' === $address ) {
			return false;
		}

		$coords = self::geocode_address( $address );
		if ( ! $coords ) {
			return false;
		}

		update_post_meta( $post_id, LAD_Meta::PREFIX . 'latitude', (string) $coords['lat'] );
		update_post_meta( $post_id, LAD_Meta::PREFIX . 'longitude', (string) $coords['lng'] );

		return true;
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
		$url = add_query_arg(
			array(
				'q'      => rawurlencode( $address ),
				'format' => 'json',
				'limit'  => 1,
			),
			'https://nominatim.openstreetmap.org/search'
		);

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
			return false;
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( empty( $body ) || ! isset( $body[0]['lat'], $body[0]['lon'] ) ) {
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
			return false;
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( empty( $body['results'][0]['geometry']['location'] ) ) {
			return false;
		}

		$loc = $body['results'][0]['geometry']['location'];

		return array(
			'lat' => (float) $loc['lat'],
			'lng' => (float) $loc['lng'],
		);
	}
}
