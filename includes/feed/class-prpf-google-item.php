<?php
/**
 * Turns one WooCommerce product (simple product or variation) into the fields
 * of a Google Merchant Center item, or into a reason why it was left out.
 *
 * Reads products only through the WooCommerce product API.
 *
 * @package PrevelProductFeed
 */

defined( 'ABSPATH' ) || exit;

/**
 * Google item builder.
 */
final class PRPF_Google_Item {

	const MAX_TITLE       = 150;
	const MAX_DESCRIPTION = 5000;
	const MAX_IMAGES      = 10;

	/**
	 * Settings snapshot for this run.
	 *
	 * @var array
	 */
	private $settings;

	/**
	 * Currency code for this run.
	 *
	 * @var string
	 */
	private $currency;

	/**
	 * Constructor.
	 *
	 * @param array  $settings Settings (PRPF_Settings::all()).
	 * @param string $currency ISO 4217 code.
	 */
	public function __construct( array $settings, $currency ) {
		$this->settings = $settings;
		$this->currency = $currency;
	}

	/**
	 * Items for one parent product: one item for a simple product, one per
	 * enabled variation for a variable product.
	 *
	 * @param WC_Product $product Parent product.
	 * @return array{items: array<int, array{fields: array<string, mixed>, product: WC_Product}>, skipped: array<string, int>, warnings: array<string, int>}
	 */
	public function for_product( $product ) {
		$out = array(
			'items'    => array(),
			'skipped'  => array(),
			'warnings' => array(),
		);

		$reason = $this->parent_skip_reason( $product );
		if ( '' !== $reason ) {
			$out['skipped'][ $reason ] = 1;
			return $out;
		}

		$candidates = array();
		if ( $product->is_type( 'variable' ) ) {
			foreach ( $product->get_children() as $child_id ) {
				$variation = wc_get_product( $child_id );
				// Disabled variations are stored as private posts.
				if ( $variation instanceof WC_Product_Variation && 'publish' === $variation->get_status() ) {
					$candidates[] = $variation;
				}
			}
			if ( empty( $candidates ) ) {
				$out['skipped']['no_variations'] = 1;
				return $out;
			}
		} else {
			$candidates[] = $product;
		}

		foreach ( $candidates as $item_product ) {
			$built = $this->build( $item_product, $product );
			if ( is_string( $built ) ) {
				$out['skipped'][ $built ] = isset( $out['skipped'][ $built ] ) ? $out['skipped'][ $built ] + 1 : 1;
				continue;
			}
			foreach ( $built['warnings'] as $warning ) {
				$out['warnings'][ $warning ] = isset( $out['warnings'][ $warning ] ) ? $out['warnings'][ $warning ] + 1 : 1;
			}
			$out['items'][] = array(
				'fields'  => $built['fields'],
				'product' => $item_product,
			);
		}

		return $out;
	}

	/**
	 * Why a whole parent product is left out ('' when it is not).
	 *
	 * @param WC_Product $product Product.
	 * @return string
	 */
	private function parent_skip_reason( $product ) {
		if ( 'publish' !== $product->get_status() || '' !== (string) get_post_field( 'post_password', $product->get_id() ) ) {
			return 'not_public';
		}
		if ( 'hidden' === $product->get_catalog_visibility() ) {
			return 'hidden';
		}
		$excluded = array_map( 'intval', (array) $this->settings['exclude_categories'] );
		if ( ! empty( $excluded ) && array_intersect( $excluded, array_map( 'intval', $product->get_category_ids() ) ) ) {
			return 'category_excluded';
		}
		return '';
	}

