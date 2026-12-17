<?php
/**
 * Feed generation in batches.
 *
 * A run reads products in ID order, a batch at a time, and appends items to a
 * temporary file. Only a finished run replaces the published feed (rename in
 * the same folder), so Google never fetches a half-written file and a failed
 * run leaves yesterday's feed in place.
 *
 * Batches run through Action Scheduler (bundled with WooCommerce). "Generate
 * now" runs the first batches in the admin request so small stores see the
 * result at once; the rest continues in the background.
 *
 * @package PrevelProductFeed
 */

defined( 'ABSPATH' ) || exit;

/**
 * Generator.
 */
final class PRPF_Generator {

	const OPTION_STATE = 'prpf_feed_state';
	const OPTION_LOCK  = 'prpf_feed_lock';

	/**
	 * Reason of the last failed file write, for the error message.
	 *
	 * @var string
	 */
	private static $write_error = '';

	/**
	 * The last process() call found the lock taken.
	 *
	 * @var bool
	 */
	private static $busy = false;
	const OPTION_TOKEN   = 'prpf_feed_token';
	const HOOK_BATCH     = 'prpf_feed_batch';
	const HOOK_SCHEDULED = 'prpf_feed_scheduled';
	const GROUP          = 'prevel-product-feed';
	const CHANNELS       = array( 'google', 'meta', 'tiktok', 'pinterest', 'bing' );
	const STALE_AFTER    = 900; // A run with no progress for 15 minutes is considered dead.

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function register() {
		add_action( self::HOOK_BATCH, array( __CLASS__, 'run_batch' ), 10, 1 );
		add_action( self::HOOK_SCHEDULED, array( __CLASS__, 'scheduled_start' ) );
		add_action( 'init', array( __CLASS__, 'ensure_schedule' ), 20 );
		add_action( 'update_option_' . PRPF_Settings::OPTION, array( __CLASS__, 'reschedule' ), 10, 0 );
	}

	// Schedule.

	/**
	 * Interval in seconds for a schedule key.
	 *
	 * @param string $key hourly|twicedaily|daily.
	 * @return int
	 */
	public static function interval( $key ) {
		$map = array(
			'hourly'     => HOUR_IN_SECONDS,
			'twicedaily' => 12 * HOUR_IN_SECONDS,
			'daily'      => DAY_IN_SECONDS,
		);
		return isset( $map[ $key ] ) ? $map[ $key ] : DAY_IN_SECONDS;
	}

	/**
	 * Keep exactly one recurring action while the feed is enabled.
	 *
	 * @return void
	 */
	public static function ensure_schedule() {
		if ( ! function_exists( 'as_has_scheduled_action' ) ) {
			return;
		}
		PRPF_Plugin::guard(
			static function () {
				$enabled = (bool) PRPF_Settings::get( 'enabled' );
				$has     = as_has_scheduled_action( self::HOOK_SCHEDULED, array(), self::GROUP );
				if ( $enabled && ! $has ) {
					as_schedule_recurring_action( time() + MINUTE_IN_SECONDS, self::interval( (string) PRPF_Settings::get( 'schedule' ) ), self::HOOK_SCHEDULED, array(), self::GROUP );
				} elseif ( ! $enabled && $has ) {
					as_unschedule_all_actions( self::HOOK_SCHEDULED, array(), self::GROUP );
				}
			}
		);
	}

