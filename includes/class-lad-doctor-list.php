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
 * Flags doctors that have no map coordinates, in the admin Doctors list.
 *
 * A doctor with no latitude/longitude never gets a pin on the public map, so
 * this surfaces them where staff manage doctors rather than only inside the
 * import tool: a "Map pin" column on every row, a "No map pin" filter link with
 * a running count, and a notice linking to the geocoding tool.
 *
 * @package    LocateADoctor
 * @copyright  2026 Vernon Spain
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class LAD_Doctor_List
 *
 * Adds the admin-side "no map pin" flag to the Doctors list screen.
 */
class LAD_Doctor_List {

	/**
	 * The query-string key used by the "No map pin" filter link.
	 *
	 * @var string
	 */
	const QUERY_VAR = 'lad_coords';

	/**
	 * The query-string value that turns the filter on.
	 *
	 * @var string
	 */
	const FILTER_VALUE = 'missing';

	/**
	 * Hook registration into WordPress.
	 */
	public function __construct() {
		$pt = LAD_CPT::POST_TYPE;
		add_filter( 'manage_' . $pt . '_posts_columns', array( $this, 'add_column' ) );
		add_action( 'manage_' . $pt . '_posts_custom_column', array( $this, 'render_column' ), 10, 2 );
		add_filter( 'views_edit-' . $pt, array( $this, 'add_view_link' ) );
		add_action( 'pre_get_posts', array( $this, 'filter_query' ) );
		add_action( 'admin_notices', array( $this, 'maybe_notice' ) );
	}

	/**
	 * Whether a doctor currently has usable map coordinates (both a latitude and
	 * a longitude). A pin needs both, so an empty or missing either way is "no pin".
	 *
	 * @param int $post_id The doctor post ID.
	 * @return bool
	 */
	public static function has_coordinates( $post_id ) {
		$p   = LAD_Meta::PREFIX;
		$lat = trim( (string) get_post_meta( (int) $post_id, $p . 'latitude', true ) );
		$lng = trim( (string) get_post_meta( (int) $post_id, $p . 'longitude', true ) );
		return ( '' !== $lat && '' !== $lng );
	}

	/**
	 * The pin status of a doctor.
	 *
	 * @param int $post_id The doctor post ID.
	 * @return string One of 'on_map', 'failed' (a geocode attempt failed) or
	 *                'not_geocoded' (no coordinates and not yet attempted).
	 */
	public static function pin_status( $post_id ) {
		if ( self::has_coordinates( $post_id ) ) {
			return 'on_map';
		}
		$failed = (string) get_post_meta( (int) $post_id, LAD_Meta::PREFIX . 'geocode_failed', true );
		return ( '' !== $failed ) ? 'failed' : 'not_geocoded';
	}

	/**
	 * Count published doctors that have no map pin.
	 *
	 * @return int
	 */
	public static function count_no_pin() {
		$query = new WP_Query(
			array(
				'post_type'      => LAD_CPT::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'no_found_rows'  => false,
				'meta_query'     => self::no_pin_meta_query(), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			)
		);
		return (int) $query->found_posts;
	}

	/**
	 * The meta query matching doctors with no usable coordinates — a missing or
	 * empty latitude or longitude.
	 *
	 * @return array<int|string, mixed>
	 */
	private static function no_pin_meta_query() {
		$p = LAD_Meta::PREFIX;
		return array(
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
			array(
				'key'     => $p . 'longitude',
				'compare' => 'NOT EXISTS',
			),
			array(
				'key'     => $p . 'longitude',
				'value'   => '',
				'compare' => '=',
			),
		);
	}

	/**
	 * Add the "Map pin" column, just before the Date column.
	 *
	 * @param array<string, string> $columns The existing columns.
	 * @return array<string, string>
	 */
	public function add_column( $columns ) {
		$out = array();
		foreach ( $columns as $key => $label ) {
			if ( 'date' === $key && ! isset( $out['lad_map_pin'] ) ) {
				$out['lad_map_pin'] = esc_html__( 'Map pin', 'locate-a-doctor' );
			}
			$out[ $key ] = $label;
		}
		if ( ! isset( $out['lad_map_pin'] ) ) {
			$out['lad_map_pin'] = esc_html__( 'Map pin', 'locate-a-doctor' );
		}
		return $out;
	}

