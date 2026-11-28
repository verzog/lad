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
 * Uninstall: remove the plugin's settings.
 *
 * The doctor records (the lad_doctor posts, their meta and accreditation terms)
 * are deliberately left in place, so uninstalling and reinstalling the plugin
 * does not destroy a directory that may have taken real effort to build. Delete
 * the Doctors in the admin first if you want them gone.
 *
 * @package    LocateADoctor
 * @copyright  2026 Vernon Spain
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'lad_google_api_key' );
delete_option( 'lad_default_lat' );
delete_option( 'lad_default_lng' );
delete_option( 'lad_default_zoom' );
