<?php
/**
 * Texts in the visitor's language (WPML current language; Slovak by default).
 *
 * @package TaxiBaza\Chat
 */

namespace TaxiBaza\Chat;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class I18n {

	public const LANGS = [ 'sk', 'uk', 'en', 'ru' ];

	/** @var array<string,string[]>|null */
	private static ?array $strings = null;

	/** Test hook. */
	public static ?string $force = null;

	public static function lang( ?string $lang = null ): string {
		$lang = $lang ?? self::$force ?? (string) apply_filters( 'wpml_current_language', null );
		return in_array( $lang, self::LANGS, true ) ? $lang : 'sk';
	}

	/** Language of a user (the one they last used the cabinet in). */
	public static function user_lang( int $user_id ): string {
		return self::lang( (string) get_user_meta( $user_id, 'tbc_lang', true ) ?: 'sk' );
	}

	public static function t( string $key, ?string $lang = null ): string {
		if ( null === self::$strings ) {
			self::$strings = (array) require __DIR__ . '/strings.php';
		}
		$row = self::$strings[ $key ] ?? null;
		if ( ! $row ) {
			return $key;
		}
		$i = array_search( self::lang( $lang ), self::LANGS, true );
		return (string) ( $row[ $i ] ?? $row[0] );
	}

	/** @return array<string,string> All texts of a language (for the browser script). */
	public static function all( ?string $lang = null ): array {
		if ( null === self::$strings ) {
			self::$strings = (array) require __DIR__ . '/strings.php';
		}
		$out = [];
		foreach ( array_keys( self::$strings ) as $k ) {
			if ( ! str_starts_with( $k, 'mail_' ) ) {
				$out[ $k ] = self::t( $k, $lang );
			}
		}
		return $out;
	}
}

function t( string $key, ?string $lang = null ): string {
	return I18n::t( $key, $lang );
}