	/**
	 * Render the "Map pin" column for one doctor.
	 *
	 * @param string $column  The column key being rendered.
	 * @param int    $post_id The doctor post ID.
	 * @return void
	 */
	public function render_column( $column, $post_id ) {
		if ( 'lad_map_pin' !== $column ) {
			return;
		}
		switch ( self::pin_status( $post_id ) ) {
			case 'on_map':
				printf(
					'<span class="dashicons dashicons-yes" style="color:#007017" aria-hidden="true"></span> %s',
					esc_html__( 'On map', 'locate-a-doctor' )
				);
				break;
			case 'failed':
				printf(
					'<span class="dashicons dashicons-warning" style="color:#b32d2e" aria-hidden="true"></span> %s',
					esc_html__( 'No pin — geocoding failed', 'locate-a-doctor' )
				);
				break;
			default:
				printf(
					'<span class="dashicons dashicons-warning" style="color:#996800" aria-hidden="true"></span> %s',
					esc_html__( 'No pin — not geocoded yet', 'locate-a-doctor' )
				);
		}
	}

	/**
	 * Add a "No map pin" filter link (with a count) to the list of status views.
	 *
	 * @param array<string, string> $views The existing view links.
	 * @return array<string, string>
	 */
	public function add_view_link( $views ) {
		$count = self::count_no_pin();
		if ( 0 === $count ) {
			return $views;
		}
		$url                 = self::filter_url();
		$class               = self::filter_is_active() ? ' class="current" aria-current="page"' : '';
		$views['lad_no_pin'] = sprintf(
			'<a href="%s"%s>%s <span class="count">(%s)</span></a>',
			esc_url( $url ),
			$class, // Static literal built above.
			esc_html__( 'No map pin', 'locate-a-doctor' ),
			esc_html( number_format_i18n( $count ) )
		);
		return $views;
	}

	/**
	 * Limit the Doctors list to doctors with no map pin when the filter is on.
	 *
	 * @param WP_Query $query The query being prepared.
	 * @return void
	 */
	public function filter_query( $query ) {
		if ( ! is_admin() || ! $query->is_main_query() ) {
			return;
		}
		global $pagenow;
		if ( 'edit.php' !== $pagenow ) {
			return;
		}
		if ( LAD_CPT::POST_TYPE !== $query->get( 'post_type' ) ) {
			return;
		}
		if ( ! self::filter_is_active() ) {
			return;
		}
		$query->set( 'post_status', 'publish' );
		$query->set( 'meta_query', self::no_pin_meta_query() );
	}

	/**
	 * Show a notice on the Doctors list when published doctors have no pin.
	 *
	 * @return void
	 */
	public function maybe_notice() {
		$screen = get_current_screen();
		if ( ! $screen || 'edit-' . LAD_CPT::POST_TYPE !== $screen->id ) {
			return;
		}
		if ( ! current_user_can( 'edit_posts' ) ) {
			return;
		}
		// Already looking at the filtered list — no need to repeat the prompt.
		if ( self::filter_is_active() ) {
			return;
		}
		$count = self::count_no_pin();
		if ( 0 === $count ) {
			return;
		}
		$tool_url = add_query_arg(
			array(
				'post_type' => LAD_CPT::POST_TYPE,
				'page'      => 'lad-import',
			),
			admin_url( 'edit.php' )
		);
		$message  = sprintf(
			/* translators: %s: number of doctors, already formatted. */
			_n(
				'%s doctor has no map pin and will not appear on the public map.',
				'%s doctors have no map pin and will not appear on the public map.',
				$count,
				'locate-a-doctor'
			),
			number_format_i18n( $count )
		);
		$html = sprintf(
			'<div class="notice notice-warning"><p>%s <a href="%s">%s</a> &middot; <a href="%s">%s</a></p></div>',
			esc_html( $message ),
			esc_url( self::filter_url() ),
			esc_html__( 'Review them', 'locate-a-doctor' ),
			esc_url( $tool_url ),
			esc_html__( 'Open the geocoding tool', 'locate-a-doctor' )
		);
		echo wp_kses_post( $html );
	}

	/**
	 * The URL of the Doctors list filtered to doctors with no map pin.
	 *
	 * @return string
	 */
	private static function filter_url() {
		return add_query_arg(
			array(
				'post_type'     => LAD_CPT::POST_TYPE,
				self::QUERY_VAR => self::FILTER_VALUE,
			),
			admin_url( 'edit.php' )
		);
	}

	/**
	 * Whether the "No map pin" filter is currently requested.
	 *
	 * @return bool
	 */
	private static function filter_is_active() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter, changes nothing.
		$value = isset( $_GET[ self::QUERY_VAR ] ) ? sanitize_key( wp_unslash( $_GET[ self::QUERY_VAR ] ) ) : '';
		return ( self::FILTER_VALUE === $value );
	}
}