	/**
	 * Build one item.
	 *
	 * @param WC_Product $item   Simple product or variation.
	 * @param WC_Product $main   Parent product (same object for simple products).
	 * @return string|array{fields: array<string, mixed>, warnings: array<int, string>} Skip reason or item.
	 */
	private function build( $item, $main ) {
		$warnings = array();
		$stock    = $item->get_stock_status();

		if ( 'outofstock' === $stock && ! empty( $this->settings['exclude_out_of_stock'] ) ) {
			return 'out_of_stock_excluded';
		}

		$regular = (string) $item->get_regular_price();
		if ( '' === $regular || (float) $regular <= 0 ) {
			return 'no_price';
		}

		$images = $this->images( $item, $main );
		if ( empty( $images ) ) {
			return 'no_image';
		}

		$fields = array(
			'g:id'         => (string) $item->get_id(),
			'g:title'      => self::clip( self::plain( $item->get_name() ), self::MAX_TITLE ),
			'g:link'       => $item->get_permalink(),
			'g:image_link' => array_shift( $images ),
		);

		if ( ! empty( $images ) ) {
			$fields['g:additional_image_link'] = $images;
		}

		$description = self::plain( $this->description( $item, $main ) );
		if ( '' === $description ) {
			$description = $fields['g:title'];
			$warnings[]  = 'description_from_title';
		}
		$fields['g:description'] = self::clip( $description, self::MAX_DESCRIPTION );

		$fields['g:availability'] = 'instock' === $stock ? 'in_stock' : ( 'onbackorder' === $stock ? 'backorder' : 'out_of_stock' );
		if ( 'onbackorder' === $stock ) {
			$warnings[] = 'backorder_without_date';
		}

		$fields['g:price'] = $this->money( $item, $regular );
		if ( $item->is_on_sale( 'edit' ) && '' !== (string) $item->get_sale_price() ) {
			$fields['g:sale_price'] = $this->money( $item, (string) $item->get_sale_price() );
			$from                   = $item->get_date_on_sale_from();
			$to                     = $item->get_date_on_sale_to();
			if ( $from && $to ) {
				$fields['g:sale_price_effective_date'] = $from->format( DATE_ATOM ) . '/' . $to->format( DATE_ATOM );
			}
		}

		$fields['g:condition'] = (string) $this->settings['condition'];

		$brand = $this->brand( $item, $main );
		if ( '' !== $brand ) {
			$fields['g:brand'] = self::clip( $brand, 70 );
		} else {
			$warnings[] = 'missing_brand';
		}

		$gtin = preg_replace( '/[^0-9]/', '', (string) $item->get_global_unique_id() );
		if ( '' === $gtin && $item !== $main ) {
			$gtin = preg_replace( '/[^0-9]/', '', (string) $main->get_global_unique_id() );
		}
		if ( '' !== $gtin && in_array( strlen( $gtin ), array( 8, 12, 13, 14 ), true ) ) {
			$fields['g:gtin'] = $gtin;
		} else {
			$warnings[] = 'missing_gtin';
		}

		$type = $this->product_type( $main );
		if ( '' !== $type ) {
			$fields['g:product_type'] = self::clip( $type, 750 );
		}

		if ( $item !== $main ) {
			$fields['g:item_group_id'] = (string) $main->get_id();
			foreach ( array( 'color', 'size' ) as $kind ) {
				$value = $this->variation_attribute( $item, $kind );
				if ( '' !== $value ) {
					$fields[ 'g:' . $kind ] = self::clip( $value, 100 );
				}
			}
		}

		$weight = (string) $item->get_weight();
		if ( '' !== $weight && (float) $weight > 0 ) {
			// Google accepts kg, g, lb, oz; WooCommerce stores "lbs".
			$unit                        = (string) get_option( 'woocommerce_weight_unit', 'kg' );
			$fields['g:shipping_weight'] = wc_format_decimal( $weight ) . ' ' . ( 'lbs' === $unit ? 'lb' : $unit );
		}

		/**
		 * Filter one Google item before it is written.
		 *
		 * @param array      $fields Item fields (element name => value or list of values).
		 * @param WC_Product $item   Product or variation.
		 */
		$fields = (array) apply_filters( 'prpf_google_item', $fields, $item );

		return array(
			'fields'   => $fields,
			'warnings' => $warnings,
		);
	}

	/**
	 * Price as Google wants it: dot decimal, no thousands separator, currency code.
	 * Tax follows the shop's "Display prices in the shop" setting.
	 *
	 * @param WC_Product $item  Product.
	 * @param string     $price Raw price.
	 * @return string
	 */
	private function money( $item, $price ) {
		$shown = wc_get_price_to_display( $item, array( 'price' => (float) $price ) );
		return number_format( (float) $shown, wc_get_price_decimals(), '.', '' ) . ' ' . $this->currency;
	}

