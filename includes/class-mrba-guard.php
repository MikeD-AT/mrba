<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MRBA_Guard {

	public static function init(): void {
		// 1. Direktaufruf von Seiten/Beiträgen prüfen
		add_action( 'template_redirect', [ __CLASS__, 'protect_singular_content' ] );

		// 2. Menüeinträge im Frontend filtern (im Admin-Menü-Editor bleiben sie sichtbar!)
		if ( ! is_admin() ) {
			// klassische Menüs
			add_filter( 'wp_get_nav_menu_items', [ __CLASS__, 'filter_menu_items' ], 10, 3 );
			// Menüs für Block Themes
			add_filter( 'render_block', [ __CLASS__, 'filter_navigation_block_item' ], 10, 2 );
		}
	
		// 3. Backend (/wp-admin/) & Admin-Bar für normale Nutzer sperren
		add_action( 'after_setup_theme', [ __CLASS__, 'hide_admin_bar' ] );
		add_action( 'admin_init', [ __CLASS__, 'block_wp_admin_access' ] );
	}

	public static function hide_admin_bar(): void {
		// Schwarze Admin-Leiste oben im Frontend ausblenden
		if ( ! current_user_can( 'edit_posts' ) ) {
			show_admin_bar( false );
		}
	}

	public static function block_wp_admin_access(): void {
		// Direktaufruf von /wp-admin/ abfangen (AJAX-Requests aber erlauben!)
		if ( is_admin() && ! wp_doing_ajax() && ! MRBA_DB::has_access( 'wp-admin' ) ) {
			wp_safe_redirect( home_url() );
			exit;
		}
	}

	public static function protect_singular_content(): void {
		// wenn rolle:user diese Seite nicht sehen darf, ...
		$slug = '';

		if ( is_singular() ) {
			$slug = get_post_field( 'post_name', get_queried_object_id() );
		} elseif ( is_category() ) {
			$term = get_queried_object();
			$slug = $term->slug ?? '';
		}

		// ... dann ab auf die HP
		if ( $slug && ! MRBA_DB::has_access( $slug ) ) {
			wp_safe_redirect( home_url() );
			exit;
		}
	}

	public static function filter_navigation_block_item( string $block_content, array $block ): string {
		// filtert Block-Menüs (Seiten, Beiträge, Links, Untermenüs)
		$nav_blocks = [ 'core/navigation-link', 'core/navigation-submenu' ];

		if ( ! in_array( $block['blockName'] ?? '', $nav_blocks, true ) ) {
			return $block_content;
		}

		$slug = '';
		if ( ! empty( $block['attrs']['id'] ) ) {
			$slug = get_post_field( 'post_name', (int) $block['attrs']['id'] );
		} elseif ( ! empty( $block['attrs']['url'] ) ) {
			$path = trim( (string) wp_parse_url( $block['attrs']['url'], PHP_URL_PATH ), '/' );
			$slug = basename( $path );
		}

		// 1. Falls das Menü-Element selbst einen Slug hat und gesperrt ist -> weg damit
		if ( $slug && ! MRBA_DB::has_access( $slug ) ) {
			return '';
		}

		// 2. Falls es ein Submenu-Container ohne eigenen Link ist (z.B. "#"),
		// prüfen wir, ob darin mehr als das eine äußere <li> (also mindestens 1 Kind-<li>) existiert.
		if ( 'core/navigation-submenu' === $block['blockName'] && empty( $slug ) ) {
			if ( substr_count( $block_content, '<li' ) <= 1 ) {
				return '';
			}
		}

		return $block_content;
	}

	
	
	
	
	public static function filter_menu_items( array $items, $menu, array $args ): array {
		// filtert klassische Menüs (Seiten, Beiträge, Links, Untermenüs)
		$allowed_ids = [];
		$parents_with_children = [];

		// Durchlauf 1: Direkt verbotene Einträge rauswerfen
		foreach ( $items as $key => $item ) {
			$slug = '';

			if ( 'post_type' === $item->type && ! empty( $item->object_id ) ) {
				$slug = get_post_field( 'post_name', $item->object_id );
			} elseif ( 'custom' === $item->type && ! empty( $item->url ) ) {
				$path = trim( (string) wp_parse_url( $item->url, PHP_URL_PATH ), '/' );
				$slug = basename( $path );
			}

			if ( $slug && ! MRBA_DB::has_access( $slug ) ) {
				unset( $items[ $key ] );
				continue;
			}

			$allowed_ids[ $item->ID ] = true;
		}

		// Durchlauf 2: Verwaiste Unterpunkte entfernen (falls Elternpunkt gesperrt war)
		foreach ( $items as $key => $item ) {
			$parent_id = (int) $item->menu_item_parent;
			if ( $parent_id > 0 && ! isset( $allowed_ids[ $parent_id ] ) ) {
				unset( $items[ $key ] );
				unset( $allowed_ids[ $item->ID ] );
				continue;
			}

			// Merken, welche Elternpunkte noch mindestens ein sichtbares Kind haben
			if ( $parent_id > 0 ) {
				$parents_with_children[ $parent_id ] = true;
			}
		}

		// Durchlauf 3: Leere Platzhalter-Hauptmenüs (z.B. URL "#") ohne Kinder entfernen
		foreach ( $items as $key => $item ) {
			$is_placeholder = ( 'custom' === $item->type && ( empty( $item->url ) || '#' === trim( $item->url ) ) );
			if ( $is_placeholder && ! isset( $parents_with_children[ $item->ID ] ) ) {
				unset( $items[ $key ] );
			}
		}

		return $items;
	}

}
