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
 * so the theme's own header, footer and branding wrap it. The doctor's name is
 * shown by the theme as the post title, so it is not repeated here. The bio
 * (the post content) is passed in via $GLOBALS['lad_profile_bio'].
 *
 * @package    LocateADoctor
 * @copyright  2026 Vernon Spain
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$lad_id  = get_the_ID();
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

// Build the address line from the parts, but skip any part already contained
// in what we have so far. A street-only address (admin entry or the standard
// CSV) keeps its suburb/state/postcode; a full address line (e.g. the iMIS
// GeocodeAddress, which already includes them) is not doubled up.
$lad_address = '';
$lad_seen    = '';
foreach ( array( $lad_get( 'address' ), $lad_get( 'suburb' ), $lad_get( 'state' ), $lad_get( 'postcode' ) ) as $lad_part ) {
	if ( '' === $lad_part ) {
		continue;
	}
	if ( '' !== $lad_seen && false !== stripos( $lad_seen, $lad_part ) ) {
		continue;
	}
	$lad_address = ( '' === $lad_address ) ? $lad_part : $lad_address . ', ' . $lad_part;
	$lad_seen   .= ' ' . $lad_part;
}

$lad_terms = get_the_terms( $lad_id, LAD_CPT::TAXONOMY );
$lad_terms = is_array( $lad_terms ) ? $lad_terms : array();

$lad_bio = isset( $GLOBALS['lad_profile_bio'] ) ? (string) $GLOBALS['lad_profile_bio'] : '';

$lad_back = trim( (string) get_option( 'lad_directory_url', '' ) );
if ( '' === $lad_back ) {
	$lad_back = home_url( '/' );
}

$lad_has_coords = ( is_numeric( $lad_lat ) && is_numeric( $lad_lng ) && '' !== $lad_lat && '' !== $lad_lng );
?>
<div class="lad-profile" style="max-width:860px;margin:1.5rem auto;">

	<p style="margin:0 0 1rem;">
		<a href="<?php echo esc_url( $lad_back ); ?>">&larr; <?php esc_html_e( 'Back to the directory', 'locate-a-doctor' ); ?></a>
	</p>

	<div style="display:flex;gap:1.5rem;flex-wrap:wrap;align-items:flex-start;">
		<?php if ( has_post_thumbnail() ) : ?>
			<div style="flex:0 0 160px;max-width:160px;">
				<?php the_post_thumbnail( 'medium', array( 'style' => 'width:100%;height:auto;border-radius:6px;' ) ); ?>
			</div>
		<?php endif; ?>

		<div style="flex:1;min-width:260px;">
			<?php if ( '' !== $lad_clinic ) : ?>
				<p style="font-weight:600;font-size:1.1rem;margin:0 0 .5rem;"><?php echo esc_html( $lad_clinic ); ?></p>
			<?php endif; ?>

			<?php if ( ! empty( $lad_terms ) ) : ?>
				<p style="margin:0 0 .75rem;">
					<?php foreach ( $lad_terms as $lad_term ) : ?>
						<span style="display:inline-block;background:#f1eef8;color:#482b86;border-radius:999px;padding:2px 10px;font-size:.8rem;font-weight:600;margin:0 4px 4px 0;"><?php echo esc_html( $lad_term->name ); ?></span>
					<?php endforeach; ?>
				</p>
			<?php endif; ?>

			<?php if ( '' !== $lad_address ) : ?>
				<p style="margin:0 0 .5rem;color:#555;"><?php echo esc_html( $lad_address ); ?></p>
			<?php endif; ?>

			<ul style="list-style:none;margin:0;padding:0;">
				<?php if ( '' !== $lad_phone ) : ?>
					<li style="margin:0 0 .25rem;">
						<strong><?php esc_html_e( 'Phone:', 'locate-a-doctor' ); ?></strong>
						<a href="<?php echo esc_attr( 'tel:' . preg_replace( '/\s+/', '', $lad_phone ) ); ?>"><?php echo esc_html( $lad_phone ); ?></a>
					</li>
				<?php endif; ?>
				<?php if ( '' !== $lad_email ) : ?>
					<li style="margin:0 0 .25rem;">
						<strong><?php esc_html_e( 'Email:', 'locate-a-doctor' ); ?></strong>
						<a href="<?php echo esc_url( 'mailto:' . $lad_email ); ?>"><?php echo esc_html( $lad_email ); ?></a>
					</li>
				<?php endif; ?>
				<?php if ( '' !== $lad_website ) : ?>
					<li style="margin:0 0 .25rem;">
						<strong><?php esc_html_e( 'Website:', 'locate-a-doctor' ); ?></strong>
						<a href="<?php echo esc_url( $lad_website ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $lad_website ); ?></a>
					</li>
				<?php endif; ?>
			</ul>
		</div>
	</div>

	<?php if ( '' !== trim( $lad_bio ) ) : ?>
		<div style="margin:1.5rem 0;"><?php echo wp_kses_post( $lad_bio ); ?></div>
	<?php endif; ?>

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
		?>
		<div style="margin:1.5rem 0;">
			<iframe title="<?php esc_attr_e( 'Map', 'locate-a-doctor' ); ?>" src="<?php echo esc_url( $lad_embed ); ?>" style="width:100%;height:340px;border:1px solid #e5e5e5;border-radius:6px;" loading="lazy"></iframe>
			<p style="margin:.25rem 0 0;font-size:.85rem;">
				<a href="<?php echo esc_url( $lad_large ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'View larger map', 'locate-a-doctor' ); ?></a>
			</p>
		</div>
	<?php elseif ( '' !== $lad_address ) : ?>
		<?php $lad_search = 'https://www.openstreetmap.org/search?query=' . rawurlencode( $lad_address ); ?>
		<p style="margin:1.5rem 0;font-size:.9rem;">
			<a href="<?php echo esc_url( $lad_search ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'View location on a map', 'locate-a-doctor' ); ?></a>
		</p>
	<?php endif; ?>

</div>
<?php
