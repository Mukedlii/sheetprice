<?php
/**
 * Minimal WordPress function stubs for CLI testing of the SheetPrice plugin.
 *
 * Implements just enough of the WP API surface the plugin uses: options,
 * hooks/filters/shortcodes, escaping, the HTTP API (backed by real PHP
 * streams, so live fetches work), cron bookkeeping, and an in-memory
 * $wpdb with a snapshots table.
 *
 * Test scaffolding only — never shipped in the plugin zip.
 *
 * @package SheetPrice
 */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', '/tmp/wp-stub/' );
}
if ( ! defined( 'HOUR_IN_SECONDS' ) ) {
	define( 'HOUR_IN_SECONDS', 3600 );
}
if ( ! defined( 'DAY_IN_SECONDS' ) ) {
	define( 'DAY_IN_SECONDS', 86400 );
}
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	define( 'WP_UNINSTALL_PLUGIN', true );
}

$GLOBALS['sp_options']   = array();
$GLOBALS['sp_filters']   = array();
$GLOBALS['sp_actions']   = array();
$GLOBALS['sp_shortcodes'] = array();
$GLOBALS['sp_cron']      = array();
$GLOBALS['sp_enqueued']  = array( 'styles' => array(), 'scripts' => array() );
$GLOBALS['sp_redirects'] = array();

/**
 * Exception used to intercept wp_safe_redirect() + exit flows in tests.
 */
class SP_Redirect_Exception extends Exception {
	/** @var string */
	public $url;
	public function __construct( $url ) {
		parent::__construct( 'redirect: ' . $url );
		$this->url = $url;
	}
}

/* ---------------------------------------------------------------- Options */

function get_option( $name, $default = false ) {
	return array_key_exists( $name, $GLOBALS['sp_options'] ) ? $GLOBALS['sp_options'][ $name ] : $default;
}
function update_option( $name, $value, $autoload = null ) {
	$GLOBALS['sp_options'][ $name ] = $value;
	return true;
}
function add_option( $name, $value = '', $deprecated = '', $autoload = null ) {
	if ( array_key_exists( $name, $GLOBALS['sp_options'] ) ) {
		return false;
	}
	$GLOBALS['sp_options'][ $name ] = $value;
	return true;
}
function delete_option( $name ) {
	unset( $GLOBALS['sp_options'][ $name ] );
	return true;
}

/* ------------------------------------------------------------------ Hooks */

function add_filter( $tag, $callback, $priority = 10, $accepted_args = 1 ) {
	$GLOBALS['sp_filters'][ $tag ][] = $callback;
	return true;
}
function apply_filters( $tag, $value, ...$args ) {
	if ( ! empty( $GLOBALS['sp_filters'][ $tag ] ) ) {
		foreach ( $GLOBALS['sp_filters'][ $tag ] as $callback ) {
			$value = call_user_func( $callback, $value, ...$args );
		}
	}
	return $value;
}
function add_action( $tag, $callback, $priority = 10, $accepted_args = 1 ) {
	$GLOBALS['sp_actions'][ $tag ][] = $callback;
	return true;
}
function do_action( $tag, ...$args ) {
	if ( ! empty( $GLOBALS['sp_actions'][ $tag ] ) ) {
		foreach ( $GLOBALS['sp_actions'][ $tag ] as $callback ) {
			call_user_func( $callback, ...$args );
		}
	}
}
function add_shortcode( $tag, $callback ) {
	$GLOBALS['sp_shortcodes'][ $tag ] = $callback;
}
function do_shortcode( $content ) {
	return preg_replace_callback(
		'/\[(\w+)((?:\s+\w+="[^"]*")*)\s*\]/',
		function ( $m ) {
			if ( ! isset( $GLOBALS['sp_shortcodes'][ $m[1] ] ) ) {
				return $m[0];
			}
			$atts = array();
			if ( preg_match_all( '/(\w+)="([^"]*)"/', $m[2], $pairs, PREG_SET_ORDER ) ) {
				foreach ( $pairs as $pair ) {
					$atts[ $pair[1] ] = $pair[2];
				}
			}
			return call_user_func( $GLOBALS['sp_shortcodes'][ $m[1] ], $atts );
		},
		$content
	);
}
function shortcode_atts( $defaults, $atts, $tag = '' ) {
	return array_merge( $defaults, is_array( $atts ) ? $atts : array() );
}
function register_activation_hook( $file, $callback ) {}
function register_deactivation_hook( $file, $callback ) {}
function register_block_type( $dir, $args = array() ) {
	$GLOBALS['sp_blocks'][] = array( $dir, $args );
	return true;
}
function load_plugin_textdomain( $domain, $deprecated = false, $path = '' ) {
	return true;
}
function is_admin() {
	return ! empty( $GLOBALS['sp_is_admin'] );
}

