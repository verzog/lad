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
 * CSV importer and geocoder. Both run in small AJAX batches, driven by the
 * browser with a progress bar, so a large file never exceeds the web server's
 * gateway timeout (which otherwise shows as a 502) or the PHP memory limit.
 *
 * @package    LocateADoctor
 * @copyright  2026 Vernon Spain
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class LAD_Importer
 */
class LAD_Importer {

	/**
	 * How many rows to import per AJAX step.
	 *
	 * @var int
	 */
	const IMPORT_CHUNK = 20;

	/**
	 * How many doctors to geocode per AJAX step (each takes ~1s on OpenStreetMap).
	 *
	 * @var int
	 */
	const GEOCODE_CHUNK = 10;

	/**
	 * How many doctors to remove per reconcile (prune) AJAX step.
	 *
	 * @var int
	 */
	const RECONCILE_CHUNK = 20;

	/**
	 * The admin page's hook suffix, used to scope asset loading.
	 *
	 * @var string
	 */
	private $page_hook = '';

	/**
	 * The post ID of the doctor created/updated by the most recent import_row()
	 * call, so the step loop can record exactly which records were in the file.
	 *
	 * @var int
	 */
	private $last_post_id = 0;

	/**
	 * Hook registration into WordPress.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_init', array( $this, 'maybe_handle_forms' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'wp_ajax_lad_import_step', array( $this, 'ajax_import_step' ) );
		add_action( 'wp_ajax_lad_geocode_step', array( $this, 'ajax_geocode_step' ) );
		add_action( 'wp_ajax_lad_geocode_retry', array( $this, 'ajax_geocode_retry' ) );
		add_action( 'wp_ajax_lad_reconcile_count', array( $this, 'ajax_reconcile_count' ) );
		add_action( 'wp_ajax_lad_reconcile_step', array( $this, 'ajax_reconcile_step' ) );
	}

	/**
	 * Whether the "remove doctors not in the file" (reconcile) feature is enabled
	 * in Settings. It is off by default — a deliberate kill-switch, because the
	 * action is destructive.
	 *
	 * @return bool
	 */
	private function reconcile_enabled() {
		return ( '1' === (string) get_option( 'lad_enable_reconcile', '0' ) );
	}

	/**
	 * The transient key holding the just-finished import's reconcile context.
	 *
	 * @return string
	 */
	private function reconcile_key() {
		return 'lad_reconcile_' . get_current_user_id();
	}

	/**
	 * Add an "Import / Geocode" submenu under the Doctors menu.
	 *
	 * @return void
	 */
	public function add_menu() {
		$this->page_hook = (string) add_submenu_page(
			'edit.php?post_type=' . LAD_CPT::POST_TYPE,
			__( 'Import doctors', 'locate-a-doctor' ),
			__( 'Import / Geocode', 'locate-a-doctor' ),
			'manage_options',
			'lad-import',
			array( $this, 'render_page' )
		);
	}

	/**
	 * The admin URL of the Import / Geocode page.
	 *
	 * @return string
	 */
	private function page_url() {
		return admin_url( 'edit.php?post_type=' . LAD_CPT::POST_TYPE . '&page=lad-import' );
	}

	/**
	 * The transient key that holds the current user's in-progress import job.
	 *
	 * @return string
	 */
	private function job_key() {
		return 'lad_import_job_' . get_current_user_id();
	}

	/**
	 * The transient key for one stored chunk of CSV rows.
	 *
	 * @param int $index The chunk number.
	 * @return string
	 */
	private function chunk_key( $index ) {
		return $this->job_key() . '_rows_' . (int) $index;
	}

	/**
	 * Delete the current user's import job and every chunk it holds.
	 *
	 * @return void
	 */
	private function cleanup_job() {
		$job = get_transient( $this->job_key() );
		if ( is_array( $job ) && isset( $job['chunks'] ) ) {
			for ( $i = 0; $i < (int) $job['chunks']; $i++ ) {
				delete_transient( $this->chunk_key( $i ) );
			}
		}
		delete_transient( $this->job_key() );
	}

