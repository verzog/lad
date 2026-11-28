<?php
/**
 * A small public REST endpoint that returns the published doctors as JSON.
 * The map's JavaScript fetches this to draw the pins and the result cards.
 *
 * @package LocateADoctor
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Class LAD_Rest
 */
class LAD_Rest {

    /**
     * Hook registration into WordPress.
     */
    public function __construct() {
        add_action( 'rest_api_init', array( $this, 'register_routes' ) );
    }

    /**
     * Register GET /wp-json/lad/v1/doctors
     *
     * @return void
     */
    public function register_routes() {
        register_rest_route(
            'lad/v1',
            '/doctors',
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'get_doctors' ),
                'permission_callback' => '__return_true', // Public directory, read-only.
                'args'                => array(
                    'region' => array(
                        'type'              => 'string',
                        'required'          => false,
                        'sanitize_callback' => 'sanitize_text_field',
                    ),
                ),
            )
        );
    }

    /**
     * Build the list of doctors.
     *
     * @param WP_REST_Request $request The incoming request.
     * @return WP_REST_Response
     */
    public function get_doctors( $request ) {
        $region = strtoupper( (string) $request->get_param( 'region' ) );

        $query_args = array(
            'post_type'      => LAD_CPT::POST_TYPE,
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'orderby'        => 'title',
            'order'          => 'ASC',
        );

        // If a region was asked for, only return matching doctors.
        if ( '' !== $region ) {
            $query_args['meta_query'] = array(
                array(
                    'key'     => LAD_Meta::PREFIX . 'region',
                    'value'   => $region,
                    'compare' => '=',
                ),
            );
        }

        $query   = new WP_Query( $query_args );
        $doctors = array();
        $p       = LAD_Meta::PREFIX;

        foreach ( $query->posts as $post ) {
            $lat = get_post_meta( $post->ID, $p . 'latitude', true );
            $lng = get_post_meta( $post->ID, $p . 'longitude', true );

            // Accreditation terms (as plain names).
            $terms         = get_the_terms( $post->ID, LAD_CPT::TAXONOMY );
            $accreditation = ( is_array( $terms ) ) ? wp_list_pluck( $terms, 'name' ) : array();

            // Featured image (doctor photo / clinic logo).
            $photo = get_the_post_thumbnail_url( $post->ID, 'medium' );

            $doctors[] = array(
                'id'            => $post->ID,
                'name'          => get_the_title( $post ),
                'clinic'        => get_post_meta( $post->ID, $p . 'clinic', true ),
                'address'       => get_post_meta( $post->ID, $p . 'address', true ),
                'suburb'        => get_post_meta( $post->ID, $p . 'suburb', true ),
                'state'         => get_post_meta( $post->ID, $p . 'state', true ),
                'postcode'      => get_post_meta( $post->ID, $p . 'postcode', true ),
                'region'        => get_post_meta( $post->ID, $p . 'region', true ),
                'phone'         => get_post_meta( $post->ID, $p . 'phone', true ),
                'email'         => get_post_meta( $post->ID, $p . 'email', true ),
                'website'       => get_post_meta( $post->ID, $p . 'website', true ),
                'accreditation' => $accreditation,
                'photo'         => $photo ? $photo : '',
                'permalink'     => get_permalink( $post ),
                'lat'           => ( '' !== $lat ) ? (float) $lat : null,
                'lng'           => ( '' !== $lng ) ? (float) $lng : null,
            );
        }

        return rest_ensure_response( $doctors );
    }
}
