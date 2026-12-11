<?php
/**
 * Tables:
 * - tbc_threads       one conversation (driver ↔ owner about a listing);
 * - tbc_participants  who is in it, read position, "deleted for me", block;
 * - tbc_messages      the messages;
 * - tbc_reports       complaints for the moderator.
 *
 * @package TaxiBaza\Chat
 */

namespace TaxiBaza\Chat;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class DB {

	public const VERSION = '1';
	public const OPTION  = 'tbc_db_version';

	public static function t( string $name ): string {
		global $wpdb;
		return $wpdb->prefix . 'tbc_' . $name;
	}

	public static function maybe_upgrade(): void {
		if ( self::VERSION !== get_option( self::OPTION ) ) {
			self::install();
		}
	}

	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$c = $wpdb->get_charset_collate();
		dbDelta(
			'CREATE TABLE ' . self::t( 'threads' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  type varchar(16) NOT NULL DEFAULT 'direct',
  listing_id bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  last_message_id bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  KEY listing_id (listing_id),
  KEY updated_at (updated_at)
) $c;"
		);
		dbDelta(
			'CREATE TABLE ' . self::t( 'participants' ) . " (
  thread_id bigint(20) unsigned NOT NULL,
  user_id bigint(20) unsigned NOT NULL,
  role varchar(16) NOT NULL DEFAULT '',
  last_read_id bigint(20) unsigned NOT NULL DEFAULT 0,
  notified_id bigint(20) unsigned NOT NULL DEFAULT 0,
  notified_at datetime DEFAULT NULL,
  hidden_before bigint(20) unsigned NOT NULL DEFAULT 0,
  blocked tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY  (thread_id,user_id),
  KEY user_id (user_id)
) $c;"
		);
		dbDelta(
			'CREATE TABLE ' . self::t( 'messages' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  thread_id bigint(20) unsigned NOT NULL,
  user_id bigint(20) unsigned NOT NULL,
  body text NOT NULL,
  status varchar(16) NOT NULL DEFAULT 'ok',
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY thread_id (thread_id,id),
  KEY user_id (user_id,created_at)
) $c;"
		);
		dbDelta(
			'CREATE TABLE ' . self::t( 'reports' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  thread_id bigint(20) unsigned NOT NULL,
  message_id bigint(20) unsigned NOT NULL DEFAULT 0,
  reporter_id bigint(20) unsigned NOT NULL,
  reported_id bigint(20) unsigned NOT NULL,
  reason varchar(32) NOT NULL DEFAULT '',
  status varchar(16) NOT NULL DEFAULT 'open',
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY status (status,created_at),
  KEY thread_id (thread_id)
) $c;"
		);
		update_option( self::OPTION, self::VERSION, false );
	}
}
