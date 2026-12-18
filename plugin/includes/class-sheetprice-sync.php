<?php
/**
 * SheetPrice sync engine.
 *
 * Fetches a sheet, parses it and updates the cached copy. When the fetch
 * fails, the last cached copy is kept (and keeps being served on the
 * front end). Under a Pro license, every changed sync is snapshotted so
 * it appears in the change history and can be rolled back.
 *
 * @package SheetPrice
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Fetch / refresh / rollback operations.
 */
class SheetPrice_Sync {

	/**
	 * Refresh one list from its Google Sheet.
	 *
	 * @param string $list_id List ID.
	 * @param string $source  'manual', 'cron' or 'rollback'.
	 * @return array { ok: bool, changed: bool, rows: int, error: string }
	 */
	public static function refresh_list( $list_id, $source = 'manual' ) {
		$list = SheetPrice_Store::get_list( $list_id );
		if ( null === $list ) {
			return array(
				'ok'      => false,
				'changed' => false,
				'rows'    => 0,
				'error'   => 'List not found.',
			);
		}

		if ( empty( $list['sheet_id'] ) ) {
			return array(
				'ok'      => false,
				'changed' => false,
				'rows'    => 0,
				'error'   => 'No Google Sheet connected to this list.',
			);
		}

		$url = SheetPrice_Fetcher::csv_url( $list['sheet_id'], isset( $list['gid'] ) ? $list['gid'] : '0' );
		$csv = SheetPrice_Fetcher::http_get( $url );

		if ( SheetPrice_Fetcher::is_error( $csv ) ) {
			// Keep serving the last cached copy; just record the problem.
			$list['last_error'] = $csv['error'];
			$list['updated_at'] = time();
			SheetPrice_Store::save_list( $list );
			return array(
				'ok'      => false,
				'changed' => false,
				'rows'    => isset( $list['cache']['data']['rows'] ) ? count( $list['cache']['data']['rows'] ) : 0,
				'error'   => $csv['error'],
			);
		}

		$hash    = SheetPrice_Parser::hash( $csv );
		$changed = ! isset( $list['cache']['hash'] ) || $hash !== $list['cache']['hash'];
		$data    = SheetPrice_Parser::parse_csv( $csv );

		$list['cache'] = array(
			'csv'        => $csv,
			'hash'       => $hash,
			'fetched_at' => time(),
			'data'       => $data,
		);
		$list['last_error'] = '';
		$list['updated_at'] = time();
		SheetPrice_Store::save_list( $list );

		if ( $changed && SheetPrice_License::is_pro() ) {
			SheetPrice_Snapshots::add( $list_id, $csv, $hash, $source );
		}

		return array(
			'ok'      => true,
			'changed' => $changed,
			'rows'    => count( $data['rows'] ),
			'error'   => '',
		);
	}

	/**
	 * Roll a list back to a stored snapshot (Pro feature).
	 *
	 * The pre-rollback state is itself snapshotted first when it differs,
	 * so a rollback can be undone from the history.
	 *
	 * @param string $list_id     List ID.
	 * @param int    $snapshot_id Snapshot ID.
	 * @return array { ok: bool, error: string }
	 */
	public static function rollback_to( $list_id, $snapshot_id ) {
		if ( ! SheetPrice_License::is_pro() ) {
			return array(
				'ok'    => false,
				'error' => 'Change history is part of the Pro sync service.',
			);
		}
		$list = SheetPrice_Store::get_list( $list_id );
		if ( null === $list ) {
			return array(
				'ok'    => false,
				'error' => 'List not found.',
			);
		}
		$snapshot = SheetPrice_Snapshots::get( (int) $snapshot_id );
		if ( null === $snapshot || $snapshot->list_id !== $list_id ) {
			return array(
				'ok'    => false,
				'error' => 'Snapshot not found.',
			);
		}

		// Preserve the current state in history before replacing it.
		if ( ! empty( $list['cache']['csv'] ) && $list['cache']['hash'] !== $snapshot->csv_hash ) {
			SheetPrice_Snapshots::add( $list_id, $list['cache']['csv'], $list['cache']['hash'], 'rollback' );
		}

		$csv  = (string) $snapshot->csv_data;
		$data = SheetPrice_Parser::parse_csv( $csv );

		$list['cache'] = array(
			'csv'        => $csv,
			'hash'       => (string) $snapshot->csv_hash,
			'fetched_at' => time(),
			'data'       => $data,
		);
		$list['last_error'] = '';
		$list['updated_at'] = time();
		SheetPrice_Store::save_list( $list );

		return array(
			'ok'    => true,
			'error' => '',
		);
	}
}
