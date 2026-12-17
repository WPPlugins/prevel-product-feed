<?php
/**
 * Requirement check. Runs before anything else is loaded, so it uses only
 * functions available in every supported WordPress and PHP version.
 *
 * Messages are translated inside the admin_notices callback, never at
 * plugins_loaded: WordPress 6.7+ warns when translations load before init.
 *
 * @package PrevelProductFeed
 */

defined( 'ABSPATH' ) || exit;

/**
 * Checks PHP, WordPress and WooCommerce versions.
 */
final class PRPF_Requirements {

	/**
	 * Returns the failed checks. Empty list means all good.
	 *
	 * @return array<int, array{0:string,1:string,2:string}> List of [check, required, current].
	 */
	public static function check() {
		global $wp_version;
		$failed = array();

		if ( version_compare( PHP_VERSION, PRPF_MIN_PHP, '<' ) ) {
			$failed[] = array( 'php', PRPF_MIN_PHP, PHP_VERSION );
		}
		if ( version_compare( $wp_version, PRPF_MIN_WP, '<' ) ) {
			$failed[] = array( 'wp', PRPF_MIN_WP, (string) $wp_version );
		}
		if ( ! defined( 'WC_VERSION' ) ) {
			$failed[] = array( 'wc_missing', PRPF_MIN_WC, '' );
		} elseif ( version_compare( WC_VERSION, PRPF_MIN_WC, '<' ) ) {
			$failed[] = array( 'wc', PRPF_MIN_WC, WC_VERSION );
		}

		return $failed;
	}

	/**
	 * Shows the problems to administrators instead of failing with a fatal error.
	 *
	 * @param array $failed Result of check().
	 * @return void
	 */
	public static function show_notice( array $failed ) {
		add_action(
			'admin_notices',
			static function () use ( $failed ) {
				if ( ! current_user_can( 'activate_plugins' ) ) {
					return;
				}
				echo '<div class="notice notice-error"><p><strong>' . esc_html__( 'Prevel Product Feed for WooCommerce is paused until these are fixed:', 'prevel-product-feed' ) . '</strong></p><ul style="list-style:disc;padding-left:20px">';
				foreach ( $failed as $item ) {
					echo '<li>' . esc_html( self::message( $item[0], $item[1], $item[2] ) ) . '</li>';
				}
				echo '</ul></div>';
			}
		);
	}

	/**
	 * Human readable message for one failed check.
	 *
	 * @param string $check    php | wp | wc | wc_missing.
	 * @param string $required Required version.
	 * @param string $current  Current version.
	 * @return string
	 */
	private static function message( $check, $required, $current ) {
		switch ( $check ) {
			case 'php':
				/* translators: 1: required PHP version, 2: current PHP version. */
				return sprintf( __( 'PHP %1$s or newer is required. This site runs PHP %2$s.', 'prevel-product-feed' ), $required, $current );
			case 'wp':
				/* translators: 1: required WordPress version, 2: current WordPress version. */
				return sprintf( __( 'WordPress %1$s or newer is required. This site runs WordPress %2$s.', 'prevel-product-feed' ), $required, $current );
			case 'wc':
				/* translators: 1: required WooCommerce version, 2: current WooCommerce version. */
				return sprintf( __( 'WooCommerce %1$s or newer is required. This site runs WooCommerce %2$s.', 'prevel-product-feed' ), $required, $current );
			default:
				return __( 'WooCommerce must be installed and active.', 'prevel-product-feed' );
		}
	}
}
