<?php
/**
 * Registers a "Locate a Doctor Map" block for the block editor. The block is a
 * thin wrapper around the shortcode, so there is only one place to maintain the
 * actual output.
 *
 * @package LocateADoctor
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

        return do_shortcode(
            sprintf( '[locate_a_doctor region="%s" height="%d"]', esc_attr( $region ), $height )
        );
    }
}
