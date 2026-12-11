<?php
/**
 * What a message may contain, and how fast one may write.
 *
 * - No links to other websites (taxibaza.sk links are fine).
 * - No advertising (Telegram/WhatsApp channel invitations, "promo", "earn …").
 * - No words from the stop list (Settings → TaxiBaza Chat; a short default list).
 * - Max length 2000; max 15 messages a minute and 300 a day; accounts younger
 *   than a day: 40 a day.
 * Phone numbers are allowed in private conversations (owners and drivers
 * agree on the handover); only the moderator decides about them.
 *
 * @package TaxiBaza\Chat
 */

namespace TaxiBaza\Chat;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Filter {

	public const MAX_LEN       = 2000;
	public const PER_MINUTE    = 15;
	public const PER_DAY       = 300;
	public const PER_DAY_NEW   = 40;
	public const DEFAULT_WORDS = [ 'casino', 'kasíno', 'казино', 'viagra', 'bitcoin', 'биткоин', 'біткоїн', 'crypto signal' ];

	/** @var callable|null Test hook: fn( int $user_id, int $seconds ): int — messages sent in the window. */
	public static $counter = null;

	/** Allowed hosts in links. */
	public static function own_hosts(): array {
		$h = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		return array_values( array_unique( array_filter( [ $h, preg_replace( '/^www\./', '', $h ), 'taxibaza.sk', 'www.taxibaza.sk' ] ) ) );
	}

	/** @return string '' or the error key. */
	public static function check_text( string $text ): string {
		$text = trim( $text );
		if ( '' === $text ) {
			return 'err_generic';
		}
		if ( mb_strlen( $text ) > self::MAX_LEN ) {
			return 'err_long';
		}
		if ( self::has_foreign_link( $text ) ) {
			return 'err_links';
		}
		if ( self::looks_like_ad( $text ) ) {
			return 'err_ads';
		}
		if ( self::has_stop_word( $text ) ) {
			return 'err_words';
		}
		return '';
	}

	public static function has_foreign_link( string $text ): bool {
		$own = self::own_hosts();
		if ( preg_match_all( '~\b(?:https?://|www\.)([a-z0-9.-]+\.[a-z]{2,})~iu', $text, $m ) ) {
			foreach ( $m[1] as $host ) {
				if ( ! in_array( strtolower( $host ), $own, true ) ) {
					return true;
				}
			}
		}
		// Bare domains: example.com/…, bit.ly/…, t.me/…
		if ( preg_match_all( '~(?<![@\w.])([a-z0-9-]+(?:\.[a-z0-9-]+)*\.(?:com|net|org|info|biz|io|me|ly|gg|xyz|ru|ua|sk|cz|eu|de|pl|hu|at|top|site|online|shop|link|app|tk|ml|ga|cf))(?:/[^\s]*)?(?![\w.])~iu', $text, $m ) ) {
			foreach ( $m[1] as $host ) {
				if ( ! in_array( strtolower( $host ), $own, true ) ) {
					return true;
				}
			}
		}
		return false;
	}

	public static function looks_like_ad( string $text ): bool {
		$t = mb_strtolower( $text );
		$patterns = [
			'~\bt\.me/~u',
			'~\b(chat|wa)\.whatsapp\.com~u',
			'~(?:join|subscribe|pridajte sa|prihláste sa na odber|підпишіться|подпишитесь|приєднуйтесь|вступайте)\b.{0,40}(?:channel|kanál|канал|group|skupin|груп)~u',
			'~\b(?:promo ?code|promokód|промокод)~u',
			'~(?:earn|zarob|заробі|заработ)\w*.{0,30}(?:\$|€|usd|eur|denne|daily|щодня|в день|ежедневно)~u',
		];
		foreach ( $patterns as $p ) {
			if ( preg_match( $p, $t ) ) {
				return true;
			}
		}
		return false;
	}

	/** @return string[] */
	public static function stop_words(): array {
		$s     = get_option( Access::OPTION, [] );
		$words = is_array( $s ) && ! empty( $s['words'] ) ? preg_split( '/[\r\n,]+/', (string) $s['words'] ) : self::DEFAULT_WORDS;
		return array_values( array_filter( array_map( static fn( $w ) => mb_strtolower( trim( (string) $w ) ), (array) $words ) ) );
	}

	public static function has_stop_word( string $text ): bool {
		$t = mb_strtolower( $text );
		foreach ( self::stop_words() as $w ) {
			if ( '' !== $w && preg_match( '~(?<![\p{L}])' . preg_quote( $w, '~' ) . '(?![\p{L}])~u', $t ) ) {
				return true;
			}
		}
		return false;
	}

	private static function sent( int $user_id, int $seconds ): int {
		if ( self::$counter ) {
			return (int) call_user_func( self::$counter, $user_id, $seconds );
		}
		global $wpdb;
		return (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare( 'SELECT COUNT(*) FROM ' . DB::t( 'messages' ) . ' WHERE user_id = %d AND created_at > %s', $user_id, gmdate( 'Y-m-d H:i:s', time() - $seconds ) ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);
	}

	/** '' or 'err_rate'. */
	public static function check_rate( int $user_id ): string {
		if ( Access::is_moderator( $user_id ) ) {
			return '';
		}
		if ( self::sent( $user_id, MINUTE_IN_SECONDS ) >= self::PER_MINUTE ) {
			return 'err_rate';
		}
		$user  = get_userdata( $user_id );
		$young = $user && ( time() - (int) strtotime( (string) $user->user_registered . ' UTC' ) ) < DAY_IN_SECONDS;
		if ( self::sent( $user_id, DAY_IN_SECONDS ) >= ( $young ? self::PER_DAY_NEW : self::PER_DAY ) ) {
			return 'err_rate';
		}
		return '';
	}
}
