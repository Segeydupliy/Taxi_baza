<?php
/**
 * REST API for the cabinet chat (namespace tbc/v1, logged-in users only).
 *
 * GET    /threads?q=                  conversations
 * GET    /threads/<id>?before=        one conversation (header + last messages / older page)
 * GET    /sync?thread=<id>&after=<m>  polling: new messages, read receipts, list changes, unread count
 * POST   /threads/<id>/messages       text
 * POST   /threads/<id>/read           upto
 * POST   /threads/<id>/block          on=1|0
 * POST   /threads/<id>/report         reason, message
 * DELETE /threads/<id>                hide for me
 * POST   /start                       listing, text → new or existing conversation
 *
 * @package TaxiBaza\Chat
 */

namespace TaxiBaza\Chat;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Rest {

	public const NS = 'tbc/v1';

	public static function init(): void {
		add_action( 'rest_api_init', [ self::class, 'routes' ] );
	}

	public static function routes(): void {
		$auth = [ self::class, 'can_use' ];
		$id   = [ 'id' => [ 'validate_callback' => static fn( $v ) => is_numeric( $v ) ] ];
		register_rest_route( self::NS, '/threads', [ 'methods' => 'GET', 'callback' => [ self::class, 'threads' ], 'permission_callback' => $auth ] );
		register_rest_route(
			self::NS,
			'/threads/(?P<id>\d+)',
			[
				[ 'methods' => 'GET', 'callback' => [ self::class, 'thread' ], 'permission_callback' => $auth, 'args' => $id ],
				[ 'methods' => 'DELETE', 'callback' => [ self::class, 'hide' ], 'permission_callback' => $auth, 'args' => $id ],
			]
		);
		register_rest_route( self::NS, '/threads/(?P<id>\d+)/messages', [ 'methods' => 'POST', 'callback' => [ self::class, 'send' ], 'permission_callback' => $auth, 'args' => $id ] );
		register_rest_route( self::NS, '/threads/(?P<id>\d+)/read', [ 'methods' => 'POST', 'callback' => [ self::class, 'read' ], 'permission_callback' => $auth, 'args' => $id ] );
		register_rest_route( self::NS, '/threads/(?P<id>\d+)/block', [ 'methods' => 'POST', 'callback' => [ self::class, 'block' ], 'permission_callback' => $auth, 'args' => $id ] );
		register_rest_route( self::NS, '/threads/(?P<id>\d+)/report', [ 'methods' => 'POST', 'callback' => [ self::class, 'report' ], 'permission_callback' => $auth, 'args' => $id ] );
		register_rest_route( self::NS, '/sync', [ 'methods' => 'GET', 'callback' => [ self::class, 'sync' ], 'permission_callback' => $auth ] );
		register_rest_route( self::NS, '/start', [ 'methods' => 'POST', 'callback' => [ self::class, 'start' ], 'permission_callback' => $auth ] );
		register_rest_route( self::NS, '/listing/(?P<id>\d+)', [ 'methods' => 'GET', 'callback' => [ self::class, 'listing' ], 'permission_callback' => $auth, 'args' => $id ] );
	}

	public static function can_use(): bool {
		$uid = get_current_user_id();
		if ( ! Access::enabled_for( $uid ) ) {
			return false;
		}
		Access::touch( $uid );
		return true;
	}

	private static function lang( \WP_REST_Request $r ): void {
		$l = sanitize_key( (string) $r->get_param( 'lang' ) );
		if ( in_array( $l, I18n::LANGS, true ) ) {
			I18n::$force = $l;
			do_action( 'wpml_switch_language', $l );
			if ( (string) get_user_meta( get_current_user_id(), 'tbc_lang', true ) !== $l ) {
				update_user_meta( get_current_user_id(), 'tbc_lang', $l );
			}
		}
	}

	private static function error( string $key, int $status = 400 ): \WP_Error {
		$msg = 'err_long' === $key ? sprintf( t( $key ), Filter::MAX_LEN ) : t( $key );
		return new \WP_Error( 'tbc_' . $key, $msg, [ 'status' => $status, 'key' => $key ] );
	}

