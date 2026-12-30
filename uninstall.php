<?php
/**
 * Uninstall: only removes data when the site owner chose that in Settings > Advanced.
 *
 * @package MilepostReviews
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$mpvr_settings = get_option( 'mpvr_settings', array() );

wp_clear_scheduled_hook( 'mpvr_daily_cleanup' );

if ( empty( $mpvr_settings['delete_on_uninstall'] ) ) {
	return;
}

$mpvr_ids = get_posts(
	array(
		'post_type'      => 'mpvr_review',
		'post_status'    => 'any',
		'posts_per_page' => -1,
		'fields'         => 'ids',
	)
);
foreach ( $mpvr_ids as $mpvr_id ) {
	wp_delete_post( $mpvr_id, true );
}
delete_option( 'mpvr_settings' );
delete_option( 'mpvr_drive_secret' );

$mpvr_uploads = wp_upload_dir( null, false );
$mpvr_base    = trailingslashit( wp_normalize_path( $mpvr_uploads['basedir'] ) ) . 'milepost-reviews';
$mpvr_index   = get_option( 'mpvr_up_index', array() );
foreach ( (array) $mpvr_index as $mpvr_token => $mpvr_started ) {
	delete_option( 'mpvr_up_' . sanitize_key( (string) $mpvr_token ) );
	delete_option( 'mpvr_lock_' . sanitize_key( (string) $mpvr_token ) );
}
delete_option( 'mpvr_up_index' );
delete_option( 'mpvr_storage_folder' );
delete_option( 'mpvr_storage_key' );
delete_transient( 'mpvr_access_check' );
if ( $mpvr_base && is_dir( $mpvr_base ) ) {
	$mpvr_items = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator( $mpvr_base, FilesystemIterator::SKIP_DOTS ),
		RecursiveIteratorIterator::CHILD_FIRST
	);
	foreach ( $mpvr_items as $mpvr_item ) {
		if ( $mpvr_item->isDir() ) {
			rmdir( $mpvr_item->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Removing the plugin's own private folder on uninstall.
		} else {
			wp_delete_file( $mpvr_item->getPathname() );
		}
	}
	rmdir( $mpvr_base ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Removing the plugin's own private folder on uninstall.
}
