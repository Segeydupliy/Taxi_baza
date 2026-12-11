<?php
/**
 * E-mail about unread messages.
 *
 * Every 5 minutes (WP cron, run by the hosting timer): for each person with a
 * message they haven't read for 3+ minutes, one e-mail in their language with
 * the newest message and a link to the conversation — at most one per
 * conversation per hour. People can switch it off in the chat.
 *
 * @package TaxiBaza\Chat
 */

namespace TaxiBaza\Chat;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Notify {

	public const HOOK  = 'tbc_notify';
	public const DELAY = 180;
	public const GAP   = 3600;

	public static function init(): void {
		add_filter( 'cron_schedules', [ self::class, 'schedule' ] );
		add_action( self::HOOK, [ self::class, 'run' ] );
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + 60, 'tbc_five_minutes', self::HOOK );
		}
	}

	/** @param array<string,array<string,mixed>> $s Schedules. */
	public static function schedule( $s ): array {
		$s['tbc_five_minutes'] = [ 'interval' => 300, 'display' => 'Every 5 minutes (TaxiBaza Chat)' ];
		return $s;
	}

	/** @return int E-mails sent. */
	public static function run(): int {
		global $wpdb;
		$p    = DB::t( 'participants' );
		$m    = DB::t( 'messages' );
		$due  = gmdate( 'Y-m-d H:i:s', time() - self::DELAY );
		$gap  = gmdate( 'Y-m-d H:i:s', time() - self::GAP );
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT me.thread_id, me.user_id, MAX(x.id) AS last_id, MIN(x.created_at) AS first_at
				 FROM {$p} me INNER JOIN {$m} x ON x.thread_id = me.thread_id
				 WHERE x.user_id <> me.user_id AND x.status = 'ok' AND x.id > me.last_read_id AND x.id > me.notified_id AND x.id > me.hidden_before
				   AND me.blocked = 0 AND ( me.notified_at IS NULL OR me.notified_at < %s )
				 GROUP BY me.thread_id, me.user_id HAVING first_at < %s LIMIT 50", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$gap,
				$due
			)
		);
		$sent = 0;
		foreach ( (array) $rows as $r ) {
			$uid = (int) $r->user_id;
			$tid = (int) $r->thread_id;
			$wpdb->update( $p, [ 'notified_id' => (int) $r->last_id, 'notified_at' => Store::now() ], [ 'thread_id' => $tid, 'user_id' => $uid ] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			if ( get_user_meta( $uid, Access::NO_MAIL, true ) || ! Access::enabled_for( $uid ) ) {
				continue;
			}
			$user = get_userdata( $uid );
			$msg  = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$m} WHERE id = %d", (int) $r->last_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( ! $user || ! $msg ) {
				continue;
			}
			$lang    = I18n::user_lang( $uid );
			$from    = Access::name( (int) $msg->user_id );
			$thread  = Store::thread( $tid );
			$listing = Store::listing_card( (int) ( $thread->listing_id ?? 0 ) );
			$text    = mb_strlen( $msg->body ) > 400 ? mb_substr( $msg->body, 0, 400 ) . '…' : $msg->body;
			$url     = Listing::cabinet_url( [ 'thread' => $tid ] );
			$subject = sprintf( t( 'mail_subject', $lang ), $from );
			$body    = sprintf( t( 'mail_body', $lang ), $from, (string) ( $listing['title'] ?? '' ), $text, $url );
			if ( wp_mail( $user->user_email, $subject, $body ) ) {
				$sent++;
			}
		}
		return $sent;
	}
}
