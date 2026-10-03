<?php
/**
 * Removes everything the plugin stored.
 *
 * @package Formcrier
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Cleans up one site.
 */
function formcrier_uninstall_site(): void {
	global $wpdb;

	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'formcrier_queue' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Removing the plugin's own table.

	foreach ( array( 'formcrier_settings', 'formcrier_forms', 'formcrier_forms_synced_at', 'formcrier_log', 'formcrier_blocked', 'formcrier_db_version' ) as $option ) {
		delete_option( $option );
	}
	delete_transient( 'formcrier_me' );
	delete_transient( 'formcrier_synced_recently' );

	foreach ( array( 'formcrier_retry', 'formcrier_housekeeping', 'formcrier_sync_forms', 'formcrier_sync_forms_soon' ) as $hook ) {
		wp_clear_scheduled_hook( $hook );
	}
}

if ( is_multisite() ) {
	$formcrier_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $formcrier_site_ids as $formcrier_site_id ) {
		switch_to_blog( (int) $formcrier_site_id );
		formcrier_uninstall_site();
		restore_current_blog();
	}
} else {
	formcrier_uninstall_site();
}
