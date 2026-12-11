<?php
/**
 * Moderation in /panel/?tab=chat ("Nahlásenia"): open reports with the
 * conversation, hide / restore a message, ban / allow a user, dismiss.
 * A new report also sends an e-mail (Slovak) to the support address.
 *
 * @package TaxiBaza\Chat
 */

namespace TaxiBaza\Chat;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Moderation {

	public const NONCE = 'tbc_moderate';

	public static function init(): void {
		add_filter( 'template_include', [ self::class, 'swap_template' ], 99 );
		add_action( 'admin_post_tbc_moderate', [ self::class, 'handle' ] );
		add_action( 'wp_footer', [ self::class, 'nav_link_script' ], 99 );
		add_action( 'tbc_reported', [ self::class, 'mail_support' ], 10, 2 );
	}

	private static function on_panel(): bool {
		return is_page_template( 'page-front-admin.php' ) && Access::is_moderator();
	}

	public static function is_tab(): bool {
		return self::on_panel() && isset( $_GET['tab'] ) && 'chat' === sanitize_key( wp_unslash( $_GET['tab'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	public static function panel_url( array $args = [] ): string {
		$base = function_exists( 'tb_url' ) ? tb_url( '/panel/' ) : home_url( '/panel/' );
		return add_query_arg( array_merge( [ 'tab' => 'chat' ], $args ), $base );
	}

	/** @param string $template Template. */
	public static function swap_template( $template ) {
		return self::is_tab() ? dirname( __DIR__ ) . '/templates/panel-chat.php' : $template;
	}

	public static function open_count(): int {
		global $wpdb;
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM " . DB::t( 'reports' ) . " WHERE status = 'open'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
	}

	/** @return object[] */
	public static function reports( string $status = 'open', int $limit = 50 ): array {
		global $wpdb;
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . DB::t( 'reports' ) . ' WHERE status = %s ORDER BY id DESC LIMIT %d', $status, $limit ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/** @return object[] Last messages of a conversation (moderator view, hidden ones included). */
	public static function transcript( int $thread_id, int $limit = 30 ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . DB::t( 'messages' ) . ' WHERE thread_id = %d ORDER BY id DESC LIMIT %d', $thread_id, $limit ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return array_reverse( (array) $rows );
	}

	public static function nav_link_script(): void {
		if ( ! self::on_panel() || self::is_tab() ) {
			return;
		}
		$n     = self::open_count();
		$label = t( 'mod_tab', 'sk' ) . ( $n ? ' (' . $n . ')' : '' );
		printf(
			"<script>(function(){var u=%s,l=%s;function add(sel,cls){document.querySelectorAll(sel).forEach(function(n){if(n.querySelector('[data-tbc-nav]'))return;var a=document.createElement('a');a.href=u;a.className=cls;a.setAttribute('data-tbc-nav','1');a.textContent=l;var ref=n.querySelector('a[href*=\"tab=blog\"]');ref?n.insertBefore(a,ref.nextSibling):n.appendChild(a);});}add('.tb-fa-nav__inner','tb-fa-nav__tab');add('.tb-fa-mobile-nav__drawer','tb-fa-mobile-nav__link');})();</script>\n",
			wp_json_encode( self::panel_url() ),
			wp_json_encode( $label )
		);
	}

	public static function form( string $act, int $report, int $target, string $label, string $class = 'tb-fa-btn tb-fa-btn--outline' ): string {
		return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="tbc-mod-form">'
			. '<input type="hidden" name="action" value="tbc_moderate">'
			. '<input type="hidden" name="act" value="' . esc_attr( $act ) . '">'
			. '<input type="hidden" name="report" value="' . (int) $report . '">'
			. '<input type="hidden" name="target" value="' . (int) $target . '">'
			. wp_nonce_field( self::NONCE, '_wpnonce', true, false )
			. '<button type="submit" class="' . esc_attr( $class ) . '">' . esc_html( $label ) . '</button></form>';
	}

	public static function handle(): void {
		if ( ! Access::is_moderator() || ! check_admin_referer( self::NONCE ) ) {
			wp_die( 'Forbidden', 403 );
		}
		global $wpdb;
		$act    = sanitize_key( wp_unslash( $_POST['act'] ?? '' ) );
		$report = absint( wp_unslash( $_POST['report'] ?? 0 ) );
		$target = absint( wp_unslash( $_POST['target'] ?? 0 ) );
		switch ( $act ) {
			case 'hide':
			case 'restore':
				$wpdb->update( DB::t( 'messages' ), [ 'status' => 'hide' === $act ? 'hidden' : 'ok' ], [ 'id' => $target ] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				break;
			case 'ban':
				update_user_meta( $target, Access::BANNED, time() );
				break;
			case 'unban':
				delete_user_meta( $target, Access::BANNED );
				break;
			case 'dismiss':
			case 'resolve':
				$wpdb->update( DB::t( 'reports' ), [ 'status' => 'dismiss' === $act ? 'dismissed' : 'resolved' ], [ 'id' => $report ] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				break;
		}
		wp_safe_redirect( self::panel_url( [ 'done' => $act ] ) . '#r' . $report );
		exit;
	}

	/**
	 * @param int $report_id Report.
	 * @param int $thread_id Conversation.
	 */
	public static function mail_support( $report_id, $thread_id ): void {
		$to = function_exists( 'tb_opt' ) ? (string) tb_opt( 'tb_contact_email', '' ) : '';
		$to = is_email( $to ) ? $to : (string) get_option( 'admin_email' );
		wp_mail( $to, '[TaxiBaza.sk] Nové nahlásenie v chate', "V chate bolo nahlásené správanie používateľa.\n\nSkontrolovať: " . self::panel_url() . '#r' . (int) $report_id );
	}
}
