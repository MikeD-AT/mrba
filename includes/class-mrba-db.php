<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MRBA_DB {

	/**
	 * Liefert den vollständigen Tabellennamen inkl. WP-Prefix
	 */
	public static function get_table_name(): string {
		global $wpdb;
		return $wpdb->prefix . 'mrba_rules';
	}

	/**
	 * Erstellt die Tabelle bei Plugin-Aktivierung
	 */
	public static function create_table(): void {
		global $wpdb;
		$table_name      = self::get_table_name();
		$charset_collate = $wpdb->get_charset_collate();

		// Wichtig für dbDelta: Genau zwei Leerzeichen nach PRIMARY KEY, keine Backticks!
		$sql = "CREATE TABLE $table_name (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			subject_type varchar(20) NOT NULL,
			subject_value varchar(100) NOT NULL,
			slug varchar(200) NOT NULL,
			status tinyint(1) NOT NULL DEFAULT 1,
			PRIMARY KEY  (id),
			KEY slug (slug(191))
		) $charset_collate;";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );

		update_option( 'mrba_db_version', MRBA_VERSION );
	}

	/**
	 * Prüft den Zugriff für einen Slug (First-Match-Wins)
	 */
	public static function has_access( string $slug, ?WP_User $user = null ): bool {
		global $wpdb;
		static $rules = null;

		// Regeln einmalig pro Seitenaufruf laden
		if ( null === $rules ) {
			$table_name = self::get_table_name();
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rules = $wpdb->get_results( "SELECT * FROM {$table_name} ORDER BY id ASC" );
		}

		if ( empty( $rules ) ) {
			return true; // Standard-Fallback: Erlaubt, wenn keine Regeln existieren
		}

		if ( null === $user ) {
			$user = wp_get_current_user();
		}

		$user_id    = (string) $user->ID;
		$user_roles = (array) $user->roles;
		$is_guest   = ( 0 === $user->ID );

		foreach ( $rules as $rule ) {
			if ( $rule->slug !== $slug ) {
				continue;
			}

			// 1. Passt die Rolle? (subject_type)
			$role_match = false;
			if ( '*' === $rule->subject_type ) {
				$role_match = true;
			} elseif ( 'guest' === $rule->subject_type && $is_guest ) {
				$role_match = true;
			} elseif ( in_array( $rule->subject_type, $user_roles, true ) ) {
				$role_match = true;
			}

			// 2. Passt der Benutzer? (subject_value)
			$user_match = false;
			if ( '*' === $rule->subject_value ) {
				$user_match = true;
			} elseif ( '0' === $rule->subject_value && $is_guest ) {
				$user_match = true;
			} elseif ( $rule->subject_value === $user_id ) {
				$user_match = true;
			}

			// Erst wenn BEIDES zutrifft, greift die Regel!
			if ( $role_match && $user_match ) {
				return (bool) $rule->status;
			}
		}

		return true; // Standard-Fallback, wenn keine Regel auf Slug + Subjekt passt
	}
}
