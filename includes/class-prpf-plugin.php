<?php
/**
 * Plugin bootstrap with safe failure.
 *
 * If anything in our own code throws, the plugin switches its features off,
 * writes the error to the WooCommerce log and tells the administrator on our
 * own page. The store, and above all the checkout, keeps working.
 *
 * @package PrevelProductFeed
 */

defined( 'ABSPATH' ) || exit;

/**
 * Main plugin class.
 */
final class PRPF_Plugin {

	const OPTION_ERROR = 'prpf_last_error';
	const LOG_SOURCE   = 'prevel-product-feed';

	/**
	 * Load files and register hooks. Never lets an exception escape.
	 *
	 * @return void
	 */
	public static function boot() {
		try {
			require_once PRPF_DIR . 'includes/ui/class-prpf-ui.php';
			require_once PRPF_DIR . 'includes/class-prpf-settings.php';
			require_once PRPF_DIR . 'includes/class-prpf-system-report.php';
			require_once PRPF_DIR . 'includes/feed/class-prpf-google-item.php';
			require_once PRPF_DIR . 'includes/feed/class-prpf-channel-item.php';
			require_once PRPF_DIR . 'includes/feed/class-prpf-generator.php';

			PRPF_Settings::register();
			PRPF_Generator::register();

			if ( is_admin() ) {
				require_once PRPF_DIR . 'includes/class-prpf-admin.php';
				PRPF_Admin::register();
			}
		} catch ( \Throwable $e ) {
			self::fail( $e );
		}
	}

	/**
	 * Run a callback from a hook with the same protection as boot().
	 * Use it for every hook that touches the storefront or checkout.
	 *
	 * @param callable $callback Work to run.
	 * @param mixed    $fallback Value returned when the callback fails (for filters).
	 * @return mixed
	 */
	public static function guard( callable $callback, $fallback = null ) {
		try {
			return $callback();
		} catch ( \Throwable $e ) {
			self::fail( $e );
			return $fallback;
		}
	}

	/**
	 * Record a failure without breaking the request.
	 *
	 * @param \Throwable $e Error.
	 * @return void
	 */
	public static function fail( \Throwable $e ) {
		$message = sprintf( '%s in %s:%d', $e->getMessage(), wp_basename( $e->getFile() ), $e->getLine() );
		self::log( $message, 'error' );
		update_option(
			self::OPTION_ERROR,
			array(
				'message' => $message,
				'time'    => time(),
				'version' => PRPF_VERSION,
			),
			false
		);
	}

	/**
	 * Write to WooCommerce > Status > Logs under our own source.
	 *
	 * @param string $message Message.
	 * @param string $level   PSR-3 level.
	 * @return void
	 */
	public static function log( $message, $level = 'info' ) {
		if ( function_exists( 'wc_get_logger' ) ) {
			wc_get_logger()->log( $level, $message, array( 'source' => self::LOG_SOURCE ) );
		}
	}
}
