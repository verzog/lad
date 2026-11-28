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
 * Registers a "Locate a Doctor Map" block for the block editor. The block is a
 * thin wrapper around the shortcode, so there is only one place to maintain the
 * actual output.
 *
 * @package    LocateADoctor
 * @copyright  2026 Vernon Spain
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class LAD_Block
 */
class LAD_Block {

	/**
	 * Hook registration into WordPress.
	 */
	public function __construct() {
		add_action( 'init', array( $this, 'register_block' ) );
	}

	/**
	 * Register the editor script and the dynamic block.
	 *
	 * @return void
	 */
	public function register_block() {
		// The block editor needs a script to describe the block.
		wp_register_script(
			'lad-block',
			LAD_URL . 'assets/js/block.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-server-side-render', 'wp-i18n' ),
			LAD_VERSION,
			true
		);

		register_block_type(
			'locate-a-doctor/map',
			array(
				'api_version'     => 2,
				'editor_script'   => 'lad-block',
				'render_callback' => array( $this, 'render' ),
				'attributes'      => array(
					'region' => array(
						'type'    => 'string',
						'default' => '',
					),
					'height' => array(
						'type'    => 'number',
						'default' => 520,
					),
					'full'   => array(
						'type'    => 'boolean',
						'default' => false,
					),
					'layout' => array(
						'type'    => 'string',
						'default' => 'split',
					),
				),
			)
		);
	}

	/**
	 * Render the block on the front end by running the shortcode.
	 *
	 * @param array $attributes The block attributes.
	 * @return string
	 */
	public function render( $attributes ) {
		$region = isset( $attributes['region'] ) ? sanitize_text_field( $attributes['region'] ) : '';
		$height = isset( $attributes['height'] ) ? absint( $attributes['height'] ) : 520;
		$full   = ! empty( $attributes['full'] ) ? 'yes' : '';
		$layout = ( isset( $attributes['layout'] ) && 'stacked' === $attributes['layout'] ) ? 'stacked' : 'split';

		return do_shortcode(
			sprintf(
				'[locate_a_doctor region="%s" height="%d" full="%s" layout="%s"]',
				esc_attr( $region ),
				$height,
				esc_attr( $full ),
				esc_attr( $layout )
			)
		);
	}
}
