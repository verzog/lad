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
 * Plugin Name:       Locate a Doctor
 * Plugin URI:        https://github.com/verzog/lad
 * Description:       A searchable map directory of doctors (map pins, clustering, filtering, grid/list view, and "find doctors near me"). Doctors are stored as a custom post type and can be seeded from a CSV export. Uses Leaflet + OpenStreetMap, so no API key or billing is required.
 * Version:           1.10.0
 * Requires at least: 6.4
 * Requires PHP:      8.1
 * Author:            Vernon Spain
 * License:           GPL-3.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain:       locate-a-doctor
 * Domain Path:       /languages
 *
 * @package    LocateADoctor
 * @copyright  2026 Vernon Spain
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// Stop anyone loading this file directly outside of WordPress.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handy constants used throughout the plugin.
 *
 * LAD_VERSION  - bump this when you change CSS/JS so browsers reload the new files.
 * LAD_FILE     - the full path to this file.
 * LAD_DIR      - the plugin folder path (with trailing slash).
 * LAD_URL      - the plugin folder URL (with trailing slash).
 */
define( 'LAD_VERSION', '1.10.0' );
define( 'LAD_FILE', __FILE__ );
define( 'LAD_DIR', plugin_dir_path( __FILE__ ) );
define( 'LAD_URL', plugin_dir_url( __FILE__ ) );

// Load every class the plugin needs.
require_once LAD_DIR . 'includes/class-lad-cpt.php';
require_once LAD_DIR . 'includes/class-lad-meta.php';
require_once LAD_DIR . 'includes/class-lad-geocode.php';
require_once LAD_DIR . 'includes/class-lad-settings.php';
require_once LAD_DIR . 'includes/class-lad-rest.php';
require_once LAD_DIR . 'includes/class-lad-shortcode.php';
require_once LAD_DIR . 'includes/class-lad-importer.php';
require_once LAD_DIR . 'includes/class-lad-block.php';
require_once LAD_DIR . 'includes/class-lad-single.php';
require_once LAD_DIR . 'includes/class-lad-cleanup.php';
require_once LAD_DIR . 'includes/class-lad-doctor-list.php';

/**
 * Boot the plugin: create one instance of each class and wire up its hooks.
 *
 * Everything hangs off WordPress's own "init" style hooks inside each class,
 * so this just needs to run once when the plugin is loaded.
 *
 * @return void
 */
function lad_bootstrap() {
	new LAD_CPT();
	new LAD_Meta();
	new LAD_Settings();
	new LAD_Rest();
	new LAD_Shortcode();
	new LAD_Importer();
	new LAD_Block();
	new LAD_Single();
	new LAD_Cleanup();
	new LAD_Doctor_List();
}
add_action( 'plugins_loaded', 'lad_bootstrap' );

/**
 * On activation, register the custom post type and then flush rewrite rules
 * so the "doctor" URLs and the REST route work straight away.
 *
 * @return void
 */
function lad_activate() {
	// Register the post type now so its rewrite rules exist before we flush.
	( new LAD_CPT() )->register_post_type();
	flush_rewrite_rules();

	// Schedule the daily purge of long-trashed doctors.
	LAD_Cleanup::activate();
}
register_activation_hook( __FILE__, 'lad_activate' );

/**
 * On deactivation, flush rewrite rules so the custom URLs are cleaned up.
 *
 * @return void
 */
function lad_deactivate() {
	flush_rewrite_rules();

	// Stop the daily purge; nothing should run while the plugin is inactive.
	LAD_Cleanup::deactivate();
}
register_deactivation_hook( __FILE__, 'lad_deactivate' );