	/**
	 * Handle the CSV upload form if it was submitted.
	 *
	 * @return void
	 */
	public function maybe_handle_forms() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		if ( isset( $_POST['lad_import_submit'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Dispatch only; the handler verifies the nonce.
			$this->handle_import();
		}
	}

	/**
	 * Read the uploaded CSV into a job, then hand off to the batched AJAX import.
	 *
	 * @return void
	 */
	private function handle_import() {
		check_admin_referer( 'lad_import', 'lad_import_nonce' );

		if ( empty( $_FILES['lad_csv']['tmp_name'] ) ) {
			$this->notice( __( 'No file was uploaded.', 'locate-a-doctor' ), 'error' );
			return;
		}

		// $_FILES temp paths are generated by PHP, not slashed user input; unslashing would corrupt
		// Windows paths (C:\\...), so take the value as-is and rely on is_uploaded_file() to validate it.
		$tmp = $_FILES['lad_csv']['tmp_name']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Server-generated upload path, validated below.
		if ( '' === $tmp || ! is_uploaded_file( $tmp ) ) {
			$this->notice( __( 'No file was uploaded.', 'locate-a-doctor' ), 'error' );
			return;
		}
		$name = isset( $_FILES['lad_csv']['name'] ) ? sanitize_file_name( wp_unslash( $_FILES['lad_csv']['name'] ) ) : '';

		if ( '' === $name || strtolower( pathinfo( $name, PATHINFO_EXTENSION ) ) !== 'csv' ) {
			$this->notice( __( 'Please upload a file with a .csv extension.', 'locate-a-doctor' ), 'error' );
			return;
		}

		$handle = fopen( $tmp, 'r' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Reading an uploaded CSV stream.
		if ( false === $handle ) {
			$this->notice( __( 'The file could not be read.', 'locate-a-doctor' ), 'error' );
			return;
		}

		$header = fgetcsv( $handle );
		if ( ! is_array( $header ) ) {
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closing the CSV handle.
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

		// Clear any leftover job (an abandoned earlier import) before staging a new one.
		$this->cleanup_job();

		// Stream the rows into small, non-public chunk transients. Only one chunk
		// is ever held in memory — here while parsing, and in each AJAX step — so a
		// large file can't exhaust the PHP memory limit, and the personal data
		// stays in the database rather than a web-served uploads file.
		$buffer = array();
		$chunks = 0;
		$total  = 0;
		while ( ( $data = fgetcsv( $handle ) ) !== false ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition -- Idiomatic CSV read.
			if ( 1 === count( $data ) && ( null === $data[0] || '' === trim( (string) $data[0] ) ) ) {
				continue;
			}
			$buffer[] = $this->combine_row( $header, $data );
			++$total;
			if ( count( $buffer ) >= self::IMPORT_CHUNK ) {
				set_transient( $this->chunk_key( $chunks ), $buffer, HOUR_IN_SECONDS );
				++$chunks;
				$buffer = array();
			}
		}
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closing the CSV handle.

		if ( ! empty( $buffer ) ) {
			set_transient( $this->chunk_key( $chunks ), $buffer, HOUR_IN_SECONDS );
			++$chunks;
		}

		if ( 0 === $total ) {
			$this->notice( __( 'The file had no data rows.', 'locate-a-doctor' ), 'error' );
			return;
		}

		// Optional reconcile (remove doctors not in this file). Only honoured when
		// the kill-switch in Settings is on; the nonce was verified at the top.
		$reconcile = false;
		$scope     = 'regions';
		if ( $this->reconcile_enabled() && isset( $_POST['lad_reconcile'] ) ) {
			$reconcile = true;
			$posted    = isset( $_POST['lad_reconcile_scope'] )
				? sanitize_text_field( wp_unslash( $_POST['lad_reconcile_scope'] ) )
				: '';
			$scope     = ( 'all' === $posted ) ? 'all' : 'regions';
		}

		set_transient(
			$this->job_key(),
			array(
				'chunks'          => $chunks,
				'next'            => 0,
				'total'           => $total,
				'done_rows'       => 0,
				'created'         => 0,
				'updated'         => 0,
				'skipped_optout'  => 0,
				'skipped_private' => 0,
				'reconcile'       => $reconcile,
				'reconcile_scope' => $scope,
				'seen_ids'        => array(),
				'incomplete'      => false,
			),
			HOUR_IN_SECONDS
		);

		// Redirect so a browser refresh doesn't re-post the file; the page then
		// runs the batched import over AJAX.
		wp_safe_redirect( $this->page_url() );
		exit;
	}

	/**
	 * AJAX: import the next batch of rows from the stored job.
	 *
	 * @return void
	 */
	public function ajax_import_step() {
		check_ajax_referer( 'lad_ajax', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'locate-a-doctor' ) ) );
		}
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 0 );
		}

		$job = get_transient( $this->job_key() );
		if ( ! is_array( $job ) ) {
			wp_send_json_success(
				array(
					'done'    => true,
					'no_job'  => true,
					'missing' => $this->count_missing_coords(),
				)
			);
		}

		// Process one stored chunk of rows, then discard it.
		$next = (int) $job['next'];
		$rows = get_transient( $this->chunk_key( $next ) );
		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$result = $this->import_row( $row );
				if ( 'created' === $result || 'updated' === $result ) {
					if ( 'created' === $result ) {
						++$job['created'];
					} else {
						++$job['updated'];
					}
					// Record exactly which doctor this row was, so reconcile can
					// tell the file's records apart without a shared, overwritable
					// stamp that a concurrent import could change.
					if ( $this->last_post_id > 0 ) {
						$job['seen_ids'][] = $this->last_post_id;
					}
				} elseif ( 'skipped_optout' === $result ) {
					++$job['skipped_optout'];
				} elseif ( 'skipped_private' === $result ) {
					++$job['skipped_private'];
				}
			}
			delete_transient( $this->chunk_key( $next ) );
			$job['done_rows'] = min( (int) $job['done_rows'] + count( $rows ), (int) $job['total'] );
		} else {
			// A chunk's transient has vanished (expired or evicted). Mark the run
			// incomplete so a reconcile is never staged on a partial import.
			$job['incomplete'] = true;
		}
		$job['next'] = $next + 1;
		$done        = ( $job['next'] >= (int) $job['chunks'] );

		$reconcile = false;
		if ( $done ) {
			// Stage the reconcile context (if asked for) before clearing the job.
			$reconcile = $this->stage_reconcile( $job );
			$this->cleanup_job();
		} else {
			set_transient( $this->job_key(), $job, HOUR_IN_SECONDS );
		}

		wp_send_json_success(
			array(
				'done'            => $done,
				'processed'       => (int) $job['done_rows'],
				'total'           => (int) $job['total'],
				'created'         => (int) $job['created'],
				'updated'         => (int) $job['updated'],
				'skipped_optout'  => (int) $job['skipped_optout'],
				'skipped_private' => (int) $job['skipped_private'],
				'reconcile'       => $reconcile,
				'missing'         => $done ? $this->count_missing_coords() : null,
			)
		);
	}

	/**
	 * When a finished import asked to reconcile, store the context the prune steps
	 * need (the run token, the scope, and — for the region scope — which regions
	 * were actually in the file). Returns whether a reconcile is now pending.
	 *
	 * @param array<string, mixed> $job The finished import job.
	 * @return bool
	 */
	private function stage_reconcile( $job ) {
		if ( empty( $job['reconcile'] ) || ! $this->reconcile_enabled() ) {
			return false;
		}

		// Never reconcile from a partial import: a lost chunk or a short row count
		// would wrongly treat present doctors as missing and offer them for removal.
		if ( ! empty( $job['incomplete'] ) || (int) $job['done_rows'] !== (int) $job['total'] ) {
			return false;
		}

		$seen = isset( $job['seen_ids'] )
			? array_values( array_unique( array_map( 'intval', (array) $job['seen_ids'] ) ) )
			: array();
		if ( empty( $seen ) ) {
			// Nothing was imported — don't offer the whole directory for removal.
			return false;
		}

		$scope = ( isset( $job['reconcile_scope'] ) && 'all' === $job['reconcile_scope'] ) ? 'all' : 'regions';

		set_transient(
			$this->reconcile_key(),
			array(
				'scope'    => $scope,
				'regions'  => ( 'all' === $scope ) ? array() : $this->regions_for_ids( $seen ),
				'seen_ids' => $seen,
			),
			HOUR_IN_SECONDS
		);
		return true;
	}

	/**
	 * The distinct regions (AU/NZ/…) among a set of doctor posts, i.e. the regions
	 * actually present in the imported file.
	 *
	 * @param int[] $ids The imported doctor post IDs.
	 * @return string[]
	 */
	private function regions_for_ids( $ids ) {
		$regions = array();
		foreach ( $ids as $id ) {
			$region = (string) get_post_meta( (int) $id, LAD_Meta::PREFIX . 'region', true );
			if ( '' !== $region ) {
				$regions[ $region ] = true;
			}
		}
		return array_keys( $regions );
	}

	/**
	 * AJAX: geocode the next batch of doctors that still lack coordinates.
	 *
	 * @return void
	 */
	public function ajax_geocode_step() {
		check_ajax_referer( 'lad_ajax', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'locate-a-doctor' ) ) );
		}
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 0 );
		}

		$ids        = $this->ids_missing_coords( self::GEOCODE_CHUNK );
		$has_google = ( '' !== trim( (string) get_option( 'lad_google_api_key', '' ) ) );
		$ok         = 0;
		$fail       = 0;

		foreach ( $ids as $id ) {
			if ( LAD_Geocode::geocode_post( $id ) ) {
				++$ok;
				delete_post_meta( $id, LAD_Meta::PREFIX . 'geocode_error' );
			} else {
				++$fail;
				// Mark as attempted so we don't loop on it forever, and record why
				// it failed so the admin can see the reason (billing vs bad address).
				update_post_meta( $id, LAD_Meta::PREFIX . 'geocode_failed', '1' );
				update_post_meta( $id, LAD_Meta::PREFIX . 'geocode_error', LAD_Geocode::last_error() );
			}
			// Be polite to the free geocoding service: pause ~1 second.
			if ( ! $has_google ) {
				sleep( 1 );
			}
		}

		$remaining = $this->count_missing_coords();
		wp_send_json_success(
			array(
				'geocoded'  => $ok,
				'failed'    => $fail,
				'remaining' => $remaining,
				'done'      => ( 0 === $remaining ),
			)
		);
	}

	/**
	 * AJAX: clear the "failed" markers so the failed addresses can be tried again
	 * (e.g. after enabling Google billing or correcting addresses), without having
	 * to re-import the whole file. Returns the new "needs coordinates" count.
	 *
	 * @return void
	 */
	public function ajax_geocode_retry() {
		check_ajax_referer( 'lad_ajax', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'locate-a-doctor' ) ) );
		}

		$ids = get_posts(
			array(
				'post_type'      => LAD_CPT::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_key'       => LAD_Meta::PREFIX . 'geocode_failed', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'     => '1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);
		foreach ( $ids as $id ) {
			delete_post_meta( (int) $id, LAD_Meta::PREFIX . 'geocode_failed' );
			delete_post_meta( (int) $id, LAD_Meta::PREFIX . 'geocode_error' );
		}

		wp_send_json_success( array( 'missing' => $this->count_missing_coords() ) );
	}

	/**
	 * Build the query args matching the doctors a reconcile would remove: published
	 * records that came from an import (they carry an iMIS ID) but were NOT touched
	 * by this run, optionally limited to the regions that were in the file. Records
	 * added by hand (no iMIS ID) are never touched.
	 *
	 * @param array<string, mixed> $ctx   The reconcile context.
	 * @param int                  $limit How many IDs to return (1 to just count).
	 * @return array<string, mixed>
	 */
	private function reconcile_candidate_args( $ctx, $limit ) {
		$p       = LAD_Meta::PREFIX;
		$scope   = ( isset( $ctx['scope'] ) && 'all' === $ctx['scope'] ) ? 'all' : 'regions';
		$regions = isset( $ctx['regions'] ) ? (array) $ctx['regions'] : array();
		$seen    = isset( $ctx['seen_ids'] ) ? array_map( 'intval', (array) $ctx['seen_ids'] ) : array();

		$meta = array(
			'relation' => 'AND',
			// Only ever remove records that came from an import.
			array(
				'key'     => $p . 'imis_id',
				'value'   => '',
				'compare' => '!=',
			),
		);

		// Region scope: never touch a region that wasn't in the file. An empty
		// region list matches nothing, so a file we can't place removes nobody.
		if ( 'all' !== $scope ) {
			$meta[] = array(
				'key'     => $p . 'region',
				'value'   => $regions,
				'compare' => 'IN',
			);
		}

		$args = array(
			'post_type'      => LAD_CPT::POST_TYPE,
			'post_status'    => 'publish',
			'posts_per_page' => $limit,
			'fields'         => 'ids',
			'no_found_rows'  => false,
			'meta_query'     => $meta, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		);

		// Exclude the doctors that WERE in the imported file, by their exact IDs
		// captured during that import — immune to any later import changing a
		// shared stamp.
		if ( ! empty( $seen ) ) {
			$args['post__not_in'] = $seen;
		}

		return $args;
	}

	/**
	 * How many published doctors a reconcile would remove right now.
	 *
	 * @param array<string, mixed> $ctx The reconcile context.
	 * @return int
	 */
	private function count_reconcile_candidates( $ctx ) {
		$query = new WP_Query( $this->reconcile_candidate_args( $ctx, 1 ) );
		return (int) $query->found_posts;
	}

	/**
	 * AJAX: report how many doctors the pending reconcile would remove, so the
	 * browser can confirm the number with the user before anything is removed.
	 *
	 * @return void
	 */
	public function ajax_reconcile_count() {
		check_ajax_referer( 'lad_ajax', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'locate-a-doctor' ) ) );
		}

		$ctx = get_transient( $this->reconcile_key() );
		if ( ! is_array( $ctx ) || empty( $ctx['seen_ids'] ) || ! $this->reconcile_enabled() ) {
			wp_send_json_success( array( 'count' => 0 ) );
		}

		wp_send_json_success( array( 'count' => $this->count_reconcile_candidates( $ctx ) ) );
	}

	/**
	 * AJAX: move the next batch of not-in-the-file doctors to the Trash. The daily
	 * cleanup task deletes them for good a week later, so a mistake is recoverable.
	 *
	 * @return void
	 */
	public function ajax_reconcile_step() {
		check_ajax_referer( 'lad_ajax', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'locate-a-doctor' ) ) );
		}
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 0 );
		}

		$ctx = get_transient( $this->reconcile_key() );
		if ( ! is_array( $ctx ) || empty( $ctx['seen_ids'] ) || ! $this->reconcile_enabled() ) {
			delete_transient( $this->reconcile_key() );
			wp_send_json_success(
				array(
					'trashed'   => 0,
					'remaining' => 0,
					'done'      => true,
				)
			);
		}

		$ids = get_posts( $this->reconcile_candidate_args( $ctx, self::RECONCILE_CHUNK ) );
		foreach ( $ids as $id ) {
			wp_trash_post( (int) $id );
		}

		$remaining = $this->count_reconcile_candidates( $ctx );
		if ( 0 === $remaining ) {
			delete_transient( $this->reconcile_key() );
		}

		wp_send_json_success(
			array(
				'trashed'   => count( $ids ),
				'remaining' => $remaining,
				'done'      => ( 0 === $remaining ),
			)
		);
	}

	/**
	 * Load the admin progress script on the Import / Geocode page only.
	 *
	 * @param string $hook The current admin page's hook suffix.
	 * @return void
	 */
	public function enqueue_assets( $hook ) {
		if ( $hook !== $this->page_hook ) {
			return;
		}

		wp_enqueue_script( 'lad-admin-import', LAD_URL . 'assets/js/admin-import.js', array(), LAD_VERSION, true );
		wp_localize_script(
			'lad-admin-import',
			'LAD_ADMIN',
			array(
				'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
				'nonce'        => wp_create_nonce( 'lad_ajax' ),
				'hasJob'       => (bool) get_transient( $this->job_key() ),
				'hasReconcile' => ( $this->reconcile_enabled() && (bool) get_transient( $this->reconcile_key() ) ),
				'missing'      => $this->count_missing_coords(),
				'i18n'         => array(
					/* translators: 1: rows done, 2: total rows */
					'importing'        => __( 'Importing… %1$s of %2$s doctors.', 'locate-a-doctor' ),
					/* translators: 1: created, 2: updated, 3: skipped */
					'importDone'       => __( 'Import finished: %1$s created, %2$s updated, %3$s skipped.', 'locate-a-doctor' ),
					/* translators: %1$s: doctors remaining */
					'geocoding'        => __( 'Finding coordinates… %1$s doctors remaining.', 'locate-a-doctor' ),
					'geocodeDone'      => __( 'All doctors have coordinates. 🎉', 'locate-a-doctor' ),
					/* translators: %1$s: number of doctors that could not be matched */
					'geocodeDoneFail'  => __( 'Finished. %1$s doctors could not be matched — check their addresses and re-import to try again.', 'locate-a-doctor' ),
					/* translators: %1$s: number of doctors that would be removed */
					'reconcileConfirm' => __( 'Remove %1$s doctors who are not in this file? They are moved to Trash and permanently deleted after 7 days.', 'locate-a-doctor' ),
					/* translators: %1$s: doctors remaining to remove */
					'reconciling'      => __( 'Removing doctors not in the file… %1$s left.', 'locate-a-doctor' ),
					/* translators: %1$s: number of doctors removed */
					'reconcileDone'    => __( 'Removed %1$s doctors (now in Trash).', 'locate-a-doctor' ),
					'error'            => __( 'Something went wrong — please reload the page and try again.', 'locate-a-doctor' ),
				),
			)
		);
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

			// Store under the header name as given (already lowercased).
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
	 * @param array<string, string> $raw The raw CSV row (any recognised column names).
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

		// Record the post this row created/updated, so the import step can capture
		// the exact set of records that were in the file (for reconcile).
		$this->last_post_id = (int) $post_id;

		// Save each standard meta field. The normalised row is keyed by the
		// plugin's own field keys, so we can read them directly.
		$p = LAD_Meta::PREFIX;
		foreach ( LAD_Meta::fields() as $key => $field ) {
			if ( ! array_key_exists( $key, $row ) ) {
				continue;
			}
			$value = $row[ $key ];
			// Never wipe already-computed coordinates with a blank: a CSV usually
			// has no latitude/longitude column, so the plugin geocodes them — don't
			// let a re-import of that CSV erase the coordinates it filled in.
			if ( ( 'latitude' === $key || 'longitude' === $key ) && '' === trim( (string) $value ) ) {
				continue;
			}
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

		// Store the per-practice location id, so a doctor who works at several
		// clinics keeps one record (and one pin) per location on re-import.
		if ( '' !== $row['location_id'] ) {
			update_post_meta( $post_id, $p . 'location_id', sanitize_text_field( $row['location_id'] ) );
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
		delete_post_meta( $post_id, $p . 'geocode_error' );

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
			// FullAddress (iMIS), or GeocodeAddress (iMIS Smart Maps multi-location
			// export, whose one address column also serves as the location key below).
			$address = $get( 'fulladdress', 'geocodeaddress' );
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
			'location_id'   => $get( 'location_id', 'locationid', 'location', 'geocodeaddress' ),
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

		// 0. Multi-practice: when the row carries a per-location id, a doctor may have
		// several records — one per clinic. Match the exact doctor + location. If none,
		// absorb a legacy record that has this iMIS ID but no location id yet (so the
		// doctors imported before this feature don't get duplicated). Otherwise return
		// null, so a new record (a new pin) is created for this location.
		if ( '' !== $row['location_id'] && '' !== $row['imis_id'] ) {
			$exact = get_posts(
				array(
					'post_type'      => LAD_CPT::POST_TYPE,
					'post_status'    => 'any',
					'posts_per_page' => 1,
					'fields'         => 'ids',
					'meta_query'     => array(
						'relation' => 'AND',
						array(
							'key'   => $p . 'imis_id',
							'value' => $row['imis_id'],
						),
						array(
							'key'   => $p . 'location_id',
							'value' => $row['location_id'],
						),
					),
				)
			);
			if ( ! empty( $exact ) ) {
				return (int) $exact[0];
			}

			$legacy = get_posts(
				array(
					'post_type'      => LAD_CPT::POST_TYPE,
					'post_status'    => 'any',
					'posts_per_page' => 1,
					'fields'         => 'ids',
					'meta_query'     => array(
						'relation' => 'AND',
						array(
							'key'   => $p . 'imis_id',
							'value' => $row['imis_id'],
						),
						array(
							'relation' => 'OR',
							array(
								'key'     => $p . 'location_id',
								'compare' => 'NOT EXISTS',
							),
							array(
								'key'     => $p . 'location_id',
								'value'   => '',
								'compare' => '=',
							),
						),
					),
				)
			);
			if ( ! empty( $legacy ) ) {
				return (int) $legacy[0];
			}

			return null;
		}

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
		$ids = array();

		// When we know the iMIS ID, gather every record for that doctor — all of
		// their practice locations — so withdrawn consent applies everywhere.
		if ( '' !== $row['imis_id'] ) {
			$ids = get_posts(
				array(
					'post_type'      => LAD_CPT::POST_TYPE,
					'post_status'    => 'publish',
					'posts_per_page' => 100,
					'fields'         => 'ids',
					'meta_key'       => LAD_Meta::PREFIX . 'imis_id',
					'meta_value'     => $row['imis_id'],
				)
			);
		}

		// Also catch a record matched the weaker way — e.g. one created manually or
		// imported before an iMIS ID was stored — using the conflict-guarded fallback.
		$fallback = $this->find_existing( $row );
		if ( $fallback ) {
			$ids[] = $fallback;
		}

		foreach ( array_unique( array_map( 'intval', $ids ) ) as $pid ) {
			if ( 'publish' === get_post_status( $pid ) ) {
				wp_update_post(
					array(
						'ID'          => $pid,
						'post_status' => 'draft',
					)
				);
			}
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
	 * The meta query matching published doctors with no coordinates that haven't
	 * already failed a lookup.
	 *
	 * @return array
	 */
	private function missing_coords_meta_query() {
		$p = LAD_Meta::PREFIX;
		return array(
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
		);
	}

	/**
	 * Get IDs of published doctors that need geocoding.
	 *
	 * @param int $limit How many to return.
	 * @return int[]
	 */
	private function ids_missing_coords( $limit ) {
		return get_posts(
			array(
				'post_type'      => LAD_CPT::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => $limit,
				'fields'         => 'ids',
				'meta_query'     => $this->missing_coords_meta_query(), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			)
		);
	}

	/**
	 * Count all published doctors that still need geocoding.
	 *
	 * @return int
	 */
	private function count_missing_coords() {
		$query = new WP_Query(
			array(
				'post_type'      => LAD_CPT::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'no_found_rows'  => false,
				'meta_query'     => $this->missing_coords_meta_query(), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			)
		);
		return (int) $query->found_posts;
	}

	/**
	 * Store a one-time admin notice to show when the page renders.
	 *
	 * @param string $message The message.
	 * @param string $type    "success" or "error".
	 * @return void
	 */
	private function notice( $message, $type ) {
		add_settings_error( 'lad_import', 'lad_import_notice', $message, $type );
	}

	/**
	 * Published doctors whose last geocode attempt failed, with the reason.
	 *
	 * @param int $limit How many to return.
	 * @return array<int, array<string, string>> Each: id, name, address, error.
	 */
	private function failed_doctors( $limit ) {
		$p   = LAD_Meta::PREFIX;
		$ids = get_posts(
			array(
				'post_type'      => LAD_CPT::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => $limit,
				'fields'         => 'ids',
				'meta_key'       => $p . 'geocode_failed', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'     => '1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);

		$out = array();
		foreach ( $ids as $id ) {
			$id    = (int) $id;
			$out[] = array(
				'id'      => $id,
				'name'    => get_the_title( $id ),
				'address' => LAD_Geocode::build_address( $id ),
				'error'   => (string) get_post_meta( $id, $p . 'geocode_error', true ),
			);
		}
		return $out;
	}

	/**
	 * Count published doctors flagged as geocode-failed.
	 *
	 * @return int
	 */
	private function count_failed() {
		$query = new WP_Query(
			array(
				'post_type'      => LAD_CPT::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'no_found_rows'  => false,
				'meta_key'       => LAD_Meta::PREFIX . 'geocode_failed', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'     => '1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);
		return (int) $query->found_posts;
	}

	/**
	 * A plain-language explanation of a geocode failure reason code.
	 *
	 * @param string $code The stored reason code.
	 * @return string
	 */
	private function geocode_reason_label( $code ) {
		if ( 'google:REQUEST_DENIED' === $code ) {
			return __( 'Google refused the request — enable the Geocoding API and billing for the key (or remove the key to use OpenStreetMap).', 'locate-a-doctor' );
		}
		if ( 'google:OVER_QUERY_LIMIT' === $code ) {
			return __( 'Google quota or billing limit reached for the key.', 'locate-a-doctor' );
		}
		if ( 'google:ZERO_RESULTS' === $code || 'osm:no_match' === $code ) {
			return __( 'The address could not be matched to a location — check it is a real street address (not a PO box).', 'locate-a-doctor' );
		}
		if ( 'http_error' === $code ) {
			return __( 'The geocoding service could not be reached or was busy (a network, firewall, or rate-limit problem) — try again shortly.', 'locate-a-doctor' );
		}
		if ( 'empty_address' === $code ) {
			return __( 'This doctor has no address to look up.', 'locate-a-doctor' );
		}
		return __( 'Unknown reason.', 'locate-a-doctor' );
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
		$missing = $this->count_missing_coords();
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
				<li><?php esc_html_e( 'For a doctor who works at more than one clinic, add a location_id column (a unique id per clinic, e.g. the workplace address number) so each clinic becomes its own pin. A GeocodeAddress column is used for this automatically, so the iMIS Smart Maps multi-location export needs no extra column.', 'locate-a-doctor' ); ?></li>
			</ul>

			<p><strong><?php esc_html_e( 'iMIS Smart Maps export:', 'locate-a-doctor' ); ?></strong> <?php esc_html_e( 'you can upload the CSV straight from the iMIS query without renaming anything. Large files are imported in small batches, so there is no need to split them up.', 'locate-a-doctor' ); ?></p>

			<div style="border-left:4px solid #d63638; background:#fcf0f1; padding:10px 14px; margin:14px 0; max-width:820px;">
				<p style="margin:0 0 6px;"><strong><?php esc_html_e( 'Privacy — personal vs practice address', 'locate-a-doctor' ); ?></strong></p>
				<p style="margin:0 0 6px;"><?php esc_html_e( 'This directory is public, so only a doctor\'s practice/work address should ever be imported — never a home address. The safest control is in your iMIS query: filter it to the work/practice address purpose so personal addresses never leave iMIS.', 'locate-a-doctor' ); ?></p>
				<p style="margin:0;"><strong><?php esc_html_e( 'Opt-out:', 'locate-a-doctor' ); ?></strong> <?php esc_html_e( 'if your CSV has an "OptOut" column (values like 1/true/yes), those doctors are never published.', 'locate-a-doctor' ); ?></p>
			</div>

			<form method="post" enctype="multipart/form-data">
				<?php wp_nonce_field( 'lad_import', 'lad_import_nonce' ); ?>
				<p><input type="file" name="lad_csv" accept=".csv" required /></p>
				<?php if ( $this->reconcile_enabled() ) : ?>
					<div style="border-left:4px solid #dba617; background:#fcf9e8; padding:10px 14px; margin:10px 0; max-width:820px;">
						<p style="margin:0 0 6px;">
							<label>
								<input type="checkbox" name="lad_reconcile" value="1" />
								<strong><?php esc_html_e( 'After importing, remove doctors who are not in this file', 'locate-a-doctor' ); ?></strong>
							</label>
						</p>
						<p style="margin:0 0 6px 24px;">
							<label>
								<?php esc_html_e( 'Compare against:', 'locate-a-doctor' ); ?>
								<select name="lad_reconcile_scope">
									<option value="regions"><?php esc_html_e( 'Only the regions in this file', 'locate-a-doctor' ); ?></option>
									<option value="all"><?php esc_html_e( 'The whole directory', 'locate-a-doctor' ); ?></option>
								</select>
							</label>
						</p>
						<p style="margin:0 24px;" class="description">
							<?php esc_html_e( 'Use only when this file is the complete, current list for the chosen scope. Removed doctors (opt-outs and departures) are moved to Trash and permanently deleted after 7 days; doctors added by hand are never touched. You will be asked to confirm the number before anything is removed.', 'locate-a-doctor' ); ?>
						</p>
					</div>
				<?php endif; ?>
				<?php submit_button( __( 'Import CSV', 'locate-a-doctor' ), 'primary', 'lad_import_submit', false ); ?>
			</form>

			<div id="lad-import-progress" class="lad-progress" style="display:none;">
				<p class="lad-progress-label"></p>
				<div class="lad-bar"><div class="lad-bar-fill"></div></div>
			</div>

			<div id="lad-reconcile-progress" class="lad-progress" style="display:none;">
				<p class="lad-progress-label"></p>
				<div class="lad-bar"><div class="lad-bar-fill"></div></div>
			</div>

			<hr />

			<h2><?php esc_html_e( 'Geocoding tool', 'locate-a-doctor' ); ?></h2>
			<p>
				<span id="lad-missing-count"><?php echo (int) $missing; ?></span>
				<?php esc_html_e( 'published doctors still need map coordinates.', 'locate-a-doctor' ); ?>
			</p>
			<p>
				<button type="button" id="lad-geocode-start" class="button button-secondary"<?php disabled( 0, $missing ); ?>>
					<?php esc_html_e( 'Geocode all remaining', 'locate-a-doctor' ); ?>
				</button>
				<span class="description" style="margin-left:8px">
					<?php esc_html_e( 'On free OpenStreetMap this runs at about one doctor per second and continues on its own — leave the page open. (With a Google Maps key set, it is near-instant.)', 'locate-a-doctor' ); ?>
				</span>
			</p>
			<div id="lad-geocode-progress" class="lad-progress" style="display:none;">
				<p class="lad-progress-label"></p>
				<div class="lad-bar"><div class="lad-bar-fill"></div></div>
			</div>

			<?php
			$lad_failed = $this->failed_doctors( 300 );
			if ( ! empty( $lad_failed ) ) :
				$lad_reasons = array();
				foreach ( $lad_failed as $lad_f ) {
					$lad_code                 = ( '' !== $lad_f['error'] ) ? $lad_f['error'] : 'unknown';
					$lad_reasons[ $lad_code ] = isset( $lad_reasons[ $lad_code ] ) ? $lad_reasons[ $lad_code ] + 1 : 1;
				}
				arsort( $lad_reasons );
				?>
				<hr />
				<h2><?php esc_html_e( 'Addresses that could not be matched', 'locate-a-doctor' ); ?></h2>
				<p>
					<button type="button" id="lad-geocode-retry" class="button"><?php esc_html_e( 'Retry failed addresses', 'locate-a-doctor' ); ?></button>
					<span class="description" style="margin-left:8px">
						<?php esc_html_e( 'After enabling Google billing or correcting an address, retry these without re-importing the whole file.', 'locate-a-doctor' ); ?>
					</span>
				</p>
				<ul style="list-style:disc;margin-left:2em">
					<?php foreach ( $lad_reasons as $lad_code => $lad_n ) : ?>
						<li><strong><?php echo esc_html( $lad_n ); ?>&times;</strong> <?php echo esc_html( $this->geocode_reason_label( $lad_code ) ); ?></li>
					<?php endforeach; ?>
				</ul>
				<table class="widefat striped" style="max-width:900px;margin-top:10px">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Doctor', 'locate-a-doctor' ); ?></th>
							<th><?php esc_html_e( 'Address used', 'locate-a-doctor' ); ?></th>
							<th><?php esc_html_e( 'Reason', 'locate-a-doctor' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $lad_failed as $lad_f ) : ?>
							<tr>
								<td><a href="<?php echo esc_url( (string) get_edit_post_link( $lad_f['id'] ) ); ?>"><?php echo esc_html( $lad_f['name'] ); ?></a></td>
								<td><?php echo esc_html( $lad_f['address'] ); ?></td>
								<td><code><?php echo esc_html( '' !== $lad_f['error'] ? $lad_f['error'] : '—' ); ?></code></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>

			<style>
				.lad-progress { max-width: 520px; margin: 12px 0; }
				.lad-progress .lad-bar { background: #e5e5e5; border-radius: 6px; height: 16px; overflow: hidden; }
				.lad-progress .lad-bar-fill { background: #2271b1; height: 100%; width: 0; transition: width .2s ease; }
				.lad-progress-label { margin: 0 0 6px; font-weight: 600; }
			</style>
		</div>
		<?php
	}
}
