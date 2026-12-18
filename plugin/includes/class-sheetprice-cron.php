<?php
/**
 * SheetPrice Pro hourly sync (WP-Cron).
 *
 * The hourly schedule only exists while a Pro license is valid. Free
 * installs never schedule anything; they refresh manually.
 *
 * @package SheetPrice
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WP-Cron scheduling and the hourly sync job.
 */
class SheetPrice_Cron {

	const HOOK = 'sheetprice_hourly_sync';

	/**
	 * Make the schedule match the current license state.
	 *
	 * Call after activation and after every license change.
	 */
	public static function maybe_reschedule() {
		if ( SheetPrice_License::is_pro() ) {
			if ( ! wp_next_scheduled( self::HOOK ) ) {
				wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', self::HOOK );
			}
		} else {
			self::unschedule();
		}
	}

	/**
	 * Remove the hourly schedule.
	 */
	public static function unschedule() {
		$timestamp = wp_next_scheduled( self::HOOK );
		while ( $timestamp ) {
			wp_unschedule_event( $timestamp, self::HOOK );
			$timestamp = wp_next_scheduled( self::HOOK );
		}
	}

	/**
	 * The hourly job: revalidate the license if its cache is stale, then
	 * refresh every list. Stops itself if the license is no longer Pro.
	 */
	public static function run() {
		// Cached validation: asks the service again only after 24h.
		SheetPrice_License::validate();

		if ( ! SheetPrice_License::is_pro() ) {
			self::unschedule();
			return;
		}

		foreach ( SheetPrice_Store::get_lists() as $list_id => $list ) {
			SheetPrice_Sync::refresh_list( $list_id, 'cron' );
		}
	}
}
