<?php
/**
 * Tools → TaxiBaza log: read the PHP error log (debug.log / error_log) for a
 * time window, without downloading the whole file (it is several GB).
 * The window is found by binary search on the "[dd-Mon-YYYY HH:MM:SS UTC]"
 * timestamps PHP writes at the start of each entry. Read-only, admins only.
 *
 * @package TaxiBaza\Speed
 */

namespace TaxiBaza\Speed;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Log_Viewer {

	public const PAGE = 'tbs-log';

	public static function init(): void {
		add_action( 'admin_menu', [ self::class, 'menu' ] );
	}

	public static function menu(): void {
		add_management_page( 'TaxiBaza log', 'TaxiBaza log', 'manage_options', self::PAGE, [ self::class, 'render' ] );
	}

	/** @return string[] Existing log files. */
	public static function files(): array {
		$out = [];
		foreach ( [ WP_CONTENT_DIR . '/debug.log', (string) ini_get( 'error_log' ), ABSPATH . 'error_log', WP_CONTENT_DIR . '/error_log' ] as $f ) {
			if ( '' !== $f && is_file( $f ) && is_readable( $f ) ) {
				$out[ realpath( $f ) ] = realpath( $f );
			}
		}
		return array_values( $out );
	}

	/** Unix time of the first timestamped line at/after $pos, or null. */
	private static function time_at( $fh, int $pos, int $size, ?int &$line_start ) {
		fseek( $fh, $pos );
		if ( $pos > 0 ) {
			fgets( $fh ); // Skip the partial line.
		}
		for ( $i = 0; $i < 200 && ftell( $fh ) < $size; $i++ ) {
			$start = ftell( $fh );
			$line  = fgets( $fh, 8192 );
			if ( false === $line ) {
				break;
			}
			if ( preg_match( '/^\[(\d{2}-[A-Za-z]{3}-\d{4} \d{2}:\d{2}:\d{2})(?: ([A-Za-z\/_+-]+))?\]/', $line, $m ) ) {
				$t = strtotime( $m[1] . ' ' . ( $m[2] ?? 'UTC' ) );
				if ( false !== $t ) {
					$line_start = $start;
					return $t;
				}
			}
		}
		return null;
	}

	/**
	 * Lines between two times (UTC).
	 *
	 * @return array{lines:string[],size:int,first:?string,last:?string,truncated:bool}
	 */
	public static function window( string $file, int $from, int $to, string $grep = '', int $max = 400 ): array {
		$size = (int) filesize( $file );
		$fh   = fopen( $file, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		$out  = [ 'lines' => [], 'size' => $size, 'first' => null, 'last' => null, 'truncated' => false ];
		if ( ! $fh ) {
			return $out;
		}
		$ls = 0;
		$t0 = self::time_at( $fh, 0, $size, $ls );
		$tl = self::time_at( $fh, max( 0, $size - 65536 ), $size, $ls );
		$out['first'] = $t0 ? gmdate( 'Y-m-d H:i:s', $t0 ) : null;
		$out['last']  = $tl ? gmdate( 'Y-m-d H:i:s', $tl ) : null;
		// Binary search: first entry with time >= $from.
		$lo = 0;
		$hi = $size;
		for ( $i = 0; $i < 64 && $hi - $lo > 4096; $i++ ) {
			$mid = intdiv( $lo + $hi, 2 );
			$t   = self::time_at( $fh, $mid, $size, $ls );
			if ( null === $t || $t >= $from ) {
				$hi = $mid;
			} else {
				$lo = $mid;
			}
		}
		fseek( $fh, $lo );
		if ( $lo > 0 ) {
			fgets( $fh );
		}
		$cur = null;
		while ( ! feof( $fh ) ) {
			$line = fgets( $fh, 16384 );
			if ( false === $line ) {
				break;
			}
			if ( preg_match( '/^\[(\d{2}-[A-Za-z]{3}-\d{4} \d{2}:\d{2}:\d{2})(?: ([A-Za-z\/_+-]+))?\]/', $line, $m ) ) {
				$cur = strtotime( $m[1] . ' ' . ( $m[2] ?? 'UTC' ) );
			}
			if ( null === $cur || $cur < $from ) {
				continue;
			}
			if ( $cur > $to ) {
				break;
			}
			if ( '' !== $grep && false === stripos( $line, $grep ) ) {
				continue;
			}
			$out['lines'][] = rtrim( mb_substr( $line, 0, 2000 ) );
			if ( count( $out['lines'] ) >= $max ) {
				$out['truncated'] = true;
				break;
			}
		}
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		return $out;
	}

	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only view.
		$files = self::files();
		$file  = isset( $_GET['f'] ) && in_array( wp_unslash( $_GET['f'] ), $files, true ) ? (string) wp_unslash( $_GET['f'] ) : ( $files[0] ?? '' );
		$from  = isset( $_GET['from'] ) ? sanitize_text_field( wp_unslash( $_GET['from'] ) ) : gmdate( 'Y-m-d H:i', time() - HOUR_IN_SECONDS );
		$to    = isset( $_GET['to'] ) ? sanitize_text_field( wp_unslash( $_GET['to'] ) ) : gmdate( 'Y-m-d H:i' );
		$grep  = isset( $_GET['grep'] ) ? sanitize_text_field( wp_unslash( $_GET['grep'] ) ) : '';
		// phpcs:enable
		echo '<div class="wrap"><h1>TaxiBaza log</h1><form method="get"><input type="hidden" name="page" value="' . esc_attr( self::PAGE ) . '">';
		echo '<p><select name="f">';
		foreach ( $files as $f ) {
			printf( '<option value="%1$s"%2$s>%1$s (%3$s MB)</option>', esc_attr( $f ), selected( $f, $file, false ), esc_html( number_format_i18n( filesize( $f ) / 1048576, 1 ) ) );
		}
		echo '</select> UTC from <input name="from" value="' . esc_attr( $from ) . '"> to <input name="to" value="' . esc_attr( $to ) . '"> contains <input name="grep" value="' . esc_attr( $grep ) . '"> <button class="button button-primary">Show</button></p></form>';
		if ( '' === $file ) {
			echo '<p>No readable log file. ini error_log: ' . esc_html( (string) ini_get( 'error_log' ) ) . '</p></div>';
			return;
		}
		$w = self::window( $file, (int) strtotime( $from . ' UTC' ), (int) strtotime( $to . ' UTC' ), $grep );
		echo '<p>File ' . esc_html( $file ) . ', entries from ' . esc_html( (string) $w['first'] ) . ' to ' . esc_html( (string) $w['last'] ) . ' UTC. Lines shown: ' . count( $w['lines'] ) . ( $w['truncated'] ? ' (limit reached)' : '' ) . '</p>';
		echo '<script type="application/json" id="tbs-log">' . wp_json_encode( $w['lines'], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG ) . '</script>';
		echo '<pre style="white-space:pre-wrap;max-height:70vh;overflow:auto;background:#fff;padding:12px;border:1px solid #ccd0d4">' . esc_html( implode( "\n", $w['lines'] ) ) . '</pre></div>';
	}
}
