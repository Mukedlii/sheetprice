<?php
/**
 * SheetPrice HTTP fetcher.
 *
 * Fetches the public CSV export of a Google Sheet. No Google API key and no
 * OAuth are involved: the sheet must be shared as "Anyone with the link".
 *
 * @package SheetPrice
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds sheet export URLs and performs HTTP requests.
 *
 * All methods return either the expected payload or an error array of the
 * shape array( 'error' => 'message' ). Use SheetPrice_Fetcher::is_error().
 */
class SheetPrice_Fetcher {

	/**
	 * Whether a fetch result is an error.
	 *
	 * @param mixed $result Result from http_get() / http_post_json().
	 * @return bool
	 */
	public static function is_error( $result ) {
		return is_array( $result ) && isset( $result['error'] );
	}

	/**
	 * Extract a spreadsheet ID from a Google Sheets URL or a bare ID.
	 *
	 * @param string $input URL or ID as entered by the user.
	 * @return string Spreadsheet ID, or '' when none could be found.
	 */
	public static function sheet_id_from_url( $input ) {
		$input = trim( (string) $input );
		if ( '' === $input ) {
			return '';
		}
		if ( preg_match( '#/spreadsheets/d/([A-Za-z0-9\-_]+)#', $input, $m ) ) {
			return $m[1];
		}
		if ( preg_match( '/^[A-Za-z0-9\-_]{20,}$/', $input ) ) {
			return $input;
		}
		return '';
	}

	/**
	 * Extract the gid (tab identifier) from a Google Sheets URL, if present.
	 *
	 * @param string $input URL as entered by the user.
	 * @return string gid value, default '0'.
	 */
	public static function gid_from_url( $input ) {
		if ( preg_match( '/[#&?]gid=([0-9]+)/', (string) $input, $m ) ) {
			return $m[1];
		}
		return '0';
	}

	/**
	 * Build the public CSV export URL for a spreadsheet.
	 *
	 * @param string $sheet_id Spreadsheet ID.
	 * @param string $gid      Tab gid.
	 * @return string
	 */
	public static function csv_url( $sheet_id, $gid = '0' ) {
		return 'https://docs.google.com/spreadsheets/d/' . rawurlencode( $sheet_id )
			. '/export?format=csv&gid=' . rawurlencode( (string) $gid );
	}

	/**
	 * GET a URL and return the response body.
	 *
	 * The 'sheetprice_http_get' filter may short-circuit the request
	 * (used by tests and by hosts with custom transports). It receives
	 * null and the URL; returning a string uses it as the body, returning
	 * an error array aborts with that error.
	 *
	 * @param string $url URL to fetch.
	 * @return string|array Body string, or array( 'error' => message ).
	 */
	public static function http_get( $url ) {
		if ( function_exists( 'apply_filters' ) ) {
			$pre = apply_filters( 'sheetprice_http_get', null, $url );
			if ( is_string( $pre ) ) {
				return $pre;
			}
			if ( self::is_error( $pre ) ) {
				return $pre;
			}
		}

		if ( function_exists( 'wp_remote_get' ) ) {
			$response = wp_remote_get(
				$url,
				array(
					'timeout'     => 20,
					'redirection' => 5,
				)
			);
			if ( is_wp_error( $response ) ) {
				return array( 'error' => $response->get_error_message() );
			}
			$code = (int) wp_remote_retrieve_response_code( $response );
			if ( $code < 200 || $code >= 300 ) {
				return array( 'error' => 'HTTP ' . $code );
			}
			return (string) wp_remote_retrieve_body( $response );
		}

		// Fallback transport (CLI / test harness without WordPress HTTP API).
		$context = stream_context_create(
			array(
				'http' => array(
					'method'          => 'GET',
					'timeout'         => 20,
					'follow_location' => 1,
					'max_redirects'   => 5,
					'user_agent'      => 'SheetPrice/1.0',
				),
			)
		);
		$body = @file_get_contents( $url, false, $context ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- fallback when the WP HTTP API is unavailable.
		if ( false === $body ) {
			return array( 'error' => 'Request failed' );
		}
		return $body;
	}

	/**
	 * POST a JSON payload and return the decoded JSON response.
	 *
	 * The 'sheetprice_http_post' filter may short-circuit the request,
	 * mirroring http_get().
	 *
	 * @param string $url     Endpoint URL.
	 * @param array  $payload Data to JSON-encode.
	 * @return array Decoded response array, or array( 'error' => message ).
	 */
	public static function http_post_json( $url, $payload ) {
		if ( function_exists( 'apply_filters' ) ) {
			$pre = apply_filters( 'sheetprice_http_post', null, $url, $payload );
			if ( is_array( $pre ) ) {
				return $pre;
			}
		}

		$json = wp_json_encode( $payload );

		if ( function_exists( 'wp_remote_post' ) ) {
			$response = wp_remote_post(
				$url,
				array(
					'timeout' => 15,
					'headers' => array( 'Content-Type' => 'application/json' ),
					'body'    => $json,
				)
			);
			if ( is_wp_error( $response ) ) {
				return array( 'error' => $response->get_error_message() );
			}
			$code = (int) wp_remote_retrieve_response_code( $response );
			$body = (string) wp_remote_retrieve_body( $response );
			$data = json_decode( $body, true );
			if ( $code < 200 || $code >= 300 ) {
				return array( 'error' => 'HTTP ' . $code );
			}
			return is_array( $data ) ? $data : array( 'error' => 'Invalid JSON response' );
		}

		$context = stream_context_create(
			array(
				'http' => array(
					'method'        => 'POST',
					'timeout'       => 15,
					'header'        => "Content-Type: application/json\r\n",
					'content'       => $json,
					'ignore_errors' => true,
					'user_agent'    => 'SheetPrice/1.0',
				),
			)
		);
		$body = @file_get_contents( $url, false, $context ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- fallback when the WP HTTP API is unavailable.
		if ( false === $body ) {
			return array( 'error' => 'Request failed' );
		}
		$data = json_decode( $body, true );
		return is_array( $data ) ? $data : array( 'error' => 'Invalid JSON response' );
	}
}
