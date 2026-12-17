<?php
/**
 * Plugin Name:          Prevel Product Feed for WooCommerce
 * Plugin URI:           https://getprevel.com/plugins/prevel-product-feed/
 * Description:          Reliable product feeds for Google Merchant Center, Meta, TikTok, Pinterest and Microsoft (Bing). Built in small batches so large catalogs never take the store down.
 * Version:              1.0.4
 * Requires at least:    6.7
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * WC requires at least: 9.8
 * WC tested up to:      11.4
 * Author:               Prevel
 * Author URI:           https://getprevel.com/
 * License:              GPLv2 or later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          prevel-product-feed
 * Domain Path:          /languages
 *
 * @package PrevelProductFeed
 */

defined( 'ABSPATH' ) || exit;

define( 'PRPF_VERSION', '1.0.4' );
define( 'PRPF_FILE', __FILE__ );
define( 'PRPF_DIR', plugin_dir_path( __FILE__ ) );
define( 'PRPF_URL', plugin_dir_url( __FILE__ ) );
define( 'PRPF_MIN_PHP', '7.4' );
define( 'PRPF_MIN_WP', '6.7' );
define( 'PRPF_MIN_WC', '9.8' );

require_once PRPF_DIR . 'includes/class-prpf-requirements.php';

/*
 * Declare WooCommerce feature compatibility before WooCommerce initialises.
 * Order data is read and written only through WC CRUD (HPOS safe).
 */
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', PRPF_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', PRPF_FILE, true );
		}
	}
);

// Bundled translations (languages/). Language packs from translate.wordpress.org take priority when installed.
add_action(
	'init',
	static function () {
		load_plugin_textdomain( 'prevel-product-feed', false, dirname( plugin_basename( PRPF_FILE ) ) . '/languages' ); // phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound -- Bundled translations.
	},
	1
);

add_action(
	'plugins_loaded',
	static function () {
		$missing = PRPF_Requirements::check();
		if ( ! empty( $missing ) ) {
			PRPF_Requirements::show_notice( $missing );
			return;
		}
		require_once PRPF_DIR . 'includes/class-prpf-plugin.php';
		PRPF_Plugin::boot();
	},
	20
);

/*
 * Deactivation stops our scheduled work. Data and the published feed stay;
 * they are removed only on uninstall, and only if the administrator asked for it.
 */
register_deactivation_hook(
	__FILE__,
	static function () {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( 'prpf_feed_scheduled', array(), 'prevel-product-feed' );
			as_unschedule_all_actions( 'prpf_feed_batch', null, 'prevel-product-feed' );
		}
	}
);
