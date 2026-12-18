<?php
/**
 * Plugin Name:       SheetPrice — Price List & Menu
 * Plugin URI:        https://github.com/Mukedlii/sheetprice
 * Description:       Turn a public Google Sheet into a searchable, filterable price list or menu on your website. Keep your prices in the Sheet, show them on your site with a shortcode or block, and refresh in one click. The optional Pro service adds automatic hourly sync with change history and one-click rollback.
 * Version:           1.0.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            SheetPrice
 * Author URI:        https://github.com/Mukedlii
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       sheetprice
 * Domain Path:       /languages
 *
 * SheetPrice is free software: you can redistribute it and/or modify it
 * under the terms of the GNU General Public License as published by the
 * Free Software Foundation, either version 2 of the License, or any
 * later version.
 *
 * @package SheetPrice
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SHEETPRICE_VERSION', '1.0.0' );
define( 'SHEETPRICE_FILE', __FILE__ );
define( 'SHEETPRICE_DIR', plugin_dir_path( __FILE__ ) );
define( 'SHEETPRICE_URL', plugin_dir_url( __FILE__ ) );

require_once SHEETPRICE_DIR . 'includes/class-sheetprice-parser.php';
require_once SHEETPRICE_DIR . 'includes/class-sheetprice-fetcher.php';
require_once SHEETPRICE_DIR . 'includes/class-sheetprice-store.php';
require_once SHEETPRICE_DIR . 'includes/class-sheetprice-license.php';
require_once SHEETPRICE_DIR . 'includes/class-sheetprice-sync.php';
require_once SHEETPRICE_DIR . 'includes/class-sheetprice-renderer.php';
require_once SHEETPRICE_DIR . 'includes/class-sheetprice-cron.php';
require_once SHEETPRICE_DIR . 'includes/class-sheetprice-admin.php';

/**
 * Main plugin wiring: shortcode, block, cron hook, activation.
 */
class SheetPrice_Plugin {

	/**
	 * Register front-end and shared hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'on_init' ) );
		add_shortcode( 'sheetprice', array( __CLASS__, 'shortcode' ) );
		add_action( SheetPrice_Cron::HOOK, array( 'SheetPrice_Cron', 'run' ) );

		if ( is_admin() ) {
			SheetPrice_Admin::init();
		}
	}

	/**
	 * init hook: translations + Gutenberg block.
	 */
	public static function on_init() {
		load_plugin_textdomain( 'sheetprice', false, dirname( plugin_basename( SHEETPRICE_FILE ) ) . '/languages' );

		if ( function_exists( 'register_block_type' ) && file_exists( SHEETPRICE_DIR . 'blocks/sheetprice/block.json' ) ) {
			register_block_type(
				SHEETPRICE_DIR . 'blocks/sheetprice',
				array(
					'render_callback' => array( __CLASS__, 'block_render' ),
				)
			);
		}
	}

	/**
	 * [sheetprice id="menu"] shortcode.
	 *
	 * @param array|string $atts Shortcode attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'id'     => '',
				'layout' => '',
				'search' => '1',
			),
			is_array( $atts ) ? $atts : array(),
			'sheetprice'
		);

		$list = SheetPrice_Store::get_list( sanitize_key( $atts['id'] ) );
		if ( null === $list ) {
			return '<div class="sheetprice sheetprice--empty"><p>'
				. esc_html__( 'SheetPrice: no list with this ID exists yet. Create it under SheetPrice in the admin menu.', 'sheetprice' )
				. '</p></div>';
		}

		$render_atts = array( 'search' => $atts['search'] );
		if ( '' !== $atts['layout'] ) {
			$render_atts['layout'] = $atts['layout'];
		}
		return SheetPrice_Renderer::render( $list, $render_atts );
	}

	/**
	 * Server-side render callback for the Gutenberg block.
	 *
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	public static function block_render( $attributes ) {
		$list_id = isset( $attributes['listId'] ) ? sanitize_key( $attributes['listId'] ) : '';
		$list    = '' !== $list_id ? SheetPrice_Store::get_list( $list_id ) : null;
		if ( null === $list ) {
			return '<div class="sheetprice sheetprice--empty"><p>'
				. esc_html__( 'SheetPrice: choose a list in the block settings.', 'sheetprice' )
				. '</p></div>';
		}
		return SheetPrice_Renderer::render( $list, array() );
	}

	/**
	 * Activation: create the snapshots table, schedule Pro sync if licensed.
	 */
	public static function activate() {
		global $wpdb;

		$table           = SheetPrice_Snapshots::table();
		$charset_collate = $wpdb->get_charset_collate();
		$sql             = "CREATE TABLE {$table} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			list_id VARCHAR(191) NOT NULL,
			created_at DATETIME NOT NULL,
			csv_hash CHAR(64) NOT NULL,
			csv_data LONGTEXT NOT NULL,
			source VARCHAR(20) NOT NULL DEFAULT 'cron',
			PRIMARY KEY  (id),
			KEY list_id (list_id)
		) {$charset_collate};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );

		SheetPrice_Cron::maybe_reschedule();
	}

	/**
	 * Deactivation: remove the cron schedule.
	 */
	public static function deactivate() {
		SheetPrice_Cron::unschedule();
	}
}

register_activation_hook( __FILE__, array( 'SheetPrice_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'SheetPrice_Plugin', 'deactivate' ) );

SheetPrice_Plugin::init();
