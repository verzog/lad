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
 * PHPUnit bootstrap: loads the WordPress test library (wp-phpunit) and the plugin.
 *
 * @package    LocateADoctor
 * @copyright  2026 Vernon Spain
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

$lad_root  = dirname( __DIR__ );
$lad_tests = getenv( 'WP_PHPUNIT__DIR' );
if ( ! $lad_tests ) {
	$lad_tests = $lad_root . '/vendor/wp-phpunit/wp-phpunit';
}

require_once $lad_root . '/vendor/autoload.php';
define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', $lad_root . '/vendor/yoast/phpunit-polyfills' );

require_once $lad_tests . '/includes/functions.php';

tests_add_filter(
	'muplugins_loaded',
	static function () use ( $lad_root ) {
		require $lad_root . '/locate-a-doctor.php';
	}
);

require $lad_tests . '/includes/bootstrap.php';
