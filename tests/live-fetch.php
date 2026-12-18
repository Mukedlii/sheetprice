<?php
/**
 * SheetPrice live fetch test.
 *
 * Fetches a real public Google Sheet through the plugin's own code path
 * (SheetPrice_Fetcher::http_get via the WP HTTP API stub backed by real
 * PHP streams) and renders front-end HTML from the parsed result.
 *
 * Usage: php tests/live-fetch.php
 */

error_reporting( E_ALL & ~E_DEPRECATED );

require __DIR__ . '/wp-stubs.php';

$plugin_dir = dirname( __DIR__ ) . '/plugin';
if ( ! defined( 'SHEETPRICE_VERSION' ) ) {
	define( 'SHEETPRICE_VERSION', '1.0.0' );
}
if ( ! defined( 'SHEETPRICE_URL' ) ) {
	define( 'SHEETPRICE_URL', 'http://example.test/wp-content/plugins/sheetprice/' );
}

require $plugin_dir . '/includes/class-sheetprice-parser.php';
require $plugin_dir . '/includes/class-sheetprice-fetcher.php';
require $plugin_dir . '/includes/class-sheetprice-renderer.php';
require $plugin_dir . '/includes/class-sheetprice-store.php';

// Public sample sheet published by Google for the Visualization API docs
// ("Class Data" example, shared publicly).
$sheet_id = '1BxiMVs0XRA5nFMdKvBdBZjgmUUqptlbs74OgvE2upms';
$url      = SheetPrice_Fetcher::csv_url( $sheet_id, '0' );

echo "Fetching: {$url}\n";
$csv = SheetPrice_Fetcher::http_get( $url );

if ( SheetPrice_Fetcher::is_error( $csv ) ) {
	echo "Google Sheet fetch failed ({$csv['error']}); falling back to a public CSV over HTTPS.\n";
	$url = 'https://raw.githubusercontent.com/plotly/datasets/master/2011_us_ag_exports.csv';
	echo "Fetching: {$url}\n";
	$csv = SheetPrice_Fetcher::http_get( $url );
	if ( SheetPrice_Fetcher::is_error( $csv ) ) {
		echo "FAIL: fallback fetch also failed: {$csv['error']}\n";
		exit( 1 );
	}
}

echo 'Bytes received: ' . strlen( $csv ) . "\n";

$data = SheetPrice_Parser::parse_csv( $csv );
echo 'Headers: ' . implode( ' | ', $data['headers'] ) . "\n";
echo 'Rows: ' . count( $data['rows'] ) . "\n";
foreach ( array_slice( $data['rows'], 0, 3 ) as $row ) {
	echo '  - ' . implode( ' | ', array_values( $row ) ) . "\n";
}

$list = array(
	'id'     => 'live',
	'name'   => 'Live',
	'layout' => 'table',
	'cache'  => array( 'data' => $data ),
);
$html = SheetPrice_Renderer::render( $list, array() );
file_put_contents( __DIR__ . '/live-render.html', $html );
echo 'Rendered HTML: ' . strlen( $html ) . " bytes -> tests/live-render.html\n";

if ( count( $data['rows'] ) < 1 ) {
	echo "FAIL: no rows parsed from the live source.\n";
	exit( 1 );
}
echo "LIVE FETCH OK (source: {$url})\n";
exit( 0 );
