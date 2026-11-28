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
}
