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
 * Registers the "Doctor" custom post type and the "Accreditation" taxonomy.
 *
 * @package    LocateADoctor
 * @copyright  2026 Vernon Spain
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class LAD_CPT
 *
 * A "custom post type" is just WordPress's way of letting you store a new kind
 * of record (here, a doctor) and edit it in the admin like a normal post.
 */
class LAD_CPT {

	/**
	 * The post type key. Used everywhere else in the plugin.
	 *
	 * @var string
	 */
	const POST_TYPE = 'lad_doctor';

	/**
	 * The taxonomy key for accreditation levels (like post categories).
	 *
	 * @var string
	 */
	const TAXONOMY = 'lad_accreditation';

	/**
	 * Hook registration into WordPress.
	 */
	public function __construct() {
		add_action( 'init', array( $this, 'register_post_type' ) );
		add_action( 'init', array( $this, 'register_taxonomy' ) );
	}

	/**
	 * Register the Doctor post type.
	 *
	 * @return void
	 */
	public function register_post_type() {
		$labels = array(
			'name'               => _x( 'Doctors', 'post type general name', 'locate-a-doctor' ),
			'singular_name'      => _x( 'Doctor', 'post type singular name', 'locate-a-doctor' ),
			'menu_name'          => _x( 'Doctors', 'admin menu', 'locate-a-doctor' ),
			'add_new'            => __( 'Add New', 'locate-a-doctor' ),
			'add_new_item'       => __( 'Add New Doctor', 'locate-a-doctor' ),
			'edit_item'          => __( 'Edit Doctor', 'locate-a-doctor' ),
			'new_item'           => __( 'New Doctor', 'locate-a-doctor' ),
			'view_item'          => __( 'View Doctor', 'locate-a-doctor' ),
			'search_items'       => __( 'Search Doctors', 'locate-a-doctor' ),
			'not_found'          => __( 'No doctors found', 'locate-a-doctor' ),
			'not_found_in_trash' => __( 'No doctors found in Trash', 'locate-a-doctor' ),
			'all_items'          => __( 'All Doctors', 'locate-a-doctor' ),
		);

		$args = array(
			'labels'        => $labels,
			'public'        => true,
			'show_in_rest'  => true, // Enables the block editor and the core REST API.
			'menu_icon'     => 'dashicons-location',
			'menu_position' => 25,
			'has_archive'   => false,
			'rewrite'       => array( 'slug' => 'doctor' ),
			'supports'      => array( 'title', 'editor', 'thumbnail' ),
		);

		register_post_type( self::POST_TYPE, $args ); // phpcs:ignore WordPress.NamingConventions.ValidPostTypeSlug.NotStringLiteral -- Slug is the class constant lad_doctor.
	}

	/**
	 * Register the Accreditation taxonomy (e.g. "Accredited Skin Cancer Doctor").
	 *
	 * @return void
	 */
	public function register_taxonomy() {
		$labels = array(
			'name'          => _x( 'Accreditations', 'taxonomy general name', 'locate-a-doctor' ),
			'singular_name' => _x( 'Accreditation', 'taxonomy singular name', 'locate-a-doctor' ),
			'search_items'  => __( 'Search Accreditations', 'locate-a-doctor' ),
			'all_items'     => __( 'All Accreditations', 'locate-a-doctor' ),
			'edit_item'     => __( 'Edit Accreditation', 'locate-a-doctor' ),
			'update_item'   => __( 'Update Accreditation', 'locate-a-doctor' ),
			'add_new_item'  => __( 'Add New Accreditation', 'locate-a-doctor' ),
			'new_item_name' => __( 'New Accreditation Name', 'locate-a-doctor' ),
			'menu_name'     => __( 'Accreditations', 'locate-a-doctor' ),
		);

		$args = array(
			'labels'            => $labels,
			'hierarchical'      => true,
			'public'            => true,
			'show_admin_column' => true,
			'show_in_rest'      => true,
			'rewrite'           => array( 'slug' => 'accreditation' ),
		);

		register_taxonomy( self::TAXONOMY, array( self::POST_TYPE ), $args );
	}
}
