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
 * Single doctor profile layout.
 *
 * Rendered inside the active theme's content by LAD_Single::render_profile(),
 * so the theme's header, footer and branding wrap it. The doctor's name is shown
 * by the theme as the post title; the bio (post content) arrives via
 * $GLOBALS['lad_profile_bio'].
 *
 * @package    LocateADoctor
 * @copyright  2026 Vernon Spain
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Normally the current post in the loop; in the admin "Profile preview" box there
// is no loop, so LAD_Single passes the doctor's ID through this global instead.
$lad_id  = isset( $GLOBALS['lad_preview_post_id'] )
	? (int) $GLOBALS['lad_preview_post_id']
	: get_the_ID();
$lad_p   = LAD_Meta::PREFIX;
$lad_get = static function ( $key ) use ( $lad_id, $lad_p ) {
	return (string) get_post_meta( $lad_id, $lad_p . $key, true );
};

$lad_clinic  = $lad_get( 'clinic' );
$lad_phone   = $lad_get( 'phone' );
$lad_email   = $lad_get( 'email' );
$lad_website = $lad_get( 'website' );
$lad_lat     = $lad_get( 'latitude' );
$lad_lng     = $lad_get( 'longitude' );

// Show the single address line as-is only when it already looks complete — it
// contains the postcode, e.g. the iMIS GeocodeAddress. Otherwise compose one
// from the parts, so a street-only address keeps its suburb/state/postcode
// (including when the postcode itself is empty).
$lad_address  = $lad_get( 'address' );
$lad_postcode = $lad_get( 'postcode' );
if ( '' !== $lad_address && '' !== $lad_postcode && false !== strpos( $lad_address, $lad_postcode ) ) {
	$lad_addr_line = $lad_address;
} else {
	$lad_addr_line = implode(
		', ',
		array_filter(
			array(
				$lad_address,
				$lad_get( 'suburb' ),
				$lad_get( 'state' ),
				$lad_postcode,
			)
		)
	);
}

$lad_terms = get_the_terms( $lad_id, LAD_CPT::TAXONOMY );
$lad_terms = is_array( $lad_terms ) ? $lad_terms : array();

$lad_bio = isset( $GLOBALS['lad_profile_bio'] ) ? (string) $GLOBALS['lad_profile_bio'] : '';

$lad_back = trim( (string) get_option( 'lad_directory_url', '' ) );
if ( '' === $lad_back ) {
	$lad_back = home_url( '/' );
}

$lad_permalink  = get_permalink( $lad_id );
$lad_title      = get_the_title( $lad_id );
$lad_has_coords = ( is_numeric( $lad_lat ) && is_numeric( $lad_lng ) && '' !== $lad_lat && '' !== $lad_lng );

