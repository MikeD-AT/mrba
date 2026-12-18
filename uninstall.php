<?php
/**
 * Wird von WordPress ausschließlich dann ausgeführt,
 * wenn das Plugin über das Backend gelöscht (nicht nur deaktiviert) wird.
 */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;
$table_name = $wpdb->prefix . 'mrba_rules';

// Tabelle sauber entfernen
// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
$wpdb->query( "DROP TABLE IF EXISTS {$table_name}" );

// Gespeicherte Plugin-Optionen aufräumen
delete_option( 'mrba_db_version' );
