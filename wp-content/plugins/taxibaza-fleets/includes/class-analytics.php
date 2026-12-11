<?php
/**
 * GA4 events (G-82EESDNFQV), see assets/ga4-events.js.
 *
 * The script is a separate file on every front-end page, after the theme's
 * main.js — not a Complianz "statistics" script.
 *
 * Events that happen on the server right before a redirect are handed to the
 * browser in a short-lived cookie (tbf_ga):
 * - sign_up        { method: email|google, account_type: owner|driver|fleet }
 * - listing_submit { listing_id, account_type: owner|fleet } — a new listing
 *                   sent to moderation (first time, not edits of a live one).
 * The browser script takes them from the cookie on whatever page comes next —
 * also a page served from the WP Rocket cache — and keeps them (localStorage)
 * until the visitor has allowed statistics cookies, then sends them once.
 * Before (≤ 0.15): printed by PHP on the next page and kept 60 s only, so a
 * new user who had not clicked the cookie banner yet was never counted.
 * Only IDs and types — no names, e-mails, phones or texts.
 *
 * @package TaxiBaza\Fleets
 */

namespace TaxiBaza\Fleets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Analytics {

	public const COOKIE = 'tbf_ga';

	/** @var array<string,array{0:string,1:array<string,string>}> Events of this request, by key. */
	private static array $queued = [];

	/** New account of this request (its type is known only after the role is set). */
	private static int $new_user = 0;

	private static string $method = '';

	public static function init(): void {
		add_action( 'wp_enqueue_scripts', [ self::class, 'enqueue' ], 40 );
		add_action( 'user_register', [ self::class, 'on_register' ], 30 );
		add_action( 'set_user_role', [ self::class, 'on_role' ], 30 );
		add_action( 'updated_user_meta', [ self::class, 'on_meta' ], 30, 3 );
		add_action( 'added_user_meta', [ self::class, 'on_meta' ], 30, 3 );
		add_action( 'transition_post_status', [ self::class, 'on_listing' ], 30, 3 );
	}

	/** owner | driver | fleet */
	public static function account_type( int $user_id ): string {
		$type = (string) get_user_meta( $user_id, 'account_type', true );
		if ( '' === $type ) {
			$user  = get_userdata( $user_id );
			$roles = $user ? (array) $user->roles : [];
			foreach ( [ 'fleet', 'car_owner', 'driver' ] as $r ) {
				if ( in_array( $r, $roles, true ) ) {
					$type = $r;
					break;
				}
			}
		}
		if ( 'fleet' === $type || Status::is_fleet( $user_id ) ) {
			return 'fleet';
		}
		return 'driver' === $type ? 'driver' : 'owner';
	}

	/**
	 * Hand an event to the browser (same key = replaced, e.g. the account type
	 * becoming known a moment after the account was created).
	 *
	 * @param array<string,string> $params Event parameters (IDs and types only).
	 */
	public static function later( string $name, array $params, string $key = '' ): void {
		self::$queued[ '' !== $key ? $key : $name . count( self::$queued ) ] = [ $name, array_map( 'strval', $params ) ];
		if ( headers_sent() ) {
			return;
		}
		$value = rawurlencode( (string) wp_json_encode( array_values( self::$queued ) ) );
		// Readable by the page script on purpose (it moves the events to its queue and deletes the cookie).
		setcookie( self::COOKIE, $value, [ 'expires' => time() + 1800, 'path' => '/', 'secure' => is_ssl(), 'httponly' => false, 'samesite' => 'Lax' ] ); // phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.cookies_setcookie
		$_COOKIE[ self::COOKIE ] = $value;
	}

	public static function enqueue(): void {
		if ( is_admin() ) {
			return;
		}
		$deps = wp_script_is( 'taxi-rental-main', 'registered' ) ? [ 'taxi-rental-main' ] : [];
		wp_enqueue_script( 'tbf-ga4-events', plugins_url( 'assets/ga4-events.js', FILE ), $deps, VERSION, true );
	}

	/** sign_up: form (tb_action=register) or Google. */
	public static function on_register( $user_id ): void {
		$user_id = (int) $user_id;
		$method  = '';
		if ( isset( $_POST['tb_action'] ) && 'register' === sanitize_key( wp_unslash( $_POST['tb_action'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the core verified it.
			$method = 'email';
		} elseif ( isset( $_GET['tb_google'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$method = 'google';
		}
		if ( '' === $method ) {
			return;
		}
		self::$new_user = $user_id;
		self::$method   = $method;
		self::sign_up();
	}

	private static function sign_up(): void {
		if ( ! self::$new_user || user_can( self::$new_user, 'manage_options' ) ) {
			return;
		}
		self::later( 'sign_up', [ 'method' => self::$method, 'account_type' => self::account_type( self::$new_user ) ], 'sign_up' );
	}

	/** The core sets the role right after creating the account. */
	public static function on_role( $user_id ): void {
		if ( (int) $user_id === self::$new_user ) {
			self::sign_up();
		}
	}

	public static function on_meta( $meta_id, $user_id, $key ): void {
		if ( 'account_type' === $key && (int) $user_id === self::$new_user ) {
			self::sign_up();
		}
	}

	/**
	 * listing_submit: a new listing sent to moderation from the add-listing form.
	 *
	 * @param string   $new  New status.
	 * @param string   $old  Old status.
	 * @param \WP_Post $post Post.
	 */
	public static function on_listing( $new, $old, $post ): void {
		if ( 'pending' !== $new || ! $post instanceof \WP_Post || 'car_listing' !== $post->post_type ) {
			return;
		}
		if ( ! in_array( $old, [ 'new', 'auto-draft', 'draft' ], true ) || ! wp_doing_ajax() ) {
			return;
		}
		if ( 'tb_submit_listing' !== sanitize_key( wp_unslash( $_POST['action'] ?? '' ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the core verified it.
			return;
		}
		$type = 'fleet' === self::account_type( (int) $post->post_author ) ? 'fleet' : 'owner';
		self::later( 'listing_submit', [ 'listing_id' => (string) $post->ID, 'account_type' => $type ], 'listing_submit_' . $post->ID );
	}
}
