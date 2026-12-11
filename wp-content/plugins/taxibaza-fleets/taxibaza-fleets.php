<?php
/**
 * Plugin Name:       TaxiBaza Fleets
 * Description:       Fleet (flotila) profiles, profile moderation, visibility of fleet listings and the public fleet pages (/flotily/) for TaxiBaza.sk. Works on top of taxi-rental-core without changing its data.
 * Version:           0.16.1
 * Requires at least: 6.4
 * Requires PHP:      8.1
 * Author:            Results Factory
 * Text Domain:       taxibaza-fleets
 *
 * @package TaxiBaza\Fleets
 */

namespace TaxiBaza\Fleets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const VERSION = '0.16.1';
const FILE    = __FILE__;

require_once __DIR__ . '/includes/class-i18n.php';
require_once __DIR__ . '/includes/class-status.php';
require_once __DIR__ . '/includes/class-visibility.php';
require_once __DIR__ . '/includes/class-lock.php';
require_once __DIR__ . '/includes/class-role-switch.php';
require_once __DIR__ . '/includes/class-profile.php';
require_once __DIR__ . '/includes/class-cabinet.php';
require_once __DIR__ . '/includes/class-admin-panel.php';
require_once __DIR__ . '/includes/class-registration.php';
require_once __DIR__ . '/includes/class-notifications.php';
require_once __DIR__ . '/includes/class-mailer.php';
require_once __DIR__ . '/includes/class-dashboard-queue.php';
require_once __DIR__ . '/includes/class-consent.php';
require_once __DIR__ . '/includes/class-phone-verify.php';
require_once __DIR__ . '/includes/class-listing-fleet.php';
require_once __DIR__ . '/includes/class-listing-photos.php';
require_once __DIR__ . '/includes/class-listing-limits.php';
require_once __DIR__ . '/includes/class-listing-cleanup.php';
require_once __DIR__ . '/includes/class-analytics.php';
require_once __DIR__ . '/includes/class-public-owner.php';
require_once __DIR__ . '/includes/class-rented.php';
require_once __DIR__ . '/includes/class-city-hub.php';
require_once __DIR__ . '/includes/class-icons.php';
require_once __DIR__ . '/includes/class-directory.php';
require_once __DIR__ . '/includes/class-fleet-view.php';
require_once __DIR__ . '/includes/class-fleet-pages.php';
require_once __DIR__ . '/includes/class-work-request.php';
require_once __DIR__ . '/includes/class-menu.php';
require_once __DIR__ . '/includes/functions.php';

add_action(
	'plugins_loaded',
	static function (): void {
		I18n::init();
		Status::init();
		Visibility::init();
		Lock::init();
		Role_Switch::init();
		Profile::init();
		Cabinet::init();
		Admin_Panel::init();
		Registration::init();
		Notifications::init();
		Mailer::init();
		Dashboard_Queue::init();
		Consent::init();
		Phone_Verify::init();
		Listing_Fleet::init();
		Listing_Photos::init();
		Listing_Limits::init();
		Listing_Cleanup::init();
		Analytics::init();
		Public_Owner::init();
		Rented::init();
		City_Hub::init();
		Directory::init();
		Fleet_Pages::init();
		Work_Request::init();
		Menu::init();
	},
	20
);

register_activation_hook( __FILE__, [ Status::class, 'on_activate' ] );
register_activation_hook( __FILE__, [ Fleet_Pages::class, 'on_activate' ] );