	private static function own_thread( \WP_REST_Request $r ): int {
		$id = (int) $r['id'];
		return isset( Store::participants( $id )[ get_current_user_id() ] ) ? $id : 0;
	}

	public static function threads( \WP_REST_Request $r ) {
		self::lang( $r );
		$uid = get_current_user_id();
		return [ 'threads' => Store::threads_for( $uid, (string) $r->get_param( 'q' ) ), 'unread' => Store::unread_total( $uid ) ];
	}

	/** @return array<string,mixed> */
	private static function header( int $thread_id, int $uid ): array {
		$t     = Store::thread( $thread_id );
		$other = Store::other( $thread_id, $uid );
		$block = Store::write_block( $thread_id, $uid );
		return [
			'id'      => $thread_id,
			'other'   => Store::user_card( $other ),
			'listing' => Store::listing_card( (int) ( $t->listing_id ?? 0 ) ),
			'state'   => $block, // '', you_blocked, blocked_you, banned.
		];
	}

	public static function thread( \WP_REST_Request $r ) {
		self::lang( $r );
		$id = self::own_thread( $r );
		if ( ! $id ) {
			return self::error( 'err_generic', 404 );
		}
		return self::thread_payload( $id, get_current_user_id(), (int) $r->get_param( 'before' ) );
	}

	/** @return array<string,mixed> */
	public static function thread_payload( int $id, int $uid, int $before = 0 ): array {
		$msgs = Store::messages( $id, $uid, 0, $before, 40 );
		if ( $msgs && ! $before ) {
			Store::mark_read( $id, $uid, (int) end( $msgs )['id'] );
		}
		return [ 'thread' => self::header( $id, $uid ), 'messages' => $msgs, 'more' => count( $msgs ) >= 40 ];
	}

	/**
	 * Everything the chat needs on first paint, printed into the page so it
	 * does not wait for extra round trips (each one boots the whole site).
	 *
	 * @return array<string,mixed>
	 */
	public static function boot( int $uid, int $open, int $listing ): array {
		$out = [ 'threads' => Store::threads_for( $uid ), 'unread' => 0, 'list_version' => self::list_version( $uid ) ];
		if ( $open && isset( Store::participants( $open )[ $uid ] ) ) {
			$out['thread'] = self::thread_payload( $open, $uid );
		} elseif ( $listing ) {
			$res = self::listing_payload( $listing );
			if ( $res ) {
				$out['listing'] = $res + [ 'for' => $listing ];
			}
		}
		$out['unread'] = Store::unread_total( $uid );
		return $out;
	}

	public static function sync( \WP_REST_Request $r ) {
		self::lang( $r );
		$uid   = get_current_user_id();
		$out   = [ 'unread' => Store::unread_total( $uid ), 'list_version' => self::list_version( $uid ) ];
		$tid   = (int) $r->get_param( 'thread' );
		if ( $tid && isset( Store::participants( $tid )[ $uid ] ) ) {
			$msgs = Store::messages( $tid, $uid, max( 0, (int) $r->get_param( 'after' ) ) );
			if ( $msgs ) {
				Store::mark_read( $tid, $uid, (int) end( $msgs )['id'] );
			}
			$out['messages'] = $msgs;
			$out['read_upto'] = Store::other_read( $tid, $uid );
			$out['thread']   = self::header( $tid, $uid );
		}
		return $out;
	}