/* --------------------------------------------------------------- Escaping */

function esc_html( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
}
function esc_attr( $text ) {
	return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
}
function esc_url( $url ) {
	return trim( (string) $url );
}
function esc_url_raw( $url ) {
	return trim( (string) $url );
}
function esc_js( $text ) {
	return addslashes( (string) $text );
}
function __( $text, $domain = 'default' ) {
	return $text;
}
function _e( $text, $domain = 'default' ) {
	echo $text; // phpcs:ignore
}
function esc_html__( $text, $domain = 'default' ) {
	return esc_html( $text );
}
function esc_attr__( $text, $domain = 'default' ) {
	return esc_attr( $text );
}
function esc_html_e( $text, $domain = 'default' ) {
	echo esc_html( $text ); // phpcs:ignore
}

/* ------------------------------------------------------------ Sanitizing */

function sanitize_text_field( $text ) {
	return trim( (string) $text );
}
function sanitize_textarea_field( $text ) {
	return trim( (string) $text );
}
function sanitize_key( $key ) {
	return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
}
function wp_unslash( $value ) {
	return is_array( $value ) ? array_map( 'wp_unslash', $value ) : stripslashes( (string) $value );
}
function absint( $value ) {
	return abs( (int) $value );
}
function wp_json_encode( $data ) {
	return json_encode( $data );
}
function selected( $selected, $current = true, $echo = true ) {
	$result = (string) $selected === (string) $current ? ' selected="selected"' : '';
	if ( $echo ) {
		echo $result; // phpcs:ignore
	}
	return $result;
}

/* ------------------------------------------------------------------- URLs */

function home_url( $path = '' ) {
	return 'http://example.test' . $path;
}
function site_url( $path = '' ) {
	return home_url( $path );
}
function admin_url( $path = '' ) {
	return 'http://example.test/wp-admin/' . $path;
}
function add_query_arg( $args, $url ) {
	$sep = false === strpos( $url, '?' ) ? '?' : '&';
	return $url . $sep . http_build_query( $args );
}
function plugin_dir_path( $file ) {
	return rtrim( dirname( $file ), '/' ) . '/';
}
function plugin_dir_url( $file ) {
	return 'http://example.test/wp-content/plugins/sheetprice/';
}
function plugin_basename( $file ) {
	return 'sheetprice/' . basename( $file );
}

/* -------------------------------------------------------------- HTTP API */

class WP_Error {
	private $message;
	public function __construct( $code = '', $message = '' ) {
		$this->message = $message;
	}
	public function get_error_message() {
		return $this->message;
	}
}
function is_wp_error( $thing ) {
	return $thing instanceof WP_Error;
}

/**
 * Real HTTP, shaped like the WP HTTP API. Uses cURL when available
 * (as real WordPress does); falls back to PHP streams.
 */
function sp_http_request( $url, $method = 'GET', $body = null, $headers = array() ) {
	if ( function_exists( 'curl_init' ) ) {
		return sp_http_request_curl( $url, $method, $body, $headers );
	}
	return sp_http_request_streams( $url, $method, $body, $headers );
}

function sp_http_request_curl( $url, $method = 'GET', $body = null, $headers = array() ) {
	$ch = curl_init( $url );
	$header_lines = array();
	foreach ( $headers as $k => $v ) {
		$header_lines[] = $k . ': ' . $v;
	}
	curl_setopt_array(
		$ch,
		array(
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_FOLLOWLOCATION => true,
			CURLOPT_MAXREDIRS      => 6,
			CURLOPT_TIMEOUT        => 25,
			CURLOPT_USERAGENT      => 'SheetPrice-Test/1.0',
			CURLOPT_HTTPHEADER     => $header_lines,
		)
	);
	if ( 'POST' === $method ) {
		curl_setopt( $ch, CURLOPT_POST, true );
		curl_setopt( $ch, CURLOPT_POSTFIELDS, null !== $body ? $body : '' );
	}
	$proxy_env = getenv( 'https_proxy' ) ? getenv( 'https_proxy' ) : getenv( 'HTTPS_PROXY' );
	$no_proxy  = getenv( 'no_proxy' ) ? getenv( 'no_proxy' ) : '';
	$host      = parse_url( $url, PHP_URL_HOST );
	if ( $proxy_env && $host && false === strpos( $no_proxy, $host ) ) {
		curl_setopt( $ch, CURLOPT_PROXY, $proxy_env );
	}
	$content = curl_exec( $ch );
	if ( false === $content ) {
		$error = curl_error( $ch );
		curl_close( $ch );
		return new WP_Error( 'http_request_failed', $error );
	}
	$code = (int) curl_getinfo( $ch, CURLINFO_RESPONSE_CODE );
	curl_close( $ch );
	return array(
		'response' => array( 'code' => $code ),
		'body'     => $content,
	);
}

