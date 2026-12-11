<?php
/**
 * "Rented / Available" for listings.
 *
 * - Owner (cabinet → My listings) and admin (listing edit screen, list column)
 *   switch a listing between Available and Rented, with an optional
 *   "available from" date. Saved on the listing and all its translations.
 * - Rented listings stay published: the photo gets a dark overlay with a green
 *   "Prenajaté / Здано / Rented / Сдано" label (+ "Voľné od …") and a
 *   "Podobné autá" button; in the catalogue they come after the available ones,
 *   and "Len voľné" (?free=1) hides them.
 * - When a rented car becomes available again it appears in the feed
 *   /feed/tbf-available/ (current language), for an optional Telegram post via
 *   Make ("Znova voľné").
 * - The only 30-day job on the site is emptying the trash; rented listings are
 *   never trashed by it. `tbf_listing_is_rented` lets any future clean-up skip them.
 *
 * @package TaxiBaza\Fleets
 */

namespace TaxiBaza\Fleets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Rented {

	public const META      = 'tbf_rented';            // '1' = rented.
	public const META_FROM = 'tbf_available_from';    // Y-m-d, optional.
	public const META_BACK = 'tbf_available_again';   // Unix time it became available again.
	public const NONCE     = 'tbf_rented';
	public const FEED      = 'tbf-available';
	public const PARAM     = 'free';

	/** @var array<int,bool> Queries to adjust (spl_object_id). */
	private static array $catalog = [];

	public static function init(): void {
		add_action( 'wp_ajax_tbf_rented', [ self::class, 'ajax' ] );
		add_action( 'wp_enqueue_scripts', [ self::class, 'assets' ], 30 );
		add_action( 'pre_get_posts', [ self::class, 'mark_catalog' ], 99 );
		add_filter( 'posts_clauses', [ self::class, 'clauses' ], 20, 2 );
		add_action( 'add_meta_boxes_car_listing', [ self::class, 'meta_box' ] );
		add_action( 'save_post_car_listing', [ self::class, 'save_meta_box' ], 20, 2 );
		add_filter( 'manage_car_listing_posts_columns', [ self::class, 'column' ] );
		add_action( 'manage_car_listing_posts_custom_column', [ self::class, 'column_value' ], 10, 2 );
		add_action( 'init', [ self::class, 'feed_init' ] );
		add_filter( 'tbf_listing_is_rented', [ self::class, 'is_rented_filter' ], 10, 2 );
	}

	/* ---------------- state ---------------- */

	public static function is_rented( int $post_id ): bool {
		return '1' === (string) get_post_meta( $post_id, self::META, true );
	}

	public static function is_rented_filter( $value, $post_id ): bool {
		return self::is_rented( (int) $post_id );
	}

