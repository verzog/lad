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
 * The [locate_a_doctor] shortcode: outputs the search controls, the map and the
 * results list, and loads the Leaflet map library plus our own CSS/JS.
 *
 * @package    LocateADoctor
 * @copyright  2026 Vernon Spain
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class LAD_Shortcode
 */
class LAD_Shortcode {

	/**
	 * Whether the assets (CSS/JS) have already been printed on this page.
	 *
	 * @var bool
	 */
	private $assets_done = false;

	/**
	 * Hook registration into WordPress.
	 */
	public function __construct() {
		add_shortcode( 'locate_a_doctor', array( $this, 'render' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );
	}

	/**
	 * Register (but don't yet load) Leaflet and our own files. They are only
	 * actually loaded when the shortcode runs, so other pages stay light.
	 *
	 * @return void
	 */
	public function register_assets() {
		// Leaflet map library (CSS + JS) and the marker-clustering add-on.
		wp_register_style( 'leaflet', 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css', array(), '1.9.4' );
		wp_register_style( 'leaflet-markercluster', 'https://unpkg.com/leaflet.markercluster@1.5.3/dist/MarkerCluster.css', array( 'leaflet' ), '1.5.3' );
		wp_register_style( 'leaflet-markercluster-default', 'https://unpkg.com/leaflet.markercluster@1.5.3/dist/MarkerCluster.Default.css', array( 'leaflet' ), '1.5.3' );

		wp_register_script( 'leaflet', 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js', array(), '1.9.4', true );
		wp_register_script( 'leaflet-markercluster', 'https://unpkg.com/leaflet.markercluster@1.5.3/dist/leaflet.markercluster.js', array( 'leaflet' ), '1.5.3', true );

		// Our own styles and script.
		wp_register_style( 'lad-style', LAD_URL . 'assets/css/locate-a-doctor.css', array( 'leaflet' ), LAD_VERSION );
		wp_register_script( 'lad-script', LAD_URL . 'assets/js/locate-a-doctor.js', array( 'leaflet', 'leaflet-markercluster' ), LAD_VERSION, true );

		// Translatable strings the JavaScript needs.
		wp_localize_script(
			'lad-script',
			'LAD_I18N',
			array(
				'noResults'    => __( 'No doctors match your search.', 'locate-a-doctor' ),
				'noneInView'   => __( 'No doctors in this part of the map — zoom out or move the map.', 'locate-a-doctor' ),
				'loading'      => __( 'Loading doctors…', 'locate-a-doctor' ),
				'loadError'    => __( 'Sorry, the doctor list could not be loaded. Please try again later.', 'locate-a-doctor' ),
				'allAccred'    => __( 'All accreditations', 'locate-a-doctor' ),
				'nearMe'       => __( 'Use my location', 'locate-a-doctor' ),
				'locating'     => __( 'Finding your location…', 'locate-a-doctor' ),
				'geoError'     => __( 'We could not get your location. Please check your browser settings.', 'locate-a-doctor' ),
				'kmAway'       => __( 'km away', 'locate-a-doctor' ),
				'viewProfile'  => __( 'View profile', 'locate-a-doctor' ),
				'phoneLabel'   => __( 'Phone', 'locate-a-doctor' ),
				'emailLabel'   => __( 'Email', 'locate-a-doctor' ),
				/* translators: %d: number of matching doctors */
				'resultsCount' => __( '%d doctors found', 'locate-a-doctor' ),
			)
		);
	}

	/**
	 * Output the tool.
	 *
	 * @param array|string $atts Shortcode attributes.
	 * @return string The HTML.
	 */
	public function render( $atts ) {
		$atts = shortcode_atts(
			array(
				'region' => '',     // Region AU, NZ, or empty for all.
				'height' => '520',  // Map height in pixels.
				'full'   => '',     // "yes" to span the full viewport width.
				'layout' => 'split', // "split" (map beside results) or "stacked" (map full width, results below).
			),
			$atts,
			'locate_a_doctor'
		);

		// Load the assets now that we know the shortcode is on the page.
		wp_enqueue_style( 'leaflet' );
		wp_enqueue_style( 'leaflet-markercluster' );
		wp_enqueue_style( 'leaflet-markercluster-default' );
		wp_enqueue_style( 'lad-style' );
		wp_enqueue_script( 'leaflet' );
		wp_enqueue_script( 'leaflet-markercluster' );
		wp_enqueue_script( 'lad-script' );

		$rest_url = esc_url_raw( rest_url( 'lad/v1/doctors' ) );
		$height   = absint( $atts['height'] );
		$region   = strtoupper( sanitize_text_field( $atts['region'] ) );

		$classes = 'lad-app';
		if ( in_array( strtolower( (string) $atts['full'] ), array( '1', 'yes', 'true', 'full' ), true ) ) {
			$classes .= ' lad-full';
		}
		if ( 'stacked' === strtolower( (string) $atts['layout'] ) ) {
			$classes .= ' lad-stacked';
		}

		ob_start();
		?>
		<div class="<?php echo esc_attr( $classes ); ?>"
			data-rest="<?php echo esc_attr( $rest_url ); ?>"
			data-region="<?php echo esc_attr( $region ); ?>"
			data-lat="<?php echo esc_attr( get_option( 'lad_default_lat', '-25.2744' ) ); ?>"
			data-lng="<?php echo esc_attr( get_option( 'lad_default_lng', '133.7751' ) ); ?>"
			data-zoom="<?php echo esc_attr( get_option( 'lad_default_zoom', '4' ) ); ?>">

			<div class="lad-controls">
				<div class="lad-search-wrap">
					<label class="screen-reader-text" for="lad-search-<?php echo esc_attr( uniqid() ); ?>"><?php esc_html_e( 'Search doctors', 'locate-a-doctor' ); ?></label>
					<input type="search" class="lad-search" placeholder="<?php esc_attr_e( 'Search by name, suburb or postcode', 'locate-a-doctor' ); ?>" />
				</div>
				<select class="lad-accreditation" aria-label="<?php esc_attr_e( 'Filter by accreditation', 'locate-a-doctor' ); ?>">
					<option value=""><?php esc_html_e( 'All accreditations', 'locate-a-doctor' ); ?></option>
				</select>
				<button type="button" class="lad-near-me"><?php esc_html_e( 'Use my location', 'locate-a-doctor' ); ?></button>
				<div class="lad-view-toggle" role="group" aria-label="<?php esc_attr_e( 'View as', 'locate-a-doctor' ); ?>">
					<button type="button" class="lad-view" data-view="grid" aria-pressed="true"><?php esc_html_e( 'Grid', 'locate-a-doctor' ); ?></button>
					<button type="button" class="lad-view" data-view="list" aria-pressed="false"><?php esc_html_e( 'List', 'locate-a-doctor' ); ?></button>
				</div>
			</div>

			<p class="lad-status" aria-live="polite"></p>

			<div class="lad-layout">
				<div class="lad-map" style="height: <?php echo esc_attr( $height ); ?>px;"></div>
				<div class="lad-results lad-view-grid" aria-live="polite"></div>
			</div>
		</div>
		<?php
		return (string) ob_get_clean();
	}
}
