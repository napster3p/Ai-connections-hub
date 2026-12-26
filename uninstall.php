<?php
/**
 * Remove everything the plugin stored when it is deleted.
 *
 * @package AI_Connections_Hub
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

delete_option( 'aichub_services' );
delete_option( 'aichub_settings' );
delete_option( 'aichub_db_version' );
wp_clear_scheduled_hook( 'aichub_daily_cleanup' );

// phpcs:disable WordPress.DB.DirectDatabaseQuery
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'aichub_connections' ) );
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'aichub_log' ) );
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'aichub_changes' ) );
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'aichub_oauth_tokens' ) );
$wpdb->query(
	$wpdb->prepare(
		'DELETE FROM %i WHERE option_name LIKE %s OR option_name LIKE %s',
		$wpdb->options,
		$wpdb->esc_like( '_transient_aichub_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_aichub_' ) . '%'
	)
);
// phpcs:enable
