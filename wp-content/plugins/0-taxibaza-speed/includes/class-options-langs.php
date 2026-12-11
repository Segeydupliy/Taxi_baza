<?php
/**
 * Theme options page ("Контент сайту", ACF) and languages.
 *
 * One scheme: the options page holds the Slovak original; Ukrainian, English
 * and Russian are WPML String Translation entries (context taxi-rental-options).
 * - Saving the page with the admin switched to UK / EN / RU writes the texts
 *   that were changed as translations into that language (what the editor
 *   expects), instead of hidden per-language copies that visitors never saw.
 * - Saving in Slovak changes only Slovak; the other languages keep their
 *   translations (see WPML_Guard::keep_translations()).
 * - A notice on the options page says which language is being edited.
 *
 * @package TaxiBaza\Speed
 */

namespace TaxiBaza\Speed;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Options_Langs {

	/** @var array<string,string> name => value before the save (non-default language). */
	private static array $before = [];

	public static function init(): void {
		add_action( 'acf/save_post', [ self::class, 'before' ], 1 );
		add_action( 'acf/save_post', [ self::class, 'after' ], 30 );
		add_action( 'admin_notices', [ self::class, 'notice' ] );
	}

	private static function lang(): string {
		$l = apply_filters( 'wpml_current_language', null );
		return is_string( $l ) && '' !== $l ? $l : 'sk';
	}

	private static function default_lang(): string {
		$l = apply_filters( 'wpml_default_language', null );
		return is_string( $l ) && '' !== $l ? $l : 'sk';
	}

	private static function is_options( $post_id ): bool {
		return is_string( $post_id ) && ( 'options' === $post_id || 'option' === $post_id || str_starts_with( $post_id, 'options_' ) );
	}

	/** @return array<string,string> field name => submitted string value */
	private static function submitted(): array {
		$out = [];
		if ( empty( $_POST['acf'] ) || ! is_array( $_POST['acf'] ) || ! function_exists( 'acf_get_field' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- ACF verified its nonce.
			return $out;
		}
		foreach ( wp_unslash( $_POST['acf'] ) as $key => $value ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			if ( ! is_string( $value ) ) {
				continue;
			}
			$field = acf_get_field( (string) $key );
			if ( $field && ! empty( $field['name'] ) && in_array( $field['type'] ?? '', [ 'text', 'textarea', 'wysiwyg', 'url', 'email' ], true ) ) {
				$out[ (string) $field['name'] ] = $value;
			}
		}
		return $out;
	}

	public static function before( $post_id ): void {
		if ( ! self::is_options( $post_id ) || self::lang() === self::default_lang() ) {
			return;
		}
		foreach ( array_keys( self::submitted() ) as $name ) {
			self::$before[ $name ] = (string) apply_filters( 'wpml_translate_single_string', (string) get_option( 'options_' . $name, '' ), WPML_Guard::OPTIONS_CTX, $name, self::lang() );
		}
	}

	public static function after( $post_id ): void {
		if ( ! self::is_options( $post_id ) || ! function_exists( 'icl_add_string_translation' ) ) {
			return;
		}
		$lang = self::lang();
		if ( $lang === self::default_lang() ) {
			return;
		}
		global $wpdb;
		$n = 0;
		foreach ( self::submitted() as $name => $value ) {
			$value = trim( $value );
			if ( '' === $value || ( self::$before[ $name ] ?? null ) === $value ) {
				continue; // Unchanged: keep the translation that is there.
			}
			$sk = (string) get_option( 'options_' . $name, '' );
			if ( '' === $sk || $sk === $value ) {
				continue;
			}
			$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}icl_strings WHERE context = %s AND name = %s", WPML_Guard::OPTIONS_CTX, $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			if ( ! $id ) {
				do_action( 'wpml_register_single_string', WPML_Guard::OPTIONS_CTX, $name, $sk, false, 'sk' );
				$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}icl_strings WHERE context = %s AND name = %s", WPML_Guard::OPTIONS_CTX, $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			}
			if ( $id ) {
				icl_add_string_translation( $id, $lang, wp_kses_post( $value ), 10 );
				$n++;
			}
		}
		if ( $n ) {
			set_transient( 'tbs_opt_saved_' . get_current_user_id(), [ $lang, $n ], 120 );
		}
	}

	public static function notice(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! str_contains( (string) $screen->id, 'taxibaza' ) && ! str_contains( (string) $screen->id, 'acf-options' ) ) {
			return;
		}
		$lang  = self::lang();
		$saved = get_transient( 'tbs_opt_saved_' . get_current_user_id() );
		if ( is_array( $saved ) ) {
			delete_transient( 'tbs_opt_saved_' . get_current_user_id() );
			printf( '<div class="notice notice-success"><p>%s</p></div>', esc_html( sprintf( 'Uložené ako preklad (%s): %d text(y). Ostatné jazyky sa nezmenili.', strtoupper( (string) $saved[0] ), (int) $saved[1] ) ) );
		}
		$msg = $lang === self::default_lang()
			? 'Upravujete slovenský originál. Preklady (UK/EN/RU) zostanú, kým ich nezmeníte — prepnite jazyk hore v lište alebo použite WPML → String Translation.'
			: sprintf( 'Upravujete preklad: %s. Zmenené texty sa uložia len do tohto jazyka; slovenský originál a ostatné jazyky sa nezmenia.', strtoupper( $lang ) );
		printf( '<div class="notice notice-info"><p>%s</p></div>', esc_html( $msg ) );
	}
}
