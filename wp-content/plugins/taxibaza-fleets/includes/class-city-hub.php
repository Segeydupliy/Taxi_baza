<?php
/**
 * Cities for blog articles.
 *
 * - The `city` taxonomy is attached to posts too: articles can be tagged with
 *   cities (wp-admin box and the panel's article form).
 * - Term counts keep counting cars only, so "Bratislava 4 áut" stays right.
 * - A city page (/mesto/<city>/) shows, below the cars, the newest articles of
 *   that city and the fleets (partners) that have cars there.
 * - The blog has a city filter (?tb_city=<slug>), and tag pages use the blog
 *   layout (tag.php in the theme).
 *
 * @package TaxiBaza\Fleets
 */

namespace TaxiBaza\Fleets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class City_Hub {

	public const PARAM = 'tb_city';

	public static function init(): void {
		add_action( 'init', [ self::class, 'attach' ], 30 );
		add_action( 'pre_get_posts', [ self::class, 'blog_filter' ], 20 );
		add_action( 'save_post_post', [ self::class, 'save_from_panel' ], 30, 2 );
	}

	public static function attach(): void {
		if ( ! taxonomy_exists( 'city' ) ) {
			return;
		}
		register_taxonomy_for_object_type( 'city', 'post' );
		global $wp_taxonomies;
		if ( isset( $wp_taxonomies['city'] ) ) {
			$wp_taxonomies['city']->update_count_callback = [ self::class, 'count_cars' ];
			$wp_taxonomies['city']->meta_box_cb           = 'post_categories_meta_box';
		}
	}

	/**
	 * Term count = published cars only (articles don't change "N áut").
	 *
	 * @param int[]        $terms    Term taxonomy IDs.
	 * @param \WP_Taxonomy $taxonomy Taxonomy.
	 */
	public static function count_cars( $terms, $taxonomy ): void {
		global $wpdb;
		foreach ( (array) $terms as $tt_id ) {
			$count = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->prepare(
					"SELECT COUNT(*) FROM {$wpdb->term_relationships} tr
					 INNER JOIN {$wpdb->posts} p ON p.ID = tr.object_id
					 WHERE tr.term_taxonomy_id = %d AND p.post_type = 'car_listing' AND p.post_status = 'publish'",
					(int) $tt_id
				)
			);
			$wpdb->update( $wpdb->term_taxonomy, [ 'count' => $count ], [ 'term_taxonomy_id' => (int) $tt_id ] ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			clean_term_cache( [], '', false );
		}
	}

