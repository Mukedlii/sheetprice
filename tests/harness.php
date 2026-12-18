<?php
/**
 * SheetPrice integration harness.
 *
 * Loads the real plugin with stubbed WordPress functions and exercises:
 * activation, list creation, manual refresh (free mode), the shortcode,
 * license validation against the real Node service over HTTP, the hourly
 * cron sync, snapshots, and rollback.
 *
 * Prerequisites: the license service wrapper must be running:
 *   SHEETPRICE_KEYS='{"SP-TEST-KEY-0001":{"plan":"pro"}}' node tests/service-server.js 18099
 *
 * Usage: php tests/harness.php
 * Exit code 0 = all passed.
 */

error_reporting( E_ALL & ~E_DEPRECATED );

require __DIR__ . '/wp-stubs.php';

// The plugin's activation hook requires wp-admin/includes/upgrade.php
// (for dbDelta); provide an empty stub file at the stub ABSPATH.
if ( ! is_dir( ABSPATH . 'wp-admin/includes' ) ) {
	mkdir( ABSPATH . 'wp-admin/includes', 0777, true );
}
file_put_contents( ABSPATH . 'wp-admin/includes/upgrade.php', "<?php // Test stub: dbDelta() is defined in wp-stubs.php.\n" );

$plugin_dir = dirname( __DIR__ ) . '/plugin';
$GLOBALS['sp_is_admin'] = true;

require $plugin_dir . '/sheetprice.php';

$sp_pass = 0;
$sp_fail = 0;
function sp_check( $label, $condition ) {
	global $sp_pass, $sp_fail;
	if ( $condition ) {
		$sp_pass++;
		echo "  PASS  {$label}\n";
	} else {
		$sp_fail++;
		echo "  FAIL  {$label}\n";
	}
}

/* ------------------------------------------------------- Activation ----- */

echo "Activation\n";
SheetPrice_Plugin::activate();
sp_check( 'snapshots table DDL issued via dbDelta', ! empty( $GLOBALS['sp_dbdelta'] ) && false !== strpos( $GLOBALS['sp_dbdelta'][0], 'sheetprice_snapshots' ) );
sp_check( 'no cron scheduled without a license', false === wp_next_scheduled( SheetPrice_Cron::HOOK ) );

/* ------------------------------------------- Sheet transport (fixture) -- */

// The 'sheetprice_http_get' filter stands in for Google Sheets: it serves
// fixture CSV for the fake sheet ID used below.
$GLOBALS['sp_fixture_csv'] = file_get_contents( __DIR__ . '/fixtures/sample.csv' );
add_filter(
	'sheetprice_http_get',
	function ( $pre, $url ) {
		if ( false !== strpos( $url, 'FAKESHEETID' ) ) {
			return $GLOBALS['sp_fixture_csv'];
		}
		return $pre;
	},
	10,
	2
);

/* ------------------------------------------------------ List + refresh -- */

echo "Free mode: list, manual refresh, shortcode\n";
$list = SheetPrice_Store::empty_list();
$list['id']        = 'menu';
$list['name']      = 'Menu';
$list['sheet_url'] = 'https://docs.google.com/spreadsheets/d/FAKESHEETID1234567890/edit#gid=0';
$list['sheet_id']  = 'FAKESHEETID1234567890';
$list['gid']       = '0';
SheetPrice_Store::save_list( $list );

$result = SheetPrice_Sync::refresh_list( 'menu', 'manual' );
sp_check( 'manual refresh succeeds', $result['ok'] );
sp_check( 'refresh reports 5 rows', 5 === $result['rows'] );
sp_check( 'refresh detected change', $result['changed'] );

$stored = SheetPrice_Store::get_list( 'menu' );
sp_check( 'cache stored with fetch time', $stored['cache']['fetched_at'] > 0 );
sp_check( 'no error recorded', '' === $stored['last_error'] );
sp_check( 'free mode: no snapshot written', 0 === count( SheetPrice_Snapshots::get_for_list( 'menu' ) ) );

$html = do_shortcode( '[sheetprice id="menu"]' );
sp_check( 'shortcode renders items', false !== strpos( $html, 'Margherita Pizza' ) );
sp_check( 'shortcode renders search', false !== strpos( $html, 'sheetprice__search' ) );

$result2 = SheetPrice_Sync::refresh_list( 'menu', 'manual' );
sp_check( 'unchanged refresh reports no change', $result2['ok'] && ! $result2['changed'] );

/* ------------------------------------------------- Failure keeps cache -- */