	/** Y-m-d or ''. */
	public static function available_from( int $post_id ): string {
		$d = (string) get_post_meta( $post_id, self::META_FROM, true );
		return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $d ) ? $d : '';
	}

	/** @return int[] The listing and its WPML translations. */
	public static function group( int $post_id ): array {
		$ids  = [ $post_id ];
		$trid = apply_filters( 'wpml_element_trid', null, $post_id, 'post_car_listing' );
		if ( $trid ) {
			foreach ( (array) apply_filters( 'wpml_get_element_translations', null, $trid, 'post_car_listing' ) as $tr ) {
				if ( ! empty( $tr->element_id ) ) {
					$ids[] = (int) $tr->element_id;
				}
			}
		}
		return array_values( array_unique( array_filter( $ids ) ) );
	}

	public static function clean_date( string $date ): string {
		$date = trim( $date );
		if ( preg_match( '/^(\d{1,2})\.(\d{1,2})\.(\d{4})$/', $date, $m ) ) {
			$date = sprintf( '%04d-%02d-%02d', $m[3], $m[2], $m[1] );
		}
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m ) || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
			return '';
		}
		return $date;
	}

	/** Save on the listing and all its translations. */
	public static function set( int $post_id, bool $rented, string $from = '' ): void {
		$was  = self::is_rented( $post_id );
		$from = $rented ? self::clean_date( $from ) : '';
		foreach ( self::group( $post_id ) as $id ) {
			if ( $rented ) {
				update_post_meta( $id, self::META, '1' );
			} else {
				delete_post_meta( $id, self::META );
			}
			if ( '' !== $from ) {
				update_post_meta( $id, self::META_FROM, $from );
			} else {
				delete_post_meta( $id, self::META_FROM );
			}
			if ( $was && ! $rented ) {
				update_post_meta( $id, self::META_BACK, time() );
			}
			clean_post_cache( $id );
		}
		do_action( 'tbf_rented_changed', $post_id, $rented, $from );
	}

	public static function can_edit( int $post_id, int $user_id = 0 ): bool {
		$user_id = $user_id ?: get_current_user_id();
		if ( ! $user_id || 'car_listing' !== get_post_type( $post_id ) ) {
			return false;
		}
		return (int) get_post_field( 'post_author', $post_id ) === $user_id || user_can( $user_id, 'edit_others_posts' );
	}

	public static function ajax(): void {
		check_ajax_referer( self::NONCE, 'nonce' );
		$post_id = absint( wp_unslash( $_POST['post_id'] ?? 0 ) );
		if ( ! $post_id || ! self::can_edit( $post_id ) ) {
			wp_send_json_error( [ 'message' => t( 'rent_error' ) ], 403 );
		}
		$rented = ! empty( $_POST['rented'] );
		self::set( $post_id, $rented, sanitize_text_field( wp_unslash( $_POST['from'] ?? '' ) ) );
		wp_send_json_success( [ 'rented' => $rented, 'from' => self::available_from( $post_id ), 'message' => t( 'rent_saved' ) ] );
	}

	/* ---------------- public output ---------------- */

	public static function date_label( string $ymd ): string {
		if ( '' === $ymd || $ymd <= wp_date( 'Y-m-d' ) ) {
			return '';
		}
		[ $y, $m, $d ] = explode( '-', $ymd );
		return sprintf( t( 'rent_free_from' ), (int) $d . '.' . (int) $m . '.' . $y );
	}

	/** Catalogue link with the same city, available cars only. */
	public static function similar_url( int $post_id ): string {
		$url   = (string) get_post_type_archive_link( 'car_listing' );
		$args  = [ self::PARAM => '1' ];
		$terms = get_the_terms( $post_id, 'city' );
		if ( $terms && ! is_wp_error( $terms ) ) {
			$args['city'] = $terms[0]->slug;
		}
		return add_query_arg( $args, $url );
	}

	/** Overlay for the photo (inside the image link: no links in it). */
	public static function overlay( int $post_id ): string {
		if ( ! self::is_rented( $post_id ) ) {
			return '';
		}
		$date = self::date_label( self::available_from( $post_id ) );
		return '<span class="tbf-rented" aria-hidden="false"><span class="tbf-rented__badge">' . esc_html( t( 'rent_badge' ) ) . '</span>'
			. ( '' !== $date ? '<span class="tbf-rented__date">' . esc_html( $date ) . '</span>' : '' ) . '</span>';
	}

	/** "Podobné autá" button (outside of other links). */
	public static function similar_button( int $post_id, string $class = '' ): string {
		if ( ! self::is_rented( $post_id ) ) {
			return '';
		}
		return '<a class="tbf-rented-similar ' . esc_attr( $class ) . '" href="' . esc_url( self::similar_url( $post_id ) ) . '">' . esc_html( t( 'rent_similar' ) ) . '</a>';
	}

	/** "Len voľné" link for the catalogue filter bar. */
	public static function filter_link( string $current_url = '' ): string {
		$on  = ! empty( $_GET[ self::PARAM ] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$url = $on ? remove_query_arg( [ self::PARAM, 'paged' ], $current_url ?: null ) : add_query_arg( self::PARAM, '1', remove_query_arg( 'paged', $current_url ?: null ) );
		return '<a class="tb-filter-pill tbf-free-pill' . ( $on ? ' is-active tb-filter-pill--active' : '' ) . '" href="' . esc_url( $url ) . '" role="switch" aria-checked="' . ( $on ? 'true' : 'false' ) . '">'
			. '<span class="tbf-free-pill__box" aria-hidden="true"></span>' . esc_html( t( 'rent_only_free' ) ) . '</a>';
	}

	public static function assets(): void {
		wp_enqueue_style( 'tbf-rented', plugins_url( 'assets/rented.css', FILE ), [], VERSION );
		if ( ! is_user_logged_in() || ! is_page_template( 'page-dashboard.php' ) ) {
			return;
		}
		$states = [];
		$q      = new \WP_Query(
			[
				'post_type'        => 'car_listing',
				'author'           => get_current_user_id(),
				'post_status'      => [ 'publish', 'pending', 'draft', 'rejected', 'archived' ],
				'posts_per_page'   => 200,
				'fields'           => 'ids',
				'lang'             => 'all',
				'suppress_filters' => true,
				'no_found_rows'    => true,
			]
		);
		foreach ( $q->posts as $id ) {
			$states[ (int) $id ] = [ 'rented' => self::is_rented( (int) $id ), 'from' => self::available_from( (int) $id ) ];
		}
		wp_enqueue_script( 'tbf-rented', plugins_url( 'assets/rented.js', FILE ), [], VERSION, true );
		wp_localize_script(
			'tbf-rented',
			'tbfRented',
			[
				'ajax'   => admin_url( 'admin-ajax.php' ),
				'nonce'  => wp_create_nonce( self::NONCE ),
				'states' => (object) $states,
				'i18n'   => [
					'free'   => t( 'rent_state_free' ),
					'rented' => t( 'rent_state_rented' ),
					'from'   => t( 'rent_from_label' ),
					'saved'  => t( 'rent_saved' ),
					'error'  => t( 'rent_error' ),
				],
			]
		);
	}

	/* ---------------- catalogue order and filter ---------------- */

	/** Public lists of published listings: archive, city pages, catalogue AJAX, home blocks. */
	public static function mark_catalog( \WP_Query $q ): void {
		if ( ( is_admin() && ! wp_doing_ajax() ) || $q->is_singular() || $q->is_feed() ) {
			return;
		}
		$type   = (array) $q->get( 'post_type' );
		$status = (array) $q->get( 'post_status' );
		if ( [ 'car_listing' ] !== array_values( array_filter( $type ) ) || [ 'publish' ] !== array_values( array_filter( $status ?: [ 'publish' ] ) ) || $q->get( 'author' ) ) {
			return;
		}
		if ( wp_doing_ajax() && 'tb_filter_listings' !== sanitize_key( wp_unslash( $_POST['action'] ?? '' ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return;
		}
		self::$catalog[ spl_object_id( $q ) ] = true;
	}

	/**
	 * @param array<string,string> $c Clauses.
	 * @param \WP_Query            $q Query.
	 * @return array<string,string>
	 */
	public static function clauses( $c, $q ) {
		if ( ! $q instanceof \WP_Query || empty( self::$catalog[ spl_object_id( $q ) ] ) ) {
			return $c;
		}
		global $wpdb;
		$c['join'] .= $wpdb->prepare( " LEFT JOIN {$wpdb->postmeta} tbf_r ON tbf_r.post_id = {$wpdb->posts}.ID AND tbf_r.meta_key = %s", self::META );
		$rented     = "COALESCE(tbf_r.meta_value, '') = '1'";
		if ( ! empty( $_GET[ self::PARAM ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
			$c['where'] .= " AND NOT ( {$rented} )";
		}
		$c['orderby'] = "( {$rented} ) ASC" . ( '' !== trim( (string) $c['orderby'] ) ? ', ' . $c['orderby'] : '' );
		return $c;
	}

	/* ---------------- admin ---------------- */

	public static function meta_box(): void {
		add_meta_box( 'tbf-rented', t( 'rent_admin_title' ), [ self::class, 'render_meta_box' ], 'car_listing', 'side', 'high' );
	}

	public static function render_meta_box( \WP_Post $post ): void {
		wp_nonce_field( self::NONCE, 'tbf_rented_nonce' );
		printf(
			'<p><label><input type="checkbox" name="tbf_rented" value="1"%s> %s</label></p><p><label>%s<br><input type="date" name="tbf_available_from" value="%s"></label></p>',
			checked( self::is_rented( $post->ID ), true, false ),
			esc_html( t( 'rent_admin_rented' ) ),
			esc_html( t( 'rent_from_label' ) ),
			esc_attr( self::available_from( $post->ID ) )
		);
	}

	/**
	 * @param int      $post_id Post.
	 * @param \WP_Post $post    Post.
	 */
	public static function save_meta_box( $post_id, $post ): void {
		if ( ! isset( $_POST['tbf_rented_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['tbf_rented_nonce'] ) ), self::NONCE ) ) {
			return;
		}
		if ( wp_is_post_revision( (int) $post_id ) || ! current_user_can( 'edit_post', (int) $post_id ) ) {
			return;
		}
		$rented = ! empty( $_POST['tbf_rented'] );
		$from   = sanitize_text_field( wp_unslash( $_POST['tbf_available_from'] ?? '' ) );
		if ( $rented !== self::is_rented( (int) $post_id ) || self::clean_date( $from ) !== self::available_from( (int) $post_id ) ) {
			self::set( (int) $post_id, $rented, $from );
		}
	}

	/** @param array<string,string> $cols Columns. */
	public static function column( $cols ): array {
		$cols['tbf_rented'] = t( 'rent_admin_title' );
		return $cols;
	}

	public static function column_value( $col, $post_id ): void {
		if ( 'tbf_rented' !== $col ) {
			return;
		}
		echo self::is_rented( (int) $post_id ) ? '<span style="color:#0a7d48;font-weight:600">' . esc_html( t( 'rent_state_rented' ) ) . '</span>' : '—'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/* ---------------- "available again" feed ---------------- */

	public static function feed_init(): void {
		add_feed( self::FEED, [ self::class, 'render_feed' ] );
	}

	public static function render_feed(): void {
		$q = new \WP_Query(
			[
				'post_type'      => 'car_listing',
				'post_status'    => 'publish',
				'posts_per_page' => 20,
				'meta_key'       => self::META_BACK, // phpcs:ignore WordPress.DB.SlowDBQuery
				'orderby'        => 'meta_value_num',
				'order'          => 'DESC',
				'meta_query'     => [ [ 'key' => self::META_BACK, 'value' => time() - 30 * DAY_IN_SECONDS, 'compare' => '>', 'type' => 'NUMERIC' ] ], // phpcs:ignore WordPress.DB.SlowDBQuery
			]
		);
		header( 'Content-Type: application/rss+xml; charset=' . get_option( 'blog_charset' ), true );
		echo '<?xml version="1.0" encoding="' . esc_attr( get_option( 'blog_charset' ) ) . '"?>' . "\n";
		echo '<rss version="2.0"><channel>';
		echo '<title>' . esc_html( get_bloginfo( 'name' ) . ' — ' . t( 'rent_feed_title' ) ) . '</title>';
		echo '<link>' . esc_url( (string) get_post_type_archive_link( 'car_listing' ) ) . '</link>';
		echo '<description>' . esc_html( t( 'rent_feed_title' ) ) . '</description>';
		foreach ( $q->posts as $p ) {
			$back = (int) get_post_meta( $p->ID, self::META_BACK, true );
			if ( self::is_rented( $p->ID ) ) {
				continue;
			}
			$link = get_permalink( $p );
			echo '<item>';
			echo '<title>' . esc_html( t( 'rent_feed_title' ) . ': ' . get_the_title( $p ) ) . '</title>';
			echo '<link>' . esc_url( $link ) . '</link>';
			echo '<guid isPermaLink="false">' . esc_html( 'tbf-available-' . $p->ID . '-' . $back ) . '</guid>';
			echo '<pubDate>' . esc_html( gmdate( 'D, d M Y H:i:s +0000', $back ) ) . '</pubDate>';
			echo '<description>' . esc_html( wp_strip_all_tags( (string) get_post_meta( $p->ID, 'short_description', true ) ) ) . '</description>';
			echo '</item>';
		}
		echo '</channel></rss>';
	}
}
