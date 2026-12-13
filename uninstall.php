<?php
/**
 * Remove OpenGive data when the plugin is deleted, if the site owner chose that.
 *
 * @package OpenGive
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$opengive_settings = get_option( 'opengive_settings', array() );

if ( empty( $opengive_settings['delete_data'] ) ) {
	return;
}

global $wpdb;

// phpcs:disable WordPress.DB.DirectDatabaseQuery,WordPress.DB.DirectDatabaseQuery.SchemaChange
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}opengive_donations" );
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}opengive_donors" );
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_opengive\\_%' OR option_name LIKE '\\_transient\\_timeout\\_opengive\\_%'" );
// phpcs:enable

delete_option( 'opengive_settings' );
delete_option( 'opengive_db_version' );
delete_option( 'opengive_last_webhook_test' );
delete_option( 'opengive_last_webhook_live' );
