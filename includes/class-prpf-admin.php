<?php
/**
 * Admin screen. One top-level menu with the plugin's own name (no shared
 * "Prevel" menu), assets loaded only on our own screen.
 *
 * @package PrevelProductFeed
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin page.
 */
final class PRPF_Admin {

	const SLUG       = 'prevel-product-feed';
	const CAPABILITY = 'manage_woocommerce';

	/**
	 * Screen hook suffix returned by add_menu_page().
	 *
	 * @var string
	 */
	private static $hook = '';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function register() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_prpf_generate', array( __CLASS__, 'generate' ) );
		add_action( 'admin_post_prpf_clear_error', array( __CLASS__, 'clear_error' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( PRPF_FILE ), array( __CLASS__, 'action_links' ) );
		// Shop managers can open the settings screen, so they must be able to save it too.
		add_filter( 'option_page_capability_' . PRPF_Settings::GROUP, array( __CLASS__, 'capability' ) );
		add_action( 'check_admin_referer', array( __CLASS__, 'settings_nonce' ), 10, 2 );
	}

	/**
	 * Capability needed to save the settings form.
	 *
	 * @return string
	 */
	public static function capability() {
		return self::CAPABILITY;
	}

	/**
	 * The settings form posts to options.php. When its nonce has expired, show our message
	 * instead of WordPress' generic one, so a save never fails without saying why.
	 *
	 * @param string    $action Nonce action.
	 * @param false|int $result Nonce check result.
	 * @return void
	 */
	public static function settings_nonce( $action, $result ) {
		if ( PRPF_Settings::GROUP . '-options' === $action && false === $result ) {
			self::expired( 'settings' );
		}
	}

	/**
	 * Stop with a clear message when a form or link nonce has expired.
	 *
	 * @param string $tab Tab to link back to.
	 * @return void
	 */
	private static function expired( $tab ) {
		wp_die(
			'<p>' . esc_html__( 'This page has expired. Reload and try again.', 'prevel-product-feed' ) . '</p>'
			. '<p><a href="' . esc_url( self::url( $tab ) ) . '">' . esc_html__( 'Back to Product Feed', 'prevel-product-feed' ) . '</a></p>',
			esc_html__( 'This page has expired', 'prevel-product-feed' ),
			array( 'response' => 403 )
		);
	}

	/**
	 * Menu entry.
	 *
	 * @return void
	 */
	public static function menu() {
		self::$hook = (string) add_menu_page(
			__( 'Prevel Product Feed', 'prevel-product-feed' ),
			__( 'Product Feed', 'prevel-product-feed' ),
			self::CAPABILITY,
			self::SLUG,
			array( __CLASS__, 'render' ),
			self::menu_icon(),
			58
		);
	}

	/**
	 * Monochrome menu icon (letter mark). WordPress recolours it per admin scheme.
	 *
	 * @return string
	 */
	private static function menu_icon() {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path fill="black" fill-rule="evenodd" d="M5 3h6a5 5 0 0 1 0 10H8v4H5zm3 3v4h3a2 2 0 0 0 0-4z"/></svg>';
		return 'data:image/svg+xml;base64,' . base64_encode( $svg ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- SVG data URI for the menu icon.
	}

	/**
	 * Load kit assets on our screen only.
	 *
	 * @param string $hook Current screen hook.
	 * @return void
	 */
	public static function assets( $hook ) {
		if ( $hook !== self::$hook ) {
			return;
		}
		wp_enqueue_style( 'prpf-kit', PRPF_URL . 'assets/ui/kit.css', array(), PRPF_VERSION );
		wp_enqueue_script( 'prpf-kit', PRPF_URL . 'assets/ui/kit.js', array(), PRPF_VERSION, true );
	}

	/**
	 * "Settings" link on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url( 'settings' ) ) . '">' . esc_html__( 'Settings', 'prevel-product-feed' ) . '</a>' );
		return $links;
	}

	/**
	 * URL of a tab.
	 *
	 * @param string $tab  Tab.
	 * @param array  $args Extra query args.
	 * @return string
	 */
	private static function url( $tab = 'overview', array $args = array() ) {
		return add_query_arg(
			array_merge(
				array(
					'page' => self::SLUG,
					'tab'  => $tab,
				),
				$args
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Check capability and nonce for an admin-post action.
	 *
	 * @param string $action Nonce action.
	 * @param string $tab    Tab to link back to when the nonce has expired.
	 * @return void
	 */
	private static function verify( $action, $tab = 'overview' ) {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'prevel-product-feed' ), 403 );
		}
		$nonce = isset( $_REQUEST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, $action ) ) {
			self::expired( $tab );
		}
	}

