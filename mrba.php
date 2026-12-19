<?php
/**
 * Plugin Name:       MRBA - Mike's Role Based Access
 * Description:       Datenbankbasierte, regelgesteuerte Zugriffs- und Menüverwaltung (First-Match-Wins).
 * Version:           1.0.4
 * Author:            Mike Dauda, Laxenburg, Österreich
 * Update URI:        https://github.com/MikeD-AT/mrba
 * Text Domain:       mrba
 * Requires at least: 6.5
 * Requires PHP:      7.4
 */

// Direkten Aufruf der Datei aus Sicherheitsgründen blockieren
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Plugin-Konstanten definieren
define( 'MRBA_VERSION', '1.0.4' );
define( 'MRBA_PATH', plugin_dir_path( __FILE__ ) );
define( 'MRBA_URL', plugin_dir_url( __FILE__ ) );

// Klassen einbinden
require_once MRBA_PATH . 'includes/class-mrba-db.php';
require_once MRBA_PATH . 'includes/class-mrba-guard.php';
if ( is_admin() ) {
	require_once MRBA_PATH . 'includes/class-mrba-admin.php';
}

// Bei Plugin-Aktivierung: Datenbanktabelle anlegen
register_activation_hook( __FILE__, [ 'MRBA_DB', 'create_table' ] );

// Plugin initialisieren
add_action( 'plugins_loaded', function() {
	MRBA_Guard::init();
	
	if ( is_admin() ) {
		MRBA_Admin::init();
	}
} );

add_filter( 'update_plugins_github.com', function( $update, array $plugin_data, string $plugin_file ) {
	if ( plugin_basename( __FILE__ ) !== $plugin_file ) {
		return $update;
	}

	$repo    = 'MikeD-AT/mrba'; // <--- Hier deinen GitHub-Usernamen eintragen!
	$api_url = 'https://api.github.com/repos/' . $repo . '/releases/latest';

	$response = wp_remote_get( $api_url, [
		'timeout'   => 10,
		'sslverify' => false,
		'headers'   => [ 'User-Agent' => 'WordPress-MRBA-Updater' ],
	] );

	if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
		return $update;
	}

	$release        = json_decode( wp_remote_retrieve_body( $response ) );
	$latest_version = ltrim( $release->tag_name ?? '', 'v' );

	if ( $latest_version && version_compare( $plugin_data['Version'], $latest_version, '<' ) ) {
		$download_url = $release->assets[0]->browser_download_url ?? $release->zipball_url;

		return [
			'slug'    => 'mrba',
			'version' => $latest_version,
			'url'     => $release->html_url,
			'package' => $download_url,
			'tested'  => get_bloginfo( 'version' )
		];
	}

	return $update;
}, 10, 3 );

add_filter( 'auto_update_plugin', function( $update, object $item ) {
	if ( 'mrba' === ( $item->slug ?? '' ) ) {
		return true;
	}
	return $update;
}, 10, 2 );
