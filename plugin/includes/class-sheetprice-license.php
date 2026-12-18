<?php
/**
 * SheetPrice Pro license handling.
 *
 * The Pro layer is an external service (automatic hourly sync + change
 * history). The license key is validated against the hosted SheetPrice
 * license service; the result is cached for 24 hours. Without a valid key
 * the plugin remains fully functional in free mode (manual refresh).
 *
 * @package SheetPrice
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * License validation and Pro status.
 */
class SheetPrice_License {

	/**
	 * Default license service endpoint. Overridable with the
	 * 'sheetprice_service_url' option / SHEETPRICE_SERVICE_URL constant.
	 */
	const DEFAULT_SERVICE_URL = 'https://sheetprice-service.vercel.app/api/validate';

	/**
	 * How long a validation result is trusted, in seconds.
	 */
	const CACHE_TTL = 86400; // 24 hours.

	/**
	 * License service endpoint URL.
	 *
	 * @return string
	 */
	public static function service_url() {
		if ( defined( 'SHEETPRICE_SERVICE_URL' ) && SHEETPRICE_SERVICE_URL ) {
			return SHEETPRICE_SERVICE_URL;
		}
		$url = get_option( 'sheetprice_service_url', '' );
		return $url ? $url : self::DEFAULT_SERVICE_URL;
	}

	/**
	 * Site URL sent with validation requests.
	 *
	 * @return string
	 */
	public static function site_url() {
		if ( function_exists( 'home_url' ) ) {
			return home_url();
		}
		return (string) get_option( 'siteurl', '' );
	}

	/**
	 * Validate a license key against the service.
	 *
	 * Returns the (possibly cached) license state array. The state is
	 * persisted via SheetPrice_Store::save_license().
	 *
	 * @param string $key   License key. Defaults to the stored key.
	 * @param bool   $force Skip the 24h cache and ask the service again.
	 * @return array License state.
	 */
	public static function validate( $key = null, $force = false ) {
		$state = SheetPrice_Store::get_license();
		if ( null === $key ) {
			$key = $state['key'];
		}
		$key = trim( (string) $key );

		if ( '' === $key ) {
			$state = array_merge(
				$state,
				array(
					'key'        => '',
					'valid'      => false,
					'plan'       => '',
					'expires_at' => '',
					'checked_at' => time(),
					'message'    => 'No license key entered.',
				)
			);
			SheetPrice_Store::save_license( $state );
			return $state;
		}

		$cache_fresh = $state['key'] === $key
			&& $state['checked_at'] > 0
			&& ( time() - (int) $state['checked_at'] ) < self::CACHE_TTL;

		if ( $cache_fresh && ! $force ) {
			return $state;
		}

		$response = SheetPrice_Fetcher::http_post_json(
			self::service_url(),
			array(
				'key'  => $key,
				'site' => self::site_url(),
			)
		);

		if ( SheetPrice_Fetcher::is_error( $response ) ) {
			// Network/service problem: keep the previous validity if we had
			// one, but record the failure so the admin can see it.
			$state['key']        = $key;
			$state['checked_at'] = time();
			$state['message']    = 'License check failed: ' . $response['error'];
			SheetPrice_Store::save_license( $state );
			return $state;
		}

		$state = array_merge(
			$state,
			array(
				'key'        => $key,
				'valid'      => ! empty( $response['valid'] ),
				'plan'       => isset( $response['plan'] ) ? (string) $response['plan'] : '',
				'expires_at' => isset( $response['expires_at'] ) && $response['expires_at'] ? (string) $response['expires_at'] : '',
				'checked_at' => time(),
				'message'    => ! empty( $response['valid'] )
					? 'License active.'
					: 'License key not recognised by the service.',
			)
		);
		SheetPrice_Store::save_license( $state );
		return $state;
	}

	/**
	 * Whether Pro service features are active for this site.
	 *
	 * @return bool
	 */
	public static function is_pro() {
		$state = SheetPrice_Store::get_license();
		return ! empty( $state['valid'] ) && 'pro' === $state['plan'];
	}
}
