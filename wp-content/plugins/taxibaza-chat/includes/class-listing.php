<?php
/**
 * Listing page:
 * - "Napísať do chatu" button in the owner box (theme hook tbc_listing_button)
 *   → cabinet → Správy with this listing ready to write about;
 * - the existing "Kontaktovať majiteľa" form (core, e-mail to the owner) also
 *   starts the conversation in the chat when the sender is logged in, so the
 *   owner can answer right there. The e-mail is still sent as before.
 *
 * @package TaxiBaza\Chat
 */

namespace TaxiBaza\Chat;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Listing {

	public static function init(): void {
		add_action( 'tbc_listing_button', [ self::class, 'button' ] );
		add_action( 'wp_ajax_taxi_rental_owner_message', [ self::class, 'from_contact_form' ], 5 );
	}

	public static function cabinet_url( array $args = [] ): string {
		$pages = get_pages( [ 'meta_key' => '_wp_page_template', 'meta_value' => 'page-dashboard.php', 'number' => 1 ] ); // phpcs:ignore WordPress.DB.SlowDBQuery
		$base  = $pages ? (string) get_permalink( $pages[0] ) : home_url( '/cabinet/' );
		return add_query_arg( array_merge( [ 'tab' => 'messages' ], $args ), $base );
	}

	public static function button( $post_id ): void {
		$post_id = (int) $post_id;
		$uid     = get_current_user_id();
		if ( ! $uid || ! Access::enabled_for( $uid ) || (int) get_post_field( 'post_author', $post_id ) === $uid ) {
			return;
		}
		printf(
			'<a class="tbc-write-btn" href="%s"><svg width="20" height="20" viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M20 2H4c-1.1 0-2 .9-2 2v18l4-4h14c1.1 0 2-.9 2-2V4c0-1.1-.9-2-2-2zm0 14H6l-2 2V4h16v12z"/></svg>%s</a>',
			esc_url( self::cabinet_url( [ 'listing' => $post_id ] ) ),
			esc_html( t( 'write_owner' ) )
		);
	}

	/** Same request as the e-mail, as the first chat message. */
	public static function from_contact_form(): void {
		$uid = get_current_user_id();
		if ( ! $uid || ! Access::enabled_for( $uid ) || ! check_ajax_referer( 'taxi_rental_ajax', 'nonce', false ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified above.
		$listing = get_post( absint( wp_unslash( $_POST['listing_id'] ?? 0 ) ) );
		$message = sanitize_textarea_field( wp_unslash( $_POST['message'] ?? '' ) );
		if ( ! $listing || 'car_listing' !== $listing->post_type || 'publish' !== $listing->post_status || '' === $message ) {
			return;
		}
		$owner = (int) $listing->post_author;
		if ( ! $owner || $owner === $uid ) {
			return;
		}
		$lines = [ t( 'request_intro' ) . ': ' . get_the_title( $listing ) ];
		foreach ( [ 'term' => 'request_term', 'start_date' => 'request_start', 'experience' => 'request_exp' ] as $field => $label ) {
			$v = sanitize_text_field( wp_unslash( $_POST[ $field ] ?? '' ) );
			if ( '' !== $v ) {
				$lines[] = t( $label ) . ': ' . $v;
			}
		}
		// phpcs:enable
		$text = implode( "\n", $lines ) . "\n\n" . $message;
		$tid  = Store::find_or_create( Rest::original( (int) $listing->ID ), $uid, $owner );
		// The form already passed its own checks; links/ads rules still apply.
		$err = Store::write_block( $tid, $uid ) ?: Filter::check_text( $message );
		if ( '' === $err ) {
			Store::send( $tid, $uid, mb_substr( $text, 0, Filter::MAX_LEN ), false );
		}
	}
}
