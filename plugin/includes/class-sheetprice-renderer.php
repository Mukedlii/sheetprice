<?php
/**
 * SheetPrice front-end renderer.
 *
 * Renders a cached list as a searchable, filterable table or card grid.
 * Filtering happens client-side (assets/js/sheetprice.js); the markup here
 * carries everything the script needs in data attributes.
 *
 * @package SheetPrice
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * HTML rendering for lists.
 */
class SheetPrice_Renderer {

	/**
	 * Counter used to build unique element IDs per render.
	 *
	 * @var int
	 */
	private static $instance = 0;

	/**
	 * Render a list.
	 *
	 * @param array $list List definition (see SheetPrice_Store).
	 * @param array $atts Attributes: layout ('table'|'cards'), search ('1'|'0').
	 * @return string HTML.
	 */
	public static function render( $list, $atts = array() ) {
		$atts = array_merge(
			array(
				'layout' => isset( $list['layout'] ) ? $list['layout'] : 'table',
				'search' => '1',
			),
			is_array( $atts ) ? $atts : array()
		);
		$layout = 'cards' === $atts['layout'] ? 'cards' : 'table';

		$data = isset( $list['cache']['data'] ) && is_array( $list['cache']['data'] )
			? $list['cache']['data']
			: array(
				'headers'         => array(),
				'rows'            => array(),
				'categories'      => array(),
				'category_column' => '',
			);

		self::enqueue_assets();

		if ( empty( $data['rows'] ) ) {
			return '<div class="sheetprice sheetprice--empty"><p>'
				. esc_html__( 'This list has no data yet. Please check back soon.', 'sheetprice' )
				. '</p></div>';
		}

		self::$instance++;
		$uid        = 'sheetprice-' . self::$instance;
		$headers    = $data['headers'];
		$categories = isset( $data['categories'] ) ? $data['categories'] : array();
		$cat_col    = isset( $data['category_column'] ) ? $data['category_column'] : '';
		$show_search = '0' !== (string) $atts['search'];

		$html = '<div class="sheetprice sheetprice--' . esc_attr( $layout ) . '" id="' . esc_attr( $uid ) . '">';

		if ( $show_search || ! empty( $categories ) ) {
			$html .= '<div class="sheetprice__toolbar">';
			if ( $show_search ) {
				$html .= '<label class="sheetprice__search-label" for="' . esc_attr( $uid ) . '-search">'
					. esc_html__( 'Search', 'sheetprice' ) . '</label>'
					. '<input type="search" class="sheetprice__search" id="' . esc_attr( $uid ) . '-search" '
					. 'placeholder="' . esc_attr__( 'Search…', 'sheetprice' ) . '" autocomplete="off">';
			}
			if ( ! empty( $categories ) ) {
				$html .= '<label class="sheetprice__filter-label" for="' . esc_attr( $uid ) . '-category">'
					. esc_html__( 'Category', 'sheetprice' ) . '</label>'
					. '<select class="sheetprice__filter" id="' . esc_attr( $uid ) . '-category">'
					. '<option value="">' . esc_html__( 'All categories', 'sheetprice' ) . '</option>';
				foreach ( $categories as $cat ) {
					$html .= '<option value="' . esc_attr( $cat ) . '">' . esc_html( $cat ) . '</option>';
				}
				$html .= '</select>';
			}
			$html .= '</div>';
		}

		if ( 'cards' === $layout ) {
			$html .= self::render_cards( $data, $cat_col );
		} else {
			$html .= self::render_table( $data, $cat_col );
		}

		$html .= '<p class="sheetprice__noresults" hidden>' . esc_html__( 'No items match your search.', 'sheetprice' ) . '</p>';
		$html .= '</div>';

		return $html;
	}

	/**
	 * Table layout.
	 *
	 * @param array  $data   Parsed sheet data.
	 * @param string $cat_col Category column header name, or ''.
	 * @return string
	 */
	private static function render_table( $data, $cat_col ) {
		$html = '<div class="sheetprice__tablewrap"><table class="sheetprice__table"><thead><tr>';
		foreach ( $data['headers'] as $header ) {
			$html .= '<th scope="col">' . esc_html( $header ) . '</th>';
		}
		$html .= '</tr></thead><tbody>';
		foreach ( $data['rows'] as $row ) {
			$html .= '<tr class="sheetprice__row"' . self::row_attrs( $row, $cat_col ) . '>';
			foreach ( $data['headers'] as $header ) {
				$cell  = isset( $row[ $header ] ) ? $row[ $header ] : '';
				$html .= '<td data-label="' . esc_attr( $header ) . '">' . esc_html( $cell ) . '</td>';
			}
			$html .= '</tr>';
		}
		$html .= '</tbody></table></div>';
		return $html;
	}

	/**
	 * Card layout: first column is the card title, the rest are label/value pairs.
	 *
	 * @param array  $data   Parsed sheet data.
	 * @param string $cat_col Category column header name, or ''.
	 * @return string
	 */
	private static function render_cards( $data, $cat_col ) {
		$headers = $data['headers'];
		$title_col = isset( $headers[0] ) ? $headers[0] : '';
		$html = '<div class="sheetprice__cards">';
		foreach ( $data['rows'] as $row ) {
			$html .= '<article class="sheetprice__card sheetprice__row"' . self::row_attrs( $row, $cat_col ) . '>';
			$html .= '<h3 class="sheetprice__card-title">' . esc_html( isset( $row[ $title_col ] ) ? $row[ $title_col ] : '' ) . '</h3>';
			$html .= '<dl class="sheetprice__card-fields">';
			foreach ( $headers as $header ) {
				if ( $header === $title_col ) {
					continue;
				}
				$cell = isset( $row[ $header ] ) ? $row[ $header ] : '';
				if ( '' === $cell ) {
					continue;
				}
				$html .= '<div class="sheetprice__field"><dt>' . esc_html( $header ) . '</dt>'
					. '<dd>' . esc_html( $cell ) . '</dd></div>';
			}
			$html .= '</dl></article>';
		}
		$html .= '</div>';
		return $html;
	}

	/**
	 * Data attributes used by the front-end filter script.
	 *
	 * @param array  $row     Row data.
	 * @param string $cat_col Category column header name, or ''.
	 * @return string
	 */
	private static function row_attrs( $row, $cat_col ) {
		$search_text = '';
		foreach ( $row as $cell ) {
			$search_text .= ' ' . $cell;
		}
		$search_text = function_exists( 'mb_strtolower' ) ? mb_strtolower( $search_text, 'UTF-8' ) : strtolower( $search_text );
		$category    = ( '' !== $cat_col && isset( $row[ $cat_col ] ) ) ? $row[ $cat_col ] : '';
		return ' data-search="' . esc_attr( trim( $search_text ) ) . '" data-category="' . esc_attr( $category ) . '"';
	}

	/**
	 * Enqueue front-end assets (no-ops outside WordPress).
	 */
	private static function enqueue_assets() {
		if ( function_exists( 'wp_enqueue_style' ) ) {
			wp_enqueue_style( 'sheetprice', SHEETPRICE_URL . 'assets/css/sheetprice.css', array(), SHEETPRICE_VERSION );
		}
		if ( function_exists( 'wp_enqueue_script' ) ) {
			wp_enqueue_script( 'sheetprice', SHEETPRICE_URL . 'assets/js/sheetprice.js', array(), SHEETPRICE_VERSION, true );
		}
	}
}
