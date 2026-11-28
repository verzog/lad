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
 * Replaces the theme's default single view for a doctor with the plugin's own
 * profile template.
 *
 * @package    LocateADoctor
 * @copyright  2026 Vernon Spain
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class LAD_Single
 */
class LAD_Single {

	/**
	 * Hook registration into WordPress.
	 */
	public function __construct() {
		add_filter( 'single_template', array( $this, 'single_template' ) );
	}

	/**
	 * Use the plugin's profile template for a doctor's individual page.
	 *
	 * @param string $template The template the theme resolved.
	 * @return string
	 */
	public function single_template( $template ) {
		if ( is_singular( LAD_CPT::POST_TYPE ) ) {
			$custom = LAD_DIR . 'templates/single-lad-doctor.php';
			if ( file_exists( $custom ) ) {
				return $custom;
			}
		}
		return $template;
	}
}
