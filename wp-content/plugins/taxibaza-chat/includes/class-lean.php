<?php
/**
 * Keeps the "lean requests" must-use plugin in place.
 *
 * Every request on this hosting boots ~25 plugins (2–4 s). The chat polls the
 * server, so its API requests load only the plugins it needs. The filter lives
 * in a must-use plugin because it has to run before regular plugins load.
 *
 * @package TaxiBaza\Chat
 */

namespace TaxiBaza\Chat;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Lean {

	const FILE   = 'tbc-lean-rest.php';
	const OPTION = 'tbc_lean_version';

	private static function source(): string {
		return dirname( __DIR__ ) . '/mu/' . self::FILE;
	}

	private static function target(): string {
		return WPMU_PLUGIN_DIR . '/' . self::FILE;
	}

	public static function maybe_install(): void {
		if ( get_option( self::OPTION ) === VERSION && is_file( self::target() ) ) {
			return;
		}
		self::install();
	}

	public static function install(): void {
		if ( ! is_dir( WPMU_PLUGIN_DIR ) && ! wp_mkdir_p( WPMU_PLUGIN_DIR ) ) {
			return;
		}
		if ( @copy( self::source(), self::target() ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
			update_option( self::OPTION, VERSION, true );
		}
	}

	public static function remove(): void {
		if ( is_file( self::target() ) ) {
			wp_delete_file( self::target() );
		}
		delete_option( self::OPTION );
	}
}
