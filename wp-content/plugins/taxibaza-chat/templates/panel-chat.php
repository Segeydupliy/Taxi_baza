<?php
/**
 * /panel/?tab=chat — chat reports for the moderator.
 *
 * @package TaxiBaza\Chat
 */

use TaxiBaza\Chat\Access;
use TaxiBaza\Chat\Moderation;
use TaxiBaza\Chat\Store;
use function TaxiBaza\Chat\t;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

nocache_headers();
add_filter( 'show_admin_bar', '__return_false' );
add_action( 'wp_head', static function (): void { echo '<meta name="robots" content="noindex,nofollow">' . "\n"; } );

$tbc_opt   = static fn( string $k, string $fb ) => function_exists( 'tb_opt' ) ? tb_opt( $k, $fb ) : $fb;
$panel     = function_exists( 'tb_url' ) ? tb_url( '/panel/' ) : home_url( '/panel/' );
$tab_url   = static fn( string $tab ) => add_query_arg( 'tab', $tab, $panel );
$open_n    = Moderation::open_count();
$nav_items = [
	'dashboard'  => $tbc_opt( 'tb_fa_nav_dashboard', 'Prehľad' ),
	'listings'   => $tbc_opt( 'tb_fa_nav_adverts', 'Inzeráty' ),
	'users'      => $tbc_opt( 'tb_fa_nav_users', 'Používatelia' ),
	'fleets'     => class_exists( '\TaxiBaza\Fleets\Admin_Panel' ) ? \TaxiBaza\Fleets\t( 'fa_nav' ) : '',
	'cities'     => $tbc_opt( 'tb_fa_nav_cities', 'Mestá' ),
	'categories' => $tbc_opt( 'tb_fa_nav_categories', 'Kategórie' ),
	'blog'       => $tbc_opt( 'tb_fa_nav_blog', 'Blog / Správy' ),
	'chat'       => t( 'mod_tab', 'sk' ) . ( $open_n ? ' (' . $open_n . ')' : '' ),
];
$reasons = [ 'spam' => t( 'reason_spam', 'sk' ), 'fraud' => t( 'reason_fraud', 'sk' ), 'abuse' => t( 'reason_abuse', 'sk' ), 'other' => t( 'reason_other', 'sk' ) ];

get_header();
?>
<div class="tb-fadmin">
<nav class="tb-fa-nav" aria-label="Panel">
	<div class="tb-fa-nav__inner">
		<?php foreach ( array_filter( $nav_items ) as $key => $label ) : ?>
			<a href="<?php echo esc_url( 'chat' === $key ? Moderation::panel_url() : $tab_url( $key ) ); ?>" class="tb-fa-nav__tab<?php echo 'chat' === $key ? ' is-active' : ''; ?>"<?php echo 'chat' === $key ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a>
		<?php endforeach; ?>
	</div>
</nav>
<main class="tb-fa-content tbc-mod" id="tb-fa-main" tabindex="-1">
<div class="tb-fa-container">
	<div class="tb-fa-page-head"><h1 class="tb-fa-page-head__title"><?php echo esc_html( t( 'mod_tab', 'sk' ) ); ?></h1></div>
	<?php $reports = Moderation::reports(); ?>
	<?php if ( ! $reports ) : ?>
		<p class="tbc-mod__empty"><?php echo esc_html( t( 'mod_empty', 'sk' ) ); ?></p>
	<?php endif; ?>
	<?php foreach ( $reports as $r ) : ?>
		<?php
		$reported = (int) $r->reported_id;
		$banned   = Access::is_banned( $reported );
		?>
		<article class="tbc-mod__card" id="r<?php echo (int) $r->id; ?>">
			<header class="tbc-mod__head">
				<div>
					<strong><?php echo esc_html( $reasons[ $r->reason ] ?? $r->reason ); ?></strong>
					· <?php echo esc_html( mysql2date( 'd.m.Y H:i', get_date_from_gmt( $r->created_at ) ) ); ?>
					<br><span class="tbc-mod__who">Nahlásil: <?php echo esc_html( Access::name( (int) $r->reporter_id ) ); ?> (ID <?php echo (int) $r->reporter_id; ?>) → na: <?php echo esc_html( Access::name( $reported ) ); ?> (ID <?php echo (int) $reported; ?>)<?php echo $banned ? ' — <b>zakázané písať</b>' : ''; ?></span>
				</div>
				<div class="tbc-mod__actions">
					<?php
					echo Moderation::form( $banned ? 'unban' : 'ban', (int) $r->id, $reported, t( $banned ? 'mod_unban' : 'mod_ban', 'sk' ), 'tb-fa-btn tb-fa-btn--dark' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					echo Moderation::form( 'resolve', (int) $r->id, 0, 'Vybavené', 'tb-fa-btn tb-fa-btn--outline' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					echo Moderation::form( 'dismiss', (int) $r->id, 0, t( 'mod_dismiss', 'sk' ), 'tb-fa-btn tb-fa-btn--outline' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					?>
				</div>
			</header>
			<?php $t = Store::thread( (int) $r->thread_id ); $l = Store::listing_card( (int) ( $t->listing_id ?? 0 ) ); ?>
			<p class="tbc-mod__listing"><?php echo esc_html( $l['title'] ?: '—' ); ?></p>
			<ol class="tbc-mod__msgs">
				<?php foreach ( Moderation::transcript( (int) $r->thread_id ) as $m ) : ?>
					<li class="tbc-mod__msg<?php echo (int) $m->user_id === $reported ? ' is-reported' : ''; ?><?php echo 'hidden' === $m->status ? ' is-hidden' : ''; ?><?php echo (int) $m->id === (int) $r->message_id ? ' is-target' : ''; ?>">
						<span class="tbc-mod__meta"><?php echo esc_html( Access::name( (int) $m->user_id ) . ' · ' . mysql2date( 'd.m. H:i', get_date_from_gmt( $m->created_at ) ) ); ?></span>
						<span class="tbc-mod__text"><?php echo nl2br( esc_html( $m->body ) ); ?></span>
						<?php echo Moderation::form( 'hidden' === $m->status ? 'restore' : 'hide', (int) $r->id, (int) $m->id, t( 'hidden' === $m->status ? 'mod_restore' : 'mod_hide', 'sk' ), 'tbc-mod__link' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					</li>
				<?php endforeach; ?>
			</ol>
		</article>
	<?php endforeach; ?>
</div>
</main>
</div>
<?php
get_footer();
