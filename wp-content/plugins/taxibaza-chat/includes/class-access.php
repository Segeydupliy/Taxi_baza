<?php
/**
 * Who may use the chat.
 *
 * Settings → TaxiBaza Chat → "Zapnuté pre": off / testers (user IDs) / all.
 * So it can be switched on for a few test accounts on the live site first.
 * A moderator can ban a user from writing (user meta tbc_banned).
 *
 * @package TaxiBaza\Chat
 */

namespace TaxiBaza\Chat;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Access {

	public const OPTION  = 'tbc_settings';
	public const BANNED  = 'tbc_banned';
	public const NO_MAIL = 'tbc_no_mail';

	/** @return array{mode:string,testers:int[]} */
	public static function settings(): array {
		$s = get_option( self::OPTION, [] );
		$s = is_array( $s ) ? $s : [];
		return [
			'mode'    => in_array( $s['mode'] ?? '', [ 'off', 'testers', 'all' ], true ) ? $s['mode'] : 'testers',
			'testers' => array_values( array_filter( array_map( 'absint', (array) ( $s['testers'] ?? [] ) ) ) ),
		];
	}

	public static function enabled_for( int $user_id ): bool {
		if ( ! $user_id ) {
			return false;
		}
		$s = self::settings();
		if ( 'all' === $s['mode'] ) {
			return true;
		}
		if ( 'testers' === $s['mode'] ) {
			return in_array( $user_id, $s['testers'], true ) || user_can( $user_id, 'manage_options' );
		}
		return false;
	}

	public static function is_banned( int $user_id ): bool {
		return (bool) get_user_meta( $user_id, self::BANNED, true );
	}

	public static function is_moderator( int $user_id = 0 ): bool {
		$user_id = $user_id ?: get_current_user_id();
		return $user_id && ( user_can( $user_id, 'manage_options' ) || user_can( $user_id, 'edit_others_posts' ) );
	}

	/** Name shown to the other side ("Adam V." when the fleets plugin is there). */
	public static function name( int $user_id ): string {
		if ( class_exists( '\TaxiBaza\Fleets\Public_Owner' ) ) {
			$n = \TaxiBaza\Fleets\Public_Owner::short_name( $user_id );
			if ( '' !== $n ) {
				return $n;
			}
		}
		$u = get_userdata( $user_id );
		return $u ? (string) $u->display_name : '—';
	}

	public static function touch( int $user_id ): void {
		$last = (int) get_user_meta( $user_id, 'tbc_seen', true );
		if ( time() - $last > 60 ) {
			update_user_meta( $user_id, 'tbc_seen', time() );
		}
	}

	public static function seen( int $user_id ): int {
		return (int) get_user_meta( $user_id, 'tbc_seen', true );
	}
}