// The three action buttons are shown both above and below the profile.
$lad_actions = static function () use ( $lad_back, $lad_email, $lad_permalink, $lad_title ) {
	echo '<div class="lad-profile__actions">';
	printf(
		'<a class="lad-btn lad-btn--ghost" href="%1$s">&larr; %2$s</a>',
		esc_url( $lad_back ),
		esc_html__( 'Back to search', 'locate-a-doctor' )
	);
	printf(
		'<button type="button" class="lad-btn lad-btn--accent lad-profile__share" data-lad-share-url="%1$s" data-lad-share-title="%2$s">%3$s</button>',
		esc_url( $lad_permalink ),
		esc_attr( $lad_title ),
		esc_html__( 'Share profile', 'locate-a-doctor' )
	);
	if ( '' !== $lad_email ) {
		printf(
			'<a class="lad-btn lad-btn--accent" href="%1$s">%2$s</a>',
			esc_url( 'mailto:' . $lad_email ),
			esc_html__( 'Send enquiry', 'locate-a-doctor' )
		);
	}
	echo '</div>';
};
?>
<div class="lad-profile">

	<p class="lad-profile__notice">
		<?php esc_html_e( 'Please avoid including patient clinical details in your enquiry and instead contact the clinic directly should you need to discuss further.', 'locate-a-doctor' ); ?>
	</p>

	<div class="lad-profile__card">
		<?php if ( has_post_thumbnail( $lad_id ) ) : ?>
			<div class="lad-profile__photo"><?php echo get_the_post_thumbnail( $lad_id, 'medium' ); ?></div>
		<?php else : ?>
			<div class="lad-profile__photo lad-profile__photo--empty" aria-hidden="true"></div>
		<?php endif; ?>

		<div class="lad-profile__ident">
			<?php if ( '' !== $lad_clinic ) : ?>
				<p class="lad-profile__clinic"><?php echo esc_html( $lad_clinic ); ?></p>
			<?php endif; ?>
			<?php if ( ! empty( $lad_terms ) ) : ?>
				<p class="lad-profile__badges">
					<?php foreach ( $lad_terms as $lad_term ) : ?>
						<span class="lad-profile__badge"><?php echo esc_html( $lad_term->name ); ?></span>
					<?php endforeach; ?>
				</p>
			<?php endif; ?>
		</div>

		<?php $lad_actions(); ?>
	</div>

	<?php if ( '' !== trim( $lad_bio ) ) : ?>
		<section class="lad-profile__section">
			<h2 class="lad-profile__h"><?php esc_html_e( 'About', 'locate-a-doctor' ); ?></h2>
			<div class="lad-profile__bio"><?php echo wp_kses_post( $lad_bio ); ?></div>
		</section>
	<?php endif; ?>

	<div class="lad-profile__grid">
		<section class="lad-profile__section">
			<h2 class="lad-profile__h"><?php esc_html_e( 'Contact Details', 'locate-a-doctor' ); ?></h2>
			<ul class="lad-profile__contact">
				<?php if ( '' !== $lad_phone ) : ?>
					<li><strong><?php esc_html_e( 'Phone:', 'locate-a-doctor' ); ?></strong>
						<a href="<?php echo esc_attr( 'tel:' . preg_replace( '/\s+/', '', $lad_phone ) ); ?>"><?php echo esc_html( $lad_phone ); ?></a>
					</li>
				<?php endif; ?>
				<?php if ( '' !== $lad_email ) : ?>
					<li><strong><?php esc_html_e( 'Email:', 'locate-a-doctor' ); ?></strong>
						<a href="<?php echo esc_url( 'mailto:' . $lad_email ); ?>"><?php echo esc_html( $lad_email ); ?></a>
					</li>
				<?php endif; ?>
				<?php if ( '' !== $lad_website ) : ?>
					<li><strong><?php esc_html_e( 'Website:', 'locate-a-doctor' ); ?></strong>
						<a href="<?php echo esc_url( $lad_website ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $lad_website ); ?></a>
					</li>
				<?php endif; ?>
			</ul>
		</section>

		<?php if ( '' !== $lad_addr_line ) : ?>
			<section class="lad-profile__section">
				<h2 class="lad-profile__h"><?php esc_html_e( 'Address', 'locate-a-doctor' ); ?></h2>
				<p class="lad-profile__address"><?php echo esc_html( $lad_addr_line ); ?></p>
			</section>
		<?php endif; ?>
	</div>

	<?php
	if ( $lad_has_coords ) :
		$lad_latf  = (float) $lad_lat;
		$lad_lngf  = (float) $lad_lng;
		$lad_delta = 0.008;
		$lad_bbox  = sprintf(
			'%F,%F,%F,%F',
			$lad_lngf - $lad_delta,
			$lad_latf - $lad_delta,
			$lad_lngf + $lad_delta,
			$lad_latf + $lad_delta
		);
		$lad_embed = add_query_arg(
			array(
				'bbox'   => $lad_bbox,
				'layer'  => 'mapnik',
				'marker' => sprintf( '%F,%F', $lad_latf, $lad_lngf ),
			),
			'https://www.openstreetmap.org/export/embed.html'
		);
		$lad_large = sprintf(
			'https://www.openstreetmap.org/?mlat=%1$F&mlon=%2$F#map=15/%1$F/%2$F',
			$lad_latf,
			$lad_lngf
		);
		// A Google Maps link too — some visitors prefer it for directions, even
		// though the embedded map is OpenStreetMap.
		$lad_gmap = 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode( $lad_latf . ',' . $lad_lngf );
		?>
		<div class="lad-profile__map">
			<iframe title="<?php esc_attr_e( 'Map', 'locate-a-doctor' ); ?>" src="<?php echo esc_url( $lad_embed ); ?>" loading="lazy"></iframe>
			<p class="lad-profile__maplink">
				<a href="<?php echo esc_url( $lad_large ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'View larger map', 'locate-a-doctor' ); ?></a>
				&nbsp;&middot;&nbsp;
				<a href="<?php echo esc_url( $lad_gmap ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open in Google Maps', 'locate-a-doctor' ); ?></a>
			</p>
		</div>
	<?php elseif ( '' !== $lad_addr_line ) : ?>
		<?php
		$lad_search = 'https://www.openstreetmap.org/search?query=' . rawurlencode( $lad_addr_line );
		$lad_gmap   = 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode( $lad_addr_line );
		?>
		<p class="lad-profile__maplink">
			<a href="<?php echo esc_url( $lad_search ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'View location on a map', 'locate-a-doctor' ); ?></a>
			&nbsp;&middot;&nbsp;
			<a href="<?php echo esc_url( $lad_gmap ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open in Google Maps', 'locate-a-doctor' ); ?></a>
		</p>
	<?php endif; ?>

	<div class="lad-profile__actions-wrap lad-profile__actions-wrap--bottom">
		<?php $lad_actions(); ?>
	</div>

</div>
<?php