	/**
	 * Settings changed: drop the recurring action so ensure_schedule() recreates it
	 * with the new interval on the next request.
	 *
	 * @return void
	 */
	public static function reschedule() {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( self::HOOK_SCHEDULED, array(), self::GROUP );
		}
		self::ensure_schedule();
	}

	/**
	 * Remove every action of this plugin (deactivation, uninstall).
	 *
	 * @return void
	 */
	public static function unschedule_all() {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( self::HOOK_SCHEDULED, array(), self::GROUP );
			as_unschedule_all_actions( self::HOOK_BATCH, null, self::GROUP );
		}
	}

	/**
	 * Recurring action: start a run unless one is healthy and running.
	 *
	 * @return void
	 */
	public static function scheduled_start() {
		PRPF_Plugin::guard(
			static function () {
				if ( PRPF_Settings::get( 'enabled' ) && self::start( 'schedule' ) ) {
					$state = self::state();
					if ( 'running' === $state['status'] ) {
						self::queue_next( (string) $state['run_id'] );
					}
				}
			}
		);
	}

	// Runs.

	/**
	 * Current state, merged with an empty state.
	 *
	 * @return array<string, mixed>
	 */
	public static function state() {
		$empty = array(
			'status'       => 'never',  // never|running|done|failed.
			'run_id'       => '',
			'trigger'      => '',
			'started'      => 0,
			'progress_at'  => 0,
			'finished'     => 0,
			'last_id'      => 0,
			'parents'      => 0,
			'items'        => 0,
			'skipped'      => array(),
			'warnings'     => array(),
			'error'        => '',
			'last_good'    => array(), // Totals of the last finished run: items, skipped, warnings, finished, bytes, seconds.
			'notified'     => false,
			'write_errors' => 0,
			'restarts'     => 0,
		);
		$state = get_option( self::OPTION_STATE, array() );
		return wp_parse_args( is_array( $state ) ? $state : array(), $empty );
	}

	/**
	 * Save state (never autoloaded).
	 *
	 * @param array $state State.
	 * @return void
	 */
	private static function save_state( array $state ) {
		update_option( self::OPTION_STATE, $state, false );
	}

	/**
	 * A run is in progress and has moved recently.
	 *
	 * @return bool
	 */
	public static function is_running() {
		$state = self::state();
		return 'running' === $state['status'] && ( time() - (int) $state['progress_at'] ) < self::STALE_AFTER;
	}

	/**
	 * Start a new run. A dead run is replaced; a live one is left alone.
	 *
	 * @param string $trigger manual|schedule.
	 * @return bool False when a live run is already going.
	 */
	public static function start( $trigger ) {
		if ( self::is_running() || ! self::lock() ) {
			return false;
		}
		try {
			return self::start_locked( (string) $trigger );
		} finally {
			self::unlock();
		}
	}

	/**
	 * Start a run while holding the lock.
	 *
	 * @param string $trigger manual|schedule.
	 * @return bool
	 */
	private static function start_locked( $trigger ) {
		$state                 = self::state();
		$state['status']       = 'running';
		$state['run_id']       = wp_generate_password( 12, false );
		$state['trigger']      = $trigger;
		$state['started']      = time();
		$state['progress_at']  = time();
		$state['finished']     = 0;
		$state['last_id']      = 0;
		$state['parents']      = 0;
		$state['items']        = 0;
		$state['skipped']      = array();
		$state['warnings']     = array();
		$state['error']        = '';
		$state['write_errors'] = 0;
		$state['restarts']     = 0;

		$paths = self::paths( $state );
		if ( ! self::prepare_dir( $paths['dir'] ) ) {
			self::fail_run( $state, __( 'The feed folder in wp-content/uploads is not writable.', 'prevel-product-feed' ) );
			return true;
		}
		self::remove_partials( $paths['dir'], '' );

		$header = self::header();

		foreach ( self::channels() as $channel ) {
			if ( ! self::write( $paths[ $channel ]['tmp'], $header, false ) ) {
				self::fail_run( $state, __( 'Could not write the temporary feed file.', 'prevel-product-feed' ) . ' ' . self::$write_error );
				return true;
			}
		}

		self::save_state( $state );
		return true;
	}

	/**
	 * "Generate now": start, run batches in this request for up to a few seconds,
	 * hand the rest to Action Scheduler.
	 *
	 * @return bool False when a live run was already going.
	 */
	public static function start_now() {
		if ( ! self::start( 'manual' ) ) {
			return false;
		}
		$state = self::state();
		if ( 'running' !== $state['status'] ) {
			return true;
		}

		/**
		 * How many batches "Generate now" runs before handing over to the background.
		 *
		 * @param int $batches Batches.
		 */
		$max_batches = (int) apply_filters( 'prpf_inline_batches', 25 );
		$deadline    = microtime( true ) + 8;
		$batches     = 0;
		while ( $batches < $max_batches && microtime( true ) < $deadline ) {
			if ( ! self::process( $state['run_id'] ) ) {
				return true; // Finished or failed.
			}
			++$batches;
		}
		self::queue_next( $state['run_id'] );
		return true;
	}

	/**
	 * Action Scheduler callback for one batch.
	 *
	 * @param string $run_id Run the batch belongs to.
	 * @return void
	 */
	public static function run_batch( $run_id ) {
		if ( self::process( (string) $run_id ) ) {
			self::queue_next( (string) $run_id );
		} elseif ( self::$busy && function_exists( 'as_schedule_single_action' ) ) {
			// Never drop the chain because of a busy lock: a dropped chain stalls the run.
			as_schedule_single_action( time() + 10, self::HOOK_BATCH, array( (string) $run_id ), self::GROUP );
		}
	}

	/**
	 * Hand the next batch of a run to Action Scheduler.
	 *
	 * @param string $run_id Run.
	 * @return void
	 */
	private static function queue_next( $run_id ) {
		if ( function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( self::HOOK_BATCH, array( $run_id ), self::GROUP );
		}
	}

	/**
	 * Process one batch of the given run.
	 *
	 * @param string $run_id Run.
	 * @return bool True when more batches remain.
	 */
	public static function process( $run_id ) {
		if ( ! self::lock() ) {
			self::$busy = true; // Another worker holds the run; try this batch again shortly.
			return false;
		}
		self::$busy = false;
		try {
			return self::process_locked( (string) $run_id );
		} finally {
			self::unlock();
		}
	}

	/**
	 * Process one batch while holding the lock.
	 *
	 * @param string $run_id Run.
	 * @return bool True when more batches remain.
	 */
	private static function process_locked( $run_id ) {
		$state = self::state();
		if ( 'running' !== $state['status'] || $state['run_id'] !== $run_id ) {
			return false; // An old or replaced run: stop quietly.
		}

		try {
			$ids = self::next_ids( (int) $state['last_id'] );

			if ( empty( $ids ) ) {
				self::finish( $state );
				return false;
			}

			$channels = self::channels();
			$builder  = new PRPF_Google_Item( PRPF_Settings::all(), get_woocommerce_currency() );
			$next     = $state; // Committed only after the batch is on disk.
			$chunks   = array_fill_keys( $channels, '' );
			foreach ( $ids as $id ) {
				$product = wc_get_product( $id );
				if ( $product instanceof WC_Product ) {
					$result = $builder->for_product( $product );
					foreach ( $result['items'] as $built ) {
						if ( isset( $chunks['google'] ) ) {
							$chunks['google'] .= self::item_xml( $built['fields'] );
						}
						foreach ( PRPF_Channel_Item::DERIVED as $channel ) {
							if ( isset( $chunks[ $channel ] ) ) {
								$derived             = PRPF_Channel_Item::convert( $channel, $built['fields'], $built['product'] );
								$chunks[ $channel ] .= self::item_xml( $derived['fields'] );
								$result['warnings']  = self::add_counts( $result['warnings'], array_count_values( $derived['warnings'] ) );
							}
						}
						++$next['items'];
					}
					$next['skipped']  = self::add_counts( $next['skipped'], $result['skipped'] );
					$next['warnings'] = self::add_counts( $next['warnings'], $result['warnings'] );
				}
				++$next['parents'];
				$next['last_id'] = (int) $id;
			}

			if ( ! self::tmp_files_present( $state ) ) {
				// The partial files disappeared mid-run (cleanup script, another plugin, file system):
				// start over cleanly instead of publishing a feed with a hole in it.
				return self::restart( $state );
			}

			if ( ! self::write_chunks( $chunks, $state ) ) {
				// Retry the same batch a few times before giving up (busy disks, shared hosts).
				$state['write_errors'] = (int) $state['write_errors'] + 1;
				if ( $state['write_errors'] >= 3 ) {
					self::fail_run( $state, __( 'Could not write the temporary feed file.', 'prevel-product-feed' ) . ' ' . self::$write_error );
					return false;
				}
				$state['progress_at'] = time();
				self::save_state( $state );
				return true;
			}

			$next['write_errors'] = 0;
			$next['progress_at']  = time();
			self::save_state( $next );
			return true;
		} catch ( \Throwable $e ) {
			PRPF_Plugin::log( 'Feed run failed: ' . $e->getMessage() . ' in ' . wp_basename( $e->getFile() ) . ':' . $e->getLine(), 'error' );
			self::fail_run( $state, $e->getMessage() );
			return false;
		}
	}

	/**
	 * Next product IDs after $after, in ID order. Only simple and variable products.
	 *
	 * @param int $after Last processed ID.
	 * @return array<int, int>
	 */
	private static function next_ids( $after ) {
		/**
		 * Products read per batch.
		 *
		 * @param int $size Batch size.
		 */
		$size  = max( 1, (int) apply_filters( 'prpf_batch_size', 100 ) );
		$where = static function ( $sql ) use ( $after ) {
			global $wpdb;
			return $sql . $wpdb->prepare( " AND {$wpdb->posts}.ID > %d", $after );
		};

		add_filter( 'posts_where', $where );
		$restore = self::switch_to_default_language();
		$query   = new WP_Query(
			self::language_args() + array(
				'post_type'              => 'product',
				'post_status'            => 'publish',
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'posts_per_page'         => $size,
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'suppress_filters'       => false,
				'update_post_term_cache' => false,
				'update_post_meta_cache' => false,
				'tax_query'              => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Needed to limit to supported product types.
					array(
						'taxonomy' => 'product_type',
						'field'    => 'slug',
						'terms'    => array( 'simple', 'variable' ),
					),
				),
			)
		);
		remove_filter( 'posts_where', $where );
		if ( null !== $restore ) {
			do_action( 'wpml_switch_language', $restore ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own hook.
		}

		return array_map( 'intval', $query->posts );
	}

	/**
	 * Polylang: the feed holds the default-language products, whatever language the request runs in
	 * (the admin language filter on "Generate now", none on WP-Cron). 'lang' => '' turns Polylang's own
	 * filter off; the tax query then leaves out only the other languages, so products that never got
	 * a language stay in the feed.
	 *
	 * @return array<string, mixed> Extra WP_Query arguments.
	 */
	private static function language_args() {
		if ( ! function_exists( 'pll_default_language' ) || ! function_exists( 'pll_languages_list' )
			|| ! function_exists( 'pll_is_translated_post_type' ) || ! pll_is_translated_post_type( 'product' ) ) {
			return array();
		}
		$default = pll_default_language( 'slug' );
		$others  = array_values( array_diff( (array) pll_languages_list( array( 'fields' => 'slug' ) ), array( $default ) ) );
		if ( ! $default || empty( $others ) ) {
			return array();
		}
		return array(
			'lang'      => '',
			'tax_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Needed to leave out the other languages.
				'relation' => 'AND',
				array(
					'taxonomy' => 'product_type',
					'field'    => 'slug',
					'terms'    => array( 'simple', 'variable' ),
				),
				array(
					'taxonomy' => 'language',
					'field'    => 'slug',
					'terms'    => $others,
					'operator' => 'NOT IN',
				),
			),
		);
	}

	/**
	 * WPML filters queries by the current language, which is the admin language bar on "Generate now"
	 * (possibly "all"). Switch to the default language for the query; returns the language to restore.
	 *
	 * @return string|null
	 */
	private static function switch_to_default_language() {
		$default = apply_filters( 'wpml_default_language', null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own hook.
		if ( ! is_string( $default ) || '' === $default ) {
			return null;
		}
		$current = apply_filters( 'wpml_current_language', null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own hook.
		do_action( 'wpml_switch_language', $default ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own hook.
		return is_string( $current ) ? $current : $default;
	}

	/**
	 * Close the file and publish it.
	 *
	 * @param array $state State.
	 * @return void
	 */
	private static function finish( array $state ) {
		if ( ! self::tmp_files_present( $state ) ) {
			if ( self::restart( $state ) ) {
				self::queue_next( (string) $state['run_id'] );
			}
			return;
		}
		$paths    = self::paths( $state );
		$channels = self::channels();
		foreach ( $channels as $channel ) {
			if ( ! self::write( $paths[ $channel ]['tmp'], "</channel>\n</rss>\n", true ) ) {
				self::fail_run( $state, __( 'Could not publish the finished feed file.', 'prevel-product-feed' ) );
				return;
			}
		}
		// Every file is complete before any is swapped in.
		$bytes = array();
		foreach ( $channels as $channel ) {
			if ( ! @rename( $paths[ $channel ]['tmp'], $paths[ $channel ]['file'] ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.rename_rename -- Atomic replace in the same folder; failure is reported below.
				self::fail_run( $state, __( 'Could not publish the finished feed file.', 'prevel-product-feed' ) );
				return;
			}
			$bytes[ $channel ] = (int) filesize( $paths[ $channel ]['file'] );
		}
		// A switched-off channel stops serving stale data.
		foreach ( array_diff( self::CHANNELS, $channels ) as $channel ) {
			wp_delete_file( $paths[ $channel ]['file'] );
		}
		self::remove_partials( $paths['dir'], '' );

		$state['status']    = 'done';
		$state['finished']  = time();
		$state['error']     = '';
		$state['notified']  = false;
		$state['last_good'] = array(
			'items'    => (int) $state['items'],
			'parents'  => (int) $state['parents'],
			'skipped'  => $state['skipped'],
			'warnings' => $state['warnings'],
			'finished' => time(),
			'seconds'  => max( 0, time() - (int) $state['started'] ),
			'bytes'    => array_sum( $bytes ),
			'files'    => $bytes,
		);
		self::save_state( $state );
		PRPF_Plugin::log( sprintf( 'Feed published: %d items from %d products.', $state['items'], $state['parents'] ) );
	}

	/**
	 * Mark the run failed, keep the published feed, tell the administrator once.
	 *
	 * @param array  $state   State.
	 * @param string $message Reason.
	 * @return void
	 */
	private static function fail_run( array $state, $message ) {
		$state['status']   = 'failed';
		$state['finished'] = time();
		$state['error']    = (string) $message;

		if ( empty( $state['notified'] ) && PRPF_Settings::get( 'notify_email' ) ) {
			$state['notified'] = true;
			wp_mail(
				(string) get_option( 'admin_email' ),
				/* translators: %s: site name. */
				sprintf( __( '[%s] Your product feed could not be updated', 'prevel-product-feed' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ),
				sprintf(
					/* translators: 1: error message, 2: admin page URL. */
					__( "The product feed was not updated. Shopping channels keep reading the last good feed.\n\nReason: %1\$s\n\nDetails: %2\$s", 'prevel-product-feed' ),
					$message,
					admin_url( 'admin.php?page=prevel-product-feed' )
				)
			);
		}
		self::save_state( $state );
	}

	/**
	 * Every channel's partial file exists.
	 *
	 * @param array $state State.
	 * @return bool
	 */
	private static function tmp_files_present( array $state ) {
		$paths = self::paths( $state );
		foreach ( self::channels() as $channel ) {
			clearstatcache( true, $paths[ $channel ]['tmp'] );
			if ( ! file_exists( $paths[ $channel ]['tmp'] ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Start the same run again from the first product (at most twice per run).
	 *
	 * @param array $state State.
	 * @return bool True when the run continues.
	 */
	private static function restart( array $state ) {
		$state['restarts'] = (int) $state['restarts'] + 1;
		if ( $state['restarts'] > 2 ) {
			self::fail_run( $state, __( 'The temporary feed file kept disappearing while the feed was being built.', 'prevel-product-feed' ) );
			return false;
		}
		PRPF_Plugin::log( 'Partial feed file disappeared; restarting the run from the first product.', 'warning' );

		$paths = self::paths( $state );
		if ( ! self::prepare_dir( $paths['dir'] ) ) {
			self::fail_run( $state, __( 'The feed folder in wp-content/uploads is not writable.', 'prevel-product-feed' ) );
			return false;
		}
		self::remove_partials( $paths['dir'], '' );
		foreach ( self::channels() as $channel ) {
			if ( ! self::write( $paths[ $channel ]['tmp'], self::header(), false ) ) {
				self::fail_run( $state, __( 'Could not write the temporary feed file.', 'prevel-product-feed' ) . ' ' . self::$write_error );
				return false;
			}
		}
		$state['last_id']      = 0;
		$state['parents']      = 0;
		$state['items']        = 0;
		$state['skipped']      = array();
		$state['warnings']     = array();
		$state['write_errors'] = 0;
		$state['progress_at']  = time();
		self::save_state( $state );
		return true;
	}

	/**
	 * Opening of every feed file.
	 *
	 * @return string
	 */
	private static function header() {
		return '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
			. '<rss version="2.0" xmlns:g="http://base.google.com/ns/1.0">' . "\n<channel>\n"
			. self::element( 'title', get_bloginfo( 'name' ) )
			. self::element( 'link', home_url( '/' ) )
			. self::element( 'description', 'Product feed generated by Prevel Product Feed for WooCommerce' );
	}

	/**
	 * Append one batch to every channel file, or to none: if one write fails the
	 * others are cut back so a retry does not duplicate items.
	 *
	 * @param array<string, string> $chunks Channel => XML.
	 * @param array                 $state  State.
	 * @return bool
	 */
	private static function write_chunks( array $chunks, array $state ) {
		$paths = self::paths( $state );
		$sizes = array();
		foreach ( $chunks as $channel => $xml ) {
			$tmp = $paths[ $channel ]['tmp'];
			clearstatcache( true, $tmp );
			$sizes[ $channel ] = file_exists( $tmp ) ? (int) filesize( $tmp ) : 0;
			if ( '' !== $xml && ! self::write( $tmp, $xml, true ) ) {
				foreach ( $sizes as $done => $size ) {
					self::truncate( $paths[ $done ]['tmp'], $size );
				}
				return false;
			}
		}
		return true;
	}

	/**
	 * Cut a file back to a size.
	 *
	 * @param string $path File.
	 * @param int    $size Bytes.
	 * @return void
	 */
	private static function truncate( $path, $size ) {
		$handle = @fopen( $path, 'r+b' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Streaming file, see write().
		if ( false !== $handle ) {
			ftruncate( $handle, $size );
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Streaming file, see write().
		}
	}

	/**
	 * Take the run lock. Only one worker may build the feed at a time.
	 *
	 * Written with plain SQL on purpose: add_option() inserts with ON DUPLICATE
	 * KEY UPDATE, so two workers can both "win" it at the same moment. Here only
	 * the row that is actually inserted (or the expired row that is actually
	 * updated) owns the lock.
	 *
	 * @return bool
	 */
	private static function lock() {
		global $wpdb;
		$now   = time();
		$until = (string) ( $now + 5 * MINUTE_IN_SECONDS );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic lock; a cached read would defeat it.
		$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off')", self::OPTION_LOCK, $until ) );
		$won = 1 === (int) $wpdb->rows_affected;

		if ( ! $won ) {
			// The previous holder died: take over only if the stored time has passed.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic lock; a cached read would defeat it.
			$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND CAST(option_value AS SIGNED) < %d", $until, self::OPTION_LOCK, $now ) );
			$won = 1 === (int) $wpdb->rows_affected;
		}

		wp_cache_delete( self::OPTION_LOCK, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		return $won;
	}

	/**
	 * Release the run lock.
	 *
	 * @return void
	 */
	private static function unlock() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Counterpart of lock().
		$wpdb->delete( $wpdb->options, array( 'option_name' => self::OPTION_LOCK ) );
		wp_cache_delete( self::OPTION_LOCK, 'options' );
	}

	// Files.

	/**
	 * Folder, temporary file and published file. The folder name carries a
	 * random token so the feed URL cannot be guessed.
	 *
	 * The partial file is named after the run (and its restart count), so a
	 * late worker of an older run can never write into the current one.
	 *
	 * @param array|null $state Run state; the stored one when omitted.
	 * @return array<string, mixed> dir, and per channel: tmp, file, url.
	 */
	public static function paths( $state = null ) {
		if ( ! is_array( $state ) ) {
			$state = self::state();
		}
		$key   = sanitize_key( (string) $state['run_id'] ) . '-' . (int) $state['restarts'];
		$token = (string) get_option( self::OPTION_TOKEN, '' );
		if ( '' === $token ) {
			$token = strtolower( wp_generate_password( 16, false ) );
			update_option( self::OPTION_TOKEN, $token, false );
		}
		$uploads = wp_upload_dir( null, false );
		$dir     = trailingslashit( $uploads['basedir'] ) . 'prevel-product-feed/' . $token;
		$base    = set_url_scheme( trailingslashit( $uploads['baseurl'] ) . 'prevel-product-feed/' . $token . '/' );
		$paths   = array( 'dir' => $dir );
		foreach ( self::CHANNELS as $channel ) {
			$paths[ $channel ] = array(
				'tmp'  => $dir . '/' . $channel . '.' . $key . '.tmp',
				'file' => $dir . '/' . $channel . '.xml',
				'url'  => $base . $channel . '.xml',
			);
		}
		return $paths;
	}

	/**
	 * Channels switched on in Settings.
	 *
	 * @return array<int, string>
	 */
	public static function channels() {
		$on = array();
		foreach ( self::CHANNELS as $channel ) {
			if ( PRPF_Settings::get( 'channel_' . $channel ) ) {
				$on[] = $channel;
			}
		}
		return empty( $on ) ? array( 'google' ) : $on;
	}

	/**
	 * The published feed exists.
	 *
	 * @return bool
	 */
	public static function has_feed() {
		$paths = self::paths();
		foreach ( self::channels() as $channel ) {
			if ( file_exists( $paths[ $channel ]['file'] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Delete partial files of other runs.
	 *
	 * @param string $dir  Feed folder.
	 * @param string $keep Partial file name to keep, or '' for none.
	 * @return void
	 */
	private static function remove_partials( $dir, $keep ) {
		foreach ( (array) glob( trailingslashit( $dir ) . '*.tmp' ) as $file ) {
			if ( is_string( $file ) && wp_basename( $file ) !== $keep ) {
				wp_delete_file( $file );
			}
		}
	}

	/**
	 * Create the folder with an empty index file so the folder cannot be listed.
	 *
	 * @param string $dir Folder.
	 * @return bool
	 */
	private static function prepare_dir( $dir ) {
		if ( ! wp_mkdir_p( $dir ) || ! wp_is_writable( $dir ) ) {
			return false;
		}
		$parent = dirname( $dir );
		foreach ( array( $parent, $dir ) as $folder ) {
			if ( ! file_exists( $folder . '/index.html' ) ) {
				self::write( $folder . '/index.html', '', false );
			}
		}
		return true;
	}

	/**
	 * Write or append. Streaming append is why this does not use WP_Filesystem,
	 * which can only replace whole files.
	 *
	 * @param string $path   File.
	 * @param string $data   Data.
	 * @param bool   $append Append instead of replace.
	 * @return bool
	 */
	private static function write( $path, $data, $append ) {
		$handle = @fopen( $path, $append ? 'ab' : 'wb' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- See method comment.
		if ( false === $handle ) {
			$last              = error_get_last();
			self::$write_error = wp_basename( $path ) . ': ' . ( is_array( $last ) ? $last['message'] : 'unknown' );
			PRPF_Plugin::log( 'Could not open ' . self::$write_error, 'warning' );
			return false;
		}
		$ok = false !== fwrite( $handle, $data ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- See method comment.
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- See method comment.
		return $ok;
	}

	// XML.

	/**
	 * One <item>.
	 *
	 * @param array $fields Element name => value or list of values.
	 * @return string
	 */
	private static function item_xml( array $fields ) {
		$xml = "<item>\n";
		foreach ( $fields as $name => $value ) {
			foreach ( (array) $value as $single ) {
				$xml .= self::element( (string) $name, (string) $single );
			}
		}
		return $xml . "</item>\n";
	}

	/**
	 * One escaped element. Characters XML 1.0 forbids are removed.
	 *
	 * @param string $name  Element name.
	 * @param string $value Text.
	 * @return string
	 */
	private static function element( $name, $value ) {
		$value = wp_check_invalid_utf8( $value, true ); // Invalid UTF-8 would make the regex below return null.
		$value = (string) preg_replace( '/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $value );
		return '<' . $name . '>' . htmlspecialchars( $value, ENT_XML1 | ENT_QUOTES, 'UTF-8' ) . '</' . $name . ">\n";
	}

	/**
	 * Add count maps.
	 *
	 * @param array $total Totals.
	 * @param array $add   Counts to add.
	 * @return array
	 */
	private static function add_counts( array $total, array $add ) {
		foreach ( $add as $key => $count ) {
			$total[ $key ] = ( isset( $total[ $key ] ) ? (int) $total[ $key ] : 0 ) + (int) $count;
		}
		return $total;
	}
}
