<?php
/**
 * Conversations, messages, read receipts, block / delete / report.
 *
 * "Delete conversation" hides it only for that person (everything up to the
 * current last message); a new message brings it back with just the new part.
 *
 * @package TaxiBaza\Chat
 */

namespace TaxiBaza\Chat;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Store {

	public static function now(): string {
		return gmdate( 'Y-m-d H:i:s' );
	}

	/** Driver ↔ owner conversation about a listing (one per pair and listing). */
	public static function find_or_create( int $listing_id, int $writer_id, int $owner_id ): int {
		global $wpdb;
		$p  = DB::t( 'participants' );
		$th = DB::t( 'threads' );
		$id = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT t.id FROM {$th} t
				 INNER JOIN {$p} a ON a.thread_id = t.id AND a.user_id = %d
				 INNER JOIN {$p} b ON b.thread_id = t.id AND b.user_id = %d
				 WHERE t.type = 'direct' AND t.listing_id = %d LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$writer_id,
				$owner_id,
				$listing_id
			)
		);
		if ( $id ) {
			return $id;
		}
		$now = self::now();
		$wpdb->insert( $th, [ 'type' => 'direct', 'listing_id' => $listing_id, 'created_at' => $now, 'updated_at' => $now ] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$id = (int) $wpdb->insert_id;
		$wpdb->insert( $p, [ 'thread_id' => $id, 'user_id' => $writer_id, 'role' => 'driver' ] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->insert( $p, [ 'thread_id' => $id, 'user_id' => $owner_id, 'role' => 'owner' ] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $id;
	}

	/** @return array<int,object> user_id => participant row */
	public static function participants( int $thread_id ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . DB::t( 'participants' ) . ' WHERE thread_id = %d', $thread_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$out  = [];
		foreach ( (array) $rows as $r ) {
			$out[ (int) $r->user_id ] = $r;
		}
		return $out;
	}

	public static function thread( int $thread_id ): ?object {
		global $wpdb;
		$r = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . DB::t( 'threads' ) . ' WHERE id = %d', $thread_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $r ?: null;
	}

	public static function other( int $thread_id, int $user_id ): int {
		foreach ( array_keys( self::participants( $thread_id ) ) as $uid ) {
			if ( $uid !== $user_id ) {
				return $uid;
			}
		}
		return 0;
	}

	/**
	 * Can this user write here? '' or the reason key.
	 */
	public static function write_block( int $thread_id, int $user_id ): string {
		if ( Access::is_banned( $user_id ) ) {
			return 'banned';
		}
		$ps = self::participants( $thread_id );
		if ( ! isset( $ps[ $user_id ] ) ) {
			return 'err_generic';
		}
		if ( ! empty( $ps[ $user_id ]->blocked ) ) {
			return 'you_blocked';
		}
		foreach ( $ps as $uid => $p ) {
			if ( $uid !== $user_id && ! empty( $p->blocked ) ) {
				return 'blocked_you';
			}
		}
		return '';
	}

	/** @return int|string Message ID or error key. */
	public static function send( int $thread_id, int $user_id, string $body, bool $check = true ) {
		$body = trim( str_replace( "\r\n", "\n", $body ) );
		if ( $check ) {
			$err = self::write_block( $thread_id, $user_id ) ?: Filter::check_text( $body ) ?: Filter::check_rate( $user_id );
			if ( $err ) {
				return $err;
			}
		}
		global $wpdb;
		$now = self::now();
		$wpdb->insert( DB::t( 'messages' ), [ 'thread_id' => $thread_id, 'user_id' => $user_id, 'body' => $body, 'status' => 'ok', 'created_at' => $now ] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$id = (int) $wpdb->insert_id;
		$wpdb->update( DB::t( 'threads' ), [ 'updated_at' => $now, 'last_message_id' => $id ], [ 'id' => $thread_id ] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->update( DB::t( 'participants' ), [ 'last_read_id' => $id ], [ 'thread_id' => $thread_id, 'user_id' => $user_id ] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		do_action( 'tbc_message_sent', $id, $thread_id, $user_id );
		return $id;
	}

	public static function mark_read( int $thread_id, int $user_id, int $upto ): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . DB::t( 'participants' ) . ' SET last_read_id = %d WHERE thread_id = %d AND user_id = %d AND last_read_id < %d', $upto, $thread_id, $user_id, $upto ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	public static function set_block( int $thread_id, int $user_id, bool $on ): void {
		global $wpdb;
		$wpdb->update( DB::t( 'participants' ), [ 'blocked' => $on ? 1 : 0 ], [ 'thread_id' => $thread_id, 'user_id' => $user_id ] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/** "Delete conversation" for this user only. */
	public static function hide( int $thread_id, int $user_id ): void {
		$t = self::thread( $thread_id );
		if ( ! $t ) {
			return;
		}
		global $wpdb;
		$wpdb->update( DB::t( 'participants' ), [ 'hidden_before' => (int) $t->last_message_id, 'last_read_id' => (int) $t->last_message_id ], [ 'thread_id' => $thread_id, 'user_id' => $user_id ] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	public static function report( int $thread_id, int $reporter, string $reason, int $message_id = 0 ): int {
		global $wpdb;
		$reason = in_array( $reason, [ 'spam', 'fraud', 'abuse', 'other' ], true ) ? $reason : 'other';
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			DB::t( 'reports' ),
			[
				'thread_id'   => $thread_id,
				'message_id'  => $message_id,
				'reporter_id' => $reporter,
				'reported_id' => self::other( $thread_id, $reporter ),
				'reason'      => $reason,
				'status'      => 'open',
				'created_at'  => self::now(),
			]
		);
		$id = (int) $wpdb->insert_id;
		do_action( 'tbc_reported', $id, $thread_id );
		return $id;
	}

	/**
	 * Conversations of a user, newest first.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function threads_for( int $user_id, string $search = '' ): array {
		global $wpdb;
		$p   = DB::t( 'participants' );
		$th  = DB::t( 'threads' );
		$m   = DB::t( 'messages' );
		$sql = $wpdb->prepare(
			"SELECT t.*, me.last_read_id, me.hidden_before, me.blocked AS me_blocked,
			        (SELECT COUNT(*) FROM {$m} x WHERE x.thread_id = t.id AND x.id > me.last_read_id AND x.user_id <> me.user_id AND x.status = 'ok') AS unread
			 FROM {$th} t INNER JOIN {$p} me ON me.thread_id = t.id AND me.user_id = %d
			 WHERE t.last_message_id > me.hidden_before
			 ORDER BY t.updated_at DESC LIMIT 200", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$user_id
		);
		$rows = (array) $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
		$out  = [];
		$q    = mb_strtolower( trim( $search ) );
		foreach ( $rows as $r ) {
			$other = self::other( (int) $r->id, $user_id );
			$last  = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$m} WHERE id = %d", (int) $r->last_message_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$item  = [
				'id'       => (int) $r->id,
				'other'    => self::user_card( $other ),
				'listing'  => self::listing_card( (int) $r->listing_id ),
				'last'     => $last ? self::message_out( $last, $user_id, self::other_read( (int) $r->id, $user_id ) ) : null,
				'unread'   => (int) $r->unread,
				'updated'  => mysql2date( 'c', $r->updated_at . ' UTC', false ),
			];
			if ( '' !== $q ) {
				$hay = mb_strtolower( $item['other']['name'] . ' ' . ( $item['listing']['title'] ?? '' ) );
				if ( ! str_contains( $hay, $q ) && ! self::thread_has_text( (int) $r->id, $q, (int) $r->hidden_before ) ) {
					continue;
				}
			}
			$out[] = $item;
		}
		return $out;
	}

	private static function thread_has_text( int $thread_id, string $q, int $after ): bool {
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . DB::t( 'messages' ) . " WHERE thread_id = %d AND id > %d AND status = 'ok' AND body LIKE %s LIMIT 1", $thread_id, $after, '%' . $wpdb->esc_like( $q ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	public static function other_read( int $thread_id, int $user_id ): int {
		$o  = self::other( $thread_id, $user_id );
		$ps = self::participants( $thread_id );
		return $o && isset( $ps[ $o ] ) ? (int) $ps[ $o ]->last_read_id : 0;
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	public static function messages( int $thread_id, int $user_id, int $after = 0, int $before = 0, int $limit = 60 ): array {
		global $wpdb;
		$ps = self::participants( $thread_id );
		if ( ! isset( $ps[ $user_id ] ) ) {
			return [];
		}
		$from = max( $after, (int) $ps[ $user_id ]->hidden_before );
		$m    = DB::t( 'messages' );
		if ( $before ) {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$m} WHERE thread_id = %d AND id > %d AND id < %d ORDER BY id DESC LIMIT %d", $thread_id, $from, $before, $limit ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows = array_reverse( (array) $rows );
		} elseif ( $after ) {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$m} WHERE thread_id = %d AND id > %d ORDER BY id ASC LIMIT %d", $thread_id, $from, $limit ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		} else {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$m} WHERE thread_id = %d AND id > %d ORDER BY id DESC LIMIT %d", $thread_id, $from, $limit ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows = array_reverse( (array) $rows );
		}
		$read = self::other_read( $thread_id, $user_id );
		return array_map( static fn( $r ) => self::message_out( $r, $user_id, $read ), (array) $rows );
	}

	/** @return array<string,mixed> */
	public static function message_out( object $r, int $user_id, int $other_read ): array {
		$mine   = (int) $r->user_id === $user_id;
		$hidden = 'hidden' === $r->status;
		return [
			'id'     => (int) $r->id,
			'mine'   => $mine,
			'text'   => $hidden ? '' : (string) $r->body,
			'hidden' => $hidden,
			'time'   => mysql2date( 'c', $r->created_at . ' UTC', false ),
			'read'   => $mine && (int) $r->id <= $other_read,
		];
	}

	/** @return array<string,mixed> */
	public static function user_card( int $user_id ): array {
		$seen = Access::seen( $user_id );
		return [
			'id'     => $user_id,
			'name'   => Access::name( $user_id ),
			'online' => $seen && time() - $seen < 3 * MINUTE_IN_SECONDS,
			'seen'   => $seen ? gmdate( 'c', $seen ) : null,
		];
	}

	/** @return array<string,mixed> */
	public static function listing_card( int $listing_id ): array {
		$post = $listing_id ? get_post( $listing_id ) : null;
		if ( ! $post || 'car_listing' !== $post->post_type ) {
			return [ 'id' => $listing_id, 'title' => '', 'removed' => true ];
		}
		// The listing in the viewer's language when there is a translation.
		$tr = (int) apply_filters( 'wpml_object_id', $listing_id, 'car_listing', true );
		if ( $tr && $tr !== $listing_id ) {
			$post = get_post( $tr ) ?: $post;
		}
		$price = (string) get_post_meta( $post->ID, 'price_week', true );
		return [
			'id'      => (int) $post->ID,
			'title'   => get_the_title( $post ),
			'url'     => 'publish' === $post->post_status ? (string) get_permalink( $post ) : '',
			'image'   => (string) get_the_post_thumbnail_url( $post, 'thumbnail' ),
			'price'   => '' !== $price ? $price : '',
			'removed' => 'trash' === $post->post_status,
		];
	}

	public static function unread_total( int $user_id ): int {
		global $wpdb;
		$p = DB::t( 'participants' );
		$m = DB::t( 'messages' );
		return (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare( "SELECT COUNT(*) FROM {$m} x INNER JOIN {$p} me ON me.thread_id = x.thread_id AND me.user_id = %d WHERE x.id > me.last_read_id AND x.id > me.hidden_before AND x.user_id <> %d AND x.status = 'ok'", $user_id, $user_id ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);
	}
}
