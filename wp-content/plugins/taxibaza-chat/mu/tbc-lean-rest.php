<?php
/**
 * Plugin Name: TaxiBaza Chat – lean requests
 * Description: Installed and removed automatically by the TaxiBaza Chat plugin. Chat API requests (/wp-json/tbc/v1/…) load only the plugins the chat needs, so each request is fast. Every other request is untouched.
 * Author: Results Factory
 * Version: 1
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

( static function (): void {
	$uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : ''; // phpcs:ignore
	if ( false === strpos( $uri, '/wp-json/tbc/v1/' ) && false === stripos( $uri, 'rest_route=/tbc/v1/' ) && false === stripos( $uri, 'rest_route=%2Ftbc%2Fv1%2F' ) ) {
		return;
	}
	if ( ! is_file( WP_PLUGIN_DIR . '/taxibaza-chat/taxibaza-chat.php' ) ) {
		return;
	}
	$keep = [
		'taxibaza-chat',               // The chat itself.
		'taxibaza-fleets',             // Public owner names ("Adam V.").
		'taxi-rental-core',            // Roles and account rules.
		'advanced-custom-fields-pro',  // Theme helpers expect ACF.
		'sitepress-multilingual-cms',  // Listing in the reader's language.
		'wp-mail-smtp',                // Report notifications to support.
	];
	add_filter(
		'option_active_plugins',
		static function ( $plugins ) use ( $keep ) {
			return array_values(
				array_filter(
					(array) $plugins,
					static fn( $p ) => in_array( strtok( (string) $p, '/' ), $keep, true )
				)
			);
		},
		1
	);
} )();