	/**
	 * "Generate now".
	 *
	 * @return void
	 */
	public static function generate() {
		self::verify( 'prpf_generate' );
		$started = PRPF_Plugin::guard(
			static function () {
				return PRPF_Generator::start_now();
			},
			true
		);
		wp_safe_redirect( self::url( 'overview', array( 'prpf_msg' => $started ? 'started' : 'busy' ) ) );
		exit;
	}

	/**
	 * Clear the stored error after the administrator has read it.
	 *
	 * @return void
	 */
	public static function clear_error() {
		self::verify( 'prpf_clear_error' );
		delete_option( PRPF_Plugin::OPTION_ERROR );
		wp_safe_redirect( self::url() );
		exit;
	}

	/**
	 * Tabs: key => label.
	 *
	 * @return array
	 */
	private static function tabs() {
		return array(
			'overview' => __( 'Feed', 'prevel-product-feed' ),
			'settings' => __( 'Settings', 'prevel-product-feed' ),
			'status'   => __( 'Status', 'prevel-product-feed' ),
		);
	}

	/**
	 * Page.
	 *
	 * @return void
	 */
	public static function render() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'prevel-product-feed' ), 403 );
		}

		$tabs = self::tabs();
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'overview'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation.
		$tab  = isset( $tabs[ $tab ] ) ? $tab : 'overview';
		$kses = PRPF_UI::allowed_html();

		echo '<div class="wrap prpf-app">';

		echo '<header class="prpf-header"><h1 class="prpf-header__title">' . esc_html__( 'Prevel Product Feed', 'prevel-product-feed' )
			. ' <span class="prpf-header__version">' . esc_html( 'v' . PRPF_VERSION ) . '</span></h1>'
			. '<nav class="prpf-header__links" aria-label="' . esc_attr__( 'Help', 'prevel-product-feed' ) . '">'
			. '<a href="https://getprevel.com/docs/prevel-product-feed/" target="_blank" rel="noopener">' . esc_html__( 'Documentation', 'prevel-product-feed' ) . '</a>'
			. '<a href="https://wordpress.org/support/plugin/prevel-product-feed/" target="_blank" rel="noopener">' . esc_html__( 'Support', 'prevel-product-feed' ) . '</a>'
			. '</nav></header>';

		echo '<nav class="prpf-tabs" aria-label="' . esc_attr__( 'Sections', 'prevel-product-feed' ) . '">';
		foreach ( $tabs as $key => $label ) {
			echo '<a href="' . esc_url( self::url( $key ) ) . '"' . ( $key === $tab ? ' aria-current="page"' : '' ) . '>' . esc_html( $label ) . '</a>';
		}
		echo '</nav>';

		// WordPress places admin notices right after this marker.
		echo '<hr class="wp-header-end">';

		echo '<div class="prpf-body"><div class="prpf-stack">';

		$error = get_option( PRPF_Plugin::OPTION_ERROR );
		if ( is_array( $error ) && ! empty( $error['message'] ) ) {
			echo wp_kses( PRPF_UI::notice( __( 'Part of the plugin was switched off after an error. Your store kept working. Details are in WooCommerce > Status > Logs (source: prevel-product-feed).', 'prevel-product-feed' ), 'danger' ), $kses );
			echo wp_kses(
				PRPF_UI::button(
					array(
						'text'    => __( 'Mark as read', 'prevel-product-feed' ),
						'variant' => 'secondary',
						'url'     => wp_nonce_url( admin_url( 'admin-post.php?action=prpf_clear_error' ), 'prpf_clear_error' ),
					)
				),
				$kses
			);
		}

		switch ( $tab ) {
			case 'settings':
				self::render_settings( $kses );
				break;
			case 'status':
				self::render_status( $kses );
				break;
			default:
				self::render_overview( $kses );
		}

		echo '</div></div></div>';
	}

	/**
	 * "Generate now" form button.
	 *
	 * @param string $variant Button variant.
	 * @return string
	 */
	private static function generate_button( $variant = 'primary' ) {
		return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="prpf-inline-form">'
			. '<input type="hidden" name="action" value="prpf_generate">'
			. wp_nonce_field( 'prpf_generate', '_wpnonce', true, false )
			. PRPF_UI::button(
				array(
					'text'    => __( 'Generate now', 'prevel-product-feed' ),
					'variant' => $variant,
					'type'    => 'submit',
				)
			)
			. '</form>';
	}

	/**
	 * Human labels and advice for skip reasons and warnings.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	private static function issue_texts() {
		return array(
			'no_image'               => array( __( 'Left out: no image', 'prevel-product-feed' ), __( 'Google requires an image. Add a product image.', 'prevel-product-feed' ) ),
			'no_price'               => array( __( 'Left out: no price', 'prevel-product-feed' ), __( 'Set a regular price above zero.', 'prevel-product-feed' ) ),
			'hidden'                 => array( __( 'Left out: hidden in the shop', 'prevel-product-feed' ), __( 'Catalog visibility is "Hidden". Change it if the product should be advertised.', 'prevel-product-feed' ) ),
			'not_public'             => array( __( 'Left out: password protected', 'prevel-product-feed' ), __( 'Google cannot open password protected pages.', 'prevel-product-feed' ) ),
			'category_excluded'      => array( __( 'Left out: excluded category', 'prevel-product-feed' ), __( 'You excluded this category in Settings.', 'prevel-product-feed' ) ),
			'out_of_stock_excluded'  => array( __( 'Left out: out of stock', 'prevel-product-feed' ), __( 'You chose to leave out out-of-stock products in Settings.', 'prevel-product-feed' ) ),
			'no_variations'          => array( __( 'Left out: no enabled variations', 'prevel-product-feed' ), __( 'Enable at least one variation of the variable product.', 'prevel-product-feed' ) ),
			'missing_gtin'           => array( __( 'In feed, no GTIN', 'prevel-product-feed' ), __( 'Products with a GTIN (barcode) usually get more impressions. Fill "GTIN, UPC, EAN or ISBN" on the product Inventory tab.', 'prevel-product-feed' ) ),
			'missing_brand'          => array( __( 'In feed, no brand', 'prevel-product-feed' ), __( 'Use WooCommerce Brands, a brand attribute, or set a store-wide brand in Settings.', 'prevel-product-feed' ) ),
			'description_from_title' => array( __( 'In feed, title used as description', 'prevel-product-feed' ), __( 'The product has no description. Write one: it helps matching.', 'prevel-product-feed' ) ),
			'meta_needs_brand'       => array( __( 'Meta feed, no brand or GTIN', 'prevel-product-feed' ), __( 'Meta rejects items that have neither. Add a brand or a GTIN.', 'prevel-product-feed' ) ),
			'backorder_without_date' => array( __( 'In feed, backorder', 'prevel-product-feed' ), __( 'Google recommends an availability date for backorders. Pinterest and Microsoft show backorders as preorder.', 'prevel-product-feed' ) ),
			'tiktok_needs_brand'     => array( __( 'TikTok feed, no brand', 'prevel-product-feed' ), __( 'TikTok requires a brand. Use WooCommerce Brands, a brand attribute, or set a store-wide brand in Settings.', 'prevel-product-feed' ) ),
			'tiktok_image_format'    => array( __( 'TikTok feed, image not JPG or PNG', 'prevel-product-feed' ), __( 'TikTok reads JPG and PNG images only. Use a JPG or PNG main image for these products.', 'prevel-product-feed' ) ),
		);
	}

	/**
	 * Feed tab.
	 *
	 * @param array $kses Allowed HTML.
	 * @return void
	 */
	private static function render_overview( array $kses ) {
		$state = PRPF_Generator::state();
		$paths = PRPF_Generator::paths();
		$good  = $state['last_good'];
		$msg   = isset( $_GET['prpf_msg'] ) ? sanitize_key( wp_unslash( $_GET['prpf_msg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.

		if ( 'busy' === $msg ) {
			echo wp_kses( PRPF_UI::notice( __( 'The feed is already being updated. This page shows its progress.', 'prevel-product-feed' ), 'info' ), $kses );
		}

		if ( 'running' === $state['status'] ) {
			echo wp_kses(
				PRPF_UI::notice(
					sprintf(
						/* translators: 1: items written, 2: products read. */
						__( 'Updating in the background: %1$s items from %2$s products so far. Shopping channels keep reading the previous feed until this run finishes.', 'prevel-product-feed' ),
						number_format_i18n( (int) $state['items'] ),
						number_format_i18n( (int) $state['parents'] )
					),
					'info'
				),
				$kses
			);
		} elseif ( 'failed' === $state['status'] ) {
			echo wp_kses(
				PRPF_UI::notice(
					sprintf(
						/* translators: %s: reason. */
						__( 'The last update failed: %s Shopping channels keep reading the last good feed.', 'prevel-product-feed' ),
						$state['error']
					),
					'danger'
				),
				$kses
			);
		} elseif ( 'started' === $msg && 'done' === $state['status'] ) {
			echo wp_kses( PRPF_UI::notice( __( 'The feed is up to date.', 'prevel-product-feed' ), 'ok' ), $kses );
		}

		if ( empty( $good ) || ! PRPF_Generator::has_feed() ) {
			echo wp_kses(
				PRPF_UI::card(
					array(
						'title' => __( 'Your feeds', 'prevel-product-feed' ),
						'body'  => PRPF_UI::empty_state(
							__( 'No feed yet', 'prevel-product-feed' ),
							__( 'Create the feed once. After that it updates itself on the schedule you choose in Settings.', 'prevel-product-feed' ),
							'running' === $state['status'] ? '' : self::generate_button()
						),
					)
				),
				self::form_kses( $kses )
			);
			return;
		}

		$skipped  = array_sum( array_map( 'intval', (array) $good['skipped'] ) );
		$next     = function_exists( 'as_next_scheduled_action' ) ? as_next_scheduled_action( PRPF_Generator::HOOK_SCHEDULED, array(), PRPF_Generator::GROUP ) : false;
		$next_txt = is_int( $next ) && $next > 0
			? sprintf( /* translators: %s: time span. */ __( 'in %s', 'prevel-product-feed' ), human_time_diff( time(), $next ) )
			: __( 'Not scheduled', 'prevel-product-feed' );

		echo '<div class="prpf-grid">';
		echo wp_kses( PRPF_UI::stat( __( 'Items in feed', 'prevel-product-feed' ), number_format_i18n( (int) $good['items'] ), sprintf( /* translators: %s: number of products. */ __( 'from %s products', 'prevel-product-feed' ), number_format_i18n( (int) $good['parents'] ) ) ), $kses );
		echo wp_kses( PRPF_UI::stat( __( 'Left out', 'prevel-product-feed' ), number_format_i18n( $skipped ), __( 'see the list below', 'prevel-product-feed' ) ), $kses );
		echo wp_kses( PRPF_UI::stat( __( 'Last update', 'prevel-product-feed' ), sprintf( /* translators: %s: time span. */ __( '%s ago', 'prevel-product-feed' ), human_time_diff( (int) $good['finished'], time() ) ), sprintf( /* translators: %s: seconds. */ __( 'took %s s', 'prevel-product-feed' ), number_format_i18n( (int) $good['seconds'] ) ) ), $kses );
		echo wp_kses( PRPF_UI::stat( __( 'Next update', 'prevel-product-feed' ), $next_txt, size_format( (int) $good['bytes'] ) ), $kses );
		echo '</div>';

		$badge = 'failed' === $state['status']
			? PRPF_UI::badge( __( 'Last update failed', 'prevel-product-feed' ), 'danger' )
			: ( 'running' === $state['status'] ? PRPF_UI::badge( __( 'Updating', 'prevel-product-feed' ), 'warning' ) : PRPF_UI::badge( __( 'Up to date', 'prevel-product-feed' ), 'ok' ) );

		$channels = array(
			'google'    => array(
				__( 'Google Merchant Center', 'prevel-product-feed' ),
				__( 'In Merchant Center add a product source, choose "Add products from a file", paste this URL and set a daily fetch.', 'prevel-product-feed' ),
			),
			'meta'      => array(
				__( 'Meta catalog (Facebook and Instagram)', 'prevel-product-feed' ),
				__( 'In Commerce Manager open your catalog, choose Data sources > Data feed > Scheduled feed, paste this URL and set a daily update.', 'prevel-product-feed' ),
			),
			'tiktok'    => array(
				__( 'TikTok catalog', 'prevel-product-feed' ),
				__( 'In TikTok Ads Manager open Catalogs, add products to your catalog with a data feed, paste this URL and set a daily update.', 'prevel-product-feed' ),
			),
			'pinterest' => array(
				__( 'Pinterest catalog', 'prevel-product-feed' ),
				__( 'In Pinterest Business Hub open Catalogs, add a data source, paste this URL and keep the daily update.', 'prevel-product-feed' ),
			),
			'bing'      => array(
				__( 'Microsoft Merchant Center (Bing)', 'prevel-product-feed' ),
				__( 'In Microsoft Merchant Center open your store, create a feed with a scheduled download, paste this URL and set a daily download.', 'prevel-product-feed' ),
			),
		);
		$body     = '';
		foreach ( PRPF_Generator::channels() as $channel ) {
			$id    = 'prpf-feed-url-' . $channel;
			$body .= PRPF_UI::field(
				$channels[ $channel ][0],
				PRPF_UI::input(
					'prpf_feed_url_' . $channel,
					$paths[ $channel ]['url'],
					array(
						'id'       => $id,
						'readonly' => 'readonly',
					)
				) . ' ' . PRPF_UI::button(
					array(
						'text'    => __( 'Copy URL', 'prevel-product-feed' ),
						'variant' => 'secondary',
						'attrs'   => array(
							'data-prpf-copy'   => $id,
							'data-prpf-copied' => __( 'Copied', 'prevel-product-feed' ),
						),
					)
				),
				$channels[ $channel ][1],
				$id
			);
		}

		echo wp_kses(
			PRPF_UI::card(
				array(
					'title'   => __( 'Your feeds', 'prevel-product-feed' ),
					'desc'    => __( 'The addresses stay the same on every update.', 'prevel-product-feed' ),
					'actions' => $badge,
					'body'    => $body,
					'foot'    => 'running' === $state['status'] ? '' : self::generate_button( 'secondary' ),
				)
			),
			self::form_kses( $kses )
		);

		$texts = self::issue_texts();
		$rows  = array();
		foreach ( array( 'skipped', 'warnings' ) as $group ) {
			$counts = (array) $good[ $group ];
			arsort( $counts );
			foreach ( $counts as $key => $count ) {
				$rows[] = array(
					'issue'  => isset( $texts[ $key ] ) ? $texts[ $key ][0] : $key,
					'count'  => number_format_i18n( (int) $count ),
					'advice' => isset( $texts[ $key ] ) ? $texts[ $key ][1] : '',
				);
			}
		}

		echo wp_kses(
			PRPF_UI::card(
				array(
					'title'   => __( 'Feed health', 'prevel-product-feed' ),
					'desc'    => __( 'What was left out of the last feed and what could perform better.', 'prevel-product-feed' ),
					'actions' => empty( $rows ) ? PRPF_UI::badge( __( 'No issues', 'prevel-product-feed' ), 'ok' ) : '',
					'body'    => empty( $rows )
						? '<p class="prpf-muted">' . esc_html__( 'Every published product is in the feed with brand and GTIN.', 'prevel-product-feed' ) . '</p>'
						: PRPF_UI::table(
							array(
								'issue'     => __( 'Issue', 'prevel-product-feed' ),
								'count:num' => __( 'Items', 'prevel-product-feed' ),
								'advice'    => __( 'What to do', 'prevel-product-feed' ),
							),
							$rows
						),
				)
			),
			$kses
		);
	}

	/**
	 * Allowed HTML plus the small form used by "Generate now".
	 *
	 * @param array $kses Allowed HTML.
	 * @return array
	 */
	private static function form_kses( array $kses ) {
		$kses['form'] = array(
			'method' => true,
			'action' => true,
			'class'  => true,
		);
		return $kses;
	}

	/**
	 * Settings tab.
	 *
	 * @param array $kses Allowed HTML.
	 * @return void
	 */
	private static function render_settings( array $kses ) {
		$opt        = PRPF_Settings::OPTION;
		$set        = PRPF_Settings::all();
		$attributes = array( '' => __( 'Automatic', 'prevel-product-feed' ) ) + PRPF_Settings::attribute_choices();

		$categories = array();
		$terms      = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
			)
		);
		if ( is_array( $terms ) ) {
			foreach ( $terms as $term ) {
				$categories[ $term->term_id ] = $term->name;
			}
		}

		// options.php adds settings-updated after a save; our top-level screen has to show the result itself.
		if ( isset( $_GET['settings-updated'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
			echo wp_kses( PRPF_UI::notice( __( 'Settings saved.', 'prevel-product-feed' ), 'ok' ), $kses );
		}

		echo '<form method="post" action="' . esc_url( admin_url( 'options.php' ) ) . '">';
		settings_fields( PRPF_Settings::GROUP );

		echo '<input type="hidden" name="' . esc_attr( $opt ) . '[_form]" value="1">';

		$feed  = PRPF_UI::field(
			__( 'Google Merchant Center', 'prevel-product-feed' ),
			PRPF_UI::toggle( $opt . '[channel_google]', (bool) $set['channel_google'], __( 'Build the Google feed', 'prevel-product-feed' ), 'prpf-channel-google' ),
			''
		);
		$feed .= PRPF_UI::field(
			__( 'Meta catalog', 'prevel-product-feed' ),
			PRPF_UI::toggle( $opt . '[channel_meta]', (bool) $set['channel_meta'], __( 'Build the Meta feed (Facebook and Instagram)', 'prevel-product-feed' ), 'prpf-channel-meta' ),
			''
		);
		$feed .= PRPF_UI::field(
			__( 'TikTok catalog', 'prevel-product-feed' ),
			PRPF_UI::toggle( $opt . '[channel_tiktok]', (bool) $set['channel_tiktok'], __( 'Build the TikTok feed', 'prevel-product-feed' ), 'prpf-channel-tiktok' ),
			''
		);
		$feed .= PRPF_UI::field(
			__( 'Pinterest catalog', 'prevel-product-feed' ),
			PRPF_UI::toggle( $opt . '[channel_pinterest]', (bool) $set['channel_pinterest'], __( 'Build the Pinterest feed', 'prevel-product-feed' ), 'prpf-channel-pinterest' ),
			''
		);
		$feed .= PRPF_UI::field(
			__( 'Microsoft Merchant Center (Bing)', 'prevel-product-feed' ),
			PRPF_UI::toggle( $opt . '[channel_bing]', (bool) $set['channel_bing'], __( 'Build the Microsoft feed (Bing)', 'prevel-product-feed' ), 'prpf-channel-bing' ),
			__( 'All feeds are built in the same pass, so each extra feed costs almost nothing.', 'prevel-product-feed' )
		);
		$feed .= PRPF_UI::field(
			__( 'Automatic updates', 'prevel-product-feed' ),
			PRPF_UI::toggle( $opt . '[enabled]', (bool) $set['enabled'], __( 'Keep the feed updated', 'prevel-product-feed' ), 'prpf-enabled' ),
			__( 'Switch off to stop updates. The last feed stays online.', 'prevel-product-feed' )
		);
		$feed .= PRPF_UI::field(
			__( 'Update every', 'prevel-product-feed' ),
			PRPF_UI::select(
				$opt . '[schedule]',
				array(
					'hourly'     => __( 'Hour', 'prevel-product-feed' ),
					'twicedaily' => __( '12 hours', 'prevel-product-feed' ),
					'daily'      => __( 'Day', 'prevel-product-feed' ),
				),
				(string) $set['schedule'],
				'prpf-schedule'
			),
			__( 'Merchant Center fetches the file on its own schedule; daily is enough for most stores.', 'prevel-product-feed' ),
			'prpf-schedule'
		);
		$feed .= PRPF_UI::field(
			__( 'Out-of-stock products', 'prevel-product-feed' ),
			PRPF_UI::toggle( $opt . '[exclude_out_of_stock]', (bool) $set['exclude_out_of_stock'], __( 'Leave them out of the feed', 'prevel-product-feed' ), 'prpf-exclude-oos' ),
			__( 'Off: they stay in the feed marked "out of stock", which Google accepts.', 'prevel-product-feed' )
		);
		$feed .= PRPF_UI::field(
			__( 'Excluded categories', 'prevel-product-feed' ),
			empty( $categories ) ? '<p class="prpf-muted">' . esc_html__( 'No product categories yet.', 'prevel-product-feed' ) . '</p>' : PRPF_UI::select_multiple( $opt . '[exclude_categories]', $categories, (array) $set['exclude_categories'], 'prpf-exclude-cats' ),
			__( 'Products in these categories are left out. Hold Ctrl or Cmd to choose more than one.', 'prevel-product-feed' ),
			'prpf-exclude-cats'
		);

		$data  = PRPF_UI::field(
			__( 'Condition', 'prevel-product-feed' ),
			PRPF_UI::select(
				$opt . '[condition]',
				array(
					'new'         => __( 'New', 'prevel-product-feed' ),
					'refurbished' => __( 'Refurbished', 'prevel-product-feed' ),
					'used'        => __( 'Used', 'prevel-product-feed' ),
				),
				(string) $set['condition'],
				'prpf-condition'
			),
			'',
			'prpf-condition'
		);
		$data .= PRPF_UI::field(
			__( 'Brand attribute', 'prevel-product-feed' ),
			PRPF_UI::select( $opt . '[brand_attribute]', array( '' => __( 'None', 'prevel-product-feed' ) ) + PRPF_Settings::attribute_choices(), (string) $set['brand_attribute'], 'prpf-brand-attr' ),
			__( 'Used when the product has no WooCommerce Brands term.', 'prevel-product-feed' ),
			'prpf-brand-attr'
		);
		$data .= PRPF_UI::field(
			__( 'Store-wide brand', 'prevel-product-feed' ),
			PRPF_UI::input( $opt . '[brand_fixed]', (string) $set['brand_fixed'], array( 'id' => 'prpf-brand-fixed' ) ),
			__( 'Last fallback, for stores that sell their own brand.', 'prevel-product-feed' ),
			'prpf-brand-fixed'
		);
		$data .= PRPF_UI::field(
			__( 'Colour attribute', 'prevel-product-feed' ),
			PRPF_UI::select( $opt . '[color_attribute]', $attributes, (string) $set['color_attribute'], 'prpf-color-attr' ),
			__( 'Automatic looks for attributes named color, colour or renk.', 'prevel-product-feed' ),
			'prpf-color-attr'
		);
		$data .= PRPF_UI::field(
			__( 'Size attribute', 'prevel-product-feed' ),
			PRPF_UI::select( $opt . '[size_attribute]', $attributes, (string) $set['size_attribute'], 'prpf-size-attr' ),
			__( 'Automatic looks for attributes named size, beden or boyut.', 'prevel-product-feed' ),
			'prpf-size-attr'
		);

		$other  = PRPF_UI::field(
			__( 'Email on failure', 'prevel-product-feed' ),
			PRPF_UI::toggle( $opt . '[notify_email]', (bool) $set['notify_email'], __( 'Email the site administrator when an update fails', 'prevel-product-feed' ), 'prpf-notify' ),
			__( 'One email per problem, not one per attempt.', 'prevel-product-feed' )
		);
		$other .= PRPF_UI::field(
			__( 'Uninstall', 'prevel-product-feed' ),
			PRPF_UI::toggle( $opt . '[delete_on_uninstall]', (bool) $set['delete_on_uninstall'], __( 'Delete settings and feed files when the plugin is deleted', 'prevel-product-feed' ), 'prpf-delete' ),
			__( 'Off by default. Deactivating never deletes anything.', 'prevel-product-feed' )
		);

		$save = PRPF_UI::button(
			array(
				'text' => __( 'Save changes', 'prevel-product-feed' ),
				'type' => 'submit',
			)
		);

		foreach (
			array(
				array( __( 'Feed', 'prevel-product-feed' ), __( 'What goes into the feed and how often it is rebuilt.', 'prevel-product-feed' ), $feed ),
				array( __( 'Product data', 'prevel-product-feed' ), __( 'Fields shopping channels use to match and show your products.', 'prevel-product-feed' ), $data ),
				array( __( 'Notifications and data', 'prevel-product-feed' ), '', $other ),
			) as $section
		) {
			echo wp_kses(
				PRPF_UI::card(
					array(
						'title' => $section[0],
						'desc'  => $section[1],
						'body'  => $section[2],
						'foot'  => $save,
					)
				),
				$kses
			);
		}
		echo '</form>';
	}

	/**
	 * Status tab: checks and copyable system report.
	 *
	 * @param array $kses Allowed HTML.
	 * @return void
	 */
	private static function render_status( array $kses ) {
		$facts   = PRPF_System_Report::collect();
		$env     = $facts['Environment'];
		$paths   = PRPF_Generator::paths();
		$ok      = __( 'OK', 'prevel-product-feed' );
		$dir_ok  = wp_mkdir_p( $paths['dir'] ) && wp_is_writable( $paths['dir'] );
		$as_ok   = function_exists( 'as_enqueue_async_action' );
		$cron_ok = ! ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON );

		$rows = array(
			array(
				'check'  => 'PHP',
				'value'  => $env['PHP'],
				'result' => version_compare( PHP_VERSION, PRPF_MIN_PHP, '>=' ) ? $ok : __( 'Too old', 'prevel-product-feed' ),
			),
			array(
				'check'  => 'WordPress',
				'value'  => $env['WordPress'],
				'result' => $ok,
			),
			array(
				'check'  => 'WooCommerce',
				'value'  => $env['WooCommerce'],
				'result' => $ok,
			),
			array(
				'check'  => __( 'Feed folder', 'prevel-product-feed' ),
				'value'  => $dir_ok ? __( 'writable', 'prevel-product-feed' ) : __( 'not writable', 'prevel-product-feed' ),
				'result' => $dir_ok ? $ok : __( 'Fix folder permissions in wp-content/uploads', 'prevel-product-feed' ),
			),
			array(
				'check'  => __( 'Background jobs', 'prevel-product-feed' ),
				'value'  => $as_ok ? 'Action Scheduler' : __( 'missing', 'prevel-product-feed' ),
				'result' => $as_ok ? $ok : __( 'Update WooCommerce', 'prevel-product-feed' ),
			),
			array(
				'check'  => 'WP-Cron',
				'value'  => $cron_ok ? __( 'enabled', 'prevel-product-feed' ) : __( 'disabled', 'prevel-product-feed' ),
				'result' => $cron_ok ? $ok : __( 'OK if a server cron calls wp-cron.php', 'prevel-product-feed' ),
			),
		);

		$problems = ( $dir_ok ? 0 : 1 ) + ( $as_ok ? 0 : 1 ) + ( version_compare( PHP_VERSION, PRPF_MIN_PHP, '>=' ) ? 0 : 1 );
		$badge    = 0 === $problems
			? PRPF_UI::badge( __( 'All checks passed', 'prevel-product-feed' ), 'ok' )
			: PRPF_UI::badge(
				sprintf(
					/* translators: %d: number of checks that need attention. */
					_n( '%d check needs attention', '%d checks need attention', $problems, 'prevel-product-feed' ),
					$problems
				),
				'warning'
			);

		echo wp_kses(
			PRPF_UI::card(
				array(
					'title'   => __( 'Compatibility', 'prevel-product-feed' ),
					'desc'    => __( 'What this store runs and whether the feed can be built.', 'prevel-product-feed' ),
					'actions' => $badge,
					'body'    => PRPF_UI::table(
						array(
							'check'  => __( 'Check', 'prevel-product-feed' ),
							'value'  => __( 'This store', 'prevel-product-feed' ),
							'result' => __( 'Result', 'prevel-product-feed' ),
						),
						$rows
					),
				)
			),
			$kses
		);

		$report = '<textarea id="prpf-report" class="prpf-code" readonly rows="16">' . esc_textarea( PRPF_System_Report::as_text() ) . '</textarea>';
		echo wp_kses(
			PRPF_UI::card(
				array(
					'title'   => __( 'System report', 'prevel-product-feed' ),
					'desc'    => __( 'Paste this into your support request. Nothing is sent automatically.', 'prevel-product-feed' ),
					'actions' => PRPF_UI::button(
						array(
							'text'    => __( 'Copy report', 'prevel-product-feed' ),
							'variant' => 'dark',
							'attrs'   => array(
								'data-prpf-copy'   => 'prpf-report',
								'data-prpf-copied' => __( 'Copied', 'prevel-product-feed' ),
							),
						)
					),
					'body'    => $report,
				)
			),
			$kses
		);
	}
}
