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
 * The plugin's settings page (map defaults and optional Google key).
 *
 * @package    LocateADoctor
 * @copyright  2026 Vernon Spain
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class LAD_Settings
 */
class LAD_Settings {

	/**
	 * Hook registration into WordPress.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
	}

	/**
	 * Add a "Settings" submenu under the Doctors menu.
	 *
	 * @return void
	 */
	public function add_menu() {
		add_submenu_page(
			'edit.php?post_type=' . LAD_CPT::POST_TYPE,
			__( 'Locate a Doctor Settings', 'locate-a-doctor' ),
			__( 'Settings', 'locate-a-doctor' ),
			'manage_options',
			'lad-settings',
			array( $this, 'render_page' )
		);
	}

	/**
	 * Register each setting so WordPress stores and sanitises it.
	 *
	 * @return void
	 */
	public function register_settings() {
		register_setting(
			'lad_settings',
			'lad_google_api_key',
			array(
				'sanitize_callback' => 'sanitize_text_field',
				'default'           => '',
			)
		);
		register_setting(
			'lad_settings',
			'lad_default_lat',
			array(
				'sanitize_callback' => array( $this, 'sanitize_float' ),
				'default'           => '-25.2744',
			)
		);
		register_setting(
			'lad_settings',
			'lad_default_lng',
			array(
				'sanitize_callback' => array( $this, 'sanitize_float' ),
				'default'           => '133.7751',
			)
		);
		register_setting(
			'lad_settings',
			'lad_default_zoom',
			array(
				'sanitize_callback' => 'absint',
				'default'           => 4,
			)
		);
		register_setting(
			'lad_settings',
			'lad_directory_url',
			array(
				'sanitize_callback' => 'esc_url_raw',
				'default'           => '',
			)
		);
		register_setting(
			'lad_settings',
			'lad_enable_reconcile',
			array(
				'sanitize_callback' => array( $this, 'sanitize_checkbox' ),
				'default'           => '0',
			)
		);
	}

	/**
	 * Store a checkbox as '1' or '0'.
	 *
	 * @param mixed $value The submitted value.
	 * @return string
	 */
	public function sanitize_checkbox( $value ) {
		return ( '1' === (string) $value || 'on' === $value || true === $value ) ? '1' : '0';
	}

	/**
	 * Keep only a valid decimal number (for latitude/longitude).
	 *
	 * @param mixed $value The submitted value.
	 * @return string
	 */
	public function sanitize_float( $value ) {
		return is_numeric( $value ) ? (string) (float) $value : '';
	}

	/**
	 * Draw the settings page.
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Locate a Doctor — Settings', 'locate-a-doctor' ); ?></h1>
			<form method="post" action="options.php">
				<?php settings_fields( 'lad_settings' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="lad_default_lat"><?php esc_html_e( 'Default map centre', 'locate-a-doctor' ); ?></label></th>
						<td>
							<input type="text" id="lad_default_lat" name="lad_default_lat" value="<?php echo esc_attr( get_option( 'lad_default_lat' ) ); ?>" placeholder="-25.2744" />
							<input type="text" id="lad_default_lng" name="lad_default_lng" value="<?php echo esc_attr( get_option( 'lad_default_lng' ) ); ?>" placeholder="133.7751" />
							<p class="description"><?php esc_html_e( 'Latitude and longitude the map starts on. The default is the centre of Australia.', 'locate-a-doctor' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="lad_default_zoom"><?php esc_html_e( 'Default zoom', 'locate-a-doctor' ); ?></label></th>
						<td>
							<input type="number" id="lad_default_zoom" name="lad_default_zoom" value="<?php echo esc_attr( get_option( 'lad_default_zoom' ) ); ?>" min="1" max="18" />
							<p class="description"><?php esc_html_e( '1 = whole world, 18 = street level. 4 shows all of Australia.', 'locate-a-doctor' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="lad_google_api_key"><?php esc_html_e( 'Google Maps API key (optional)', 'locate-a-doctor' ); ?></label></th>
						<td>
							<input type="text" id="lad_google_api_key" name="lad_google_api_key" value="<?php echo esc_attr( get_option( 'lad_google_api_key' ) ); ?>" class="regular-text" autocomplete="off" />
							<p class="description">
								<?php esc_html_e( 'Leave this blank to use the free OpenStreetMap service (no key needed). If you add a key here, the plugin uses Google for geocoding addresses. The map display itself uses OpenStreetMap either way.', 'locate-a-doctor' ); ?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="lad_directory_url"><?php esc_html_e( 'Directory page URL (optional)', 'locate-a-doctor' ); ?></label></th>
						<td>
							<input type="url" id="lad_directory_url" name="lad_directory_url" value="<?php echo esc_attr( get_option( 'lad_directory_url' ) ); ?>" class="regular-text" placeholder="https://example.org/maps-au" />
							<p class="description"><?php esc_html_e( 'The page that holds the map. Used for the "Back to the directory" link on each doctor\'s profile page. Leave blank to link to the home page.', 'locate-a-doctor' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Remove doctors on import', 'locate-a-doctor' ); ?></th>
						<td>
							<label>
								<input type="checkbox" id="lad_enable_reconcile" name="lad_enable_reconcile" value="1" <?php checked( '1', (string) get_option( 'lad_enable_reconcile', '0' ) ); ?> />
								<?php esc_html_e( 'Allow an import to remove doctors who are not in the uploaded file', 'locate-a-doctor' ); ?>
							</label>
							<p class="description">
								<?php esc_html_e( 'Off by default. When on, the Import screen gains an optional "remove doctors not in this file" step — useful for enforcing opt-outs and clearing doctors who have left. Removed doctors are moved to Trash and permanently deleted after 7 days. Each run still asks you to confirm before removing anything.', 'locate-a-doctor' ); ?>
							</p>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>

			<hr />
			<h2><?php esc_html_e( 'How to show the map on a page', 'locate-a-doctor' ); ?></h2>
			<p><?php esc_html_e( 'Add this shortcode to any page or post:', 'locate-a-doctor' ); ?></p>
			<p><code>[locate_a_doctor]</code></p>
			<p><?php esc_html_e( 'To show only one region, add a region attribute:', 'locate-a-doctor' ); ?></p>
			<p><code>[locate_a_doctor region="AU"]</code> &nbsp; <code>[locate_a_doctor region="NZ"]</code></p>
			<p><?php esc_html_e( 'For a full-width map, add full="yes" (spans the whole browser width) and/or layout="stacked" (map above the results):', 'locate-a-doctor' ); ?></p>
			<p><code>[locate_a_doctor full="yes" layout="stacked"]</code></p>
			<p><?php esc_html_e( 'You can also use the "Locate a Doctor Map" block in the block editor, which has Full width and Layout controls.', 'locate-a-doctor' ); ?></p>
		</div>
		<?php
	}
}
