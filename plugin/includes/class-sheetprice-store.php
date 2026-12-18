<?php
/**
 * SheetPrice data store.
 *
 * Lists (sheet definitions + cached data) and the license state live in
 * WordPress options. Sync snapshots live in a custom table.
 *
 * @package SheetPrice
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Option-backed storage for lists and license state.
 */
class SheetPrice_Store {

	const OPTION_LISTS   = 'sheetprice_lists';
	const OPTION_LICENSE = 'sheetprice_license';

	/**
	 * All list definitions, keyed by list ID.
	 *
	 * @return array
	 */
	public static function get_lists() {
		$lists = get_option( self::OPTION_LISTS, array() );
		return is_array( $lists ) ? $lists : array();
	}

	/**
	 * One list definition, or null.
	 *
	 * @param string $id List ID (shortcode id).
	 * @return array|null
	 */
	public static function get_list( $id ) {
		$lists = self::get_lists();
		return isset( $lists[ $id ] ) && is_array( $lists[ $id ] ) ? $lists[ $id ] : null;
	}

	/**
	 * Create or update a list definition.
	 *
	 * @param array $list List data; must contain 'id'.
	 * @return bool
	 */
	public static function save_list( $list ) {
		if ( empty( $list['id'] ) ) {
			return false;
		}
		$lists              = self::get_lists();
		$lists[ $list['id'] ] = $list;
		// Non-autoloaded: cached sheet data can be large.
		return (bool) update_option( self::OPTION_LISTS, $lists, false );
	}

	/**
	 * Delete a list definition.
	 *
	 * @param string $id List ID.
	 * @return bool
	 */
	public static function delete_list( $id ) {
		$lists = self::get_lists();
		if ( ! isset( $lists[ $id ] ) ) {
			return false;
		}
		unset( $lists[ $id ] );
		return (bool) update_option( self::OPTION_LISTS, $lists, false );
	}

	/**
	 * An empty list skeleton with all expected keys.
	 *
	 * @return array
	 */
	public static function empty_list() {
		return array(
			'id'        => '',
			'name'      => '',
			'sheet_url' => '',
			'sheet_id'  => '',
			'gid'       => '0',
			'layout'    => 'table',
			'cache'     => array(
				'csv'        => '',
				'hash'       => '',
				'fetched_at' => 0,
				'data'       => array(
					'headers'         => array(),
					'rows'            => array(),
					'categories'      => array(),
					'category_column' => '',
				),
			),
			'last_error' => '',
			'updated_at' => 0,
		);
	}

	/**
	 * License state.
	 *
	 * @return array
	 */
	public static function get_license() {
		$license = get_option( self::OPTION_LICENSE, array() );
		$defaults = array(
			'key'        => '',
			'valid'      => false,
			'plan'       => '',
			'expires_at' => '',
			'checked_at' => 0,
			'message'    => '',
		);
		return is_array( $license ) ? array_merge( $defaults, $license ) : $defaults;
	}

	/**
	 * Save license state.
	 *
	 * @param array $license License data.
	 * @return bool
	 */
	public static function save_license( $license ) {
		return (bool) update_option( self::OPTION_LICENSE, $license, false );
	}
}

/**
 * Snapshot storage (Pro sync history) in a custom table.
 */
class SheetPrice_Snapshots {

	/**
	 * Maximum snapshots kept per list.
	 */
	const KEEP_PER_LIST = 50;

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'sheetprice_snapshots';
	}

	/**
	 * Store a snapshot of a list's CSV data.
	 *
	 * @param string $list_id List ID.
	 * @param string $csv     Raw CSV.
	 * @param string $hash    CSV hash.
	 * @param string $source  'cron', 'manual' or 'rollback'.
	 * @return int Inserted snapshot ID, or 0 on failure.
	 */
	public static function add( $list_id, $csv, $hash, $source = 'cron' ) {
		global $wpdb;
		$ok = $wpdb->insert(
			self::table(),
			array(
				'list_id'    => $list_id,
				'created_at' => current_time( 'mysql', true ),
				'csv_hash'   => $hash,
				'csv_data'   => $csv,
				'source'     => $source,
			),
			array( '%s', '%s', '%s', '%s', '%s' )
		);
		if ( false === $ok ) {
			return 0;
		}
		$id = (int) $wpdb->insert_id;
		self::prune( $list_id );
		return $id;
	}

	/**
	 * Snapshot metadata for a list, newest first (CSV data not included).
	 *
	 * @param string $list_id List ID.
	 * @param int    $limit   Max rows.
	 * @return object[]
	 */
	public static function get_for_list( $list_id, $limit = 50 ) {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT id, list_id, created_at, csv_hash, source FROM ' . self::table() . ' WHERE list_id = %s ORDER BY id DESC LIMIT %d', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepared above.
				$list_id,
				$limit
			)
		);
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * One snapshot including its CSV data.
	 *
	 * @param int $id Snapshot ID.
	 * @return object|null
	 */
	public static function get( $id ) {
		global $wpdb;
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM ' . self::table() . ' WHERE id = %d', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepared above.
				$id
			)
		);
		return $row ? $row : null;
	}

	/**
	 * Delete snapshots of a list beyond the newest KEEP_PER_LIST.
	 *
	 * @param string $list_id List ID.
	 */
	public static function prune( $list_id ) {
		global $wpdb;
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT id FROM ' . self::table() . ' WHERE list_id = %s ORDER BY id DESC', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepared above.
				$list_id
			)
		);
		if ( ! is_array( $ids ) || count( $ids ) <= self::KEEP_PER_LIST ) {
			return;
		}
		$delete = array_map( 'intval', array_slice( $ids, self::KEEP_PER_LIST ) );
		if ( $delete ) {
			$wpdb->query( 'DELETE FROM ' . self::table() . ' WHERE id IN (' . implode( ',', $delete ) . ')' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- integer list built above.
		}
	}

	/**
	 * Delete all snapshots of a list.
	 *
	 * @param string $list_id List ID.
	 */
	public static function delete_for_list( $list_id ) {
		global $wpdb;
		$wpdb->query(
			$wpdb->prepare(
				'DELETE FROM ' . self::table() . ' WHERE list_id = %s', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepared above.
				$list_id
			)
		);
	}
}
