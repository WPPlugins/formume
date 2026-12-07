<?php
/**
 * Uninstall: removes Formume's options. Tables (forms, entries, notes, stats, mail log) are removed only when
 * "Delete all data on uninstall" is on in Settings, so reinstalling never loses entries by accident.
 *
 * @package Formume
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Cleans the current site.
 */
function formume_uninstall_site() {
	global $wpdb;
	$settings = get_option( 'formume_settings', array() );
	if ( is_array( $settings ) && ! empty( $settings['deleteOnUninstall'] ) ) {
		foreach ( array( 'forms', 'entries', 'notes', 'stats', 'field_stats', 'mail_log' ) as $formume_table ) {
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'fmu_' . $formume_table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- own tables, fixed names.
		}
		delete_option( 'formume_db_version' );
		delete_option( 'formume_settings' );
		// Uploaded files go with the entries.
		require_once __DIR__ . '/includes/autoload.php';
		Formume\Uploads\Storage::remove_all();
	}
	// Email-failure notice state (not data).
	delete_option( 'formume_mail_failed' );
	delete_transient( 'formume_mail_alert' );
	delete_transient( 'formume_db_retry' );
	wp_clear_scheduled_hook( 'formume_daily_cleanup' );
}

if ( is_multisite() ) {
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $formume_site_id ) {
		switch_to_blog( $formume_site_id );
		formume_uninstall_site();
		restore_current_blog();
	}
} else {
	formume_uninstall_site();
}
