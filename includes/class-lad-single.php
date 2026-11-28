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

		// A read-only preview of the finished profile on the doctor edit screen, so
		// someone entering a doctor by hand can see what the public page will look
		// like. It renders the same template from the saved values, so it never
		// drifts from the live page; it redraws when the doctor is saved.
		add_action( 'add_meta_boxes_' . LAD_CPT::POST_TYPE, array( $this, 'add_preview_box' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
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
	 * Register the "Profile preview" box on the doctor edit screen.
	 *
	 * Placed below the "Doctor details" fields (normal context, low priority) so a
	 * person fills the fields in, saves, and sees the finished card beneath them.
	 *
	 * @return void
	 */
	public function add_preview_box() {
		add_meta_box(
			'lad-profile-preview',
			__( 'Profile preview', 'locate-a-doctor' ),
			array( $this, 'render_preview_box' ),
			LAD_CPT::POST_TYPE,
			'normal',
			'low'
		);
	}

	/**
	 * Load the profile styles on the doctor edit screen so the preview box matches
	 * the public page, plus a little framing for the preview itself.
	 *
	 * @param string $hook The current admin page (e.g. "post.php").
	 * @return void
	 */
	public function enqueue_admin_assets( $hook ) {
		if ( 'post.php' !== $hook && 'post-new.php' !== $hook ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || LAD_CPT::POST_TYPE !== $screen->post_type ) {
			return;
		}

		wp_enqueue_style( 'lad-profile', LAD_URL . 'assets/css/profile.css', array(), LAD_VERSION );
		wp_add_inline_style(
			'lad-profile',
			'.lad-admin-preview__hint{color:#646970;margin:0 4px 8px}'
				. '.lad-admin-preview__name{font-size:1.8rem;line-height:1.2;margin:.4rem 0 0;'
				. 'text-align:center;color:#442980}'
				. '.lad-admin-preview .lad-profile{margin:.5rem auto}'
		);
	}

	/**
	 * Draw the finished profile card inside the edit screen, from the doctor's
	 * saved values. The public template prints no name (the theme does), so the
	 * name is shown here above the card to complete the preview.
	 *
	 * @param WP_Post $post The doctor being edited.
	 * @return void
	 */
	public function render_preview_box( $post ) {
		if ( 'auto-draft' === $post->post_status ) {
			printf(
				'<p class="lad-admin-preview__hint">%s</p>',
				esc_html__( 'Fill in the details and save a draft to preview the finished profile.', 'locate-a-doctor' )
			);
			return;
		}

		$template = LAD_DIR . 'templates/single-lad-doctor.php';
		if ( ! file_exists( $template ) ) {
			return;
		}

		// Render the bio (post content) the way the front end does, without
		// re-entering our own the_content filter (it ignores admin requests).
		$GLOBALS['lad_profile_bio'] = wpautop( do_blocks( (string) $post->post_content ) );

		// There is no loop on the edit screen, so tell the template which doctor to
		// read (it falls back to get_the_ID() on the front end).
		$GLOBALS['lad_preview_post_id'] = (int) $post->ID;

		echo '<div class="lad-admin-preview">';
		printf(
			'<p class="lad-admin-preview__hint">%s</p>',
			esc_html__( 'This is how the public profile will look. Save the doctor to refresh it.', 'locate-a-doctor' )
		);
		printf(
			'<h2 class="lad-admin-preview__name">%s</h2>',
			esc_html( get_the_title( $post->ID ) )
		);
		include $template;
		echo '</div>';

		unset( $GLOBALS['lad_profile_bio'], $GLOBALS['lad_preview_post_id'] );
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
