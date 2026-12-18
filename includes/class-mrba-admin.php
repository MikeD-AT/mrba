<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MRBA_Admin {

	public static function init(): void {
		add_action( 'admin_menu', [ __CLASS__, 'add_admin_menu' ] );
		add_action( 'admin_init', [ __CLASS__, 'handle_actions' ] );
	}

	public static function add_admin_menu(): void {
		// Menüpunkt unter "Einstellungen -> MRBA" registrieren
		add_options_page(
			'MRBA Zugriffsregeln',
			'MRBA',
			'manage_options',
			'mrba-rules',
			[ __CLASS__, 'render_admin_page' ]
		);
	}

	public static function handle_actions(): void {
		// Verarbeitet Formular-Eingaben (Hinzufügen, Löschen, Sortieren)
		if ( ! isset( $_GET['page'] ) || 'mrba-rules' !== $_GET['page'] ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		global $wpdb;
		$table_name = MRBA_DB::get_table_name();

		// 1. Neue Regel speichern
		if ( isset( $_POST['mrba_add_rule'] ) && check_admin_referer( 'mrba_rule_action', 'mrba_nonce' ) ) {
			$role_val = sanitize_text_field( wp_unslash( $_POST['rule_role'] ?? '' ) );
			$user_val = sanitize_text_field( wp_unslash( $_POST['rule_user'] ?? '' ) );
			$slug     = sanitize_title( wp_unslash( $_POST['slug'] ?? '' ) );
			$status   = isset( $_POST['status'] ) ? (int) $_POST['status'] : 0;

			if ( '' !== $role_val && '' !== $user_val && '' !== $slug ) {
				$wpdb->insert(
					$table_name,
					[
						'subject_type'  => $role_val,
						'subject_value' => $user_val,
						'slug'          => $slug,
						'status'        => $status,
					],
					[ '%s', '%s', '%s', '%d' ]
				);
				wp_safe_redirect( admin_url( 'options-general.php?page=mrba-rules&msg=added' ) );
				exit;
			}
		}

		// 2. Regel löschen
		if ( isset( $_GET['action'], $_GET['id'] ) && 'delete' === $_GET['action'] && check_admin_referer( 'mrba_row_action' ) ) {
			$id = absint( $_GET['id'] );
			$wpdb->delete( $table_name, [ 'id' => $id ], [ '%d' ] );
			wp_safe_redirect( admin_url( 'options-general.php?page=mrba-rules&msg=deleted' ) );
			exit;
		}

		// 3. Priorität ändern (IDs zweier benachbarter Zeilen tauschen)
		if ( isset( $_GET['action'], $_GET['id'] ) && in_array( $_GET['action'], [ 'up', 'down' ], true ) && check_admin_referer( 'mrba_row_action' ) ) {
			$current_id = absint( $_GET['id'] );
			$direction  = $_GET['action'];

			// Nachbar-Datensatz suchen
			if ( 'up' === $direction ) {
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$neighbor = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table_name} WHERE id < %d ORDER BY id DESC LIMIT 1", $current_id ) );
			} else {
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$neighbor = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table_name} WHERE id > %d ORDER BY id ASC LIMIT 1", $current_id ) );
			}

			if ( $neighbor ) {
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$current = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table_name} WHERE id = %d", $current_id ) );
				if ( $current ) {
					// Inhalte der beiden Zeilen tauschen, damit die Auto-Increment IDs intakt bleiben
					$wpdb->update(
						$table_name,
						[
							'subject_type'  => $neighbor->subject_type,
							'subject_value' => $neighbor->subject_value,
							'slug'          => $neighbor->slug,
							'status'        => $neighbor->status,
						],
						[ 'id' => $current->id ]
					);
					$wpdb->update(
						$table_name,
						[
							'subject_type'  => $current->subject_type,
							'subject_value' => $current->subject_value,
							'slug'          => $current->slug,
							'status'        => $current->status,
						],
						[ 'id' => $neighbor->id ]
					);
				}
			}
			wp_safe_redirect( admin_url( 'options-general.php?page=mrba-rules&msg=moved' ) );
			exit;
		}
	}

	/**
	 * Rendert die HTML-Oberfläche im Backend
	 */
	public static function render_admin_page(): void {
		global $wpdb;
		$table_name = MRBA_DB::get_table_name();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rules = $wpdb->get_results( "SELECT * FROM {$table_name} ORDER BY id ASC" );

		// Alle WP-Rollen und Benutzer für das Dropdown laden
		$roles = wp_roles()->roles;
		$users = get_users( [ 'fields' => [ 'ID', 'user_login', 'display_name' ] ] );
		?>
		<div class="wrap">
			<h1>MRBA – Rollenbasierte Zugriffsregeln</h1>
			<p>Auswertung erfolgt von oben nach unten (<strong>First-Match-Wins</strong>). Sobald eine Regel auf Subjekt und Slug passt, wird abgebrochen.</p>

			<!-- Formular für neue Regel -->
			<form method="post" style="background:#fff; padding:15px 20px; border:1px solid #ccd0d4; margin-bottom:20px;">
				<?php wp_nonce_field( 'mrba_rule_action', 'mrba_nonce' ); ?>
				<h2 style="margin-top:0;">Neue Regel hinzufügen</h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="mrba_role">Rolle</label></th>
						<td>
							<select name="rule_role" id="mrba_role" required>
								<option value="*">* (Alle Rollen / Jeder)</option>
								<option value="guest">guest (Nicht eingeloggt)</option>
								<?php foreach ( $roles as $role_slug => $role_info ) : ?>
									<option value="<?php echo esc_attr( $role_slug ); ?>">
										<?php echo esc_html( translate_user_role( $role_info['name'] ) ); ?> (<?php echo esc_html( $role_slug ); ?>)
									</option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="mrba_user">Benutzer</label></th>
						<td>
							<select name="rule_user" id="mrba_user" required>
								<option value="*">* (Alle Benutzer)</option>
								<option value="0">0 (Gast / Nicht eingeloggt)</option>
								<?php foreach ( $users as $u ) : ?>
									<option value="<?php echo esc_attr( $u->ID ); ?>">
										<?php echo esc_html( $u->display_name ); ?> (<?php echo esc_html( $u->user_login ); ?> / ID <?php echo esc_html( $u->ID ); ?>)
									</option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="mrba_slug">Seiten-/Beitrags-Slug</label></th>
						<td>
							<input name="slug" type="text" id="mrba_slug" class="regular-text" placeholder="z.B. kundenbereich" required>
							<p class="description">Der URL-Teil der Seite (ohne Domain und Schrägstriche).</p>
						</td>
					</tr>
					<tr>
						<th scope="row">Zugriff</th>
						<td>
							<label style="margin-right:15px;">
								<input type="radio" name="status" value="1" checked> <span style="color:green; font-weight:bold;">Erlauben (1)</span>
							</label>
							<label>
								<input type="radio" name="status" value="0"> <span style="color:#d63638; font-weight:bold;">Verbieten (0)</span>
							</label>
						</td>
					</tr>
				</table>
				<?php submit_button( 'Regel speichern', 'primary', 'mrba_add_rule' ); ?>
			</form>

			<!-- Tabelle der bestehenden Regeln -->
			<table class="wp-list-table widefat fixed striped">
				<thead>
					<tr>
						<th style="width:60px;">ID</th>
						<th style="width:90px;">Sortieren</th>
						<th>Rolle:Benutzer</th>
						<th>Slug</th>
						<th>Status</th>
						<th style="width:100px;">Aktion</th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $rules ) ) : ?>
						<tr>
							<td colspan="6">Noch keine Regeln vorhanden. Standardmäßig ist alles erlaubt.</td>
						</tr>
					<?php else : ?>
						<?php foreach ( $rules as $index => $rule ) : ?>
							<?php
							$up_url   = wp_nonce_url( admin_url( 'options-general.php?page=mrba-rules&action=up&id=' . $rule->id ), 'mrba_row_action' );
							$down_url = wp_nonce_url( admin_url( 'options-general.php?page=mrba-rules&action=down&id=' . $rule->id ), 'mrba_row_action' );
							$del_url  = wp_nonce_url( admin_url( 'options-general.php?page=mrba-rules&action=delete&id=' . $rule->id ), 'mrba_row_action' );
							?>
							<tr>
								<td><?php echo esc_html( $rule->id ); ?></td>
								<td>
									<?php if ( $index > 0 ) : ?>
										<a href="<?php echo esc_url( $up_url ); ?>" class="button button-small" title="Nach oben">▲</a>
									<?php endif; ?>
									<?php if ( $index < count( $rules ) - 1 ) : ?>
										<a href="<?php echo esc_url( $down_url ); ?>" class="button button-small" title="Nach unten">▼</a>
									<?php endif; ?>
								</td>
								<td>
									<code><?php echo esc_html( $rule->subject_type ); ?></code> : <strong><?php echo esc_html( $rule->subject_value ); ?></strong>
								</td>
								<td><code><?php echo esc_html( $rule->slug ); ?></code></td>
								<td>
									<?php if ( (int) $rule->status === 1 ) : ?>
										<span style="color:green; font-weight:bold;">✔ Erlaubt</span>
									<?php else : ?>
										<span style="color:#d63638; font-weight:bold;">✖ Verboten</span>
									<?php endif; ?>
								</td>
								<td>
									<a href="<?php echo esc_url( $del_url ); ?>" style="color:#d63638;" onclick="return confirm('Regel wirklich löschen?');">Löschen</a>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
		</div>
		<?php
	}
}
