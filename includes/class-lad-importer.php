<?php
/**
 * CSV importer: seed the doctor list from an exported spreadsheet, and a helper
 * to geocode (look up coordinates for) doctors in small batches.
 *
 * @package LocateADoctor
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Class LAD_Importer
 */
class LAD_Importer {

    /**
     * How many doctors to geocode per batch (keeps requests within the free
     * OpenStreetMap usage policy and avoids PHP timeouts).
     *
     * @var int
     */
    const GEOCODE_BATCH = 50;

    /**
     * Hook registration into WordPress.
     */
    public function __construct() {
        add_action( 'admin_menu', array( $this, 'add_menu' ) );
        add_action( 'admin_init', array( $this, 'maybe_handle_forms' ) );
    }

    /**
     * Add an "Import / Geocode" submenu under the Doctors menu.
     *
     * @return void
     */
    public function add_menu() {
        add_submenu_page(
            'edit.php?post_type=' . LAD_CPT::POST_TYPE,
            __( 'Import doctors', 'locate-a-doctor' ),
            __( 'Import / Geocode', 'locate-a-doctor' ),
            'manage_options',
            'lad-import',
            array( $this, 'render_page' )
        );
    }

    /**
     * Process the import or geocode forms if they were submitted.
     *
     * @return void
     */
    public function maybe_handle_forms() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        // CSV import.
        if ( isset( $_POST['lad_import_submit'] ) ) {
            check_admin_referer( 'lad_import', 'lad_import_nonce' );
            $this->handle_import();
        }

