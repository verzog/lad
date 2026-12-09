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
 * Smoke tests: the plugin loads and registers its building blocks.
 *
 * @package    LocateADoctor
 * @copyright  2026 Vernon Spain
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Basic registration tests.
 */
class Test_LAD_Plugin extends WP_UnitTestCase {

	/**
	 * The version constant is defined when the plugin loads.
	 *
	 * @return void
	 */
	public function test_version_constant_defined(): void {
		$this->assertTrue( defined( 'LAD_VERSION' ) );
	}

	/**
	 * The Doctor post type and Accreditation taxonomy are registered.
	 *
	 * @return void
	 */
	public function test_post_type_and_taxonomy_registered(): void {
		$this->assertTrue( post_type_exists( 'lad_doctor' ) );
		$this->assertTrue( taxonomy_exists( 'lad_accreditation' ) );
	}

	/**
	 * The shortcode is registered.
	 *
	 * @return void
	 */
	public function test_shortcode_registered(): void {
		$this->assertTrue( shortcode_exists( 'locate_a_doctor' ) );
	}

	/**
	 * The public REST route for doctors is registered.
	 *
	 * @return void
	 */
	public function test_rest_route_registered(): void {
		$routes = rest_get_server()->get_routes();
		$this->assertArrayHasKey( '/lad/v1/doctors', $routes );
	}

	/**
	 * Street-type abbreviations are expanded for geocoding, while "St" (Saint) is
	 * left untouched so suburbs such as "St Lucia" survive.
	 *
	 * @return void
	 */
	public function test_expand_street_types(): void {
		$this->assertSame(
			'161 Given Terrace Paddington, QLD 4064',
			LAD_Geocode::expand_street_types( '161 Given Tce Paddington, QLD 4064' )
		);
		$this->assertSame( '12 Smith Road', LAD_Geocode::expand_street_types( '12 Smith Rd' ) );
		$this->assertSame( '7 Lake Esplanade', LAD_Geocode::expand_street_types( '7 Lake Esp' ) );
		// "St" is not expanded, so the suburb "St Lucia" is preserved unchanged.
		$this->assertSame( '3 Blair St, St Lucia', LAD_Geocode::expand_street_types( '3 Blair St, St Lucia' ) );
		// "Dr" is not expanded either: it is also the title and appears in street
		// names honouring doctors, so these are preserved unchanged.
		$this->assertSame(
			'12 Dr Mary Glowrey Dr, Mentone',
			LAD_Geocode::expand_street_types( '12 Dr Mary Glowrey Dr, Mentone' )
		);
	}

	/**
	 * Doctors with no coordinates are flagged, and the pin status says why.
	 *
	 * @return void
	 */
	public function test_pin_status(): void {
		$id = self::factory()->post->create( array( 'post_type' => 'lad_doctor' ) );

		// No coordinates and never attempted.
		$this->assertFalse( LAD_Doctor_List::has_coordinates( $id ) );
		$this->assertSame( 'not_geocoded', LAD_Doctor_List::pin_status( $id ) );

		// A failed attempt is flagged distinctly from one not yet tried.
		update_post_meta( $id, '_lad_geocode_failed', '1' );
		$this->assertSame( 'failed', LAD_Doctor_List::pin_status( $id ) );

		// Coordinates present — on the map.
		update_post_meta( $id, '_lad_latitude', '-27.47' );
		update_post_meta( $id, '_lad_longitude', '153.02' );
		$this->assertTrue( LAD_Doctor_List::has_coordinates( $id ) );
		$this->assertSame( 'on_map', LAD_Doctor_List::pin_status( $id ) );
	}
}
