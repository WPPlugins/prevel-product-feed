<?php
/**
 * Items for the channels that read the same RSS 2.0 file with the g: namespace
 * as Google: Meta, TikTok, Pinterest and Microsoft (Bing). Each differs from
 * Google in only a few values, so its item is derived from the Google item
 * instead of reading the product again.
 *
 * Kept free of WooCommerce calls (the product object is only passed on to the
 * filter) so the rules can be checked by plain PHP unit tests.
 *
 * @package PrevelProductFeed
 */

defined( 'ABSPATH' ) || exit;

/**
 * Channel item builder.
 */
final class PRPF_Channel_Item {

	/**
	 * Channels derived from the Google item.
	 */
	const DERIVED = array( 'meta', 'tiktok', 'pinterest', 'bing' );

	/**
	 * Fields of one channel from the Google fields.
	 *
	 * @param string     $channel meta|tiktok|pinterest|bing.
	 * @param array      $google  Google item fields.
	 * @param WC_Product $item    Product or variation (passed to the filter only).
	 * @return array{fields: array<string, mixed>, warnings: array<int, string>}
	 */
	public static function convert( $channel, array $google, $item ) {
		switch ( $channel ) {
			case 'meta':
				$out = self::meta( $google );
				break;
			case 'tiktok':
				$out = self::tiktok( $google );
				break;
			case 'pinterest':
				$out = self::pinterest( $google );
				break;
			case 'bing':
				$out = self::bing( $google );
				break;
			default:
				$out = array(
					'fields'   => $google,
					'warnings' => array(),
				);
		}

		/**
		 * Filter one item of a channel before it is written. Hook names:
		 * prpf_meta_item, prpf_tiktok_item, prpf_pinterest_item, prpf_bing_item.
		 *
		 * @param array      $fields Item fields (element name => value or list of values).
		 * @param WC_Product $item   Product or variation.
		 */
		$out['fields'] = (array) apply_filters( 'prpf_' . $channel . '_item', $out['fields'], $item );

		return $out;
	}

	/**
	 * Meta (Facebook and Instagram): availability with spaces; an item needs a brand or a GTIN.
	 *
	 * @param array $google Google fields.
	 * @return array{fields: array<string, mixed>, warnings: array<int, string>}
	 */
	private static function meta( array $google ) {
		$fields                   = $google;
		$warnings                 = array();
		$fields['g:availability'] = self::availability(
			$google,
			array(
				'in_stock'     => 'in stock',
				'out_of_stock' => 'out of stock',
				'backorder'    => 'available for order',
			)
		);
		if ( empty( $google['g:brand'] ) && empty( $google['g:gtin'] ) ) {
			$warnings[] = 'meta_needs_brand';
		}
		return array(
			'fields'   => $fields,
			'warnings' => $warnings,
		);
	}

	/**
	 * TikTok catalog: the product ID is sku_id (id is kept for Google-format
	 * importers), brand is required, images must be JPG or PNG, the category
	 * path is read up to three levels.
	 *
	 * @param array $google Google fields.
	 * @return array{fields: array<string, mixed>, warnings: array<int, string>}
	 */
	private static function tiktok( array $google ) {
		$warnings = array();
		$fields   = array();
		foreach ( $google as $name => $value ) {
			$fields[ $name ] = $value;
			if ( 'g:id' === $name ) {
				$fields['g:sku_id'] = $value;
			}
		}
		$fields['g:availability'] = self::availability(
			$google,
			array(
				'in_stock'     => 'in stock',
				'out_of_stock' => 'out of stock',
				'backorder'    => 'available for order',
			)
		);
		if ( empty( $google['g:brand'] ) ) {
			$warnings[] = 'tiktok_needs_brand';
		}
		if ( isset( $google['g:image_link'] ) && ! self::is_jpg_or_png( (string) $google['g:image_link'] ) ) {
			$warnings[] = 'tiktok_image_format';
		}
		if ( isset( $google['g:additional_image_link'] ) ) {
			$extra = array_values( array_filter( (array) $google['g:additional_image_link'], array( __CLASS__, 'is_jpg_or_png' ) ) );
			if ( empty( $extra ) ) {
				unset( $fields['g:additional_image_link'] );
			} else {
				$fields['g:additional_image_link'] = $extra;
			}
		}
		if ( isset( $google['g:product_type'] ) ) {
			$fields['g:product_type'] = self::levels( (string) $google['g:product_type'], 3 );
		}
		return array(
			'fields'   => $fields,
			'warnings' => $warnings,
		);
	}

	/**
	 * Pinterest catalog: availability is "in stock", "out of stock" or "preorder";
	 * the category path is read up to five levels.
	 *
	 * @param array $google Google fields.
	 * @return array{fields: array<string, mixed>, warnings: array<int, string>}
	 */
	private static function pinterest( array $google ) {
		$fields                   = $google;
		$fields['g:availability'] = self::availability( $google, self::three_values() );
		if ( isset( $google['g:product_type'] ) ) {
			$fields['g:product_type'] = self::levels( (string) $google['g:product_type'], 5 );
		}
		return array(
			'fields'   => $fields,
			'warnings' => array(),
		);
	}

	/**
	 * Microsoft Merchant Center (Bing): reads the Google file; availability is
	 * "in stock", "out of stock" or "preorder".
	 *
	 * @param array $google Google fields.
	 * @return array{fields: array<string, mixed>, warnings: array<int, string>}
	 */
	private static function bing( array $google ) {
		$fields                   = $google;
		$fields['g:availability'] = self::availability( $google, self::three_values() );
		return array(
			'fields'   => $fields,
			'warnings' => array(),
		);
	}

	/**
	 * Channels without a backorder value: a backorder can be ordered now and
	 * ships later, which is what "preorder" says to the shopper.
	 *
	 * @return array<string, string>
	 */
	private static function three_values() {
		return array(
			'in_stock'     => 'in stock',
			'out_of_stock' => 'out of stock',
			'backorder'    => 'preorder',
		);
	}

	/**
	 * Map the Google availability value.
	 *
	 * @param array                 $google Google fields.
	 * @param array<string, string> $map    Google value => channel value.
	 * @return string
	 */
	private static function availability( array $google, array $map ) {
		$value = isset( $google['g:availability'] ) ? (string) $google['g:availability'] : '';
		return isset( $map[ $value ] ) ? $map[ $value ] : $map['in_stock'];
	}

	/**
	 * Keep the first levels of a "A > B > C" category path.
	 *
	 * @param string $path   Path.
	 * @param int    $levels Levels to keep.
	 * @return string
	 */
	public static function levels( $path, $levels ) {
		$parts = explode( ' > ', $path );
		return implode( ' > ', array_slice( $parts, 0, $levels ) );
	}

	/**
	 * Image URL ends in .jpg, .jpeg or .png (query string ignored).
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	public static function is_jpg_or_png( $url ) {
		$path = (string) wp_parse_url( (string) $url, PHP_URL_PATH );
		return 1 === preg_match( '/\.(jpe?g|png)$/i', $path );
	}
}
