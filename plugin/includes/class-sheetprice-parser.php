<?php
/**
 * SheetPrice CSV parser.
 *
 * Pure PHP, no WordPress dependencies, so it can be unit tested standalone.
 *
 * @package SheetPrice
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Parses CSV text exported from a spreadsheet into a structured data set.
 */
class SheetPrice_Parser {

	/**
	 * Header names (lowercased, accent-folded) recognised as the category column.
	 *
	 * @var string[]
	 */
	private static $category_headers = array(
		'category',
		'kategoria',
		'type',
		'group',
		'section',
		'csoport',
		'department',
		'menu section',
	);

	/**
	 * Fold accented characters to ASCII for header comparison.
	 *
	 * @param string $text Input text.
	 * @return string
	 */
	public static function fold( $text ) {
		$map = array(
			'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ö' => 'o', 'ő' => 'o',
			'ú' => 'u', 'ü' => 'u', 'ű' => 'u',
			'Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ö' => 'O', 'Ő' => 'O',
			'Ú' => 'U', 'Ü' => 'U', 'Ű' => 'U',
			'à' => 'a', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'ä' => 'a', 'ß' => 'ss',
			'ç' => 'c', 'ñ' => 'n',
		);
		$text = strtr( (string) $text, $map );
		if ( function_exists( 'mb_strtolower' ) ) {
			return mb_strtolower( $text, 'UTF-8' );
		}
		return strtolower( $text );
	}

	/**
	 * Parse CSV text.
	 *
	 * The first non-empty row is treated as the header row. Fully empty rows
	 * are skipped. Rows are returned as associative arrays keyed by header.
	 *
	 * @param string $csv Raw CSV text.
	 * @return array {
	 *     @type string[] $headers        Column headers, in sheet order.
	 *     @type array[]  $rows           List of rows; each row maps header => cell string.
	 *     @type string[] $categories     Distinct category values, in first-seen order.
	 *     @type string   $category_column Header name of the detected category column, or ''.
	 * }
	 */
	public static function parse_csv( $csv ) {
		$result = array(
			'headers'         => array(),
			'rows'            => array(),
			'categories'      => array(),
			'category_column' => '',
		);

		if ( ! is_string( $csv ) || '' === trim( $csv ) ) {
			return $result;
		}

		// Strip a UTF-8 BOM if present.
		if ( 0 === strpos( $csv, "\xEF\xBB\xBF" ) ) {
			$csv = substr( $csv, 3 );
		}

		$stream = fopen( 'php://temp', 'r+' );
		if ( false === $stream ) {
			return $result;
		}
		fwrite( $stream, $csv );
		rewind( $stream );

		$headers   = null;
		$cat_index = null;
		$cat_seen  = array();

		while ( false !== ( $cells = fgetcsv( $stream, 0, ',', '"', '\\' ) ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions -- CLI-safe CSV parsing of in-memory data. Explicit escape arg avoids the PHP 8.4 deprecation.
			// Skip fully empty rows.
			$all_empty = true;
			foreach ( (array) $cells as $cell ) {
				if ( '' !== trim( (string) $cell ) ) {
					$all_empty = false;
					break;
				}
			}
			if ( $all_empty ) {
				continue;
			}

			if ( null === $headers ) {
				$headers = array();
				foreach ( (array) $cells as $i => $header ) {
					$header    = trim( (string) $header );
					$headers[] = $header;
					if ( null === $cat_index && in_array( self::fold( $header ), self::$category_headers, true ) ) {
						$cat_index                = $i;
						$result['category_column'] = $header;
					}
				}
				$result['headers'] = $headers;
				continue;
			}

			$row = array();
			foreach ( $headers as $i => $header ) {
				$row[ $header ] = isset( $cells[ $i ] ) ? trim( (string) $cells[ $i ] ) : '';
			}
			$result['rows'][] = $row;

			if ( null !== $cat_index ) {
				$cat = isset( $cells[ $cat_index ] ) ? trim( (string) $cells[ $cat_index ] ) : '';
				if ( '' !== $cat && ! isset( $cat_seen[ $cat ] ) ) {
					$cat_seen[ $cat ]      = true;
					$result['categories'][] = $cat;
				}
			}
		}

		fclose( $stream );
		return $result;
	}

	/**
	 * Content hash used to detect changes between syncs.
	 *
	 * @param string $csv Raw CSV text.
	 * @return string SHA-256 hex digest.
	 */
	public static function hash( $csv ) {
		return hash( 'sha256', (string) $csv );
	}
}