	/** Blog index / category / tag: ?tb_city=<slug>. */
	public static function blog_filter( \WP_Query $q ): void {
		if ( is_admin() || ! $q->is_main_query() || ! ( $q->is_home() || $q->is_category() || $q->is_tag() ) ) {
			return;
		}
		$slug = isset( $_GET[ self::PARAM ] ) ? sanitize_title( wp_unslash( $_GET[ self::PARAM ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' === $slug ) {
			return;
		}
		$tax   = (array) $q->get( 'tax_query' );
		$tax[] = [ 'taxonomy' => 'city', 'field' => 'slug', 'terms' => $slug ];
		$q->set( 'tax_query', $tax );
	}

	/** @return \WP_Term[] Cities of the current language that have articles. */
	public static function cities_with_posts(): array {
		$ids = get_posts( [ 'post_type' => 'post', 'post_status' => 'publish', 'posts_per_page' => 300, 'fields' => 'ids', 'no_found_rows' => true ] );
		if ( ! $ids ) {
			return [];
		}
		$terms = wp_get_object_terms( $ids, 'city', [ 'orderby' => 'name' ] );
		return is_wp_error( $terms ) ? [] : array_values( $terms );
	}

	/** City pills for the blog toolbar ('' when no article has a city yet). */
	public static function blog_pills( string $base ): string {
		$cities = self::cities_with_posts();
		if ( ! $cities ) {
			return '';
		}
		$cur  = isset( $_GET[ self::PARAM ] ) ? sanitize_title( wp_unslash( $_GET[ self::PARAM ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$base = remove_query_arg( [ self::PARAM, 'paged' ], $base );
		$out  = '<nav class="tbf-blog-cities" aria-label="' . esc_attr( t( 'city_label' ) ) . '">';
		$out .= '<a class="tbf-blog-cities__pill' . ( '' === $cur ? ' is-active' : '' ) . '" href="' . esc_url( $base ) . '">' . esc_html( t( 'city_any' ) ) . '</a>';
		foreach ( $cities as $c ) {
			$out .= '<a class="tbf-blog-cities__pill' . ( $cur === $c->slug ? ' is-active' : '' ) . '" href="' . esc_url( add_query_arg( self::PARAM, $c->slug, $base ) ) . '">' . esc_html( $c->name ) . '</a>';
		}
		return $out . '</nav>';
	}

	/** Below the cars on /mesto/<city>/: newest articles and partner fleets. */
	public static function city_sections( \WP_Term $city ): string {
		$html = '';
		$q    = new \WP_Query(
			[
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'posts_per_page' => 3,
				'tax_query'      => [ [ 'taxonomy' => 'city', 'field' => 'term_id', 'terms' => $city->term_id ] ], // phpcs:ignore WordPress.DB.SlowDBQuery
				'no_found_rows'  => true,
			]
		);
		if ( $q->have_posts() ) {
			$blog = get_permalink( (int) get_option( 'page_for_posts' ) ) ?: home_url( '/blog/' );
			ob_start();
			echo '<section class="tbf-city-news"><div class="tb-container"><div class="tbf-city-head"><h2>' . esc_html( sprintf( t( 'city_news_title' ), $city->name ) ) . '</h2>';
			echo '<a class="tbf-city-head__more" href="' . esc_url( add_query_arg( self::PARAM, $city->slug, $blog ) ) . '">' . esc_html( t( 'city_all_news' ) ) . '</a></div><div class="tb-blog__grid">';
			while ( $q->have_posts() ) {
				$q->the_post();
				get_template_part( 'template-parts/blog/card-post' );
			}
			wp_reset_postdata();
			echo '</div></div></section>';
			$html .= (string) ob_get_clean();
		}

		$default = (string) apply_filters( 'wpml_default_language', '' );
		$key     = (int) apply_filters( 'wpml_object_id', (int) $city->term_id, 'city', true, $default ?: null );
		$cards   = [];
		foreach ( Directory::visible_ids() as $uid ) {
			$c = Directory::card( (int) $uid );
			if ( isset( $c['cities'][ $key ] ) || isset( $c['cities'][ $city->term_id ] ) ) {
				$cards[] = $c;
			}
		}
		if ( $cards ) {
			$html .= '<section class="tbf-city-partners"><div class="tb-container"><div class="tbf-city-head"><h2>' . esc_html( sprintf( t( 'city_partners_title' ), $city->name ) ) . '</h2>';
			$html .= '<a class="tbf-city-head__more" href="' . esc_url( Directory::catalog_url( [ 'f_city' => $city->slug ] ) ) . '">' . esc_html( t( 'city_all_fleets' ) ) . '</a></div><ul class="tbf-city-partners__list">';
			foreach ( array_slice( $cards, 0, 8 ) as $c ) {
				$logo  = '' !== $c['logo'] ? '<img src="' . esc_url( $c['logo'] ) . '" alt="" width="48" height="48" loading="lazy">' : '<span>' . esc_html( $c['initials'] ) . '</span>';
				$html .= '<li><a href="' . esc_url( $c['url'] ) . '"><span class="tbf-city-partners__logo">' . $logo . '</span><span class="tbf-city-partners__name">' . esc_html( $c['name'] ) . '</span></a></li>';
			}
			$html .= '</ul></div></section>';
		}
		return $html;
	}

	/**
	 * Panel article form (AJAX tb_fa_save_post): cities sent as tbf_city=1,5,7.
	 *
	 * @param int      $post_id Post.
	 * @param \WP_Post $post    Post.
	 */
	public static function save_from_panel( $post_id, $post ): void {
		if ( ! wp_doing_ajax() || 'tb_fa_save_post' !== sanitize_key( wp_unslash( $_POST['action'] ?? '' ) ) || ! isset( $_POST['tbf_city'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the core handler verifies its nonce.
			return;
		}
		if ( ! current_user_can( 'edit_post', (int) $post_id ) ) {
			return;
		}
		$ids = array_filter( array_map( 'absint', explode( ',', (string) wp_unslash( $_POST['tbf_city'] ) ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		wp_set_object_terms( (int) $post_id, array_values( $ids ), 'city', false );
	}
}
