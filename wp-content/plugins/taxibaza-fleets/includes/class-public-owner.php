<?php
/**
 * What visitors see about the owner of a listing.
 *
 * - Name: "First name + first letter of the surname" ("Adam V.") on the
 *   listing page, in the contact form and in the RSS feeds the Telegram posts
 *   are made from. A fleet listing keeps the fleet's name. The profile itself
 *   is not changed — only what is printed.
 * - Contacts: the phone / Telegram / WhatsApp typed in the listing; a field
 *   left empty there falls back to the owner's profile.
 *
 * @package TaxiBaza\Fleets
 */

namespace TaxiBaza\Fleets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Public_Owner {

	/** Listing field => profile field. */
	public const CONTACTS = [
		'phone'    => [ 'contact_phone', 'phone' ],
		'telegram' => [ 'contact_telegram', 'telegram' ],
		'whatsapp' => [ 'contact_whatsapp', 'whatsapp' ],
	];

	public static function init(): void {
		add_filter( 'the_author', [ self::class, 'feed_author' ], 20 );
	}

	/** "Adam V." from a full name; a single word stays as it is. */
	public static function shorten( string $first, string $last = '' ): string {
		$first = trim( (string) preg_replace( '/\s+/u', ' ', $first ) );
		$last  = trim( (string) preg_replace( '/\s+/u', ' ', $last ) );
		if ( '' === $last && str_contains( $first, ' ' ) ) {
			$parts = explode( ' ', $first );
			$last  = (string) array_pop( $parts );
			$first = implode( ' ', $parts );
		}
		if ( '' === $first ) {
			return '' !== $last ? $last : '';
		}
		if ( '' === $last ) {
			return $first;
		}
		// First word of the first name only ("Jana Mária Nováková" -> "Jana N.").
		$first = explode( ' ', $first )[0];
		return $first . ' ' . mb_strtoupper( mb_substr( $last, 0, 1 ) ) . '.';
	}

	public static function short_name( int $user_id ): string {
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return '';
		}
		$first = (string) get_user_meta( $user_id, 'first_name', true );
		$last  = (string) get_user_meta( $user_id, 'last_name', true );
		if ( '' !== trim( $first ) ) {
			return self::shorten( $first, $last );
		}
		return self::shorten( (string) $user->display_name );
	}

	/** The name shown for a listing: the fleet's name or the owner's short name. */
	public static function listing_name( int $post_id ): string {
		$author = (int) get_post_field( 'post_author', $post_id );
		if ( ! $author ) {
			return '';
		}
		if ( Status::is_fleet( $author ) && Listing_Fleet::is_fleet_listing( $post_id ) ) {
			$name = Listing_Fleet::fleet_name( $author );
			if ( '' !== $name ) {
				return $name;
			}
		}
		return self::short_name( $author );
	}

	/** @return array{phone:string,telegram:string,whatsapp:string} */
	public static function contacts( int $post_id ): array {
		$author = (int) get_post_field( 'post_author', $post_id );
		$out    = [];
		foreach ( self::CONTACTS as $key => [ $listing_field, $profile_field ] ) {
			$v = trim( (string) get_post_meta( $post_id, $listing_field, true ) );
			if ( '' === $v && $author ) {
				$v = trim( (string) get_user_meta( $author, $profile_field, true ) );
			}
			$out[ $key ] = $v;
		}
		return $out;
	}

	/** RSS (Telegram posts via Make): the short name instead of the full one. */
	public static function feed_author( $name ) {
		if ( ! is_feed() ) {
			return $name;
		}
		$post = get_post();
		if ( ! $post ) {
			return $name;
		}
		if ( 'car_listing' === $post->post_type ) {
			return self::listing_name( (int) $post->ID );
		}
		$author = (int) $post->post_author;
		if ( $author && ! user_can( $author, 'edit_others_posts' ) ) {
			return self::short_name( $author );
		}
		return $name;
	}
}