echo "Failure handling\n";
$GLOBALS['sp_fixture_csv'] = array( 'error' => 'HTTP 404' ); // filter will return the error array.
add_filter(
	'sheetprice_http_get',
	function ( $pre, $url ) {
		if ( is_array( $GLOBALS['sp_fixture_csv'] ) ) {
			return $GLOBALS['sp_fixture_csv'];
		}
		return $pre;
	},
	5,
	2
);
$fail_result = SheetPrice_Sync::refresh_list( 'menu', 'manual' );
sp_check( 'failed refresh reports failure', ! $fail_result['ok'] );
$after_fail = SheetPrice_Store::get_list( 'menu' );
sp_check( 'last cached copy kept after failure', false !== strpos( wp_json_encode( $after_fail['cache']['data'] ), 'Margherita' ) );
sp_check( 'error recorded on the list', 'HTTP 404' === $after_fail['last_error'] );
$html_after = do_shortcode( '[sheetprice id="menu"]' );
sp_check( 'front end still serves cached copy', false !== strpos( $html_after, 'Margherita Pizza' ) );
$GLOBALS['sp_fixture_csv'] = file_get_contents( __DIR__ . '/fixtures/sample.csv' );

/* ------------------------------------------------------ License flow ---- */

echo "License flow (real HTTP to the Node service)\n";
update_option( 'sheetprice_service_url', 'http://127.0.0.1:18099/api/validate', false );

$bad = SheetPrice_License::validate( 'SP-WRONG-KEY', true );
sp_check( 'wrong key is invalid', ! $bad['valid'] && ! SheetPrice_License::is_pro() );

$good = SheetPrice_License::validate( 'SP-TEST-KEY-0001', true );
sp_check( 'test key validates', $good['valid'] );
sp_check( 'plan is pro', 'pro' === $good['plan'] );
sp_check( 'is_pro() true', SheetPrice_License::is_pro() );

SheetPrice_Cron::maybe_reschedule();
sp_check( 'hourly cron scheduled under Pro', false !== wp_next_scheduled( SheetPrice_Cron::HOOK ) );

/* ------------------------------------------- Cron sync + snapshot ------- */

echo "Pro cron sync, snapshots, rollback\n";
$GLOBALS['sp_fixture_csv'] = file_get_contents( __DIR__ . '/fixtures/sample-v2.csv' );
SheetPrice_Cron::run();

$stored_v2 = SheetPrice_Store::get_list( 'menu' );
sp_check( 'cron sync updated the cache', false !== strpos( wp_json_encode( $stored_v2['cache']['data'] ), 'Tiramisu' ) );
sp_check( 'cron sync updated the price', false !== strpos( wp_json_encode( $stored_v2['cache']['data'] ), '3 490 Ft' ) );

$snapshots = SheetPrice_Snapshots::get_for_list( 'menu' );
sp_check( 'snapshot stored by cron sync', count( $snapshots ) >= 1 );
$latest = SheetPrice_Snapshots::get( $snapshots[0]->id );
sp_check( 'snapshot contains the new CSV', false !== strpos( (string) $latest->csv_data, 'Tiramisu' ) );
sp_check( 'snapshot source is cron', 'cron' === $latest->source );

// Roll back: first go back to v1 via a manual refresh, snapshot v1 too,
// then roll back to the v2 snapshot and verify.
$GLOBALS['sp_fixture_csv'] = file_get_contents( __DIR__ . '/fixtures/sample.csv' );
SheetPrice_Sync::refresh_list( 'menu', 'manual' );
$back_to_v1 = SheetPrice_Store::get_list( 'menu' );
sp_check( 'manual refresh restored v1 data', false === strpos( wp_json_encode( $back_to_v1['cache']['data'] ), 'Tiramisu' ) );

$rb = SheetPrice_Sync::rollback_to( 'menu', (int) $snapshots[0]->id );
sp_check( 'rollback succeeds', $rb['ok'] );
$after_rb = SheetPrice_Store::get_list( 'menu' );
sp_check( 'cache now matches the v2 snapshot', false !== strpos( wp_json_encode( $after_rb['cache']['data'] ), 'Tiramisu' ) );
$html_rb = do_shortcode( '[sheetprice id="menu"]' );
sp_check( 'shortcode serves rolled-back data', false !== strpos( $html_rb, 'Tiramisu' ) );

/* ------------------------------------------------- License loss --------- */

echo "License loss falls back to free mode\n";
SheetPrice_License::validate( '', true );
sp_check( 'is_pro() false without a key', ! SheetPrice_License::is_pro() );
SheetPrice_Cron::maybe_reschedule();
sp_check( 'cron unscheduled without Pro', false === wp_next_scheduled( SheetPrice_Cron::HOOK ) );
$rb2 = SheetPrice_Sync::rollback_to( 'menu', (int) $snapshots[0]->id );
sp_check( 'rollback refused in free mode', ! $rb2['ok'] );
$free_refresh = SheetPrice_Sync::refresh_list( 'menu', 'manual' );
sp_check( 'manual refresh still works in free mode', $free_refresh['ok'] );

echo "\n{$sp_pass} passed, {$sp_fail} failed\n";
exit( $sp_fail > 0 ? 1 : 0 );