function sp_http_request_streams( $url, $method = 'GET', $body = null, $headers = array() ) {
	$header_lines = '';
	foreach ( $headers as $k => $v ) {
		$header_lines .= $k . ': ' . $v . "\r\n";
	}
	$http_options = array(
		'method'          => $method,
		'timeout'         => 25,
		'follow_location' => 1,
		'max_redirects'   => 6,
		'ignore_errors'   => true,
		'header'          => $header_lines,
		'content'         => null !== $body ? $body : '',
		'user_agent'      => 'SheetPrice-Test/1.0',
	);
	// Sandbox egress proxy support (test scaffolding only — real WordPress
	// hosts configure proxies through the WP HTTP API themselves).
	$proxy_env = getenv( 'https_proxy' ) ? getenv( 'https_proxy' ) : getenv( 'HTTPS_PROXY' );
	$no_proxy  = getenv( 'no_proxy' ) ? getenv( 'no_proxy' ) : '';
	$host      = parse_url( $url, PHP_URL_HOST );
	if ( $proxy_env && $host && false === strpos( $no_proxy, $host ) ) {
		$p = parse_url( $proxy_env );
		if ( isset( $p['host'], $p['port'] ) ) {
			$http_options['proxy'] = 'tcp://' . $p['host'] . ':' . $p['port'];
			if ( isset( $p['user'] ) ) {
				$auth = $p['user'] . ( isset( $p['pass'] ) ? ':' . $p['pass'] : '' );
				$http_options['header'] .= 'Proxy-Authorization: Basic ' . base64_encode( $auth ) . "\r\n";
			}
		}
	}
	$context = stream_context_create( array( 'http' => $http_options ) );
	$content = @file_get_contents( $url, false, $context );
	if ( false === $content ) {
		return new WP_Error( 'http_request_failed', 'Request failed for ' . $url );
	}
	$code = 0;
	if ( isset( $http_response_header ) && is_array( $http_response_header ) ) {
		foreach ( $http_response_header as $line ) {
			if ( preg_match( '#^HTTP/\S+ (\d{3})#', $line, $m ) ) {
				$code = (int) $m[1];
			}
		}
	}
	return array(
		'response' => array( 'code' => $code ),
		'body'     => $content,
	);
}
function wp_remote_get( $url, $args = array() ) {
	return sp_http_request( $url, 'GET' );
}
function wp_remote_post( $url, $args = array() ) {
	$headers = isset( $args['headers'] ) ? $args['headers'] : array();
	$body    = isset( $args['body'] ) ? $args['body'] : null;
	return sp_http_request( $url, 'POST', $body, $headers );
}
function wp_remote_retrieve_response_code( $response ) {
	return isset( $response['response']['code'] ) ? $response['response']['code'] : 0;
}
function wp_remote_retrieve_body( $response ) {
	return isset( $response['body'] ) ? $response['body'] : '';
}

/* ------------------------------------------------------------------ Cron */

function wp_schedule_event( $timestamp, $recurrence, $hook ) {
	$GLOBALS['sp_cron'][ $hook ] = $timestamp;
	return true;
}
function wp_next_scheduled( $hook ) {
	return isset( $GLOBALS['sp_cron'][ $hook ] ) ? $GLOBALS['sp_cron'][ $hook ] : false;
}
function wp_unschedule_event( $timestamp, $hook ) {
	unset( $GLOBALS['sp_cron'][ $hook ] );
	return true;
}
function wp_clear_scheduled_hook( $hook ) {
	unset( $GLOBALS['sp_cron'][ $hook ] );
	return true;
}

/* ------------------------------------------------------------ Admin bits */

function current_user_can( $cap ) {
	return true;
}
function wp_create_nonce( $action ) {
	return substr( md5( $action . '|sp-test-salt' ), 0, 10 );
}
function wp_nonce_field( $action ) {
	echo '<input type="hidden" name="_wpnonce" value="' . wp_create_nonce( $action ) . '">';
	return true;
}
function check_admin_referer( $action ) {
	$nonce = isset( $_REQUEST['_wpnonce'] ) ? $_REQUEST['_wpnonce'] : '';
	if ( $nonce !== wp_create_nonce( $action ) ) {
		throw new Exception( 'Nonce check failed for ' . $action );
	}
	return true;
}
function wp_die( $message ) {
	throw new Exception( 'wp_die: ' . $message );
}
function wp_safe_redirect( $url ) {
	$GLOBALS['sp_redirects'][] = $url;
	throw new SP_Redirect_Exception( $url );
}
function add_menu_page( $page_title, $menu_title, $cap, $slug, $callback, $icon = '', $pos = null ) {
	$GLOBALS['sp_menus'][] = $slug;
	return 'toplevel_page_' . $slug;
}
function date_i18n( $format, $timestamp ) {
	return gmdate( $format, $timestamp );
}
function current_time( $type, $gmt = false ) {
	return gmdate( 'Y-m-d H:i:s' );
}
function wp_enqueue_style( $handle, $src = '', $deps = array(), $ver = false ) {
	$GLOBALS['sp_enqueued']['styles'][ $handle ] = $src;
}
function wp_enqueue_script( $handle, $src = '', $deps = array(), $ver = false, $in_footer = false ) {
	$GLOBALS['sp_enqueued']['scripts'][ $handle ] = $src;
}
function dbDelta( $sql ) {
	$GLOBALS['sp_dbdelta'][] = $sql;
	return array();
}