        // Geocode next batch.
        if ( isset( $_POST['lad_geocode_submit'] ) ) {
            check_admin_referer( 'lad_geocode', 'lad_geocode_nonce' );
            $this->handle_geocode_batch();
        }
    }

    /**
     * Read the uploaded CSV and create/update doctor records.
     *
     * @return void
     */
    private function handle_import() {
        if ( empty( $_FILES['lad_csv']['tmp_name'] ) || ! is_uploaded_file( $_FILES['lad_csv']['tmp_name'] ) ) {
            $this->notice( __( 'No file was uploaded.', 'locate-a-doctor' ), 'error' );
            return;
        }

        $tmp  = $_FILES['lad_csv']['tmp_name'];
        $name = isset( $_FILES['lad_csv']['name'] ) ? sanitize_file_name( wp_unslash( $_FILES['lad_csv']['name'] ) ) : '';

        if ( '' === $name || strtolower( pathinfo( $name, PATHINFO_EXTENSION ) ) !== 'csv' ) {
            $this->notice( __( 'Please upload a file with a .csv extension.', 'locate-a-doctor' ), 'error' );
            return;
        }

        $handle = fopen( $tmp, 'r' );
        if ( false === $handle ) {
            $this->notice( __( 'The file could not be read.', 'locate-a-doctor' ), 'error' );
            return;
        }

        // First row is the header. Normalise to lowercase keys.
        $header = fgetcsv( $handle );
        if ( ! is_array( $header ) ) {
            fclose( $handle );
            $this->notice( __( 'The file appears to be empty.', 'locate-a-doctor' ), 'error' );
            return;
        }
        // Strip a UTF-8 byte-order mark from the first header, which some
        // spreadsheets (e.g. Excel) prepend. Left in, it would stop the first
        // column (often "name") from being recognised.
        if ( isset( $header[0] ) ) {
            $header[0] = preg_replace( '/^\xEF\xBB\xBF/', '', (string) $header[0] );
        }
        $header = array_map(
            static function ( $h ) {
                return strtolower( trim( (string) $h ) );
            },
            $header
        );

        $created         = 0;
        $updated         = 0;
        $rows            = 0;
        $skipped_private = 0;
        $skipped_optout  = 0;

        while ( ( $data = fgetcsv( $handle ) ) !== false ) {
            // Skip completely blank lines.
            if ( 1 === count( $data ) && ( null === $data[0] || '' === trim( (string) $data[0] ) ) ) {
                continue;
            }
            // Note: the doctor's name is worked out inside import_row (it may
            // come from FirstName + LastName), so we don't pre-check it here.
            $row = $this->combine_row( $header, $data );
            $rows++;

            $result = $this->import_row( $row );
            if ( 'created' === $result ) {
                $created++;
            } elseif ( 'updated' === $result ) {
                $updated++;
            } elseif ( 'skipped_private' === $result ) {
                $skipped_private++;
            } elseif ( 'skipped_optout' === $result ) {
                $skipped_optout++;
            }
        }
        fclose( $handle );

        $message = sprintf(
            /* translators: 1: rows read, 2: created, 3: updated */
            __( 'Import finished. %1$d rows read — %2$d created, %3$d updated. Any doctors without coordinates can be mapped using the Geocoding tool below.', 'locate-a-doctor' ),
            $rows,
            $created,
            $updated
        );
        if ( $skipped_optout > 0 ) {
            $message .= ' ' . sprintf(
                /* translators: %d: number of rows skipped */
                __( '%d row(s) were skipped because the doctor has opted out of the map.', 'locate-a-doctor' ),
                $skipped_optout
            );
        }
        if ( $skipped_private > 0 ) {
            $message .= ' ' . sprintf(
                /* translators: %d: number of rows skipped */
                __( '%d row(s) were skipped because their address was not marked as a practice/work address.', 'locate-a-doctor' ),
                $skipped_private
            );
        }
        $this->notice( $message, 'success' );
    }

    /**
     * Turn a header row + a data row into an associative array.
     *
     * @param array $header Lowercased header names.
     * @param array $data   The row values.
     * @return array<string, string>
     */
    private function combine_row( $header, $data ) {
        $row = array();
        foreach ( $header as $i => $key ) {
            $value = isset( $data[ $i ] ) ? trim( (string) $data[ $i ] ) : '';

            // Store under the header name as given (already lowercased),
            $row[ $key ] = $value;

            // ...and also under a space-stripped version, so a header like
            // "Work Phone" is also reachable as "workphone", "First Name" as
            // "firstname", and so on. Only add it if that key isn't taken.
            $compact = str_replace( ' ', '', $key );
            if ( '' !== $compact && ! array_key_exists( $compact, $row ) ) {
                $row[ $compact ] = $value;
            }
        }
        return $row;
    }

    /**
     * Create or update one doctor from a CSV row.
     *
     * @param array<string, string> $row The row data.
     * @return string "created", "updated" or "skipped".
     */
    private function import_row( $raw ) {
        // Translate whatever column names the CSV used (plugin's own, or iMIS
        // export names) into the plugin's standard fields.
        $row = $this->normalize_row( $raw );

        if ( '' === $row['name'] ) {
            return 'skipped'; // A doctor must at least have a name.
        }

        // Consent: never publish a doctor who has opted out of the map. If they
        // were published by an earlier import, pull them from public view now.
        if ( $this->is_truthy( $row['optout'] ) ) {
            $this->unpublish_existing( $row );
            return 'skipped_optout';
        }

        // Privacy safeguard: if the export tells us which address this is, only
        // publish practice/work addresses — never a personal/home one. Again,
        // unpublish any existing record whose address is no longer acceptable.
        if ( '' !== $row['address_type'] && ! $this->is_public_address_type( $row['address_type'] ) ) {
            $this->unpublish_existing( $row );
            return 'skipped_private';
        }

        // Try to find an existing doctor to update: by iMIS ID, then website,
        // then email, then exact name.
        $existing = $this->find_existing( $row );

        $postarr = array(
            'post_type'    => LAD_CPT::POST_TYPE,
            'post_status'  => 'publish',
            'post_title'   => sanitize_text_field( $row['name'] ),
            'post_content' => ( '' !== $row['bio'] ) ? wp_kses_post( $row['bio'] ) : '',
        );

        if ( $existing ) {
            $postarr['ID'] = $existing;
            $post_id       = wp_update_post( $postarr );
            $result        = 'updated';
        } else {
            $post_id = wp_insert_post( $postarr );
            $result  = 'created';
        }

        if ( is_wp_error( $post_id ) || ! $post_id ) {
            return 'skipped';
        }

        // Save each standard meta field. The normalised row is keyed by the
        // plugin's own field keys, so we can read them directly.
        $p = LAD_Meta::PREFIX;
        foreach ( LAD_Meta::fields() as $key => $field ) {
            if ( ! array_key_exists( $key, $row ) ) {
                continue;
            }
            $value = $row[ $key ];
            if ( 'email' === $field['type'] ) {
                $value = sanitize_email( $value );
            } elseif ( 'url' === $field['type'] ) {
                $value = esc_url_raw( $value );
            } else {
                $value = sanitize_text_field( $value );
            }
            update_post_meta( $post_id, $p . $key, $value );
        }

        // Store the iMIS contact ID as the stable key for future re-imports.
        if ( '' !== $row['imis_id'] ) {
            update_post_meta( $post_id, $p . 'imis_id', sanitize_text_field( $row['imis_id'] ) );
        }

        // Accreditation -> taxonomy term(s), separated by "|". Only touch the
        // terms when the CSV actually has an accreditation column: a blank value
        // in that column clears the terms (so removed qualifications disappear),
        // but a CSV without the column leaves any existing terms untouched.
        if ( array_key_exists( 'accreditation', $raw ) ) {
            $terms = ( '' !== $row['accreditation'] )
                ? array_filter( array_map( 'trim', explode( '|', $row['accreditation'] ) ) )
                : array();
            wp_set_object_terms( $post_id, $terms, LAD_CPT::TAXONOMY, false );
        }

        // Optional photo URL -> featured image (best effort).
        if ( '' !== $row['photo_url'] && ! has_post_thumbnail( $post_id ) ) {
            $this->sideload_photo( $post_id, esc_url_raw( $row['photo_url'] ) );
        }

        // Clear any previous geocode-failure marker: the address may have been
        // corrected in this import, so it should be eligible for geocoding again.
        delete_post_meta( $post_id, $p . 'geocode_failed' );

        return $result;
    }

    /**
     * Translate a raw CSV row (any recognised column names) into the plugin's
     * standard fields. Understands both the plugin's own headers and the iMIS
     * Smart Maps export headers (FirstName, LastName, Company, City, County,
     * Country, AddressNumber1/2, FullAddress, iMISID, Latitude, Longitude...).
     *
     * @param array<string, string> $row Lowercased header => value.
     * @return array<string, string> Keyed by the plugin's field keys.
     */
    private function normalize_row( $row ) {
        // Return the first non-empty value among the given (lowercased) keys.
        $get = static function ( ...$keys ) use ( $row ) {
            foreach ( $keys as $k ) {
                if ( isset( $row[ $k ] ) && '' !== trim( (string) $row[ $k ] ) ) {
                    return trim( (string) $row[ $k ] );
                }
            }
            return '';
        };

        // Name: an explicit "name" column, else FirstName + LastName, else Company.
        $name = $get( 'name', 'fullname', 'full_name' );
        if ( '' === $name ) {
            $first = $get( 'firstname', 'first_name' );
            $last  = $get( 'lastname', 'last_name' );
            $name  = trim( $first . ' ' . $last );
        }
        if ( '' === $name ) {
            $name = $get( 'company' );
        }

        // Address: an explicit "address", else the two iMIS lines, else FullAddress.
        $address = $get( 'address' );
        if ( '' === $address ) {
            $l1      = $get( 'addressnumber1', 'address1', 'addressline1' );
            $l2      = $get( 'addressnumber2', 'address2', 'addressline2' );
            $joiner  = ( '' !== $l1 && '' !== $l2 ) ? ', ' : '';
            $address = trim( $l1 . $joiner . $l2 );
        }
        if ( '' === $address ) {
            $address = $get( 'fulladdress' );
        }

        return array(
            'name'          => $name,
            'clinic'        => $get( 'clinic', 'company' ),
            'address'       => $address,
            'suburb'        => $get( 'suburb', 'city' ),
            'state'         => $get( 'state', 'county' ),
            'postcode'      => $get( 'postcode', 'postalcode', 'zip', 'zipcode' ),
            'region'        => $this->normalize_region( $get( 'region', 'country' ) ),
            'phone'         => $get( 'phone', 'workphone', 'work phone', 'phonenumber', 'telephone' ),
            'email'         => $get( 'email' ),
            'website'       => $get( 'website', 'url' ),
            'latitude'      => $get( 'latitude', 'lat' ),
            'longitude'     => $get( 'longitude', 'lng', 'long' ),
            'accreditation' => $get( 'accreditation' ),
            'photo_url'     => $get( 'photo_url', 'photo', 'image' ),
            'bio'           => $get( 'bio' ),
            'imis_id'       => $get( 'imisid', 'imis_id', 'id' ),
            'address_type'  => $get( 'address_type', 'addresstype', 'address_purpose', 'addresspurpose', 'purpose' ),
            'optout'        => $get( 'optout', 'opt_out', 'donotpublish', 'do_not_publish', 'donotshow' ),
        );
    }

    /**
     * Interpret a value as a yes/true flag. Handles the common ways a boolean
     * is exported (1, true, yes, y, t, x). Everything else is treated as false.
     *
     * @param string $value The raw value.
     * @return bool
     */
    private function is_truthy( $value ) {
        $v = strtolower( trim( (string) $value ) );
        return in_array( $v, array( '1', 'true', 'yes', 'y', 't', 'x' ), true );
    }

    /**
     * Decide whether an address purpose/type is safe to publish. Only
     * practice/work addresses are allowed; anything else (home, personal,
     * mailing, etc.) is rejected. Uses a substring match so labels like
     * "Work Address" or "Business - Practice" are recognised.
     *
     * @param string $type The address purpose/type from the export.
     * @return bool
     */
    private function is_public_address_type( $type ) {
        $t = strtolower( trim( (string) $type ) );
        if ( '' === $t ) {
            return true; // No type given — handled by the caller.
        }
        $allowed = array( 'work', 'business', 'practice', 'company', 'clinic', 'professional', 'office', 'surgery', 'rooms' );
        foreach ( $allowed as $a ) {
            if ( false !== strpos( $t, $a ) ) {
                return true;
            }
        }
        return false;
    }

    /**
     * Normalise a country value to AU / NZ (leaving anything else as-is, uppercased).
     *
     * @param string $value The raw country/region value.
     * @return string
     */
    private function normalize_region( $value ) {
        $v = strtoupper( trim( (string) $value ) );
        if ( '' === $v ) {
            return '';
        }
        if ( in_array( $v, array( 'AU', 'AUS', 'AUSTRALIA' ), true ) ) {
            return 'AU';
        }
        if ( in_array( $v, array( 'NZ', 'NZL', 'NEW ZEALAND', 'AOTEAROA', 'AOTEAROA NEW ZEALAND' ), true ) ) {
            return 'NZ';
        }
        return $v;
    }

    /**
     * Find an existing doctor that this row should update.
     *
     * @param array<string, string> $row The row data.
     * @return int|null The post ID, or null if none found.
     */
    private function find_existing( $row ) {
        $p = LAD_Meta::PREFIX;

        // 1. The stable iMIS ID is authoritative — an exact match is the doctor.
        if ( ! empty( $row['imis_id'] ) ) {
            $found = get_posts(
                array(
                    'post_type'      => LAD_CPT::POST_TYPE,
                    'post_status'    => 'any',
                    'posts_per_page' => 1,
                    'fields'         => 'ids',
                    'meta_key'       => $p . 'imis_id',
                    'meta_value'     => $row['imis_id'],
                )
            );
            if ( ! empty( $found ) ) {
                return (int) $found[0];
            }
        }

        // 2/3. Website, then email. These are weaker signals — two doctors can
        // share a clinic website or email — so never use one to update a post
        // that already belongs to a *different* iMIS ID.
        foreach ( array( 'website', 'email' ) as $field ) {
            if ( ! empty( $row[ $field ] ) ) {
                $found = get_posts(
                    array(
                        'post_type'      => LAD_CPT::POST_TYPE,
                        'post_status'    => 'any',
                        'posts_per_page' => 1,
                        'fields'         => 'ids',
                        'meta_key'       => $p . $field,
                        'meta_value'     => $row[ $field ],
                    )
                );
                if ( ! empty( $found ) && ! $this->imis_id_conflicts( (int) $found[0], $row['imis_id'] ) ) {
                    return (int) $found[0];
                }
            }
        }

        // 4. Fall back to an exact title (name) match, with the same guard.
        $by_title = get_posts(
            array(
                'post_type'      => LAD_CPT::POST_TYPE,
                'post_status'    => 'any',
                'posts_per_page' => 1,
                'fields'         => 'ids',
                'title'          => sanitize_text_field( $row['name'] ),
            )
        );
        if ( ! empty( $by_title ) && ! $this->imis_id_conflicts( (int) $by_title[0], $row['imis_id'] ) ) {
            return (int) $by_title[0];
        }

        return null;
    }

    /**
     * Whether an existing post already belongs to a different iMIS contact than
     * the row being imported. Used to stop a shared clinic website/email/name
     * from merging two distinct doctors into one record.
     *
     * @param int    $post_id     The candidate post.
     * @param string $row_imis_id The iMIS ID of the row being imported.
     * @return bool True if they conflict (so the candidate must not be used).
     */
    private function imis_id_conflicts( $post_id, $row_imis_id ) {
        $row_imis_id = (string) $row_imis_id;
        if ( '' === $row_imis_id ) {
            return false; // The row has no ID, so it can't conflict with one.
        }
        $existing = (string) get_post_meta( $post_id, LAD_Meta::PREFIX . 'imis_id', true );
        return ( '' !== $existing && $existing !== $row_imis_id );
    }

    /**
     * Remove an existing doctor from public view (set to draft) when a re-import
     * says they have opted out or no longer have a publishable address. Drafting
     * rather than deleting keeps the record so they can be restored later.
     *
     * @param array<string, string> $row The normalised row.
     * @return void
     */
    private function unpublish_existing( $row ) {
        $existing = $this->find_existing( $row );
        if ( $existing && 'publish' === get_post_status( $existing ) ) {
            wp_update_post(
                array(
                    'ID'          => $existing,
                    'post_status' => 'draft',
                )
            );
        }
    }

    /**
     * Download a photo and attach it as the doctor's featured image.
     *
     * @param int    $post_id The doctor post ID.
     * @param string $url     The image URL.
     * @return void
     */
    private function sideload_photo( $post_id, $url ) {
        if ( '' === $url ) {
            return;
        }
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';

        $attachment_id = media_sideload_image( $url, $post_id, null, 'id' );
        if ( ! is_wp_error( $attachment_id ) ) {
            set_post_thumbnail( $post_id, $attachment_id );
        }
    }

    /**
     * Geocode the next batch of doctors that have no coordinates yet.
     *
     * @return void
     */
    private function handle_geocode_batch() {
        // Geocoding a batch can take ~1 second per doctor (OpenStreetMap's fair-use
        // rate), so give this request more time than the usual PHP default.
        if ( function_exists( 'set_time_limit' ) ) {
            set_time_limit( 0 );
        }

        $ids = $this->ids_missing_coords( self::GEOCODE_BATCH );
        $ok  = 0;
        $fail = 0;

        foreach ( $ids as $id ) {
            if ( LAD_Geocode::geocode_post( $id ) ) {
                $ok++;
            } else {
                $fail++;
                // Mark as attempted so we don't loop on it forever.
                update_post_meta( $id, LAD_Meta::PREFIX . 'geocode_failed', '1' );
            }
            // Be polite to the free geocoding service: pause ~1 second.
            if ( '' === trim( (string) get_option( 'lad_google_api_key', '' ) ) ) {
                sleep( 1 );
            }
        }

        $remaining = count( $this->ids_missing_coords( 1000 ) );

        $this->notice(
            sprintf(
                /* translators: 1: geocoded, 2: failed, 3: remaining */
                __( 'Geocoded %1$d doctors (%2$d could not be matched). %3$d still need coordinates — click again to continue.', 'locate-a-doctor' ),
                $ok,
                $fail,
                $remaining
            ),
            'success'
        );
    }

    /**
     * Get IDs of published doctors that have an address but no coordinates yet
     * and have not already failed a lookup.
     *
     * @param int $limit How many to return.
     * @return int[]
     */
    private function ids_missing_coords( $limit ) {
        $p = LAD_Meta::PREFIX;

        return get_posts(
            array(
                'post_type'      => LAD_CPT::POST_TYPE,
                'post_status'    => 'publish',
                'posts_per_page' => $limit,
                'fields'         => 'ids',
                'meta_query'     => array(
                    'relation' => 'AND',
                    array(
                        'relation' => 'OR',
                        array(
                            'key'     => $p . 'latitude',
                            'compare' => 'NOT EXISTS',
                        ),
                        array(
                            'key'     => $p . 'latitude',
                            'value'   => '',
                            'compare' => '=',
                        ),
                    ),
                    array(
                        'key'     => $p . 'geocode_failed',
                        'compare' => 'NOT EXISTS',
                    ),
                ),
            )
        );
    }

    /**
     * Store a one-time admin notice to show after the page redirects/reloads.
     *
     * @param string $message The message.
     * @param string $type    "success" or "error".
     * @return void
     */
    private function notice( $message, $type ) {
        add_settings_error( 'lad_import', 'lad_import_notice', $message, $type );
    }

    /**
     * Draw the import + geocode admin page.
     *
     * @return void
     */
    public function render_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        settings_errors( 'lad_import' );
        $missing = count( $this->ids_missing_coords( 1000 ) );
        ?>
        <div class="wrap">
            <h1><?php esc_html_e( 'Import doctors from CSV', 'locate-a-doctor' ); ?></h1>

            <p><?php esc_html_e( 'Upload a CSV exported from iMIS (or any spreadsheet). The first row must be column headers. Recognised columns:', 'locate-a-doctor' ); ?></p>
            <p><code>name, clinic, address, suburb, state, postcode, region, phone, email, website, accreditation, latitude, longitude, photo_url, bio</code></p>
            <ul style="list-style:disc;margin-left:2em">
                <li><?php esc_html_e( 'Only "name" is required. Everything else is optional.', 'locate-a-doctor' ); ?></li>
                <li><?php esc_html_e( 'region should be AU or NZ.', 'locate-a-doctor' ); ?></li>
                <li><?php esc_html_e( 'If latitude and longitude are blank, use the Geocoding tool below to fill them in from the address.', 'locate-a-doctor' ); ?></li>
                <li><?php esc_html_e( 'Re-importing updates existing doctors, matched by iMIS ID, then website, then email, then name.', 'locate-a-doctor' ); ?></li>
                <li><?php esc_html_e( 'For more than one accreditation, separate them with a | (pipe) character.', 'locate-a-doctor' ); ?></li>
            </ul>

            <p><strong><?php esc_html_e( 'iMIS Smart Maps export:', 'locate-a-doctor' ); ?></strong> <?php esc_html_e( 'you can upload the CSV straight from the iMIS query without renaming anything. These columns are recognised automatically:', 'locate-a-doctor' ); ?></p>
            <p><code>FirstName + LastName &rarr; name, Company &rarr; clinic, AddressNumber1/AddressNumber2 (or FullAddress) &rarr; address, City &rarr; suburb, County &rarr; state, Country &rarr; region, Email, Website, Latitude, Longitude, iMISID &rarr; match key</code></p>
            <p class="description"><?php esc_html_e( 'If a row already includes Latitude and Longitude, no geocoding is needed for it. Rows with blank coordinates are placed on the map using the Geocoding tool below.', 'locate-a-doctor' ); ?></p>

            <div style="border-left:4px solid #d63638; background:#fcf0f1; padding:10px 14px; margin:14px 0; max-width:820px;">
                <p style="margin:0 0 6px;"><strong><?php esc_html_e( 'Privacy — personal vs practice address', 'locate-a-doctor' ); ?></strong></p>
                <p style="margin:0 0 6px;"><?php esc_html_e( 'This directory is public, so only a doctor\'s practice/work address should ever be imported — never a home address. The safest control is in your iMIS query: filter it to the work/practice address purpose so personal addresses never leave iMIS.', 'locate-a-doctor' ); ?></p>
                <p style="margin:0 0 6px;"><?php esc_html_e( 'As a safety net, if your CSV includes an address_type (or address_purpose) column, only rows whose value looks like work/business/practice/clinic/office/surgery/rooms are imported; anything else (e.g. home or personal) is skipped and counted.', 'locate-a-doctor' ); ?></p>
                <p style="margin:0;"><strong><?php esc_html_e( 'Opt-out:', 'locate-a-doctor' ); ?></strong> <?php esc_html_e( 'if your CSV has an "OptOut" column (values like 1/true/yes), those doctors are never published. Alias it exactly as OptOut in your query, and ideally also filter them out at source with WHERE OptOut = 0.', 'locate-a-doctor' ); ?></p>
            </div>

            <form method="post" enctype="multipart/form-data">
                <?php wp_nonce_field( 'lad_import', 'lad_import_nonce' ); ?>
                <input type="file" name="lad_csv" accept=".csv" required />
                <?php submit_button( __( 'Import CSV', 'locate-a-doctor' ), 'primary', 'lad_import_submit', false ); ?>
            </form>

            <hr />

            <h2><?php esc_html_e( 'Geocoding tool', 'locate-a-doctor' ); ?></h2>
            <p>
                <?php
                printf(
                    /* translators: %d: number of doctors */
                    esc_html__( '%d published doctors still need map coordinates.', 'locate-a-doctor' ),
                    (int) $missing
                );
                ?>
            </p>
            <?php if ( $missing > 0 ) : ?>
                <form method="post">
                    <?php wp_nonce_field( 'lad_geocode', 'lad_geocode_nonce' ); ?>
                    <?php
                    submit_button(
                        sprintf(
                            /* translators: %d: batch size */
                            __( 'Geocode next %d doctors', 'locate-a-doctor' ),
                            self::GEOCODE_BATCH
                        ),
                        'secondary',
                        'lad_geocode_submit',
                        false
                    );
                    ?>
                    <span class="description" style="margin-left:8px">
                        <?php esc_html_e( 'On the free OpenStreetMap service this takes about a second per doctor, so a batch can take up to a minute — please wait for the page to reload, then click again until none remain. (With a Google Maps key set, it is near-instant.)', 'locate-a-doctor' ); ?>
                    </span>
                </form>
            <?php else : ?>
                <p><strong><?php esc_html_e( 'All doctors have coordinates. 🎉', 'locate-a-doctor' ); ?></strong></p>
            <?php endif; ?>
        </div>
        <?php
    }
}
