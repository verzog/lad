<?php
/**
 * Defines the doctor detail fields (address, phone, etc.), shows them as an
 * editing box in the admin, and saves them.
 *
 * @package LocateADoctor
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Class LAD_Meta
 *
 * "Meta" is WordPress's term for extra fields attached to a post. Each doctor
 * post gets the fields below (clinic, address, phone, and so on).
 */
class LAD_Meta {

    /**
     * Prefix for all our meta keys, so they never clash with other plugins.
     *
     * @var string
     */
    const PREFIX = '_lad_';

    /**
     * The list of fields. One central definition reused by the admin box,
     * the CSV importer and the REST output.
     *
     * Each entry: key => array( label, type, csv_header ).
     *
     * @return array<string, array<string, string>>
     */
    public static function fields() {
        return array(
            'clinic'    => array(
                'label'      => __( 'Clinic / practice name', 'locate-a-doctor' ),
                'type'       => 'text',
                'csv_header' => 'clinic',
            ),
            'address'   => array(
                'label'      => __( 'Street address', 'locate-a-doctor' ),
                'type'       => 'text',
                'csv_header' => 'address',
            ),
            'suburb'    => array(
                'label'      => __( 'Suburb / town', 'locate-a-doctor' ),
                'type'       => 'text',
                'csv_header' => 'suburb',
            ),
            'state'     => array(
                'label'      => __( 'State', 'locate-a-doctor' ),
                'type'       => 'text',
                'csv_header' => 'state',
            ),
            'postcode'  => array(
                'label'      => __( 'Postcode', 'locate-a-doctor' ),
                'type'       => 'text',
                'csv_header' => 'postcode',
            ),
            'region'    => array(
                'label'      => __( 'Region (AU or NZ)', 'locate-a-doctor' ),
                'type'       => 'text',
                'csv_header' => 'region',
            ),
            'phone'     => array(
                'label'      => __( 'Phone', 'locate-a-doctor' ),
                'type'       => 'text',
                'csv_header' => 'phone',
            ),
            'email'     => array(
                'label'      => __( 'Email', 'locate-a-doctor' ),
                'type'       => 'email',
                'csv_header' => 'email',
            ),
            'website'   => array(
                'label'      => __( 'Profile / website URL', 'locate-a-doctor' ),
                'type'       => 'url',
                'csv_header' => 'website',
            ),
            'latitude'  => array(
                'label'      => __( 'Latitude (filled in automatically)', 'locate-a-doctor' ),
                'type'       => 'text',
                'csv_header' => 'latitude',
            ),
            'longitude' => array(
                'label'      => __( 'Longitude (filled in automatically)', 'locate-a-doctor' ),
                'type'       => 'text',
                'csv_header' => 'longitude',
            ),
        );
    }

    /**
     * Hook registration into WordPress.
     */
    public function __construct() {
        add_action( 'init', array( $this, 'register_meta' ) );
        add_action( 'add_meta_boxes', array( $this, 'add_meta_box' ) );
        add_action( 'save_post_' . LAD_CPT::POST_TYPE, array( $this, 'save' ), 10, 2 );
    }

    /**
     * Register each field with WordPress so it is a proper, sanitised meta value.
     *
     * @return void
     */
    public function register_meta() {
        $keys = array_keys( self::fields() );

        // The iMIS contact ID is stored too, as a stable key for re-imports.
        // It is not shown in the fields list, so add it here.
        $keys[] = 'imis_id';

        foreach ( $keys as $key ) {
            register_post_meta(
                LAD_CPT::POST_TYPE,
                self::PREFIX . $key,
                array(
                    'type'              => 'string',
                    'single'            => true,
                    'show_in_rest'      => true,
                    'sanitize_callback' => 'sanitize_text_field',
                    'auth_callback'     => function () {
                        return current_user_can( 'edit_posts' );
                    },
                )
            );
        }
    }

    /**
     * Add the "Doctor details" editing box to the doctor edit screen.
     *
     * @return void
     */
    public function add_meta_box() {
        add_meta_box(
            'lad_doctor_details',
            __( 'Doctor details', 'locate-a-doctor' ),
            array( $this, 'render_meta_box' ),
            LAD_CPT::POST_TYPE,
            'normal',
            'high'
        );
    }

    /**
     * Draw the fields inside the editing box.
     *
     * @param WP_Post $post The doctor being edited.
     * @return void
     */
    public function render_meta_box( $post ) {
        // A nonce is a security token so we know the save request is genuine.
        wp_nonce_field( 'lad_save_meta', 'lad_meta_nonce' );

        echo '<style>.lad-field{margin:0 0 12px}.lad-field label{display:block;font-weight:600;margin:0 0 4px}.lad-field input{width:100%;max-width:520px}</style>';

        foreach ( self::fields() as $key => $field ) {
            $value = get_post_meta( $post->ID, self::PREFIX . $key, true );
            $id    = 'lad_' . $key;
            printf(
                '<div class="lad-field"><label for="%1$s">%2$s</label><input type="%3$s" id="%1$s" name="%1$s" value="%4$s" /></div>',
                esc_attr( $id ),
                esc_html( $field['label'] ),
                esc_attr( $field['type'] ),
                esc_attr( $value )
            );
        }

        echo '<p style="color:#666;margin-top:12px">';
        esc_html_e( 'Tip: leave Latitude and Longitude blank. When you save, the plugin looks up the address and fills them in for you. Set the doctor\'s photo or clinic logo using the "Featured image" box.', 'locate-a-doctor' );
        echo '</p>';
    }

    /**
     * Save the fields when the doctor is saved, then geocode the address.
     *
     * @param int     $post_id The doctor post ID.
     * @param WP_Post $post    The doctor post object.
     * @return void
     */
    public function save( $post_id, $post ) {
        // Bail on autosaves and revisions — nothing to save there.
        if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
            return;
        }

        // Check the security token and the user's permission.
        if ( ! isset( $_POST['lad_meta_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['lad_meta_nonce'] ) ), 'lad_save_meta' ) ) {
            return;
        }
        if ( ! current_user_can( 'edit_post', $post_id ) ) {
            return;
        }

        foreach ( self::fields() as $key => $field ) {
            $input = 'lad_' . $key;
            if ( ! isset( $_POST[ $input ] ) ) {
                continue;
            }
            $raw = wp_unslash( $_POST[ $input ] );

            // Sanitise according to the field type.
            if ( 'email' === $field['type'] ) {
                $clean = sanitize_email( $raw );
            } elseif ( 'url' === $field['type'] ) {
                $clean = esc_url_raw( $raw );
            } else {
                $clean = sanitize_text_field( $raw );
            }

            update_post_meta( $post_id, self::PREFIX . $key, $clean );
        }

        // If lat/lng are empty but we have an address, look them up now.
        $lat = get_post_meta( $post_id, self::PREFIX . 'latitude', true );
        $lng = get_post_meta( $post_id, self::PREFIX . 'longitude', true );

        if ( ( '' === $lat || '' === $lng ) ) {
            LAD_Geocode::geocode_post( $post_id );
        }
    }
}
