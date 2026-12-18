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

		$headers   = null;
		$cat_index = null;
		$cat_seen  = array();

		foreach ( self::split_rows( $csv ) as $cells ) {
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

		return $result;
	}

	/**
	 * Split CSV text into rows of cells.
	 *
	 * A small hand-rolled state machine with the same semantics the parser
	 * previously got from PHP's CSV stream reader with delimiter ',', enclosure '"' and
	 * escape '\\': a field whose first character is a quote is quoted, and
	 * inside a quoted field commas and newlines are literal, "" is an
	 * escaped quote, and a backslash escapes the next quote or backslash
	 * (both characters are kept verbatim). Implemented in pure PHP
	 * over the in-memory string, so parsing needs no stream or filesystem
	 * functions at all.
	 *
	 * @param string $csv Raw CSV text (BOM already stripped).
	 * @return array[] List of rows; each row is a list of cell strings.
	 */
	private static function split_rows( $csv ) {
		$rows       = array();
		$row        = array();
		$field      = '';
		$in_quotes  = false;
		$field_open = false; // Current field has begun (a char or an opening quote was seen).
		$length     = strlen( $csv );

		for ( $i = 0; $i < $length; $i++ ) {
			$ch = $csv[ $i ];

			if ( $in_quotes ) {
				if ( '\\' === $ch && $i + 1 < $length && ( '"' === $csv[ $i + 1 ] || '\\' === $csv[ $i + 1 ] ) ) {
					// Escape sequence: both characters are kept verbatim and
					// the escaped character loses its special meaning.
					$field .= $ch . $csv[ $i + 1 ];
					$i++;
					continue;
				}
				if ( '"' === $ch ) {
					if ( $i + 1 < $length && '"' === $csv[ $i + 1 ] ) {
						$field .= '"';
						$i++;
						continue;
					}
					$in_quotes = false;
					continue;
				}
				$field .= $ch;
				continue;
			}

			if ( '"' === $ch && ! $field_open ) {
				$in_quotes  = true;
				$field_open = true;
				continue;
			}

			if ( ',' === $ch ) {
				$row[]      = $field;
				$field      = '';
				$field_open = false;
				continue;
			}

			if ( "\n" === $ch ) {
				$row[]      = $field;
				$rows[]     = $row;
				$row        = array();
				$field      = '';
				$field_open = false;
				continue;
			}

			$field     .= $ch;
			$field_open = true;
		}

		// Flush a final row that is not newline-terminated.
		if ( $field_open || ! empty( $row ) ) {
			$row[]  = $field;
			$rows[] = $row;
		}

		return $rows;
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
