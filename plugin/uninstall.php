<?php
/**
 * SheetPrice uninstall cleanup: removes options and the snapshots table.
 *
 * @package SheetPrice
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'sheetprice_lists' );
delete_option( 'sheetprice_license' );
delete_option( 'sheetprice_service_url' );

$timestamp = wp_next_scheduled( 'sheetprice_hourly_sync' );
if ( $timestamp ) {
	wp_unschedule_event( $timestamp, 'sheetprice_hourly_sync' );
}

global $wpdb;
$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'sheetprice_snapshots' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- static table name from $wpdb->prefix.