/* ------------------------------------------------------------------ $wpdb */

/**
 * In-memory $wpdb stub with a snapshots table.
 */
class SP_WPDB_Stub {
	public $prefix    = 'wp_';
	public $insert_id = 0;
	private $rows     = array();
	private $next_id  = 1;

	public function get_charset_collate() {
		return 'DEFAULT CHARACTER SET utf8mb4';
	}

	public function prepare( $query, ...$args ) {
		foreach ( $args as $arg ) {
			$pos = strpos( $query, '%' );
			if ( false === $pos ) {
				break;
			}
			$type = $query[ $pos + 1 ];
			if ( 'd' === $type ) {
				$replacement = (string) (int) $arg;
			} elseif ( 'f' === $type ) {
				$replacement = (string) (float) $arg;
			} else {
				$replacement = "'" . str_replace( "'", "\\'", (string) $arg ) . "'";
			}
			$query = substr_replace( $query, $replacement, $pos, 2 );
		}
		return $query;
	}

	public function insert( $table, $data, $format = null ) {
		$row = $data;
		$row['id'] = $this->next_id++;
		$this->rows[] = $row;
		$this->insert_id = $row['id'];
		return 1;
	}

	private function extract_list_filter( $query ) {
		if ( preg_match( "/list_id = '([^']*)'/", $query, $m ) ) {
			return $m[1];
		}
		return null;
	}

	public function get_results( $query ) {
		$rows = $this->rows;
		$list = $this->extract_list_filter( $query );
		if ( null !== $list ) {
			$rows = array_values(
				array_filter(
					$rows,
					function ( $r ) use ( $list ) {
						return $r['list_id'] === $list;
					}
				)
			);
		}
		usort(
			$rows,
			function ( $a, $b ) {
				return $b['id'] - $a['id'];
			}
		);
		if ( preg_match( '/LIMIT (\d+)/', $query, $m ) ) {
			$rows = array_slice( $rows, 0, (int) $m[1] );
		}
		// Metadata queries omit csv_data, like the real SELECT list.
		$meta_only = false === strpos( $query, 'SELECT *' );
		return array_map(
			function ( $r ) use ( $meta_only ) {
				$copy = $r;
				if ( $meta_only ) {
					unset( $copy['csv_data'] );
				}
				return (object) $copy;
			},
			$rows
		);
	}

	public function get_row( $query ) {
		if ( preg_match( '/id = (\d+)/', $query, $m ) ) {
			foreach ( $this->rows as $row ) {
				if ( $row['id'] === (int) $m[1] ) {
					return (object) $row;
				}
			}
		}
		return null;
	}

	public function get_col( $query ) {
		$rows = $this->rows;
		$list = $this->extract_list_filter( $query );
		if ( null !== $list ) {
			$rows = array_values(
				array_filter(
					$rows,
					function ( $r ) use ( $list ) {
						return $r['list_id'] === $list;
					}
				)
			);
		}
		usort(
			$rows,
			function ( $a, $b ) {
				return $b['id'] - $a['id'];
			}
		);
		return array_map(
			function ( $r ) {
				return $r['id'];
			},
			$rows
		);
	}

	public function query( $query ) {
		if ( preg_match( '/DELETE FROM \S+ WHERE id IN \(([\d,]+)\)/', $query, $m ) ) {
			$ids = array_map( 'intval', explode( ',', $m[1] ) );
			$this->rows = array_values(
				array_filter(
					$this->rows,
					function ( $r ) use ( $ids ) {
						return ! in_array( $r['id'], $ids, true );
					}
				)
			);
			return count( $ids );
		}
		if ( preg_match( "/DELETE FROM \S+ WHERE list_id = '([^']*)'/", $query, $m ) ) {
			$list = $m[1];
			$this->rows = array_values(
				array_filter(
					$this->rows,
					function ( $r ) use ( $list ) {
						return $r['list_id'] !== $list;
					}
				)
			);
			return 1;
		}
		if ( 0 === strpos( $query, 'DROP TABLE' ) ) {
			$this->rows = array();
			return 0;
		}
		return 0;
	}
}

$GLOBALS['wpdb'] = new SP_WPDB_Stub();
