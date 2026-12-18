<?php
/**
 * SheetPrice unit tests: CSV parser, fetcher URL building, renderer.
 *
 * Usage: php tests/run-tests.php
 * Exit code 0 = all passed.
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
function sp_eq( $label, $expected, $actual ) {
	$ok = $expected === $actual;
	if ( ! $ok ) {
		$label .= ' (expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . ')';
	}
	sp_check( $label, $ok );
}

/* ------------------------------------------------------------- Parser --- */

echo "Parser\n";
$csv  = file_get_contents( __DIR__ . '/fixtures/sample.csv' );
$data = SheetPrice_Parser::parse_csv( $csv );

sp_eq( 'headers parsed', array( 'Name', 'Category', 'Price', 'Description' ), $data['headers'] );
sp_eq( 'empty rows skipped (5 data rows)', 5, count( $data['rows'] ) );
sp_eq( 'category column detected', 'Category', $data['category_column'] );
sp_eq( 'categories in first-seen order', array( 'Pizza', 'Desszert', 'Drinks', 'Food' ), $data['categories'] );
sp_eq( 'space-grouped Ft price preserved', '3 200 Ft', $data['rows'][0]['Price'] );
sp_eq( 'unicode name preserved', 'Áfonyás sajttorta', $data['rows'][1]['Name'] );
sp_eq( 'dollar price preserved', '$4.50', $data['rows'][3]['Price'] );
sp_eq( 'quoted comma stays in one cell', 'Tomato Soup, Spicy', $data['rows'][3]['Name'] );
sp_eq( 'euro price preserved', '€12.00', $data['rows'][4]['Price'] );

$bom = SheetPrice_Parser::parse_csv( "\xEF\xBB\xBF" . $csv );
sp_eq( 'BOM input: headers clean', 'Name', $bom['headers'][0] );
sp_eq( 'BOM input: same row count', 5, count( $bom['rows'] ) );

$hu = SheetPrice_Parser::parse_csv( "Név,Kategória,Ár\nGulyás,Levesek,1 500 Ft\n" );
sp_eq( 'Hungarian header: category column', 'Kategória', $hu['category_column'] );
sp_eq( 'Hungarian header: categories', array( 'Levesek' ), $hu['categories'] );

$empty = SheetPrice_Parser::parse_csv( '' );
sp_eq( 'empty input: no rows', 0, count( $empty['rows'] ) );
sp_check( 'hash is stable', SheetPrice_Parser::hash( $csv ) === SheetPrice_Parser::hash( $csv ) );
sp_check( 'hash changes with content', SheetPrice_Parser::hash( $csv ) !== SheetPrice_Parser::hash( $csv . 'x' ) );

/* ------------------------------------------------------------ Fetcher --- */

echo "Fetcher\n";
$id = '1BxiMVs0XRA5nFMdKvBdBZjgmUUqptlbs74OgvE2upms';
sp_eq( 'ID extracted from edit URL', $id, SheetPrice_Fetcher::sheet_id_from_url( 'https://docs.google.com/spreadsheets/d/' . $id . '/edit#gid=0' ) );
sp_eq( 'bare ID accepted', $id, SheetPrice_Fetcher::sheet_id_from_url( $id ) );
sp_eq( 'garbage rejected', '', SheetPrice_Fetcher::sheet_id_from_url( 'https://example.com/nope' ) );
sp_eq( 'gid extracted', '42', SheetPrice_Fetcher::gid_from_url( 'https://docs.google.com/spreadsheets/d/' . $id . '/edit#gid=42' ) );
sp_eq( 'gid default', '0', SheetPrice_Fetcher::gid_from_url( 'https://example.com' ) );
sp_eq(
	'CSV export URL',
	'https://docs.google.com/spreadsheets/d/' . $id . '/export?format=csv&gid=0',
	SheetPrice_Fetcher::csv_url( $id, '0' )
);

/* ----------------------------------------------------------- Renderer --- */

echo "Renderer\n";
$evil_csv = "Name,Category,Price\n\"<script>alert(1)</script>\",Food,1 Ft\n";
$evil     = SheetPrice_Parser::parse_csv( $evil_csv );
$list     = array(
	'id'     => 'menu',
	'name'   => 'Menu',
	'layout' => 'table',
	'cache'  => array( 'data' => $data ),
);
$html = SheetPrice_Renderer::render( $list, array() );

sp_check( 'renders search input', false !== strpos( $html, 'sheetprice__search' ) );
sp_check( 'renders category filter', false !== strpos( $html, 'sheetprice__filter' ) );
sp_check( 'filter has All categories', false !== strpos( $html, 'All categories' ) );
sp_check( 'filter lists Pizza', false !== strpos( $html, '<option value="Pizza">Pizza</option>' ) );
sp_eq( 'one table row per item', 5, substr_count( $html, 'sheetprice__row' ) );
sp_check( 'row carries data-category', false !== strpos( $html, 'data-category="Pizza"' ) );
sp_check( 'row carries searchable text', false !== strpos( $html, 'margherita pizza' ) );
sp_check( 'unicode rendered', false !== strpos( $html, 'Áfonyás sajttorta' ) );

$evil_list = array(
	'id'     => 'evil',
	'name'   => 'Evil',
	'layout' => 'table',
	'cache'  => array( 'data' => $evil ),
);
$evil_html = SheetPrice_Renderer::render( $evil_list, array() );
sp_check( 'cell HTML is escaped', false !== strpos( $evil_html, '&lt;script&gt;alert(1)&lt;/script&gt;' ) );
sp_check( 'no raw script tag injected', false === strpos( $evil_html, '<script>alert' ) );

$cards = SheetPrice_Renderer::render(
	array(
		'id'     => 'menu',
		'name'   => 'Menu',
		'layout' => 'cards',
		'cache'  => array( 'data' => $data ),
	),
	array()
);
sp_check( 'cards layout renders cards', false !== strpos( $cards, 'sheetprice__card' ) );
sp_eq( 'cards: one card per item', 5, substr_count( $cards, 'sheetprice__row' ) );

$empty_html = SheetPrice_Renderer::render(
	array(
		'id'     => 'x',
		'name'   => 'X',
		'layout' => 'table',
		'cache'  => array( 'data' => SheetPrice_Parser::parse_csv( '' ) ),
	),
	array()
);
sp_check( 'empty data renders friendly empty state', false !== strpos( $empty_html, 'sheetprice--empty' ) );

echo "\n{$sp_pass} passed, {$sp_fail} failed\n";
exit( $sp_fail > 0 ? 1 : 0 );
