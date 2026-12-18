<?php
/**
 * SheetPrice admin: settings page, list management, license, history.
 *
 * @package SheetPrice
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin screens and admin-post handlers.
 *
 * Every state-changing action is capability-checked (manage_options) and
 * protected with a nonce (check_admin_referer).
 */
class SheetPrice_Admin {

	const PAGE_SLUG = 'sheetprice';

	/**
	 * Notices the page knows how to display (whitelisted via ?sp_notice=).
	 *
	 * @var string[]
	 */
	private static $notices = array(
		'list_saved'      => 'List saved.',
		'list_deleted'    => 'List deleted.',
		'refreshed'       => 'List refreshed from the Google Sheet.',
		'refresh_failed'  => 'Refresh failed — the last cached copy is still being shown. Check that the sheet is shared with "Anyone with the link".',
		'license_saved'   => 'License settings saved.',
		'license_invalid' => 'That license key was not recognised by the license service.',
		'rolled_back'     => 'List rolled back to the selected snapshot.',
		'rollback_failed' => 'Rollback failed.',
		'error'           => 'Something went wrong. Please check the form and try again.',
	);

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
		add_action( 'admin_post_sheetprice_save_list', array( __CLASS__, 'handle_save_list' ) );
		add_action( 'admin_post_sheetprice_refresh', array( __CLASS__, 'handle_refresh' ) );
		add_action( 'admin_post_sheetprice_delete_list', array( __CLASS__, 'handle_delete_list' ) );
		add_action( 'admin_post_sheetprice_save_license', array( __CLASS__, 'handle_save_license' ) );
		add_action( 'admin_post_sheetprice_rollback', array( __CLASS__, 'handle_rollback' ) );
	}

	/**
	 * Add the top-level menu.
	 */
	public static function register_menu() {
		add_menu_page(
			__( 'SheetPrice', 'sheetprice' ),
			__( 'SheetPrice', 'sheetprice' ),
			'manage_options',
			self::PAGE_SLUG,
			array( __CLASS__, 'render_page' ),
			'dashicons-spreadsheet',
			58
		);
	}

	/**
	 * Redirect back to the settings page with a whitelisted notice code.
	 *
	 * @param string $notice Notice code.
	 * @param array  $extra  Extra query args.
	 */
	private static function redirect( $notice, $extra = array() ) {
		$args = array_merge(
			array(
				'page'      => self::PAGE_SLUG,
				'sp_notice' => $notice,
			),
			$extra
		);
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Current admin-post request value, unslashed and sanitized as text.
	 *
	 * @param string $key POST key.
	 * @return string
	 */
	private static function post_text( $key ) {
		return isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- nonce verified by caller via check_admin_referer.
	}

	/**
	 * Save / create a list.
	 */
	public static function handle_save_list() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'sheetprice' ) );
		}
		check_admin_referer( 'sheetprice_save_list' );

		$id_raw   = self::post_text( 'list_id' );
		$name     = self::post_text( 'list_name' );
		$sheet_in = self::post_text( 'sheet_url' );
		$layout   = 'cards' === self::post_text( 'layout' ) ? 'cards' : 'table';

		$sheet_id = SheetPrice_Fetcher::sheet_id_from_url( $sheet_in );
		if ( '' === $sheet_id || '' === $name ) {
			self::redirect( 'error' );
		}

		$id = sanitize_key( $id_raw );
		if ( '' === $id ) {
			$id = sanitize_key( $name );
		}
		if ( '' === $id ) {
			$id = 'list-' . substr( md5( $sheet_id ), 0, 8 );
		}

		$existing = SheetPrice_Store::get_list( $id );
		$list     = null !== $existing ? $existing : SheetPrice_Store::empty_list();

		$list['id']        = $id;
		$list['name']      = $name;
		$list['sheet_url'] = $sheet_in;
		$list['sheet_id']  = $sheet_id;
		$list['gid']       = SheetPrice_Fetcher::gid_from_url( $sheet_in );
		$list['layout']    = $layout;
		$list['updated_at'] = time();

		SheetPrice_Store::save_list( $list );

		// Fetch right away so the admin sees data (or an error) immediately.
		$result = SheetPrice_Sync::refresh_list( $id, 'manual' );
		self::redirect( $result['ok'] ? 'list_saved' : 'refresh_failed', array( 'list' => $id ) );
	}

	/**
	 * Manual "Refresh now".
	 */
	public static function handle_refresh() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'sheetprice' ) );
		}
		check_admin_referer( 'sheetprice_refresh' );
		$id     = self::post_text( 'list_id' );
		$result = SheetPrice_Sync::refresh_list( $id, 'manual' );
		self::redirect( $result['ok'] ? 'refreshed' : 'refresh_failed', array( 'list' => $id ) );
	}

	/**
	 * Delete a list and its snapshots.
	 */
	public static function handle_delete_list() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'sheetprice' ) );
		}
		check_admin_referer( 'sheetprice_delete_list' );
		$id = self::post_text( 'list_id' );
		SheetPrice_Snapshots::delete_for_list( $id );
		SheetPrice_Store::delete_list( $id );
		self::redirect( 'list_deleted' );
	}

	/**
	 * Save the license key and revalidate.
	 */
	public static function handle_save_license() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'sheetprice' ) );
		}
		check_admin_referer( 'sheetprice_save_license' );

		$key = self::post_text( 'license_key' );
		$url = isset( $_POST['service_url'] ) ? esc_url_raw( wp_unslash( $_POST['service_url'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- nonce verified above.
		if ( '' !== $url ) {
			update_option( 'sheetprice_service_url', $url, false );
		}

		$state = SheetPrice_License::validate( $key, true );
		SheetPrice_Cron::maybe_reschedule();
		self::redirect( $state['valid'] ? 'license_saved' : ( '' === $key ? 'license_saved' : 'license_invalid' ) );
	}

	/**
	 * Roll a list back to a snapshot.
	 */
	public static function handle_rollback() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'sheetprice' ) );
		}
		check_admin_referer( 'sheetprice_rollback' );
		$list_id     = self::post_text( 'list_id' );
		$snapshot_id = isset( $_POST['snapshot_id'] ) ? absint( $_POST['snapshot_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification -- nonce verified above.
		$result      = SheetPrice_Sync::rollback_to( $list_id, $snapshot_id );
		self::redirect(
			$result['ok'] ? 'rolled_back' : 'rollback_failed',
			array(
				'list' => $list_id,
				'view' => 'history',
			)
		);
	}

	/**
	 * Render the settings page.
	 */
	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'sheetprice' ) );
		}

		$notice = isset( $_GET['sp_notice'] ) ? sanitize_key( wp_unslash( $_GET['sp_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- read-only display parameter.
		$view   = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- read-only display parameter.
		$list_id = isset( $_GET['list'] ) ? sanitize_key( wp_unslash( $_GET['list'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- read-only display parameter.

		echo '<div class="wrap">';
		echo '<h1>' . esc_html__( 'SheetPrice — Price Lists & Menus from a Google Sheet', 'sheetprice' ) . '</h1>';

		if ( '' !== $notice && isset( self::$notices[ $notice ] ) ) {
			$class = false !== strpos( $notice, 'fail' ) || 'error' === $notice || 'license_invalid' === $notice ? 'notice-error' : 'notice-success';
			echo '<div class="notice ' . esc_attr( $class ) . '"><p>' . esc_html( self::$notices[ $notice ] ) . '</p></div>';
		}

		if ( 'history' === $view && '' !== $list_id ) {
			self::render_history( $list_id );
		} else {
			self::render_lists();
			self::render_license();
		}

		echo '</div>';
	}

	/**
	 * Lists table + add/edit form.
	 */
	private static function render_lists() {
		$lists   = SheetPrice_Store::get_lists();
		$edit_id = isset( $_GET['edit'] ) ? sanitize_key( wp_unslash( $_GET['edit'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- read-only display parameter.
		$editing = '' !== $edit_id ? SheetPrice_Store::get_list( $edit_id ) : null;

		echo '<h2>' . esc_html__( 'Your lists', 'sheetprice' ) . '</h2>';

		if ( $lists ) {
			echo '<table class="widefat striped"><thead><tr>'
				. '<th>' . esc_html__( 'Name', 'sheetprice' ) . '</th>'
				. '<th>' . esc_html__( 'Shortcode', 'sheetprice' ) . '</th>'
				. '<th>' . esc_html__( 'Rows', 'sheetprice' ) . '</th>'
				. '<th>' . esc_html__( 'Last fetched', 'sheetprice' ) . '</th>'
				. '<th>' . esc_html__( 'Status', 'sheetprice' ) . '</th>'
				. '<th>' . esc_html__( 'Actions', 'sheetprice' ) . '</th>'
				. '</tr></thead><tbody>';
			foreach ( $lists as $list ) {
				$fetched = ! empty( $list['cache']['fetched_at'] )
					? date_i18n( 'Y-m-d H:i', (int) $list['cache']['fetched_at'] ) . ' UTC'
					: '—';
				$status  = ! empty( $list['last_error'] )
					? '<span style="color:#b32d2e">' . esc_html( $list['last_error'] ) . '</span>'
					: '<span style="color:#008a20">' . esc_html__( 'OK', 'sheetprice' ) . '</span>';
				$rows    = isset( $list['cache']['data']['rows'] ) ? count( $list['cache']['data']['rows'] ) : 0;

				echo '<tr>'
					. '<td><strong>' . esc_html( $list['name'] ) . '</strong></td>'
					. '<td><code>[sheetprice id="' . esc_attr( $list['id'] ) . '"]</code></td>'
					. '<td>' . esc_html( (string) $rows ) . '</td>'
					. '<td>' . esc_html( $fetched ) . '</td>'
					. '<td>' . $status . '</td>' // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts above.
					. '<td>';

				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline">';
				echo '<input type="hidden" name="action" value="sheetprice_refresh">';
				echo '<input type="hidden" name="list_id" value="' . esc_attr( $list['id'] ) . '">';
				wp_nonce_field( 'sheetprice_refresh' );
				echo '<button type="submit" class="button">' . esc_html__( 'Refresh now', 'sheetprice' ) . '</button> ';
				echo '</form> ';

				echo '<a class="button" href="' . esc_url( add_query_arg( array( 'page' => self::PAGE_SLUG, 'edit' => $list['id'] ), admin_url( 'admin.php' ) ) ) . '">' . esc_html__( 'Edit', 'sheetprice' ) . '</a> ';
				echo '<a class="button" href="' . esc_url( add_query_arg( array( 'page' => self::PAGE_SLUG, 'view' => 'history', 'list' => $list['id'] ), admin_url( 'admin.php' ) ) ) . '">' . esc_html__( 'History', 'sheetprice' ) . '</a> ';

				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline" onsubmit="return confirm(\'' . esc_js( __( 'Delete this list?', 'sheetprice' ) ) . '\')">';
				echo '<input type="hidden" name="action" value="sheetprice_delete_list">';
				echo '<input type="hidden" name="list_id" value="' . esc_attr( $list['id'] ) . '">';
				wp_nonce_field( 'sheetprice_delete_list' );
				echo '<button type="submit" class="button button-link-delete">' . esc_html__( 'Delete', 'sheetprice' ) . '</button>';
				echo '</form>';

				echo '</td></tr>';
			}
			echo '</tbody></table>';
		} else {
			echo '<p>' . esc_html__( 'No lists yet. Create your first one below.', 'sheetprice' ) . '</p>';
		}

		$form = null !== $editing ? $editing : SheetPrice_Store::empty_list();
		echo '<h3>' . esc_html( null !== $editing ? __( 'Edit list', 'sheetprice' ) : __( 'Add a list', 'sheetprice' ) ) . '</h3>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="sheetprice_save_list">';
		wp_nonce_field( 'sheetprice_save_list' );
		echo '<table class="form-table"><tbody>';
		echo '<tr><th scope="row"><label for="sp-name">' . esc_html__( 'List name', 'sheetprice' ) . '</label></th>'
			. '<td><input id="sp-name" name="list_name" type="text" class="regular-text" required value="' . esc_attr( $form['name'] ) . '"></td></tr>';
		echo '<tr><th scope="row"><label for="sp-sheet">' . esc_html__( 'Google Sheet link or ID', 'sheetprice' ) . '</label></th>'
			. '<td><input id="sp-sheet" name="sheet_url" type="text" class="large-text" required value="' . esc_attr( $form['sheet_url'] ) . '">'
			. '<p class="description">' . esc_html__( 'In Google Sheets choose File → Share → "Anyone with the link", then paste the link here. No API key is needed.', 'sheetprice' ) . '</p></td></tr>';
		echo '<tr><th scope="row"><label for="sp-id">' . esc_html__( 'Shortcode ID', 'sheetprice' ) . '</label></th>'
			. '<td><input id="sp-id" name="list_id" type="text" class="regular-text" value="' . esc_attr( $form['id'] ) . '" placeholder="menu">'
			. '<p class="description">' . esc_html__( 'Used in the shortcode, e.g. [sheetprice id="menu"]. Leave empty to generate one from the name.', 'sheetprice' ) . '</p></td></tr>';
		echo '<tr><th scope="row"><label for="sp-layout">' . esc_html__( 'Layout', 'sheetprice' ) . '</label></th>'
			. '<td><select id="sp-layout" name="layout">'
			. '<option value="table"' . selected( $form['layout'], 'table', false ) . '>' . esc_html__( 'Table', 'sheetprice' ) . '</option>'
			. '<option value="cards"' . selected( $form['layout'], 'cards', false ) . '>' . esc_html__( 'Cards', 'sheetprice' ) . '</option>'
			. '</select></td></tr>';
		echo '</tbody></table>';
		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Save list & fetch data', 'sheetprice' ) . '</button></p>';
		echo '</form>';
	}

	/**
	 * License section.
	 */
	private static function render_license() {
		$license = SheetPrice_Store::get_license();
		$pro     = SheetPrice_License::is_pro();

		echo '<h2>' . esc_html__( 'Pro sync service', 'sheetprice' ) . '</h2>';
		if ( $pro ) {
			echo '<p><span style="color:#008a20"><strong>' . esc_html__( 'Pro is active.', 'sheetprice' ) . '</strong></span> '
				. esc_html__( 'Your lists sync automatically every hour, and every change is kept in the history with one-click rollback.', 'sheetprice' ) . '</p>';
		} else {
			echo '<p>' . esc_html__( 'Free mode: refresh your lists manually with the "Refresh now" button — everything else works the same. With a Pro license key (€9/month per site), lists sync automatically every hour and every change is stored in a history you can roll back with one click.', 'sheetprice' ) . '</p>';
		}
		if ( '' !== $license['message'] ) {
			echo '<p class="description">' . esc_html( $license['message'] );
			if ( $license['checked_at'] ) {
				echo ' ' . esc_html( sprintf( /* translators: %s: date/time of the last license check. */ __( 'Last checked: %s UTC', 'sheetprice' ), date_i18n( 'Y-m-d H:i', (int) $license['checked_at'] ) ) );
			}
			echo '</p>';
		}

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="sheetprice_save_license">';
		wp_nonce_field( 'sheetprice_save_license' );
		echo '<table class="form-table"><tbody>';
		echo '<tr><th scope="row"><label for="sp-key">' . esc_html__( 'License key', 'sheetprice' ) . '</label></th>'
			. '<td><input id="sp-key" name="license_key" type="text" class="regular-text" value="' . esc_attr( $license['key'] ) . '" autocomplete="off"></td></tr>';
		echo '<tr><th scope="row"><label for="sp-service">' . esc_html__( 'License service URL', 'sheetprice' ) . '</label></th>'
			. '<td><input id="sp-service" name="service_url" type="url" class="large-text" value="' . esc_attr( SheetPrice_License::service_url() ) . '">'
			. '<p class="description">' . esc_html__( 'Advanced: where license keys are validated. Leave the default unless you run your own license service.', 'sheetprice' ) . '</p></td></tr>';
		echo '</tbody></table>';
		echo '<p><button type="submit" class="button">' . esc_html__( 'Save & check license', 'sheetprice' ) . '</button></p>';
		echo '</form>';
	}

	/**
	 * Change-history view for one list.
	 *
	 * @param string $list_id List ID.
	 */
	private static function render_history( $list_id ) {
		$list = SheetPrice_Store::get_list( $list_id );
		echo '<p><a href="' . esc_url( add_query_arg( array( 'page' => self::PAGE_SLUG ), admin_url( 'admin.php' ) ) ) . '">&larr; ' . esc_html__( 'Back to lists', 'sheetprice' ) . '</a></p>';

		if ( null === $list ) {
			echo '<p>' . esc_html__( 'List not found.', 'sheetprice' ) . '</p>';
			return;
		}

		echo '<h2>' . esc_html( sprintf( /* translators: %s: list name. */ __( 'Change history — %s', 'sheetprice' ), $list['name'] ) ) . '</h2>';

		if ( ! SheetPrice_License::is_pro() ) {
			echo '<p>' . esc_html__( 'Change history is recorded by the Pro sync service. Activate a Pro license key above to start recording snapshots on every sync.', 'sheetprice' ) . '</p>';
			return;
		}

		$snapshots = SheetPrice_Snapshots::get_for_list( $list_id );
		if ( ! $snapshots ) {
			echo '<p>' . esc_html__( 'No snapshots yet. A snapshot is stored whenever a sync finds changed data.', 'sheetprice' ) . '</p>';
			return;
		}

		echo '<table class="widefat striped"><thead><tr>'
			. '<th>' . esc_html__( 'When (UTC)', 'sheetprice' ) . '</th>'
			. '<th>' . esc_html__( 'Source', 'sheetprice' ) . '</th>'
			. '<th>' . esc_html__( 'Content hash', 'sheetprice' ) . '</th>'
			. '<th>' . esc_html__( 'Actions', 'sheetprice' ) . '</th>'
			. '</tr></thead><tbody>';
		foreach ( $snapshots as $snap ) {
			echo '<tr>'
				. '<td>' . esc_html( $snap->created_at ) . '</td>'
				. '<td>' . esc_html( $snap->source ) . '</td>'
				. '<td><code>' . esc_html( substr( (string) $snap->csv_hash, 0, 12 ) ) . '…</code></td>'
				. '<td>'
				. '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline" onsubmit="return confirm(\'' . esc_js( __( 'Roll this list back to this snapshot?', 'sheetprice' ) ) . '\')">'
				. '<input type="hidden" name="action" value="sheetprice_rollback">'
				. '<input type="hidden" name="list_id" value="' . esc_attr( $list_id ) . '">'
				. '<input type="hidden" name="snapshot_id" value="' . esc_attr( (string) $snap->id ) . '">';
			wp_nonce_field( 'sheetprice_rollback' );
			echo '<button type="submit" class="button">' . esc_html__( 'Roll back to this version', 'sheetprice' ) . '</button>'
				. '</form></td></tr>';
		}
		echo '</tbody></table>';
	}
}
