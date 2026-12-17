<?php
/**
 * System report: the first thing support asks for.
 *
 * Plain text, read only, generated on our own admin page. Nothing is sent
 * anywhere; the administrator copies it into a support request.
 *
 * @package PrevelProductFeed
 */

defined( 'ABSPATH' ) || exit;

/**
 * System report.
 */
final class PRPF_System_Report {

	/**
	 * Collect environment facts as label => value pairs, grouped.
	 *
	 * @return array<string, array<string, string>>
	 */
	public static function collect() {
		global $wpdb, $wp_version;

		$theme  = wp_get_theme();
		$parent = $theme->parent();

		$plugins = array();
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$all_plugins = get_plugins();
		foreach ( (array) get_option( 'active_plugins', array() ) as $file ) {
			if ( isset( $all_plugins[ $file ] ) ) {
				$plugins[ $all_plugins[ $file ]['Name'] ] = $all_plugins[ $file ]['Version'];
			}
		}
		ksort( $plugins, SORT_NATURAL | SORT_FLAG_CASE );

		$hpos = 'unknown';
		if ( class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) ) {
			$hpos = \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled() ? 'enabled' : 'disabled';
		}

		$checkout_page = function_exists( 'wc_get_page_id' ) ? wc_get_page_id( 'checkout' ) : 0;
		$checkout      = 'unknown';
		if ( $checkout_page > 0 ) {
			$content  = (string) get_post_field( 'post_content', $checkout_page );
			$checkout = has_block( 'woocommerce/checkout', $content ) ? 'block' : ( false !== strpos( $content, '[woocommerce_checkout' ) ? 'shortcode' : 'other' );
		}

		$multilingual = 'none';
		if ( defined( 'ICL_SITEPRESS_VERSION' ) ) {
			$multilingual = 'WPML ' . ICL_SITEPRESS_VERSION;
		} elseif ( defined( 'POLYLANG_VERSION' ) ) {
			$multilingual = 'Polylang ' . POLYLANG_VERSION;
		}

		return array(
			'Plugin'         => array(
				'Name'        => 'Prevel Product Feed for WooCommerce',
				'Version'     => PRPF_VERSION,
				'Updates'     => PRPF_Settings::get( 'enabled' ) ? (string) PRPF_Settings::get( 'schedule' ) : 'off',
				'Feed status' => (string) PRPF_Generator::state()['status'],
				'Trigger'     => '' !== PRPF_Generator::state()['trigger'] ? (string) PRPF_Generator::state()['trigger'] : 'none',
				'Feed items'  => isset( PRPF_Generator::state()['last_good']['items'] ) ? (string) PRPF_Generator::state()['last_good']['items'] : '0',
				'Feed error'  => '' !== PRPF_Generator::state()['error'] ? PRPF_Generator::state()['error'] : 'none',
			),
			'Environment'    => array(
				'Site'               => (string) wp_parse_url( home_url(), PHP_URL_HOST ),
				'WordPress'          => (string) $wp_version,
				'WooCommerce'        => defined( 'WC_VERSION' ) ? WC_VERSION : 'not active',
				'PHP'                => PHP_VERSION,
				'Database'           => method_exists( $wpdb, 'db_server_info' ) ? (string) $wpdb->db_server_info() : (string) $wpdb->db_version(),
				'Server'             => isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : 'unknown',
				'Memory limit'       => (string) ini_get( 'memory_limit' ),
				'WP memory limit'    => defined( 'WP_MEMORY_LIMIT' ) ? WP_MEMORY_LIMIT : 'unknown',
				'Max execution time' => (string) ini_get( 'max_execution_time' ),
				'Multisite'          => is_multisite() ? 'yes' : 'no',
				'Object cache'       => wp_using_ext_object_cache() ? 'persistent' : 'none',
				'WP-Cron'            => ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) ? 'disabled' : 'enabled',
				'Debug mode'         => ( defined( 'WP_DEBUG' ) && WP_DEBUG ) ? 'on' : 'off',
				'Locale'             => get_locale(),
				'Multilingual'       => $multilingual,
				'Currency'           => function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'unknown',
				'HPOS'               => $hpos,
				'Checkout page'      => $checkout,
			),
			'Theme'          => array(
				'Theme'        => $theme->get( 'Name' ) . ' ' . $theme->get( 'Version' ),
				'Parent theme' => $parent ? $parent->get( 'Name' ) . ' ' . $parent->get( 'Version' ) : 'none',
				'Block theme'  => ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) ? 'yes' : 'no',
			),
			'Active plugins' => $plugins,
		);
	}

	/**
	 * Report as copyable plain text.
	 *
	 * @return string
	 */
	public static function as_text() {
		$lines = array();
		foreach ( self::collect() as $group => $rows ) {
			$lines[] = '### ' . $group;
			foreach ( $rows as $label => $value ) {
				$lines[] = $label . ': ' . $value;
			}
			$lines[] = '';
		}
		return implode( "\n", $lines );
	}
}
