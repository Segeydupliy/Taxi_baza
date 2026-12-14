<?php
/**
 * Plugin Name:       TaxiBaza Chat
 * Description:       Messages between drivers and car owners in the cabinet (Figma "User Messages"): conversations per listing, read receipts, block / delete / report, link & ad filter, e-mail notifications, moderation in /panel/. 4 languages.
 * Version:           0.2.0
 * Requires at least: 6.4
 * Requires PHP:      8.1
 * Author:            Results Factory
 * Text Domain:       taxibaza-chat
 *
 * @package TaxiBaza\Chat
 */

namespace TaxiBaza\Chat;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const VERSION = '0.2.0';
const FILE    = __FILE__;

require_once __DIR__ . '/includes/strings.php';
require_once __DIR__ . '/includes/class-i18n.php';
require_once __DIR__ . '/includes/class-db.php';
require_once __DIR__ . '/includes/class-access.php';
require_once __DIR__ . '/includes/class-filter.php';
require_once __DIR__ . '/includes/class-store.php';
require_once __DIR__ . '/includes/class-rest.php';
require_once __DIR__ . '/includes/class-cabinet.php';
require_once __DIR__ . '/includes/class-listing.php';
require_once __DIR__ . '/includes/class-notify.php';
require_once __DIR__ . '/includes/class-moderation.php';
require_once __DIR__ . '/includes/class-lean.php';

register_activation_hook(
	__FILE__,
	static function (): void {
		DB::install();
		Lean::install();
	}
);
register_deactivation_hook( __FILE__, [ Lean::class, 'remove' ] );

add_action(
	'plugins_loaded',
	static function (): void {
		DB::maybe_upgrade();
		Lean::maybe_install();
		Rest::init();
		Cabinet::init();
		Listing::init();
		Notify::init();
		Moderation::init();
	}
);
