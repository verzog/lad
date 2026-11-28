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
 * Permanently deletes doctor records that have been in the Trash longer than the
 * retention period, via a daily scheduled task. Reconcile (see LAD_Importer)
 * trashes rather than deletes, so a mistaken removal can be restored from the
 * Trash within this window before it is cleared for good.
 *
 * @package    LocateADoctor
 * @copyright  2026 Vernon Spain
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class LAD_Cleanup
 */
class LAD_Cleanup {

	/**
	 * The scheduled-task hook name.
	 *
	 * @var string
	 */
	const CRON_HOOK = 'lad_purge_trashed_doctors';

	/**
	 * How many days a trashed doctor is kept before it is permanently deleted.
	 *
	 * @var int
	 */
	const RETENTION_DAYS = 7;

	/**
	 * How many posts to permanently delete per run, to keep each run light.
	 *
	 * @var int
	 */
	const PURGE_BATCH = 50;

	/**
	 * Hook registration into WordPress.
	 */
	public function __construct() {
		add_action( self::CRON_HOOK, array( $this, 'purge_old_trash' ) );
		// Also ensure the event exists on every load. Activation alone isn't enough:
		// WordPress doesn't run the activation hook when a plugin is updated in place,
		// so an upgraded site would otherwise never schedule the cleanup task.
		add_action( 'init', array( $this, 'ensure_scheduled' ) );
	}

	/**
	 * Schedule the daily purge if it isn't already scheduled. Idempotent.
	 *
	 * @return void
	 */
	public function ensure_scheduled() {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}

	/**
	 * Schedule the daily purge. Called on activation.
	 *
	 * @return void
	 */
	public static function activate() {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}

	/**
	 * Remove the scheduled purge. Called on deactivation.
	 *
	 * @return void
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	/**
	 * Permanently delete doctors that have been in the Trash longer than the
	 * retention period. Runs in a small batch; the next day's run clears more.
	 *
	 * @return void
	 */
	public function purge_old_trash() {
		$cutoff = time() - ( self::RETENTION_DAYS * DAY_IN_SECONDS );

		$ids = get_posts(
			array(
				'post_type'      => LAD_CPT::POST_TYPE,
				'post_status'    => 'trash',
				'posts_per_page' => self::PURGE_BATCH,
				'fields'         => 'ids',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'     => '_wp_trash_meta_time',
						'value'   => $cutoff,
						'compare' => '<',
						'type'    => 'NUMERIC',
					),
				),
			)
		);

		foreach ( $ids as $id ) {
			wp_delete_post( (int) $id, true );
		}
	}
}