	/**
	 * Image URLs: own image first, then gallery (variations fall back to the parent).
	 *
	 * @param WC_Product $item   Product.
	 * @param WC_Product $main   Parent.
	 * @return array<int, string>
	 */
	private function images( $item, $main ) {
		$ids = array();
		if ( $item->get_image_id() ) {
			$ids[] = (int) $item->get_image_id();
		}
		if ( $main->get_image_id() ) {
			$ids[] = (int) $main->get_image_id();
		}
		foreach ( $main->get_gallery_image_ids() as $gallery_id ) {
			$ids[] = (int) $gallery_id;
		}

		$urls = array();
		foreach ( array_unique( $ids ) as $id ) {
			$url = wp_get_attachment_image_url( $id, 'full' );
			if ( $url ) {
				$urls[] = $url;
			}
			if ( count( $urls ) > self::MAX_IMAGES ) {
				break;
			}
		}
		return $urls;
	}

	/**
	 * Description: variation description, then product description, then short description.
	 *
	 * @param WC_Product $item   Product.
	 * @param WC_Product $main   Parent.
	 * @return string
	 */
	private function description( $item, $main ) {
		foreach ( array( $item->get_description(), $main->get_description(), $main->get_short_description() ) as $text ) {
			if ( '' !== trim( (string) $text ) ) {
				return (string) $text;
			}
		}
		return '';
	}

	/**
	 * Brand: WooCommerce Brands term, then the chosen attribute, then the fixed brand.
	 *
	 * @param WC_Product $item   Product.
	 * @param WC_Product $main   Parent.
	 * @return string
	 */
	private function brand( $item, $main ) {
		if ( taxonomy_exists( 'product_brand' ) ) {
			$terms = get_the_terms( $main->get_id(), 'product_brand' );
			if ( is_array( $terms ) && ! empty( $terms ) ) {
				return self::plain( $terms[0]->name );
			}
		}
		$attribute = (string) $this->settings['brand_attribute'];
		if ( '' !== $attribute ) {
			$value = $item->get_attribute( $attribute );
			if ( '' === $value && $item !== $main ) {
				$value = $main->get_attribute( $attribute );
			}
			if ( '' !== $value ) {
				return self::plain( $value );
			}
		}
		return self::plain( (string) $this->settings['brand_fixed'] );
	}

	/**
	 * Category path of the product's first category, e.g. "Home > Kitchen > Cups".
	 *
	 * @param WC_Product $main   Parent product.
	 * @return string
	 */
	private function product_type( $main ) {
		$ids = $main->get_category_ids();
		if ( empty( $ids ) ) {
			return '';
		}
		$names = array();
		$term  = get_term( (int) $ids[0], 'product_cat' );
		$guard = 0;
		while ( $term instanceof WP_Term && $guard < 10 ) {
			array_unshift( $names, self::plain( $term->name ) );
			$term = $term->parent ? get_term( $term->parent, 'product_cat' ) : null;
			++$guard;
		}
		return implode( ' > ', $names );
	}

	/**
	 * Colour or size of a variation from the attribute chosen in settings,
	 * or from an attribute whose name looks like it.
	 *
	 * @param WC_Product $variation Variation.
	 * @param string     $kind      color|size.
	 * @return string
	 */
	private function variation_attribute( $variation, $kind ) {
		$chosen = (string) $this->settings[ $kind . '_attribute' ];
		$names  = '' !== $chosen ? array( $chosen ) : ( 'color' === $kind ? array( 'color', 'colour', 'renk' ) : array( 'size', 'beden', 'boyut' ) );

		foreach ( $variation->get_attributes() as $key => $value ) {
			$bare = preg_replace( '/^(attribute_)?(pa_)?/', '', (string) $key );
			if ( in_array( $bare, $names, true ) || in_array( (string) $key, $names, true ) ) {
				if ( taxonomy_exists( (string) $key ) ) {
					$term = get_term_by( 'slug', (string) $value, (string) $key );
					return $term ? self::plain( $term->name ) : self::plain( (string) $value );
				}
				return self::plain( (string) $value );
			}
		}
		return '';
	}

	/**
	 * Plain text: no shortcodes, tags or repeated whitespace.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function plain( $text ) {
		$text = strip_shortcodes( (string) $text );
		$text = wp_strip_all_tags( $text, true );
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
	}

	/**
	 * Cut to a maximum number of characters without breaking a multibyte character.
	 *
	 * @param string $text  Text.
	 * @param int    $limit Characters.
	 * @return string
	 */
	public static function clip( $text, $limit ) {
		if ( function_exists( 'mb_strlen' ) && mb_strlen( $text, 'UTF-8' ) > $limit ) {
			return rtrim( mb_substr( $text, 0, $limit - 1, 'UTF-8' ) ) . '…';
		}
		return $text;
	}
}
