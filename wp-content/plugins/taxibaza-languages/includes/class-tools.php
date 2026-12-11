<?php
/**
 * Tools → TaxiBaza Languages: DeepL settings, translating listings that lack
 * translations, and cleaning up broken WPML translation links.
 *
 * @package TaxiBaza\Languages
 */

namespace TaxiBaza\Languages;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Tools {

	public const PAGE = 'tbl-languages';

	public static function init(): void {
		if ( ! is_admin() ) {
			return;
		}
		add_action( 'admin_menu', [ self::class, 'menu' ] );
		foreach ( [ 'save', 'test', 'backlog', 'cleanup' ] as $a ) {
			add_action( 'admin_post_tbl_' . $a, [ self::class, 'handle_' . $a ] );
		}
	}

	public static function menu(): void {
		add_management_page( 'TaxiBaza Languages', 'TaxiBaza Languages', 'manage_options', self::PAGE, [ self::class, 'render' ] );
	}

	private static function url( array $args = [] ): string {
		return add_query_arg( array_merge( [ 'page' => self::PAGE ], $args ), admin_url( 'tools.php' ) );
	}

	private static function guard( string $action ): void {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'tbl_' . $action ) ) {
			wp_die( esc_html__( 'Not allowed.', 'default' ) );
		}
	}

	private static function done( string $text, bool $ok = true ): void {
		set_transient( 'tbl_notice_' . get_current_user_id(), [ 'ok' => $ok, 'text' => $text ], 300 );
		wp_safe_redirect( self::url( [ 'done' => 1 ] ) );
		exit;
	}

	/** @param string $action Action name (tbl_ prefix is added). */
	private static function form( string $action, string $button, string $class = 'secondary', string $extra = '' ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline-block;margin:0 8px 8px 0">';
		echo '<input type="hidden" name="action" value="tbl_' . esc_attr( $action ) . '">';
		wp_nonce_field( 'tbl_' . $action );
		echo $extra; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts by the caller.
		submit_button( $button, $class, 'submit', false );
		echo '</form>';
	}

	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( isset( $_GET['diag'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view for admins.
			$rows = Groups::rows();
			foreach ( $rows as &$r ) {
				$p           = $r['id'] ? get_post( $r['id'] ) : null;
				$r['slug']   = $p ? $p->post_name : '';
				$r['title']  = $p ? mb_substr( $p->post_title, 0, 40 ) : '';
				$r['auto']   = $p ? (int) ( '' !== (string) get_post_meta( $p->ID, Auto_Translate::META_AUTO, true ) ) : 0;
				$r['held']   = $p ? (int) (bool) get_post_meta( $p->ID, Auto_Translate::META_HELD, true ) : 0;
			}
			unset( $r );
			echo '<div class="wrap"><script type="application/json" id="tbl-diag">' . wp_json_encode( [ 'rows' => $rows, 'slugs' => get_option( Slugs::DONE ), 'plan' => Slugs::plan() ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG ) . '</script></div>';
			return;
		}
		$s      = DeepL::settings();
		$notice = get_transient( 'tbl_notice_' . get_current_user_id() );
		if ( is_array( $notice ) && isset( $_GET['done'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			delete_transient( 'tbl_notice_' . get_current_user_id() );
		} else {
			$notice = null;
		}
		$backlog = Auto_Translate::backlog();
		$broken  = Groups::broken();
		$last    = get_option( DeepL::LAST_ERROR );
		?>
		<div class="wrap">
			<h1>TaxiBaza Languages</h1>
			<?php if ( $notice ) : ?>
				<div class="notice <?php echo $notice['ok'] ? 'notice-success' : 'notice-error'; ?>"><p><?php echo esc_html( (string) $notice['text'] ); ?></p></div>
			<?php endif; ?>

			<h2>1. Automatický preklad inzerátov (DeepL)</h2>
			<p>Keď moderátor zverejní inzerát, popis (short_description, poistenie, servis) sa preloží do ostatných jazykov stránky. Ostatné polia (mesto, cena, platformy, rok, prevodovka, palivo, záloha, fotky, kontakty) sa skopírujú. Preklady urobené ľuďmi sa neprepisujú.</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="tbl_save">
				<?php wp_nonce_field( 'tbl_save' ); ?>
				<table class="form-table" role="presentation">
					<tr><th scope="row">Zapnuté</th><td><label><input type="checkbox" name="on" value="1"<?php checked( $s['on'] ); ?>> Prekladať inzeráty pri zverejnení</label></td></tr>
					<tr><th scope="row"><label for="tbl-key">DeepL API key</label></th><td><input class="regular-text" type="password" id="tbl-key" name="key" value="" autocomplete="new-password" placeholder="<?php echo esc_attr( '' !== $s['key'] ? 'uložený — nechajte prázdne, ak nemeníte' : 'xxxxxxxx-xxxx-…:fx' ); ?>"><p class="description">deepl.com → Account → API Keys. Free kľúč končí na „:fx“ (500 000 znakov mesačne zadarmo).</p></td></tr>
				</table>
				<p>Stav: <strong><?php echo DeepL::enabled() ? 'zapnuté' : 'vypnuté'; ?></strong></p>
				<?php submit_button(); ?>
			</form>
			<?php self::form( 'test', 'Skontrolovať pripojenie k DeepL' ); ?>
			<?php if ( is_array( $last ) && ! empty( $last['at'] ) ) : ?>
				<p><strong>Posledná chyba DeepL:</strong> <?php echo esc_html( wp_date( 'd.m.Y H:i', (int) $last['at'] ) . ' — ' . (string) $last['message'] ); ?></p>
			<?php endif; ?>

			<h2>2. Zverejnené inzeráty bez prekladu: <?php echo (int) count( $backlog ); ?></h2>
			<?php if ( $backlog ) : ?>
				<p>ID: <?php echo esc_html( implode( ', ', array_slice( $backlog, 0, 40 ) ) . ( count( $backlog ) > 40 ? ' …' : '' ) ); ?></p>
				<?php
				if ( DeepL::enabled() ) {
					self::form( 'backlog', 'Preložiť teraz (do 10 inzerátov)', 'primary' );
					echo '<p class="description">Zvyšok sa preloží automaticky každú hodinu.</p>';
				} else {
					echo '<p class="description">Najprv zapnite DeepL vyššie.</p>';
				}
				?>
			<?php endif; ?>

			<h2>3. Pokazené prepojenia prekladov (WPML): <?php echo (int) count( $broken ); ?></h2>
			<p>Záznamy WPML bez príspevku (prázdne miesta po vymazaných prekladoch). Kvôli nim sa inzerát nezobrazoval v jazyku, kde „prekladom“ bol prázdny záznam. Inzeráty v koši sa tu neuvádzajú.</p>
			<?php if ( $broken ) : ?>
				<table class="widefat striped" style="max-width:720px">
					<thead><tr><th>ID prekladu</th><th>Skupina (trid)</th><th>Jazyk</th><th>Stav</th><th>Originál</th></tr></thead>
					<tbody>
					<?php
					$groups = Groups::by_trid();
					foreach ( $broken as $r ) {
						$o = Groups::original_of( $groups[ $r['trid'] ] ?? [] );
						$state = $r['exists'] ? 'v koši' : ( $r['id'] ? 'príspevok vymazaný' : 'prázdny záznam bez príspevku' );
						echo '<tr><td>' . ( $r['id'] ? (int) $r['id'] : '—' ) . '</td><td>' . (int) $r['trid'] . '</td><td>' . esc_html( strtoupper( (string) $r['lang'] ) ) . '</td><td>' . esc_html( $state ) . '</td><td>' . ( $o ? (int) $o['id'] . ' ' . esc_html( get_the_title( (int) $o['id'] ) ) : '—' ) . '</td></tr>';
					}
					?>
					</tbody>
				</table>
				<p>Vyčistiť = odstrániť tieto prázdne záznamy z tabuliek WPML. Žiadny inzerát ani preklad sa nevymaže.</p>
				<?php self::form( 'cleanup', 'Vyčistiť pokazené prepojenia', 'primary' ); ?>
			<?php endif; ?>
		</div>
		<?php
	}

	public static function handle_save(): void {
		self::guard( 'save' );
		$old = DeepL::settings();
		$key = trim( (string) wp_unslash( $_POST['key'] ?? '' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated by the pattern below.
		$key = '' !== $key ? (string) preg_replace( '/[^A-Za-z0-9:\-]/', '', $key ) : $old['key'];
		update_option( DeepL::OPTION, [ 'on' => ! empty( $_POST['on'] ), 'key' => $key ], false );
		Auto_Translate::schedule();
		self::done( 'Uložené.' );
	}

	public static function handle_test(): void {
		self::guard( 'test' );
		$r = DeepL::usage();
		self::done( $r['text'], $r['ok'] );
	}

	public static function handle_backlog(): void {
		self::guard( 'backlog' );
		$r = Auto_Translate::run_backlog( 10 );
		self::done( sprintf( 'Preložené: %d, s chybou: %d, zostáva: %d.', $r['done'], $r['failed'], $r['left'] ), 0 === $r['failed'] );
	}

	public static function handle_cleanup(): void {
		self::guard( 'cleanup' );
		$r = self::cleanup();
		self::done( sprintf( 'Odstránené prázdne záznamy: %d.', $r['rows'] ) );
	}

	/** @return array{rows:int,posts:int} */
	public static function cleanup(): array {
		global $wpdb;
		$rows  = 0;
		$posts = 0;
		foreach ( Groups::broken() as $r ) {
			$tid = (int) ( $r['tid'] ?? 0 );
			if ( ! $tid ) {
				continue;
			}
			$wpdb->delete( $wpdb->prefix . 'icl_translation_status', [ 'translation_id' => $tid ], [ '%d' ] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$rows += (int) $wpdb->delete( $wpdb->prefix . 'icl_translations', [ 'translation_id' => $tid ], [ '%d' ] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		Groups::flush();
		do_action( 'wpml_cache_clear' );
		if ( function_exists( 'wp_cache_flush_group' ) ) {
			wp_cache_flush_group( 'post' );
		}
		return [ 'rows' => $rows, 'posts' => $posts ];
	}
}