	/** Changes whenever any of the user's conversations changes. */
	private static function list_version( int $uid ): string {
		global $wpdb;
		$v = $wpdb->get_var( $wpdb->prepare( 'SELECT CONCAT(COUNT(*), "-", COALESCE(MAX(t.last_message_id),0), "-", COALESCE(SUM(me.last_read_id),0)) FROM ' . DB::t( 'threads' ) . ' t INNER JOIN ' . DB::t( 'participants' ) . ' me ON me.thread_id = t.id AND me.user_id = %d', $uid ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (string) $v;
	}

	public static function send( \WP_REST_Request $r ) {
		self::lang( $r );
		$id = self::own_thread( $r );
		if ( ! $id ) {
			return self::error( 'err_generic', 404 );
		}
		$res = Store::send( $id, get_current_user_id(), (string) $r->get_param( 'text' ) );
		if ( is_string( $res ) ) {
			return self::error( $res, in_array( $res, [ 'blocked_you', 'you_blocked', 'banned' ], true ) ? 403 : ( 'err_rate' === $res ? 429 : 422 ) );
		}
		return [ 'messages' => Store::messages( $id, get_current_user_id(), $res - 1, 0, 1 ) ];
	}

	public static function read( \WP_REST_Request $r ) {
		$id = self::own_thread( $r );
		if ( $id ) {
			Store::mark_read( $id, get_current_user_id(), (int) $r->get_param( 'upto' ) );
		}
		return [ 'ok' => (bool) $id ];
	}

	public static function block( \WP_REST_Request $r ) {
		self::lang( $r );
		$id = self::own_thread( $r );
		if ( ! $id ) {
			return self::error( 'err_generic', 404 );
		}
		Store::set_block( $id, get_current_user_id(), (bool) $r->get_param( 'on' ) );
		return [ 'thread' => self::header( $id, get_current_user_id() ) ];
	}

	public static function report( \WP_REST_Request $r ) {
		self::lang( $r );
		$id = self::own_thread( $r );
		if ( ! $id ) {
			return self::error( 'err_generic', 404 );
		}
		Store::report( $id, get_current_user_id(), sanitize_key( (string) $r->get_param( 'reason' ) ), (int) $r->get_param( 'message' ) );
		return [ 'ok' => true, 'message' => t( 'report_sent' ) ];
	}

	public static function hide( \WP_REST_Request $r ) {
		$id = self::own_thread( $r );
		if ( $id ) {
			Store::hide( $id, get_current_user_id() );
		}
		return [ 'ok' => (bool) $id ];
	}

	public static function start( \WP_REST_Request $r ) {
		self::lang( $r );
		$uid     = get_current_user_id();
		$listing = get_post( (int) $r->get_param( 'listing' ) );
		if ( ! $listing || 'car_listing' !== $listing->post_type || 'publish' !== $listing->post_status ) {
			return self::error( 'err_generic', 404 );
		}
		$owner = (int) $listing->post_author;
		if ( $owner === $uid ) {
			return self::error( 'err_own', 422 );
		}
		$tid  = Store::find_or_create( self::original( (int) $listing->ID ), $uid, $owner );
		$text = trim( (string) $r->get_param( 'text' ) );
		if ( '' !== $text ) {
			$res = Store::send( $tid, $uid, $text );
			if ( is_string( $res ) ) {
				return self::error( $res, 422 );
			}
		}
		return [ 'thread' => $tid ];
	}

	/** Card for a new conversation: the listing and its owner. */
	public static function listing( \WP_REST_Request $r ) {
		self::lang( $r );
		return self::listing_payload( (int) $r['id'] ) ?: self::error( 'err_generic', 404 );
	}

	/** @return array<string,mixed>|null */
	public static function listing_payload( int $listing_id ): ?array {
		$post = get_post( $listing_id );
		if ( ! $post || 'car_listing' !== $post->post_type || 'publish' !== $post->post_status ) {
			return null;
		}
		return [
			'listing' => Store::listing_card( (int) $post->ID ),
			'owner'   => Store::user_card( (int) $post->post_author ),
			'own'     => (int) $post->post_author === get_current_user_id(),
		];
	}

	/** One conversation per listing whatever language it was opened in. */
	public static function original( int $listing_id ): int {
		$def = (string) apply_filters( 'wpml_default_language', '' );
		$id  = $def ? (int) apply_filters( 'wpml_object_id', $listing_id, 'car_listing', true, $def ) : 0;
		return $id ?: $listing_id;
	}
}
