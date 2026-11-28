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
		// Render the profile into the post content, so the active theme's own
		// header, footer and branding wrap it. This works with block themes
		// (which have no header.php/footer.php for the old single_template
		// takeover to pair with) as well as classic themes. Priority 20 runs
		// after wpautop/do_blocks, so the stored bio arrives fully rendered.
		add_filter( 'the_content', array( $this, 'render_profile' ), 20 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	/**
	 * Load the profile styles and the "Share profile" script on a doctor's page.
	 *
	 * @return void
	 */
	public function enqueue_assets() {
		if ( ! is_singular( LAD_CPT::POST_TYPE ) ) {
			return;
		}

		wp_enqueue_style( 'lad-profile', LAD_URL . 'assets/css/profile.css', array(), LAD_VERSION );
		wp_enqueue_script( 'lad-profile', LAD_URL . 'assets/js/profile.js', array(), LAD_VERSION, true );
		wp_localize_script(
			'lad-profile',
			'LAD_PROFILE',
			array(
				'i18n' => array(
					'copied'     => __( 'Link copied', 'locate-a-doctor' ),
					'copyPrompt' => __( 'Copy this link:', 'locate-a-doctor' ),
				),
			)
		);
	}

	/**
	 * Replace a doctor's post content with the full profile layout.
	 *
	 * Only the main doctor post on its own page is touched; every other use of
	 * the_content (archives, other queries, other post types) is left alone.
	 *
	 * @param string $content The post content (the doctor's bio), already rendered.
	 * @return string
	 */
	public function render_profile( $content ) {
		if ( ! is_singular( LAD_CPT::POST_TYPE ) || ! is_main_query() ) {
			return $content;
		}
		if ( get_the_ID() !== get_queried_object_id() ) {
			return $content;
		}

		$template = LAD_DIR . 'templates/single-lad-doctor.php';
		if ( ! file_exists( $template ) ) {
			return $content;
		}

		// The template reads the rendered bio from this global.
		$GLOBALS['lad_profile_bio'] = $content;
		ob_start();
		include $template;
		unset( $GLOBALS['lad_profile_bio'] );

		return (string) ob_get_clean();
	}
}
