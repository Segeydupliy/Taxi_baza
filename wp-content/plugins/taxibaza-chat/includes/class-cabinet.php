<?php
/**
 * Cabinet → "Správy" tab (Figma "User Messages"), the unread badge, the
 * settings page (Settings → TaxiBaza Chat).
 *
 * The theme shows the tab when `tbc_cabinet_enabled` returns true and renders
 * its body with do_action( 'tbc_cabinet_messages' ).
 *
 * @package TaxiBaza\Chat
 */

namespace TaxiBaza\Chat;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Cabinet {

	public static function init(): void {
		add_filter( 'tbc_cabinet_enabled', [ self::class, 'enabled' ] );
		add_filter( 'tbc_cabinet_unread', [ self::class, 'unread' ] );
		add_action( 'tbc_cabinet_messages', [ self::class, 'render' ] );
		add_action( 'wp_enqueue_scripts', [ self::class, 'assets' ], 30 );
		add_action( 'admin_menu', [ self::class, 'menu' ] );
		add_action( 'rest_api_init', [ self::class, 'routes' ] );
	}

	public static function enabled( $v = false ): bool {
		return Access::enabled_for( get_current_user_id() );
	}

	public static function unread( $v = 0 ): int {
		return self::enabled() ? Store::unread_total( get_current_user_id() ) : 0;
	}

	public static function is_messages_tab(): bool {
		return is_page_template( 'page-dashboard.php' ) && 'messages' === sanitize_key( wp_unslash( $_GET['tab'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	public static function assets(): void {
		if ( ! is_user_logged_in() || ! self::enabled() ) {
			return;
		}
		wp_enqueue_style( 'tbc-chat', plugins_url( 'assets/chat.css', FILE ), [], VERSION );
		if ( ! self::is_messages_tab() ) {
			return;
		}
		wp_enqueue_script( 'tbc-chat', plugins_url( 'assets/chat.js', FILE ), [], VERSION, true );
		wp_localize_script(
			'tbc-chat',
			'tbcChat',
			[
				'rest'    => esc_url_raw( rest_url( Rest::NS . '/' ) ),
				'nonce'   => wp_create_nonce( 'wp_rest' ),
				'lang'    => I18n::lang(),
				'me'      => get_current_user_id(),
				'open'    => absint( wp_unslash( $_GET['thread'] ?? 0 ) ), // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				'mail'    => ! get_user_meta( get_current_user_id(), Access::NO_MAIL, true ),
				'poll'    => 5000,
				'boot'    => Rest::boot(
					get_current_user_id(),
					absint( wp_unslash( $_GET['thread'] ?? 0 ) ), // phpcs:ignore WordPress.Security.NonceVerification.Recommended
					absint( wp_unslash( $_GET['listing'] ?? 0 ) ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				),
				'i18n'    => I18n::all(),
			]
		);
	}

	public static function render(): void {
		echo '<div id="tbc-app" class="tbc" data-state="loading"><div class="tbc__loading" aria-busy="true"></div></div>';
	}

	public static function routes(): void {
		register_rest_route(
			Rest::NS,
			'/prefs',
			[
				'methods'             => 'POST',
				'permission_callback' => [ Rest::class, 'can_use' ],
				'callback'            => static function ( \WP_REST_Request $r ) {
					if ( $r->get_param( 'mail' ) ) {
						delete_user_meta( get_current_user_id(), Access::NO_MAIL );
					} else {
						update_user_meta( get_current_user_id(), Access::NO_MAIL, 1 );
					}
					return [ 'mail' => (bool) $r->get_param( 'mail' ) ];
				},
			]
		);
	}

	/* ---------------- Settings → TaxiBaza Chat ---------------- */

	public static function menu(): void {
		add_options_page( 'TaxiBaza Chat', 'TaxiBaza Chat', 'manage_options', 'tbc-settings', [ self::class, 'settings_page' ] );
	}

	public static function settings_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( isset( $_POST['tbc_save'] ) && check_admin_referer( 'tbc_settings' ) ) {
			$mode    = sanitize_key( wp_unslash( $_POST['mode'] ?? 'testers' ) );
			$testers = array_filter( array_map( 'absint', preg_split( '/[\s,]+/', (string) wp_unslash( $_POST['testers'] ?? '' ) ) ) );
			$words   = sanitize_textarea_field( wp_unslash( $_POST['words'] ?? '' ) );
			update_option( Access::OPTION, [ 'mode' => $mode, 'testers' => array_values( $testers ), 'words' => $words ], false );
			echo '<div class="notice notice-success"><p>Uložené.</p></div>';
		}
		$s     = Access::settings();
		$raw   = get_option( Access::OPTION, [] );
		$words = is_array( $raw ) && isset( $raw['words'] ) ? (string) $raw['words'] : implode( "\n", Filter::DEFAULT_WORDS );
		?>
		<div class="wrap">
			<h1>TaxiBaza Chat</h1>
			<form method="post">
				<?php wp_nonce_field( 'tbc_settings' ); ?>
				<table class="form-table" role="presentation">
					<tr><th>Zapnuté pre</th><td>
						<label><input type="radio" name="mode" value="off" <?php checked( 'off', $s['mode'] ); ?>> Nikoho (vypnuté)</label><br>
						<label><input type="radio" name="mode" value="testers" <?php checked( 'testers', $s['mode'] ); ?>> Len testovacie účty (a administrátorov)</label><br>
						<label><input type="radio" name="mode" value="all" <?php checked( 'all', $s['mode'] ); ?>> Všetkých</label>
					</td></tr>
					<tr><th><label for="tbc-testers">Testovacie účty (ID)</label></th><td><input id="tbc-testers" class="regular-text" name="testers" value="<?php echo esc_attr( implode( ', ', $s['testers'] ) ); ?>"><p class="description">ID používateľov oddelené čiarkou.</p></td></tr>
					<tr><th><label for="tbc-words">Zakázané slová</label></th><td><textarea id="tbc-words" name="words" rows="6" class="large-text"><?php echo esc_textarea( $words ); ?></textarea><p class="description">Jedno slovo alebo frázu na riadok, v ľubovoľnom jazyku. Odkazy na iné stránky a reklama sa blokujú vždy.</p></td></tr>
				</table>
				<p><button class="button button-primary" name="tbc_save" value="1">Uložiť</button></p>
			</form>
		</div>
		<?php
	}
}
