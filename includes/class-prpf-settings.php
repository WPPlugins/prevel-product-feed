<?php
/**
 * Settings storage. One option, one sanitize callback, defaults in one place.
 *
 * @package PrevelProductFeed
 */

defined( 'ABSPATH' ) || exit;

/**
 * Settings.
 */
final class PRPF_Settings {

	const OPTION = 'prpf_settings';
	const GROUP  = 'prpf_settings_group';

	/**
	 * Defaults. Every key the plugin reads must be here.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'enabled'              => true,
			'channel_google'       => true,
			'channel_meta'         => true,
			'channel_tiktok'       => false,
			'channel_pinterest'    => false,
			'channel_bing'         => false,
			'schedule'             => 'daily',
			'exclude_out_of_stock' => false,
			'exclude_categories'   => array(),
			'condition'            => 'new',
			'brand_attribute'      => '',
			'brand_fixed'          => '',
			'color_attribute'      => '',
			'size_attribute'       => '',
			'notify_email'         => true,
			'delete_on_uninstall'  => false,
		);
	}

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function register() {
		add_action( 'admin_init', array( __CLASS__, 'register_setting' ) );
	}

	/**
	 * Register the option with WordPress.
	 *
	 * @return void
	 */
	public static function register_setting() {
		register_setting(
			self::GROUP,
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => self::defaults(),
			)
		);
	}

	/**
	 * All settings merged with defaults.
	 *
	 * @return array
	 */
	public static function all() {
		return wp_parse_args( (array) get_option( self::OPTION, array() ), self::defaults() );
	}

	/**
	 * Read one setting.
	 *
	 * @param string $key Key from defaults().
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Product attribute taxonomies as slug => label (for brand, colour and size).
	 *
	 * @return array<string, string>
	 */
	public static function attribute_choices() {
		$choices = array();
		if ( function_exists( 'wc_get_attribute_taxonomies' ) ) {
			foreach ( wc_get_attribute_taxonomies() as $attribute ) {
				$choices[ 'pa_' . $attribute->attribute_name ] = $attribute->attribute_label;
			}
		}
		return $choices;
	}

	/**
	 * Sanitize the whole option.
	 *
	 * @param mixed $input Raw input.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$input      = is_array( $input ) ? $input : array();
		$attributes = array_keys( self::attribute_choices() );
		$pick       = static function ( $key, array $allowed, $fallback ) use ( $input ) {
			return ( isset( $input[ $key ] ) && in_array( (string) $input[ $key ], $allowed, true ) ) ? (string) $input[ $key ] : $fallback;
		};

		// A missing checkbox means "off" only when the settings form sent the data; a partial
		// update from code keeps the stored value.
		$from_form = ! empty( $input['_form'] );
		$current   = self::all();
		$flag      = static function ( $key ) use ( $input, $from_form, $current ) {
			if ( array_key_exists( $key, $input ) ) {
				return ! empty( $input[ $key ] );
			}
			return $from_form ? false : (bool) $current[ $key ];
		};

		$categories = array();
		if ( isset( $input['exclude_categories'] ) && is_array( $input['exclude_categories'] ) ) {
			$categories = array_values( array_filter( array_map( 'absint', $input['exclude_categories'] ) ) );
		} elseif ( ! $from_form ) {
			$categories = (array) $current['exclude_categories'];
		}

		$google    = $flag( 'channel_google' );
		$meta      = $flag( 'channel_meta' );
		$tiktok    = $flag( 'channel_tiktok' );
		$pinterest = $flag( 'channel_pinterest' );
		$bing      = $flag( 'channel_bing' );
		if ( ! $google && ! $meta && ! $tiktok && ! $pinterest && ! $bing ) {
			$google = true; // At least one feed.
		}

		return array(
			'enabled'              => $flag( 'enabled' ),
			'channel_google'       => $google,
			'channel_meta'         => $meta,
			'channel_tiktok'       => $tiktok,
			'channel_pinterest'    => $pinterest,
			'channel_bing'         => $bing,
			'schedule'             => $pick( 'schedule', array( 'hourly', 'twicedaily', 'daily' ), 'daily' ),
			'exclude_out_of_stock' => $flag( 'exclude_out_of_stock' ),
			'exclude_categories'   => $categories,
			'condition'            => $pick( 'condition', array( 'new', 'refurbished', 'used' ), 'new' ),
			'brand_attribute'      => $pick( 'brand_attribute', $attributes, '' ),
			'brand_fixed'          => isset( $input['brand_fixed'] ) ? sanitize_text_field( (string) $input['brand_fixed'] ) : '',
			'color_attribute'      => $pick( 'color_attribute', $attributes, '' ),
			'size_attribute'       => $pick( 'size_attribute', $attributes, '' ),
			'notify_email'         => $flag( 'notify_email' ),
			'delete_on_uninstall'  => $flag( 'delete_on_uninstall' ),
		);
	}
}
