<?php
/**
 * Runs only when the plugin is deleted from the Plugins screen.
 * Data is removed only if the administrator turned "Delete all plugin data" on.
 *
 * @package PrevelProductFeed
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$prpf_settings = get_option( 'prpf_settings', array() );

if ( is_array( $prpf_settings ) && ! empty( $prpf_settings['delete_on_uninstall'] ) ) {
	if ( function_exists( 'as_unschedule_all_actions' ) ) {
		as_unschedule_all_actions( 'prpf_feed_scheduled', array(), 'prevel-product-feed' );
		as_unschedule_all_actions( 'prpf_feed_batch', null, 'prevel-product-feed' );
	}

	// Feed files live in uploads/prevel-product-feed/<token>/.
	$prpf_uploads = wp_upload_dir( null, false );
	$prpf_root    = trailingslashit( $prpf_uploads['basedir'] ) . 'prevel-product-feed';
	if ( is_dir( $prpf_root ) ) {
		$prpf_files = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $prpf_root, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
		foreach ( $prpf_files as $prpf_entry ) {
			if ( $prpf_entry->isDir() ) {
				@rmdir( $prpf_entry->getPathname() ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Removing our own folder.
			} else {
				wp_delete_file( $prpf_entry->getPathname() );
			}
		}
		@rmdir( $prpf_root ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Removing our own folder.
	}

	foreach ( array( 'prpf_settings', 'prpf_last_error', 'prpf_feed_state', 'prpf_feed_token', 'prpf_feed_lock' ) as $prpf_option ) {
		delete_option( $prpf_option );
	}
}
